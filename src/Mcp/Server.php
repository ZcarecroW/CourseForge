<?php
declare(strict_types=1);

namespace CourseForge\Mcp;

use CourseForge\Domain\McpClients;
use CourseForge\Security\Actor;
use CourseForge\Security\Auth;
use CourseForge\Support\Config;
use CourseForge\Support\HttpException;
use CourseForge\Support\Runtime;
use Throwable;

/**
 * A Model Context Protocol endpoint, over streamable HTTP, speaking both eras.
 *
 * The protocol was rebuilt in revision 2026-07-28 and the change is not a
 * detail. MCP is now stateless: there is no `initialize` handshake, no
 * `notifications/initialized`, no session id, no GET stream, and no way for a
 * server to start a conversation. Every request carries its own protocol
 * version and client capabilities in `_meta`, and a server either serves that
 * version or refuses that one request.
 *
 * Meanwhile most clients installed on somebody's machine still speak one of the
 * four legacy revisions, and a legacy client has no way to fall forward. As of
 * late 2026 Claude Code negotiates 2026-07-28 with an HTTP server that answers
 * it (its v2 runtime, on the TypeScript SDK 2.x); Codex has it behind a feature
 * flag that is off by default; Cursor, VS Code and Gemini CLI still open with
 * `initialize`. So this class is **dual-era**: it answers `initialize` for the
 * clients that ask for it, `server/discover` for the ones that do not, and the
 * same tool surface either way. Which era a request belongs to is read from
 * the request itself, never remembered - which costs nothing here, because
 * CourseForge had no session state to keep in the first place. A PHP
 * application that answers each POST and forgets it was always the shape the
 * new revision has now standardised.
 *
 * The differences that actually change bytes on the wire:
 *
 *   - a modern result carries `resultType` and names this server in its
 *     `_meta`, and a cacheable list also carries `ttlMs` and `cacheScope`;
 *   - a modern request must carry its envelope - `_meta` with the version and
 *     the client's capabilities, and the `MCP-Protocol-Version`, `Mcp-Method`
 *     and (for a named call) `Mcp-Name` headers - and is refused with a 400
 *     when it does not. A legacy request carries none of that and is never
 *     asked for it;
 *   - a modern unknown method is HTTP 404, a legacy one is HTTP 200 with a
 *     JSON-RPC error - the legacy client would treat a 404 as a dead server;
 *   - `serverInfo` moved into `_meta`;
 *   - `Mcp-Session-Id` is not minted, echoed or required by either era. A
 *     legacy server is allowed to be sessionless, and this one is.
 *
 * Access is a token created in the app, one per connected client, stored only
 * as a hash, resolved to an account and a role on every request. An
 * installation with no connections has no way in at all.
 */
final class Server
{
    /** The revision this server prefers, and the only stateless one. */
    private const MODERN = '2026-07-28';

