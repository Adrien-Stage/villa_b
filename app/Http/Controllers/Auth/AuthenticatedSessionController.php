<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\CashRegisterSession;
use App\Support\WorkResume;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $forceStandby = $request->query('expired') === 'inactivity'
            || $request->boolean('veille')
            || (bool) session('veille');

        return view('auth.login', ['forceStandby' => $forceStandby]);
    }

    /**
     * Affiche la page de veille (reprise de session après inactivité).
     */
    public function standby(): View
    {
        return view('auth.login', ['forceStandby' => true]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();
        $request->session()->put('last_user_activity_at', now()->timestamp);

        $user = Auth::user();
        if ($user) {
            WorkResume::resolveOnLogin(
                $request,
                (int) $user->id,
                $request->input('standby_resume_url'),
                $request->filled('standby_user_id') ? (int) $request->input('standby_user_id') : null
            );
        }

        if ($user && ! $user->isAdmin()) {
            $pausedSession = CashRegisterSession::where('user_id', $user->id)
                ->whereNull('closed_at')
                ->where('status', 'paused')
                ->first();

            if ($pausedSession) {
                session(['paused_caisse_session' => [
                    'id' => $pausedSession->id,
                    'module' => $pausedSession->module,
                ]]);
            }
        }

        return redirect()->intended(route('dashboard', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if ($user && ! $user->isAdmin()) {
            $openSession = CashRegisterSession::where('user_id', $user->id)
                ->whereNull('closed_at')
                ->where('status', 'open')
                ->first();

            if ($openSession) {
                if (! $request->has('force')) {
                    return redirect()->back()->with([
                        'confirm_logout_caisse_open' => true,
                        'caisse_module' => $openSession->module,
                        'caisse_id' => $openSession->id,
                    ]);
                } else {
                    $openSession->update(['status' => 'paused']);
                }
            }
        }

        $userId = $user?->id ? (int) $user->id : null;
        $isInactivity = $request->boolean('inactivity');
        $resumeUrl = $isInactivity
            ? WorkResume::sanitizeInternalUrl($request->input('resume_url') ?: $request->headers->get('referer'), $request)
            : null;

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if ($isInactivity) {
            WorkResume::rememberForUser($request, $userId, $resumeUrl);
        } else {
            WorkResume::clear($request);
            Cookie::queue(cookie(WorkResume::RESET_COOKIE, (string) ($userId ?? '0'), 43200, '/', null, false, false, false, 'lax'));
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'redirect' => $isInactivity
                    ? route('login', ['expired' => 'inactivity'], false)
                    : route('login', [], false),
            ]);
        }

        if ($isInactivity) {
            return redirect()->route('login', ['expired' => 'inactivity'])
                ->with('veille', true);
        }

        return redirect('/');
    }
}
