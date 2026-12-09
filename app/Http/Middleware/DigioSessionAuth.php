<?php

namespace App\Http\Middleware;

use App\Services\Auth\DigioSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class DigioSessionAuth
{
    public function __construct(protected DigioSessionService $digioSession)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (config('motiva.auth.driver', 'local') !== 'digio') {
            return $next($request);
        }

        if ($this->shouldSkip($request)) {
            return $next($request);
        }

        $cookieName = (string) config('motiva.digio.session.cookie', 'digio_sessionID');
        $sessionId = $request->cookies->get($cookieName);
        if (! is_string($sessionId) || trim($sessionId) === '') {
            $sessionId = $_COOKIE[$cookieName] ?? null;
        }

        $fallbackLogin = (bool) config('motiva.auth.digio_fallback_login', false);

        if (! is_string($sessionId) || trim($sessionId) === '') {
            if (Auth::check() && ! $fallbackLogin) {
                Auth::logout();
            }

            if ($fallbackLogin) {
                return $next($request);
            }

            return $this->denyAccess($request, 'no-session');
        }

        $sessionData = $this->digioSession->getSessionData($sessionId);
        if (! $sessionData) {
            if (Auth::check() && ! $fallbackLogin) {
                Auth::logout();
            }

            if ($fallbackLogin) {
                return $next($request);
            }

            return $this->denyAccess($request, 'invalid-session');
        }

        $username = $this->digioSession->extractUsername($sessionData);
        if (! $username) {
            return $this->denyAccess($request, 'invalid-session');
        }

        $user = $this->digioSession->findMotivaUser($username);
        if (! $user) {
            if (Auth::check()) {
                Auth::logout();
            }

            return $this->denyAccess($request, 'unregistered', $username);
        }

        if (! Auth::check() || (string) Auth::id() !== (string) $user->id) {
            Auth::login($user);
        }

        return $next($request);
    }

    protected function shouldSkip(Request $request): bool
    {
        return $request->is(
            'up',
            'digio/*',
            'verify-signature/*',
            'storage/*',
            'css/*',
            'js/*',
            'images/*'
        );
    }

    protected function denyAccess(Request $request, string $reason, ?string $username = null): Response
    {
        if ($request->expectsJson()) {
            return response()->json([
                'message' => match ($reason) {
                    'unregistered' => "Akun DIGIO ({$username}) belum terdaftar di MOTIVA. Hubungi Superadmin MOTIVA.",
                    'invalid-session' => 'Sesi DIGIO tidak valid atau telah berakhir.',
                    default => 'Sesi DIGIO tidak ditemukan.',
                },
                'reason' => $reason,
            ], 401);
        }

        return redirect()->route('digio.status', array_filter([
            'reason' => $reason,
            'username' => $username,
        ]));
    }
}