    /** Revisions with an `initialize` handshake, newest first. */
    private const LEGACY = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    /**
     * What a client is told when it asks for something we do not speak.
     *
     * Newest first, because that is the order a client picks from.
     */
    private const SUPPORTED = [self::MODERN, '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    /** How long a client may cache `tools/list`. Ten minutes: the surface only changes on an update. */
    private const LIST_TTL_MS = 600000;

    /** The `_meta` keys the modern revision reserves, written once. */
    private const META_VERSION = 'io.modelcontextprotocol/protocolVersion';
    private const META_CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';
    private const META_SERVER = 'io.modelcontextprotocol/serverInfo';

    /** The methods whose `params.name` or `params.uri` is mirrored into `Mcp-Name`. */
    private const NAMED_METHODS = ['tools/call', 'resources/read', 'prompts/get'];

    /**
     * The tools an account that owes a password change may still call: who am
     * I, what is this account, and set the password. The mirror of
     * PASSWORD_CHANGE_ROUTES in api/index.php.
     *
     * `tools/list` is deliberately not narrowed to these three. A model that
     * cannot see `change_my_password` in the catalogue has no way to find the
     * one thing it is allowed to do, and hiding the rest of the surface would
     * teach it that this installation has no tools rather than that this
     * account is not finished signing in.
     */
    private const PASSWORD_CHANGE_TOOLS = ['whoami', 'get_my_account', 'change_my_password'];

    /** Set once per request, so the response knows which shape to take. */
    private static bool $modern = false;

    /**
     * Whether the client on this request said it can put a question to a person.
     *
     * Read from the capabilities a modern client states per request. A server
     * must not send an input request of a type the client never declared, and
     * beyond the rule it would be pointless: a question nobody can display is
     * a call that never comes back.
     */
    private static bool $canElicit = false;

    public static function handle(): void
    {
        $method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        // A DNS-rebinding defence the spec asks for by name: a page on another
        // origin must not be able to drive this endpoint from a browser.
        if (!self::originAllowed()) {
            // The body may be a JSON-RPC error with no id, which the transport
            // section names as the one shape a client can parse here; anything
            // else is an HTML-shaped surprise to a client that only reads JSON.
            self::send(['jsonrpc' => '2.0', 'error' => ['code' => -32600, 'message' => 'Origin not allowed.']], 403);
        }

        if ($method === 'OPTIONS') {
            self::send(['ok' => true], 200, ['Allow' => 'POST, OPTIONS']);
        }
        if ($method !== 'POST') {
            // GET was the server-to-client stream and DELETE was session
            // teardown. Neither exists any more, and 405 is the answer the
            // specification names for both.
            self::send(
                ['error' => 'This endpoint speaks JSON-RPC over POST only.'],
                405,
                ['Allow' => 'POST, OPTIONS']
            );
        }

        $context = self::authenticate();

        $raw = (string)file_get_contents('php://input');
        $message = json_decode($raw, true);
        if (!is_array($message)) {
            self::send(self::error(null, -32700, 'The request body was not valid JSON.'), 400);
        }
        // Decided on the text, not on the decoded value. `{}` and `[]` both
        // decode to the empty PHP array and array_is_list() calls both of them
        // a list, so an empty object used to be refused as a batch - an
        // explanation with nothing to do with what was sent, whose only advice
        // ("send one request at a time") changed nothing. So does an object
        // whose keys happen to be "0", "1", ..., because PHP folds numeric
        // string keys to integers. The opening bracket is the only thing that
        // actually says "this is a JSON array".
        if (str_starts_with(ltrim($raw), '[')) {
            self::send(self::error(null, -32600, 'Batched JSON-RPC requests are not supported here.'), 400);
        }

        // Everything below comes out of a decoded request and has been checked
        // by nobody. A (string) cast on an array emits "Array to string
        // conversion" into the log and yields the word "Array", which was then
        // reported back as though it were the method the client had asked for.
        $rpc = self::text($message['method'] ?? null);
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];
        $meta = is_array($params['_meta'] ?? null) ? $params['_meta'] : [];

        // A notification carries no id and expects no answer at all - which is
        // why this stands in front of every check below that answers with an
        // error. Behind them, a stale routing header or an unsupported version
        // string on a fire-and-forget notification produced a JSON-RPC error
        // object in reply to a message the protocol says never gets one. The
        // 2026-07-28 transport also exempts notification POSTs from its header
        // requirements, so a notification is accepted whichever era sent it.
        if (self::isNotification($message, $rpc)) {
            if ($rpc === '') {
                // No method and no id is not a message of any kind. The
                // transport allows an error body with no id for exactly this.
                self::send(['jsonrpc' => '2.0', 'error' => ['code' => -32600, 'message' => 'Invalid Request.']], 400);
            }
            http_response_code(202);
            exit;
        }

        // MCP narrows JSON-RPC here: a request id is a string or an integer and
        // is never null. Anything else cannot be echoed back meaningfully, so
        // the refusal carries no id of its own.
        $id = $message['id'];
        if (!is_int($id) && !is_string($id)) {
            self::send(self::error(null, -32600, 'A request id must be a string or an integer.'), 400);
        }
        if ($rpc === '') {
            self::send(self::error($id, -32600, 'The request names no method.'), 400);
        }

        self::$modern = self::isModern($rpc, $meta);
        self::$canElicit = self::$modern && self::declaresElicitation($meta);

        // A modern request has to arrive with its envelope; a legacy one never
        // had one to send. See assertModernEnvelope for why the first is
        // refused rather than guessed at.
        if (self::$modern) {
            self::assertModernEnvelope($id, $rpc, $meta);
        }

        // For a legacy request, only checked when the header is actually
        // present. The rule exists so that a proxy routing on the header and a
        // server acting on the body cannot be made to disagree; a legacy client
        // sends no such header, creates no such disagreement, and refusing it
        // would break every one of them. A modern request has already been
        // made to carry them.
        self::assertHeadersMatch($id, $rpc, $params);

        if (!self::versionAccepted($meta)) {
            self::send([
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => [
                    'code' => -32022,
                    'message' => 'Unsupported protocol version',
                    'data' => [
                        'supported' => self::SUPPORTED,
                        // Whichever of the two places the refusal was actually
                        // decided from. Reading only `_meta` here told a client
                        // that negotiates by header - which is how every
                        // HTTP-transport client from 2025-06-18 onwards states
                        // its version - that it had asked for "", so the one
                        // thing the answer had to say was the one thing missing
                        // from it.
                        'requested' => self::requestedVersion($meta),
                    ],
                ],
            ], 400);
        }

        try {
            $result = self::dispatch($context, $rpc, $params);
        } catch (HttpException $e) {
            self::send(self::error($id, -32602, $e->getMessage()), 200);
        } catch (Throwable $e) {
            Runtime::log('mcp', $e);
            self::send(self::error($id, -32603, Runtime::debug() ? $e->getMessage() : 'Internal error.'), 200);
        }

        if ($result === null) {
            // The one answer that has to be right, because it is what a
            // dual-era client's probe can land on. The modern transport
            // requires a 404 here, and the JSON-RPC -32601 inside it is what
            // tells a modern client "a modern server without this method"
            // rather than "a legacy server with no endpoint here" - a bare 404
            // would send it falling back. A legacy client reads any 4xx as a
            // dead server and gives up, so it gets a 200 with the error in it.
            self::send(
                self::error($id, -32601, 'Method "' . $rpc . '" is not implemented.'),
                self::$modern ? 404 : 200
            );
        }

        self::send(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], 200);
    }

    /* ------------------------------------------------------------- dispatch */

    /**
     * @param array{actor:Actor,client_id:int,client_name:string,scopes:string[]} $context
     * @param array<string,mixed> $params
     * @return array<string,mixed>|\stdClass|null null means "no such method"
     */
    private static function dispatch(array $context, string $rpc, array $params): array|\stdClass|null
    {
        return match ($rpc) {
            // Modern. Servers must implement it, and a dual-era client may use
            // it to find out which era it is talking to.
            'server/discover' => self::complete([
                'supportedVersions' => self::SUPPORTED,
                'capabilities' => self::capabilities(),
                'instructions' => self::instructions($context),
                '_meta' => [self::META_SERVER => self::serverInfo()],
            ] + self::cacheHints()),

            // Legacy. Answered with the client's own revision when we speak it.
            'initialize' => [
                'protocolVersion' => self::negotiate(self::text($params['protocolVersion'] ?? null)),
                'capabilities' => self::capabilities(),
                'serverInfo' => self::serverInfo(),
                'instructions' => self::instructions($context),
            ],

            // The legacy keep-alive. An empty PHP array would serialise as `[]`,
            // and clients validate the result as an object - so it has to be a
            // real empty object. Revision 2026-07-28 removed `ping`; a modern
            // client has no reason to send it, and answering one anyway costs
            // nothing and breaks nobody, so it is not turned into a 404.
            'ping' => self::$modern ? self::complete([]) : new \stdClass(),

            'tools/list' => self::complete(
                ['tools' => Tools::catalogue($context['actor'], $context['scopes'])] + self::cacheHints()
            ),

            'tools/call' => self::complete(self::callTool($context, $params)),

            'prompts/list' => self::complete(
                ['prompts' => Prompts::catalogue()] + self::cacheHints()
            ),

            'prompts/get' => self::complete(self::getPrompt($context, $params)),

            default => null,
        };
    }

    /**
     * One prompt, filled in from its arguments.
     *
     * Prompts are not scope-gated. They contain no data from this installation
     * - no course names, no counts, nothing that varies by account - only
     * instructions for how to drive the tools. Every tool they name is gated
     * where it is called, so a prompt cannot widen what a connection may do; it
     * can only describe work that connection may or may not turn out to be
     * allowed to perform.
     *
     * @param array{actor:Actor,client_id:int,client_name:string,scopes:string[]} $context
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    private static function getPrompt(array $context, array $params): array
    {
        $name = self::text($params['name'] ?? null);
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        if ($name === '') {
            throw HttpException::unprocessable('No prompt name was given.');
        }

        return Prompts::get($context['actor'], $name, $arguments);
    }

    /**
     * @param array{actor:Actor,client_id:int,client_name:string,scopes:string[]} $context
     * @param array<string,mixed> $params
     * @return array<string,mixed>
     */
    private static function callTool(array $context, array $params): array
    {
        $name = self::text($params['name'] ?? null);
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        // A call with no name, or naming a tool this connection cannot see, is
        // a malformed request rather than a tool that failed: every revision of
        // the specification lists "unknown tool" under protocol errors, answered
        // as a JSON-RPC error with -32602. Thrown rather than returned so that
        // handle() renders it the way it renders every other -32602. The words
        // are the ones Tools::call() uses, and a hidden tool is still reported
        // as unknown rather than forbidden, for the reason given there.
        if ($name === '') {
            throw HttpException::unprocessable('No tool name was given.');
        }
        if (!Tools::available($context['actor'], $name, $context['scopes'])) {
            throw HttpException::unprocessable(Tools::unknown($name));
        }

        /* The same rule the front controller applies to every HTTP route, in
         * the same words, because it is the same rule: an account holding a
         * password an administrator chose for it may find out who it is,
         * replace that password, and nothing else. The browser gate alone left
         * this endpoint doing the whole of CourseForge on a credential a second
         * person has read. */
        if (!in_array($name, self::PASSWORD_CHANGE_TOOLS, true)
            && Auth::passwordChangeDue($context['actor'])) {
            return self::toolResult([
                'text' => 'This account was handed its password by an administrator and has to choose its own '
                    . 'before it can do anything else. Call change_my_password with the password you were given '
                    . 'and a new one. Until then only ' . implode(', ', self::PASSWORD_CHANGE_TOOLS)
                    . ' will answer.',
                'data' => null,
            ], true);
        }

        // A retried half of a paused call. The continuation is verified and
        // burned before the tool runs, so a forged, expired, reused or
        // redirected one never reaches a handler at all.
        $answers = [];
        $covered = [];
        $state = self::text($params['requestState'] ?? null);
        if ($state !== '') {
            $redeemed = RequestState::redeem(
                $state,
                $context['client_id'],
                $context['actor']->username,
                $name,
                $arguments
            );
            if ($redeemed['ok'] !== true) {
                return self::toolResult(['text' => $redeemed['why'], 'data' => null], true);
            }
            $answers = is_array($params['inputResponses'] ?? null) ? $params['inputResponses'] : [];
            $covered = is_array($redeemed['carry']['covers'] ?? null) ? $redeemed['carry']['covers'] : [];
        }

        Ask::begin($answers, self::$canElicit, $covered);

        // A tool call may sit on a provider for minutes, or write five hundred
        // rows. Releasing the session lock and the time limit first is what
        // stops it blocking everything else the account has in flight.
        Runtime::beginLongRequest();

        $previousClient = Scopes::usingClient((int)$context['client_id']);
        try {
            return self::toolResult(
                self::bounded(Tools::call($context['actor'], $name, $arguments, $context['scopes']), $name),
                false
            );
        } catch (NeedsInput $e) {
            return self::pause($e, $context, $name, $arguments);
        } catch (HttpException $e) {
            // A tool that fails is a result the model can read and act on, not
            // a transport error - that is what isError is for.
            return self::toolResult(['text' => $e->getMessage(), 'data' => null], true);
        } catch (Throwable $e) {
            Runtime::log('mcp-tool', $e);
            return self::toolResult([
                'text' => Runtime::debug() ? $e->getMessage() : 'The tool failed. See the server log.',
                'data' => null,
            ], true);
        } finally {
            Ask::end();
            Scopes::usingClient($previousClient);
        }
    }

    /**
     * A tool result cut to the size the tool declared, on the server.
     *
     * The declared size is a hint to the client, and a hint is not a bound: a
     * course with five hundred written pages is a tool result of many
     * megabytes, built in memory, sent whole, and then thrown away by a client
     * that truncates at a fraction of it. So it is cut here, at the same
     * number the client was told, with a line saying so - a result that ends
     * mid-sentence with no warning is what a model reads as the whole answer.
     *
     * @param array{text:string,data:mixed} $result
     * @return array{text:string,data:mixed}
     */
    private static function bounded(array $result, string $name): array
    {
        $tool = Tools::registry()[$name] ?? null;
        $cap = $tool !== null && $tool->maxResultChars > 0 ? min($tool->maxResultChars, 500000) : 120000;
        $text = (string)($result['text'] ?? '');
        // Characters, as the client counts them. Counted in bytes, a Russian
        // course was cut at half of what it was allowed and a Hindi one at a
        // third.
        $length = mb_strlen($text);
        if ($length <= $cap) {
            return $result;
        }
        // Said in front as well: a client with a limit of its own cuts the end.
        $result['text'] = '[CourseForge: this result was ' . number_format($length) . ' characters and is cut at '
            . number_format($cap) . ', so what follows is incomplete.]' . "\n\n" . mb_substr($text, 0, $cap)
            . "\n\n[CourseForge: the result was " . number_format($length)
            . ' characters and was cut at ' . number_format($cap) . '. Ask for less at a time - a page rather '
            . 'than the course, a chapter rather than everything.]';
        // The structured copy would carry the whole thing regardless; the
        // client is told to read the text.
        $result['data'] = null;
        return $result;
    }

    /**
     * A tool that stopped to ask, rendered for whichever client is listening.
     *
     * The elicitation branch is only taken when the client declared, on this
     * modern request, that it can put a form to somebody. Everybody else -
     * every legacy client, and a modern one that declared no elicitation or
     * URL mode only - gets the sentence naming the argument to supply, as an
     * ordinary tool error. That is not a degraded path; it is the behaviour
     * these tools had before MRTR, kept deliberately. It is also why no
     * MissingRequiredClientCapabilityError (-32021) is ever sent: nothing here
     * *requires* the capability, it only uses it when it is there.
     *
     * @param array{actor:Actor,client_id:int,client_name:string,scopes:string[]} $context
     * @param array<string,mixed> $arguments
     * @return array<string,mixed>
     */
    private static function pause(
        NeedsInput $question,
        array $context,
        string $name,
        array $arguments
    ): array {
        // Already asked, and answered with a no or a dismissal. Asking again
        // would be a loop, and the protocol has nothing that stops one.
        if ($question->settled || !self::$canElicit) {
            return self::toolResult(['text' => $question->insteadSay, 'data' => null], true);
        }

        return [
            'resultType' => 'input_required',
            'inputRequests' => [$question->key => $question->request()],
            'requestState' => RequestState::issue(
                $context['client_id'],
                $context['actor']->username,
                $name,
                $arguments,
                // What the question was about, so the answer cannot be applied
                // to a different situation. The arguments alone do not capture
                // it: they do not change when the world does.
                ['covers' => [$question->key => $question->covers]]
            ),
        ];
    }

    /**
     * @param array{text:string,data:array<string,mixed>|null} $result
     * @return array<string,mixed>
     */
    private static function toolResult(array $result, bool $isError): array
    {
        $payload = [
            'content' => [['type' => 'text', 'text' => $result['text']]],
            'isError' => $isError,
        ];

        // The structured copy is what a client that understands it will read;
        // the text block is the same data and is what everything else reads.
        // Sending both is what the specification asks for.
        //
        // Only ever an object. 2026-07-28 loosened `structuredContent` to any
        // JSON value, but 2025-06-18 and 2025-11-25 type it as an object, and a
        // client on those revisions validating the result rejects the whole
        // call - text and all - over a list or a bare `[]`. A handler that
        // returns a list, or nothing, still has its JSON in the text block.
        $data = $result['data'];
        if (!$isError && is_array($data) && $data !== [] && !array_is_list($data)) {
            $payload['structuredContent'] = $data;
        }
        return $payload;
    }

    /* ------------------------------------------------------- era mechanics */

    /**
     * Whether this request belongs to the modern era.
     *
     * Three signals, any of which is decisive: the version in `_meta`, the
     * version in the header, and the method itself - `server/discover` exists
     * only in the modern revision and `initialize` only in the legacy one.
     *
     * @param array<string,mixed> $meta
     */
    private static function isModern(string $rpc, array $meta): bool
    {
        if ($rpc === 'initialize' || $rpc === 'notifications/initialized') {
            return false;
        }
        if ($rpc === 'server/discover') {
            return true;
        }

        return self::requestedVersion($meta) === self::MODERN;
    }

    /**
     * Whether a decoded message is a notification, which gets no answer.
     *
     * JSON-RPC's rule is the absence of an `id` member, whatever the method:
     * a `tools/call` sent without one is a notification too, and running it
     * would do work nobody can be told the outcome of. An explicit `id: null`
     * is not allowed on an MCP request at all; on a `notifications/...`
     * method it is read as the notification it obviously is, which is what
     * this endpoint always did.
     *
     * @param array<string,mixed> $message
     */
    private static function isNotification(array $message, string $rpc): bool
    {
        if (!array_key_exists('id', $message)) {
            return true;
        }
        return $message['id'] === null && str_starts_with($rpc, 'notifications/');
    }

    /**
     * A string from the request, or '' for anything that is not one.
     *
     * Never a cast. Casting an array emits a warning into the log and produces
     * the word "Array", which then travels back to the client inside a message
     * about what it asked for.
     */
    private static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    /**
     * Whether this request's client said it can show its user a form.
     *
     * Read from the capabilities a modern client states per request. Absent
     * means no, and so does anything that is not an object - guessing
     * generously here would mean asking a client a question it cannot show,
     * which reads to the user as a hang.
     *
     * The object is not always empty. Since 2025-11-25 it names its modes:
     * `{}` is the old spelling of form-only, `{"form": {}}` and
     * `{"form": {}, "url": {}}` include form, and `{"url": {}}` is a client
     * that can open a link but cannot show a form. A server must not send a
     * mode the client did not declare, and every question CourseForge asks is
     * a form, so the last of those is a no.
     *
     * @param array<string,mixed> $meta
     */
    private static function declaresElicitation(array $meta): bool
    {
        $capabilities = $meta[self::META_CAPABILITIES] ?? null;
        if (!is_array($capabilities)) {
            return false;
        }

        $elicitation = $capabilities['elicitation'] ?? null;
        if (!is_array($elicitation)) {
            return false;
        }
        if (array_key_exists('form', $elicitation)) {
            return is_array($elicitation['form']);
        }
        return !array_key_exists('url', $elicitation);
    }

    /**
     * The revision this request says it speaks, from wherever it said it.
     *
     * Two places carry it - `params._meta` in the modern revision, the
     * `MCP-Protocol-Version` header over HTTP - and `_meta` wins because a
     * request that carries both means the one it wrote inside itself. (On a
     * modern request the two must also agree, which assertModernEnvelope
     * enforces; this only decides which one to read.) One helper rather than
     * three copies of the fallback, because the three used to disagree: the
     * two that decided the answer read both places and the one that reported
     * it read only the first, so a rejected header came back as an empty
     * string.
     *
     * @param array<string,mixed> $meta
     */
    private static function requestedVersion(array $meta): string
    {
        $version = self::text($meta[self::META_VERSION] ?? null);
        return $version !== '' ? $version : trim(self::header('MCP_PROTOCOL_VERSION') ?? '');
    }

    /**
     * Refuses a modern request that arrived without its envelope.
     *
     * Revision 2026-07-28 makes every request self-describing, and says what
     * to do when one is not:
     *
     *   - `params._meta` must carry the protocol version and the client's
     *     capabilities. A request missing either is malformed: -32602 with a
     *     400. Capabilities are not decoration here - whether a question may be
     *     put to the user is read from them, and a request that states none
     *     cannot be told apart from one that states "nothing".
     *   - The `MCP-Protocol-Version`, `Mcp-Method` and, for a named call,
     *     `Mcp-Name` headers are REQUIRED, and the version header must equal
     *     the version in `_meta`. Missing or disagreeing is a HeaderMismatch:
     *     -32020 with a 400. The point of the headers is that a proxy can route
     *     on them; a request a proxy could have routed one way while this
     *     server ran it another is exactly what the check is for.
     *
     * Only modern requests are held to this. A legacy client never sent an
     * envelope, and the dual-era promise is that it never has to. The SDKs
     * that speak 2026-07-28 send all of it; the reference TypeScript server
     * refuses a request without it in the same way.
     *
     * @param array<string,mixed> $meta
     */
    private static function assertModernEnvelope(mixed $id, string $rpc, array $meta): void
    {
        $version = self::text($meta[self::META_VERSION] ?? null);
        $missing = [];
        if ($version === '') {
            $missing[] = self::META_VERSION;
        }
        if (!is_array($meta[self::META_CAPABILITIES] ?? null)) {
            $missing[] = self::META_CAPABILITIES;
        }
        if ($missing !== []) {
            self::send(self::error(
                $id,
                -32602,
                'This request is missing ' . implode(' and ', $missing) . ' in params._meta. Revision '
                    . self::MODERN . ' requires both on every request.'
            ), 400);
        }

        $header = self::header('MCP_PROTOCOL_VERSION');
        if ($header === null) {
            self::send(self::error(
                $id,
                -32020,
                'The MCP-Protocol-Version header is missing. Revision ' . self::MODERN
                    . ' requires it on every request, matching params._meta.'
            ), 400);
        }
        if (trim($header) !== $version) {
            self::send(self::error(
                $id,
                -32020,
                'Header mismatch: MCP-Protocol-Version is "' . trim($header) . '" but params._meta says "'
                    . $version . '".'
            ), 400);
        }

        if (self::header('MCP_METHOD') === null) {
            self::send(self::error(
                $id,
                -32020,
                'The Mcp-Method header is missing. Revision ' . self::MODERN . ' requires it on every request.'
            ), 400);
        }
        if (in_array($rpc, self::NAMED_METHODS, true) && self::header('MCP_NAME') === null) {
            self::send(self::error(
                $id,
                -32020,
                'The Mcp-Name header is missing. Revision ' . self::MODERN . ' requires it on ' . $rpc . '.'
            ), 400);
        }
    }

    /**
     * A result in the shape the current era expects.
     *
     * `resultType` is required on every modern result and meaningless to a
     * legacy client, which is most of the difference. The rest is identity:
     * with no `initialize` there is no one moment at which a modern server says
     * who it is, so the specification asks for `serverInfo` in every result's
     * `_meta` (a SHOULD) - cheap, and what a client logs when something goes
     * wrong.
     *
     * @param array<string,mixed> $result
     * @return array<string,mixed>
     */
    private static function complete(array $result): array
    {
        if (!self::$modern) {
            // A legacy client has no idea what resultType means, and a paused
            // call cannot be expressed to it at all - which is why nothing ever
            // pauses on one. Strip the field rather than confuse it.
            unset($result['resultType'], $result['inputRequests'], $result['requestState']);
            return $result;
        }

        // Merged, not replaced: server/discover already carries the same key,
        // and a tool may one day carry a `_meta` of its own.
        $own = is_array($result['_meta'] ?? null) ? $result['_meta'] : [];
        $result['_meta'] = [self::META_SERVER => self::serverInfo()] + $own;

        // A result that already said what it is says it. PHP's + keeps the
        // LEFT operand for duplicate keys, so writing 'complete' unconditionally
        // would have quietly relabelled every input_required as finished - the
        // client would have taken a question for an answer.
        if (isset($result['resultType'])) {
            return $result;
        }

        return ['resultType' => 'complete'] + $result;
    }

    /**
     * Caching hints, which the modern revision requires on every list result.
     *
     * The scope is `private` and not negotiable: the tool surface depends on
     * the account and the connection's scopes, so one client's list must never
     * be served to another from a shared cache.
     *
     * @return array<string,mixed>
     */
    private static function cacheHints(): array
    {
        return self::$modern ? ['ttlMs' => self::LIST_TTL_MS, 'cacheScope' => 'private'] : [];
    }

    /**
     * Whether we speak the revision the request asked for.
     *
     * A request with no version at all is treated as `2025-03-26`, which is
     * what the specification says a server supporting older clients may do.
     *
     * @param array<string,mixed> $meta
     */
    private static function versionAccepted(array $meta): bool
    {
        $version = self::requestedVersion($meta);
        return $version === '' || in_array($version, self::SUPPORTED, true);
    }

    /**
     * The routing headers the modern revision adds.
     *
     * A load balancer may route on `Mcp-Method` while this server acts on the
     * body, so the two disagreeing is a security problem rather than an
     * inconsistency. Non-ASCII values arrive base64-wrapped in a sentinel and
     * have to be decoded before they are compared.
     *
     * A header that was not sent at all is the one case that skips the
     * comparison, and only that one. A client is allowed to send no header -
     * every legacy client sends none, and refusing them would take the whole
     * legacy era down - but a header that IS there has made a claim, and a
     * claim this server cannot read is not the same as no claim at all. The
     * two used to be indistinguishable: an empty value and a sentinel whose
     * base64 would not decode both came out as the empty string, which read as
     * "absent" and turned the check off. A proxy decoding the same sentinel
     * leniently would have read a method out of it and routed on that while
     * this server ran the one in the body - the exact disagreement the check
     * exists to refuse.
     *
     * @param array<string,mixed> $params
     */
    private static function assertHeadersMatch(mixed $id, string $rpc, array $params): void
    {
        $declared = self::routingHeader($id, 'MCP_METHOD', 'Mcp-Method');
        if ($declared !== null && $declared !== $rpc) {
            self::send(self::error($id, -32020, 'The Mcp-Method header does not match the request body.'), 400);
        }

        if (!in_array($rpc, self::NAMED_METHODS, true)) {
            return;
        }
        $name = self::routingHeader($id, 'MCP_NAME', 'Mcp-Name');
        // text(), not a (string) cast, for the reason set out at the top of
        // this class: a body whose `name` is an array or an object would make
        // the cast emit "Array to string conversion" into the server log and
        // then compare against the literal word "Array". This method was added
        // after that rule and did not inherit it.
        $actual = self::text($params['name'] ?? $params['uri'] ?? null);
        if ($name !== null && $name !== $actual) {
            self::send(self::error($id, -32020, 'The Mcp-Name header does not match the request body.'), 400);
        }
    }

    /**
     * One routing header, decoded, or null when the client sent none.
     *
     * `=?base64?...?=` is how a header carries a value that is not ASCII.
     * A payload that is not base64 makes the header malformed, and a malformed
     * routing header is refused rather than ignored: every method name this
     * server dispatches and every tool name in the catalogue is ASCII, so no
     * client of this endpoint has any reason to reach for the sentinel, let
     * alone to get it wrong.
     */
    private static function routingHeader(mixed $id, string $key, string $label): ?string
    {
        $raw = self::header($key);
        if ($raw === null) {
            return null;
        }

        $value = trim($raw);
        if (preg_match('/^=\?base64\?(.*)\?=$/', $value, $m) !== 1) {
            return $value;
        }

        $decoded = base64_decode($m[1], true);
        if ($decoded === false) {
            self::send(
                self::error(
                    $id,
                    -32020,
                    'The ' . $label . ' header says it is base64 and is not, so this server cannot tell what it '
                    . 'claims the request is.'
                ),
                400
            );
        }
        return $decoded;
    }

    /* ------------------------------------------------------------ identity */

    /** @return array<string,mixed> */
    private static function capabilities(): array
    {
        // Prompts are here; resources and subscriptions are not. The rule is
        // the same one as everywhere else in this file - this server answers
        // every request with one JSON object and never holds a stream open -
        // but prompts do not need one: prompts/list and prompts/get are a
        // request and a response each. A resource *subscription* would need a
        // stream, which is why there are none.
        //
        // They matter out of proportion to their size. A prompt is how somebody
        // who has never read the tool list starts a job: Claude Code lists them
        // as /mcp__courseforge__build_a_course.
        return [
            'tools' => ['listChanged' => false],
            'prompts' => ['listChanged' => false],
        ];
    }

    /** @return array<string,string> */
    private static function serverInfo(): array
    {
        return ['name' => 'courseforge', 'title' => Config::str('app.name', 'CourseForge'), 'version' => CF_VERSION];
    }

    /**
     * What the server tells a model about itself.
     *
     * Claude Code cuts server instructions at 4,096 characters (2,048 before
     * v2.1.296) and, with tool search on, uses them to decide when to go
     * looking for these tools, so the useful part goes first and the whole
     * thing stays short. It names the two ways a course gets written, because
     * choosing between them is the one decision a model has to make here that
     * it cannot work out from a tool description.
     *
     * @param array{actor:Actor,scopes:string[]} $context
     */
    private static function instructions(array $context): string
    {
        $actor = $context['actor'];

        // Said first and said plainly, because it is the only state in which
        // almost every tool below will refuse. A model that reads this does not
        // have to discover the rule one failed call at a time.
        if (Auth::passwordChangeDue($actor)) {
            return 'This account (' . $actor->username . ') was handed its password by an administrator and has to '
                . 'choose its own before CourseForge will do anything else. Call change_my_password with the '
                . 'password it was given and a new one of at least ten characters. Until that is done only '
                . implode(', ', self::PASSWORD_CHANGE_TOOLS) . ' will answer; every other tool refuses.';
        }

        $text = 'CourseForge turns a one-line brief into a complete course - outline, chapters, written pages - '
            . "and publishes it into a BookStack knowledge base.\n\n"
            . "Start with list_courses, or whoami to see what this connection can do.\n\n"
            . "There are two ways to write a course, and they cost very different amounts:\n"
            . "1. You write it, a chapter at a time. get_chapter_brief hands you what CourseForge would have sent a "
            . "model for every page of the next chapter - the researched facts, the course map, the chapter plan, the "
            . "format contract and each page's own brief. You write the pages in order and store each with "
            . "write_page. Every chapter stands on its own, so give each to a fresh context or a subagent where you "
            . "can. This spends nothing on the server; the work happens here, on this subscription.\n"
            . "2. CourseForge writes it. start_run queues every unwritten page against the course's own AI "
            . "account and keeps going after you disconnect - either through the background worker or through "
            . "the provider's batch queue at about half price. Use estimate_run first to see the size of it.\n\n"
            . 'Connected as ' . $actor->username . ' (' . $actor->role . ').';

        if ($actor->isAdmin()) {
            $text .= ' Administrator tools for accounts, settings and updates are available.';
        }
        return $text;
    }

    /* --------------------------------------------------------------- access */

    /**
     * The account this request may act as, and what the connection may reach.
     *
     * The token identifies the connection; the connection identifies the
     * account; the account's current role decides what the tools do. Reading
     * the role now rather than freezing it into the token is what makes a
     * demotion or a disabled account take effect on the next request.
     *
     * @return array{actor:Actor,client_id:int,client_name:string,scopes:string[]}
     */
    private static function authenticate(): array
    {
        // A kill switch for an administrator who wants the endpoint off
        // regardless of what tokens exist.
        if (!Config::bool('mcp.enabled', true)) {
            self::send(['error' => 'This endpoint is switched off.'], 404);
        }

        $context = McpClients::resolve(self::presentedToken());
        if ($context === null) {
            self::send(
                ['error' => 'A valid token is required. Create one in CourseForge under Connect.'],
                401,
                ['WWW-Authenticate' => 'Bearer realm="CourseForge"']
            );
        }
        return $context;
    }

    /**
     * The token, from wherever the client could put it.
     *
     * `Authorization: Bearer` is the right answer and what `claude mcp add
     * --header` sends. The query string is there because a Claude custom
     * connector (claude.ai and the desktop app) can send a fixed header only
     * through "Request headers", a beta that many organisations do not have
     * (claude.com/docs/connectors/building/authentication, checked
     * 2026-11-30); without it the form takes a URL and nothing else, and a
     * connector that cannot be added is worse than one whose secret is in a
     * URL. It is a genuine trade-off, not a free convenience: a URL ends up in
     * browser history and server logs, the MCP authorization specification
     * forbids query-string tokens for the OAuth tokens it governs, and
     * Anthropic's connector guidance says not to accept them. The header is
     * always read first, and the documentation says all of this.
     */
    private static function presentedToken(): string
    {
        $header = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($header === '' && function_exists('apache_request_headers')) {
            foreach (apache_request_headers() as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) {
                    $header = (string)$value;
                    break;
                }
            }
        }
        if (preg_match('/^Bearer\s+(.+)$/i', trim($header), $m) === 1) {
            return trim($m[1]);
        }

        return trim((string)($_GET['token'] ?? ''));
    }

    /**
     * Only same-origin or origin-less requests.
     *
     * An MCP client is a desktop or command-line application and sends no
     * Origin at all, so the absent case has to pass; a browser always sends
     * one, which is precisely the case worth refusing.
     */
    private static function originAllowed(): bool
    {
        $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
        if ($origin === '') {
            return true;
        }
        $host = strtolower((string)parse_url($origin, PHP_URL_HOST));

        // "Same origin" is measured against the address this installation is
        // configured to have, when it has one. The Host header is what the
        // client sent, and a page that made a browser send a Host matching its
        // own Origin - by resolving its name to this server - would pass a
        // check made of two things it chose.
        $configured = trim(Config::str('mcp.public_url', '')) !== ''
            ? trim(Config::str('mcp.public_url', ''))
            : trim(Config::str('app.public_url', ''));
        $self = $configured !== ''
            ? strtolower((string)parse_url($configured, PHP_URL_HOST))
            : strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        $self = (string)preg_replace('/:\d+$/', '', $self);

        // Each configured entry is normalised the same way the incoming Origin
        // is, because the field is labelled "origins" and an origin is what an
        // administrator types into it - "https://mytool.example.com", which is
        // literally the header a browser sends. Comparing that against a bare
        // hostname never matched, so the setting silently did nothing and the
        // only way to find the working spelling was to read this method.
        $allowed = [];
        foreach (Config::strings('mcp.allowed_origins') as $entry) {
            $entry = strtolower(trim($entry));
            if ($entry === '') {
                continue;
            }
            $parsed = str_contains($entry, '//') ? (string)parse_url($entry, PHP_URL_HOST) : '';
            $allowed[] = $parsed !== '' ? $parsed : (string)preg_replace('/:\d+$/', '', $entry);
        }

        return $host === $self || in_array($host, $allowed, true);
    }

    /**
     * The CORS headers a browser-based client needs.
     *
     * Only sent for an origin `mcp.allowed_origins` has already accepted, so
     * this widens nothing: without them, listing an origin there would let the
     * request past the gate and the browser would still discard the answer,
     * which made the setting look broken.
     *
     * @return array<string,string>
     */
    private static function corsHeaders(): array
    {
        $origin = trim((string)($_SERVER['HTTP_ORIGIN'] ?? ''));
        if ($origin === '' || !self::originAllowed()) {
            return [];
        }
        return [
            'Access-Control-Allow-Origin' => $origin,
            'Access-Control-Allow-Headers' =>
                'Content-Type, Authorization, MCP-Protocol-Version, Mcp-Method, Mcp-Name, Mcp-Session-Id',
            'Access-Control-Allow-Methods' => 'POST, OPTIONS',
            'Vary' => 'Origin',
        ];
    }

    /* ------------------------------------------------------------ internals */

    /**
     * Answer a legacy `initialize` with the client's revision when we speak it.
     *
     * Echoing back any date-shaped string would claim support for a revision
     * this class has never seen, and the client would then hold us to it.
     * Naming the newest legacy revision instead is what the specification asks
     * for: the client decides whether it can live with the answer.
     */
    private static function negotiate(string $requested): string
    {
        return in_array($requested, self::LEGACY, true) ? $requested : self::LEGACY[0];
    }

    /** Null when the client sent no such header, which is not the same as an empty one. */
    private static function header(string $name): ?string
    {
        $value = $_SERVER['HTTP_' . $name] ?? null;
        return is_string($value) ? $value : null;
    }

    /** @return array<string,mixed> */
    private static function error(mixed $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    /**
     * @param array<string,mixed> $payload
     * @param array<string,string> $headers
     */
    private static function send(array $payload, int $status, array $headers = []): never
    {
        // Substitute rather than fail: one malformed byte anywhere in a page
        // must not turn the whole response into an empty body, which a client
        // would read as a successful call that returned nothing.
        $body = json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ($body === false) {
            $status = 500;
            $body = '{"jsonrpc":"2.0","id":null,"error":{"code":-32603,"message":"The response could not be encoded."}}';
        }

        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        foreach ($headers + self::corsHeaders() as $name => $value) {
            header($name . ': ' . $value);
        }
        echo $body;
        exit;
    }
}
