<?php
declare(strict_types=1);

namespace CourseForge\Api;

use CourseForge\Security\Actor;
use CourseForge\Security\Auth;
use CourseForge\Security\LoginThrottle;
use CourseForge\Security\Session;
use CourseForge\Security\Users;
use CourseForge\Support\Audit;
use CourseForge\Support\Config;
use CourseForge\Support\Php;
use CourseForge\Support\HttpException;
use CourseForge\Support\LateAnswer;
use CourseForge\Support\Request;
use CourseForge\Support\Response;
use CourseForge\Support\Text;

/** Sign in, sign out, who am I, change my own password. */
final class SessionController
{
    /**
     * The answer to a request whose connection was cut before it arrived. See LateAnswer.
     *
     * @return array<string,mixed>
     */
    public static function answer(Request $request, ?Actor $actor): array
    {
        $me = $actor ?? throw HttpException::unauthorized();
        return LateAnswer::find($me->username, $request->param('id'))
            ?? throw HttpException::notFound('No request of yours goes by this name.');
    }

    /** @return array<string,mixed> */
    public static function show(Request $request, ?Actor $actor): array
    {
        // The first call the application makes, and the first moment an
        // administrator can be recognised - so it is where "run once when the
        // admin interface is opened" actually means that, rather than "when
        // somebody happens to visit Settings".
        //
        // In the ordinary case this is one hash comparison against what was
        // last written. It costs something only when there is something to
        // repair, which includes an update having replaced the file.
        if ($actor !== null && $actor->isAdmin()) {
            Php::ensure($actor->username);
        }

        return [
            'csrf' => Session::csrf(),
            'user' => Auth::describe(),
            'locked_for' => $actor === null ? LoginThrottle::lockoutRemaining() : 0,
            'needs_setup' => Users::needsSetup(),
            'app' => ['name' => Config::str('app.name', 'CourseForge'), 'version' => CF_VERSION],
        ];
    }

    public static function login(Request $request, ?Actor $actor): array
    {
        $name = $request->str('username');
        $result = Auth::login($name, $request->raw('password'));

        if ($result['ok'] !== true) {
            // A refusal by the lockout is not written here. No password was
            // checked, login_attempts already holds the row that explains it,
            // and it is the one line an anonymous caller could otherwise write
            // without limit - each costing nothing, since nothing is hashed.
            if (($result['throttled'] ?? false) !== true) {
                Audit::record($name, 'session.login_failed', $name, (string)($result['error'] ?? ''));
            }
            unset($result['throttled']);
            Response::send($result + ['csrf' => Session::csrf()], 401);
        }

        Audit::record($name, 'session.login', $name);
        return ['user' => $result['user'], 'csrf' => Session::csrf()];
    }

    public static function logout(Request $request, ?Actor $actor): array
    {
        Auth::logout();
        return [];
    }

    public static function changePassword(Request $request, ?Actor $actor): array
    {
        $me = $actor ?? throw HttpException::unauthorized();

        $old = $request->raw('old');
        $new = $request->raw('new');

        Users::validatePassword($new);
        if ($old === $new) {
            throw HttpException::unprocessable('The new password must differ from the current one.');
        }

        // The current password is checked here, which makes this a place a
        // password can be guessed at - by whoever is holding a session. It is
        // throttled like the sign-in form, against the same counters, and the
        // same way: the attempt is claimed before the hash is checked, so a
        // burst of requests cannot all read the count from before any of them.
        $ip = LoginThrottle::ip();
        $claim = LoginThrottle::claim($ip, $me->username);
        if ($claim['locked_for'] > 0) {
            throw HttpException::forbidden(
                'Too many wrong passwords. Try again in ' . Text::count((int)ceil($claim['locked_for'] / 60), 'minute') . '.'
            );
        }
        if (!Users::changePassword($me->username, $old, $new)) {
            Audit::record($me->username, 'account.password_refused', $me->username, 'wrong current password');
            throw HttpException::forbidden('The current password is incorrect.');
        }
        LoginThrottle::release($claim['id']);

        // The old password took every session with it, this one included, so
        // whoever just chose the new one is signed in again - under a new id.
        Auth::establish(Users::require($me->username));
        Audit::record($me->username, 'account.password_changed', $me->username);
        return ['user' => Auth::describe(), 'csrf' => Session::csrf()];
    }

    /** Renaming yourself. The user name is the key and cannot change. */
    public static function updateProfile(Request $request, ?Actor $actor): array
    {
        $me = $actor ?? throw HttpException::unauthorized();
        Users::setDisplayName($me->username, $request->str('display_name'));
        return ['user' => Auth::describe()];
    }

    /**
     * The guided tour has been seen - finished or dismissed - so it stops
     * starting by itself. It can always be opened again from the sidebar.
     */
    public static function tourSeen(Request $request, ?Actor $actor): array
    {
        $me = $actor ?? throw HttpException::unauthorized();
        Users::markTourSeen($me->username);
        return ['user' => Auth::describe()];
    }
}
