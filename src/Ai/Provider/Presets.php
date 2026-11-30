<?php
declare(strict_types=1);

namespace CourseForge\Ai\Provider;

use CourseForge\Support\HttpException;

/**
 * The gateways CourseForge knows about without having a class for any of them.
 *
 * Every entry here speaks OpenAI's /chat/completions, so the only thing that
 * separates them is configuration: where the base URL points, which parameters
 * the gateway rejects rather than ignores, whether there is a batch queue
 * behind it. Turning each of those into an adapter would be twenty classes
 * that differ by four strings, and every one of them would rot at a different
 * rate. They are a table instead, consumed by OpenAiCompatibleProvider.
 *
 * Two flags carry the honesty of the table. `batch` says whether a queue is
 * known to exist, and its third value - 'probe' - means the answer has to be
 * discovered against the user's own key rather than guessed, because a queue
 * can be present on the endpoint and unavailable to the account holding it.
 * `verified` says whether the row was read off live documentation or written
 * from general knowledge; an unverified base URL is a suggestion, not a fact,
 * and must be confirmed by a probe before a badge in the UI claims anything
 * about it. Every row was re-read against its gateway's own documentation on
 * 2026-11-30, and each verified row's base URL also answered an
 * unauthenticated request that day; the one row still unverified is marked
 * with the reason. The .claude/skills/openai-compatible-gateways skill holds
 * the evidence, row by row, with the addresses to read it again.
 *
 * `batch` is false for a gateway whose queue exists but is not OpenAI-shaped,
 * and that is a statement about this driver rather than about the gateway.
 * The file lane uploads JSONL to /files, creates the batch at /batches and
 * reads `id` and `output_file_id` off OpenAI's own objects; a queue that
 * takes a name instead of a file, wraps its answer in an envelope of its own
 * or pages its results is one the probe can find and the driver cannot run,
 * and a badge that promises it would orphan a paid batch at the first submit.
 *
 * The legend the table was written against, kept verbatim:
 *
 * 'batch'    true    = queue documented and OpenAI-shaped -> enable the queue UI immediately
 *            false   = confirmed absent -> hide the queue UI, never probe
 *            'probe' = unknown -> run the free capability probe (see section 5) on first save
 * 'verified' true    = base_url / quirks confirmed against live docs (last on 2026-11-30)
 *            false   = from general knowledge; confirm with GET {base_url}/models before shipping
 * 'strip'            = params this gateway 400s on instead of ignoring
 * 'batch_endpoint'   = the value of the "endpoint" FIELD in the create-batch body.
 *                      NOT the URL. Groq is the reason this is a separate field.
 */
final class Presets
{
    /** The escape hatch: a base URL the user typed, with no assumptions attached. */
    public const CUSTOM = 'custom';

    /** Merged under every entry. */
    public const DEFAULTS = [
        'auth_header'      => 'Authorization',
        'auth_prefix'      => 'Bearer ',
        'chat_path'        => '/chat/completions',
        'models_path'      => '/models',
        'files_path'       => '/files',
        // Where the upload POST goes when it is not files_path, and the value
        // of the multipart `purpose` field. Together is the row that forced
        // both: it uploads to /files/upload and calls the purpose 'batch-api',
        // while still deleting and downloading from /files like everyone else.
        'files_upload_path' => '',
        'file_purpose'     => 'batch',
        'batches_path'     => '/batches',
        'batch_endpoint'   => '/v1/chat/completions',
        'window'           => '24h',
        // Whether the create body may carry completion_window at all. Together
        // publishes a window that "defaults to 24h and cannot be changed" and
        // its documented create body has no such field, so it is not sent.
        'sends_window'     => true,
        'max_tokens_field' => 'max_tokens',
        'strip'            => [],
        'local'            => false,
        'requires_key'     => true,
        'verified'         => false,
        'models_quirk'     => 'Standard OpenAI {object:list,data:[{id}]}.',
        // OpenAI's published ceilings, which are the right guess for a gateway
        // nobody has checked rather than a fact about all of them - Together
        // publishes 100 MB and disproves it. A row that has been read overrides
        // them.
        'max_batch_requests'  => 50000,
        'max_batch_megabytes' => 200,
    ];

    /** @return array<string,array<string,mixed>> */
    public static function all(): array
    {
        return [

        // ---------- hosted, batch queue confirmed ----------
        'groq' => [
            'label'          => 'Groq (GroqCloud)',
            'base_url'       => 'https://api.groq.com/openai/v1',
            'batch'          => true,
            'batch_endpoint' => '/v1/chat/completions',  // NOTE: no /openai prefix in the field
            'window'         => '7d',                    // Groq's docs recommend 7d over 24h
            // 400s rather than ignoring them, and `n` must be 1.
            'strip'          => ['logprobs', 'top_logprobs', 'logit_bias', 'n'],
            'max_tokens_field' => 'max_completion_tokens', // max_tokens is marked deprecated
            'models_quirk'   => 'Adds context_window (and active) per model - use it, do not hardcode. '
                              . 'The Llama 3.x ids left the free and developer tiers on 2026-08-16: resolve at runtime.',
            'docs'           => 'https://console.groq.com/docs/api-reference',
            'hint'           => 'Fastest inference; 50% batch discount, up to a 7-day window. Model ids churn - never hardcode.',
            'verified'       => true,
        ],
        'deepinfra' => [
            'label'    => 'DeepInfra',
            'base_url' => 'https://api.deepinfra.com/v1/openai',
            // Documented as OpenAI-compatible end to end: /files with purpose
            // "batch", /batches with a 24h window, 50,000 lines and 200 MB -
            // OpenAI's own numbers, so the defaults stand.
            'batch'    => true,
            'models_quirk' => 'Answers /models without a key; each entry adds metadata with context_length, '
                            . 'max_tokens and pricing, and the list includes models that are not chat models.',
            'docs'     => 'https://docs.deepinfra.com/',
            'hint'     => 'Cheap open-weight hosting. Its batch queue is OpenAI-shaped and takes 20% off.',
            'verified' => true,
        ],
        'moonshot' => [
            'label'    => 'Moonshot (Kimi)',
            'base_url' => 'https://api.moonshot.ai/v1',
            // OpenAI-shaped: purpose "batch", completion_window required and
            // anywhere from 12h to 7d, a 100 MB file, 40% off.
            'batch'    => true,
            'max_batch_megabytes' => 100,
            'max_tokens_field' => 'max_completion_tokens', // max_tokens is marked deprecated
            // Every current Kimi model fixes these and answers any other value
            // with an error - so the profile's temperature would cost a retry
            // on every live page and fail every line of a batch.
            'strip'    => ['temperature', 'top_p', 'presence_penalty', 'frequency_penalty', 'n'],
            'models_quirk' => 'Adds context_length and supports_* flags per model.',
            'docs'     => 'https://platform.kimi.ai/docs/api/overview',
            'hint'     => 'Kimi K-series; very large single-response output budgets. The temperature is fixed by '
                . 'the model, so the profile\'s is not sent.',
            'verified' => true,
        ],

        // ---------- hosted, OpenAI-shaped chat, queue unknown ----------
        'cerebras' => [
            'label'    => 'Cerebras',
            'base_url' => 'https://api.cerebras.ai/v1',
            // OpenAI-shaped, but a private preview granted per account - which
            // is exactly the question the probe answers against a key.
            'batch'    => 'probe',
            'max_tokens_field' => 'max_completion_tokens', // max_tokens is an alias; never send both
            'models_quirk' => 'Plain OpenAI list. Without a key it answers 403, not 401.',
            'docs'     => 'https://inference-docs.cerebras.ai/resources/openai',
            'hint'     => 'Very high token throughput, small catalogue. Its batch queue is a private preview.',
            'verified' => true,
        ],
        'nebius' => [
            'label'    => 'Nebius Token Factory',
            // api.studio.nebius.com still answers, so an account saved with it
            // keeps working, but AI Studio is now Token Factory and every
            // current document uses this address.
            'base_url' => 'https://api.tokenfactory.nebius.com/v1',
            // The /batches routes still answer, but the batch pages were taken
            // out of the documentation in November 2026: asked, not assumed.
            'batch'    => 'probe',
            'docs'     => 'https://docs.tokenfactory.nebius.com/',
            'hint'     => 'EU-hosted open-weight models.',
            'verified' => true,
        ],

        // ---------- hosted, OpenAI-shaped chat, no queue this driver can use ----------
        'deepseek' => [
            'label'    => 'DeepSeek',
            // The documented address has no /v1. The old one still answers, so
            // an account saved with it keeps working.
            'base_url' => 'https://api.deepseek.com',
            // No batch API is documented, and every path on this host answers
            // 401 without a key, so a probe could not tell a route from a wall.
            'batch'    => false,
            'models_quirk' => 'Rich list: context_window, max_output_tokens and supported effort levels per model.',
            'docs'     => 'https://api-docs.deepseek.com/',
            'hint'     => 'Very cheap long-context drafting. Off-peak hours bill at half price: all but '
                . '01:00-04:00 and 06:00-10:00 UTC on weekdays.',
            'verified' => true,
        ],
        'together' => [
            'label'    => 'Together AI',
            // api.together.xyz still answers, but every current document uses
            // api.together.ai and that is where the batch tutorial points.
            'base_url' => 'https://api.together.ai/v1',
            // Together's own compatibility table lists OpenAI-shaped batches as
            // not supported. Its native queue is close - the fields below are
            // its upload address, purpose and ceilings - but the create call
            // answers {job: {...}, warning} rather than a batch object, so the
            // file driver would find no id and leave a paid batch running
            // untracked. Off until the driver reads that envelope.
            'batch'    => false,
            'files_upload_path' => '/files/upload',
            'file_purpose'      => 'batch-api',
            'sends_window'      => false,
            'max_batch_requests' => 50000,
            'max_batch_megabytes' => 100,
            'docs'     => 'https://docs.together.ai/docs/inference/openai-compatibility',
            'hint'     => 'Large open-weight catalogue. Live generation only for now: its batch queue answers in '
                . 'a shape of its own.',
            'verified' => true,
        ],
        'fireworks' => [
            'label'    => 'Fireworks AI',
            'base_url' => 'https://api.fireworks.ai/inference/v1',
            // "Batch is paused": new jobs are refused and dataset uploads
            // answer 501. It was never OpenAI-shaped in any case.
            'batch'    => false,
            'models_quirk' => 'Model ids are namespaced paths (accounts/fireworks/models/...). '
                            . 'Never urlencode into a path segment.',
            'docs'     => 'https://docs.fireworks.ai/tools-sdks/openai-compatibility',
            'hint'     => 'Open-weight hosting; model ids contain slashes. Its batch service is paused.',
            'verified' => true,
        ],
        'xai' => [
            'label'    => 'xAI / SpaceXSI (Grok)',
            'base_url' => 'https://api.x.ai/v1',
            // A queue exists, but it is created with a name rather than a file,
            // takes its requests inline and pages its results - not a shape
            // the file driver can run.
            'batch'    => false,
            'max_tokens_field' => 'max_completion_tokens', // max_tokens is marked deprecated
            'models_quirk' => 'Adds aliases, context_length, reasoning-effort capabilities and per-token prices.',
            'docs'     => 'https://docs.x.ai/developers/rest-api-reference/inference',
            'hint'     => 'Grok models via an OpenAI-shaped endpoint. The documentation now brands the vendor '
                . 'SpaceXSI; the API address is unchanged.',
            'verified' => true,
        ],
        'mistral' => [
            'label'    => 'Mistral AI',
            // The native API, which has always taken OpenAI's chat body. A
            // separate OpenAI-compatible preview at /openai/v1 serves chat
            // completions only - no model list - so it is not the base here.
            'base_url' => 'https://api.mistral.ai/v1',
            'batch'    => false, // native queue exists at /v1/batch/jobs but is NOT OpenAI-shaped
            'models_quirk' => 'Adds capabilities, max_context_length, aliases and deprecation per model.',
            'docs'     => 'https://docs.mistral.ai/api/',
            'hint'     => 'Live generation only - Mistral has a queue, but not an OpenAI-shaped one.',
            'verified' => true,
        ],
        'zai' => [
            'label'    => 'Z.ai (GLM)',
            'base_url' => 'https://api.z.ai/api/paas/v4',
            // No batch API is documented, and like DeepSeek this host answers
            // 401 on every path, real or not, so a probe proves nothing.
            'batch'    => false,
            // Unverified on purpose: the address is documented, but no /models
            // route is, and the 401-on-every-path answer cannot show one.
            'models_quirk' => 'Non-/v1 base path, and no documented /models: type the model id if the list is empty.',
            'docs'     => 'https://docs.z.ai/api-reference/introduction',
            'hint'     => 'GLM family at 1M context, aggressive pricing. The GLM Coding Plan has its own '
                . 'address and keys, and is not this preset.',
        ],

        // ---------- self-hosted / local ----------
        'ollama' => [
            'label'        => 'Ollama (local)',
            'base_url'     => 'http://localhost:11434/v1',
            'batch'        => false,
            'requires_key' => false,
            'auth_prefix'  => 'Bearer ',   // any non-empty string works; UI pre-fills "ollama"
            'local'        => true,
            'models_quirk' => '/v1/models works but is thin. Prefer the native GET '
                            . 'http://localhost:11434/api/tags for sizes and families, and always '
                            . 'allow free-text model entry.',
            'docs'         => 'https://docs.ollama.com/api/openai-compatibility',
            'hint'         => 'Local models. WATCH THE CONTEXT WINDOW: the OpenAI API has no way to set '
                            . 'num_ctx, so a long course prompt runs into the server default (4k to 256k '
                            . 'depending on VRAM) - raise OLLAMA_CONTEXT_LENGTH on the host.',
            'verified'     => true,
        ],
        'lmstudio' => [
            'label'        => 'LM Studio (local)',
            'base_url'     => 'http://localhost:1234/v1',
            'batch'        => false,
            'requires_key' => false,
            'local'        => true,
            'models_quirk' => '/v1/models lists loaded and loadable models; ids are the local file '
                            . 'identifiers, so free-text entry is mandatory.',
            'docs'         => 'https://lmstudio.ai/docs/developer/openai-compat',
            'hint'         => 'Local desktop server. Start the server in LM Studio first; first '
                            . 'request may block while the model loads - use a long cURL timeout. '
                            . 'A key is only needed if an API token was switched on in its server settings.',
            'verified'     => true,
        ],
        'vllm' => [
            'label'        => 'vLLM (self-hosted)',
            'base_url'     => 'http://localhost:8000/v1',
            // vLLM's "batch" is an offline CLI over the batch file format; the
            // server publishes no /v1/batches and no /v1/files.
            'batch'        => false,
            'requires_key' => false, // unless the server was started with --api-key
            'local'        => true,
            'models_quirk' => '/v1/models returns exactly the served model(s). The id must match '
                            . 'the --served-model-name / HF path EXACTLY or you get a 404.',
            'docs'         => 'https://docs.vllm.ai/en/latest/serving/online_serving/',
            'hint'         => 'Self-hosted GPU serving. Model id must match the server exactly.',
            'verified'     => true,
        ],
        'llamacpp' => [
            'label'        => 'llama.cpp server (local)',
            'base_url'     => 'http://localhost:8080/v1',
            'batch'        => false,
            'requires_key' => false,
            'local'        => true,
            'models_quirk' => 'Reports exactly one model, often under a placeholder id. Free-text entry required.',
            'docs'         => 'https://github.com/ggml-org/llama.cpp/tree/master/tools/server',
            'hint'         => 'Bare-metal local inference. One model per server process.',
            'verified'     => true,
        ],
        'litellm' => [
            'label'        => 'LiteLLM proxy (self-hosted)',
            'base_url'     => 'http://localhost:4000/v1',
            // LiteLLM proxies /files and /batches only for the backends it
            // lists - OpenAI, Azure, Vertex, Bedrock, Mistral, vLLM and xAI - so
            // the answer depends on what this particular proxy fronts.
            'batch'        => 'probe',
            'local'        => true,
            'requires_key' => false,
            'models_quirk' => 'Ids are the proxy aliases from config.yaml, not upstream ids.',
            'docs'         => 'https://docs.litellm.ai/docs/simple_proxy',
            'hint'         => 'Your own gateway in front of many providers. Probe finds the queue.',
            'verified'     => true,
        ],

        // ---------- escape hatch ----------
        'custom' => [
            'label'        => 'Custom OpenAI-compatible endpoint',
            'base_url'     => '',          // user-entered, must end without a trailing slash
            'batch'        => 'probe',
            'docs'         => '',
            'hint'         => 'Paste any base URL ending in /v1. CourseForge will probe it for a '
                            . 'model list and a batch queue without spending a cent.',
        ],
        ];
    }

    /** @return string[] */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::all());
    }

    /**
     * One preset, ready to drive a provider.
     *
     * An unknown key is an error rather than a silent fallback to `custom`: a
     * preset that vanished between releases would otherwise turn into an
     * account pointed at an empty base URL, and the account would look
     * configured while being unusable.
     */
    public static function spec(string $key): PresetSpec
    {
        $rows = self::all();
        $row = $rows[$key] ?? null;
        if ($row === null) {
            throw HttpException::unprocessable('Unknown endpoint preset "' . $key . '".');
        }
        return PresetSpec::fromArray($key, $row);
    }

    /**
     * Every preset in table order, which is the order the picker shows them in.
     *
     * @return array<string,PresetSpec>
     */
    public static function specs(): array
    {
        $specs = [];
        foreach (self::all() as $key => $row) {
            $specs[$key] = PresetSpec::fromArray($key, $row);
        }
        return $specs;
    }
}
