<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Conserve la page de travail d'un utilisateur lors d'une mise en veille
 * automatique et garantit sa réinitialisation lors d'une déconnexion explicite.
 */
class WorkResume
{
    public const SESSION_USER_KEY = 'standby_resume_user_id';

    public const RESET_COOKIE = 'wetchah_work_reset';

    /**
     * Chemins exclus de toute mémorisation de reprise (auth, sondages, santé).
     */
    private const EXCLUDED_PREFIXES = [
        '/login',
        '/logout',
        '/veille',
        '/register',
        '/forgot-password',
        '/reset-password',
        '/confirm-password',
        '/verify-email',
        '/password',
        '/up',
        '/assistance/',
        '/notifications/unread',
        '/discussions/unread-summary',
        '/push/',
    ];

    /**
     * Normalise et valide une URL de reprise interne à l'application.
     */
    public static function sanitizeInternalUrl(?string $rawUrl, Request $request): ?string
    {
        $candidate = trim((string) $rawUrl);
        if ($candidate === '' || str_starts_with($candidate, '//')) {
            return null;
        }

        if (preg_match('/[\r\n\x00]/', $candidate) === 1) {
            return null;
        }

        $parts = @parse_url($candidate);
        if (! is_array($parts)) {
            return null;
        }

        // Bloquer tout schéma non HTTP(S) ou hôte différent de la requête courante
        if (isset($parts['scheme']) && ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            return null;
        }

        if (isset($parts['host'])) {
            $requestHost = strtolower((string) $request->getHost());
            $candidateHost = strtolower((string) $parts['host']);
            if ($requestHost !== '' && $candidateHost !== $requestHost) {
                return null;
            }
            if (isset($parts['port']) && (int) $parts['port'] !== (int) $request->getPort()) {
                return null;
            }
        }

        $path = (string) ($parts['path'] ?? '/');
        if (! str_starts_with($path, '/')) {
            return null;
        }

        if ($path === '/' || self::isExcludedPath($path)) {
            return null;
        }

        $normalized = $path;
        if (isset($parts['query']) && $parts['query'] !== '') {
            $normalized .= '?'.$parts['query'];
        }
        if (isset($parts['fragment']) && $parts['fragment'] !== '') {
            $normalized .= '#'.$parts['fragment'];
        }

        return $normalized;
    }

    /**
     * Détermine la page de travail depuis une requête web, JSON ou POST expirée.
     */
    public static function resolveFromRequest(Request $request): ?string
    {
        if ($request->isMethod('GET') && ! $request->expectsJson() && ! $request->header('X-Background-Poll')) {
            return self::sanitizeInternalUrl($request->fullUrl(), $request);
        }

        return self::sanitizeInternalUrl($request->headers->get('referer'), $request);
    }

    /**
     * Mémorise l'URL de reprise dans la session fraîchement régénérée pour l'utilisateur donné.
     */
    public static function rememberForUser(Request $request, ?int $userId, ?string $url): void
    {
        if (! $userId || ! $url || ! $request->hasSession()) {
            return;
        }

        $sanitized = self::sanitizeInternalUrl($url, $request);
        if (! $sanitized) {
            return;
        }

        $request->session()->put('url.intended', $sanitized);
        $request->session()->put(self::SESSION_USER_KEY, $userId);
    }

    /**
     * Vérifie lors de la connexion que l'URL de reprise appartient bien à l'utilisateur connecté.
     */
    public static function resolveOnLogin(
        Request $request,
        int $authenticatedUserId,
        ?string $clientResumeUrl = null,
        ?int $clientResumeUserId = null
    ): void {
        if (! $request->hasSession()) {
            return;
        }

        $resumeOwnerId = $request->session()->pull(self::SESSION_USER_KEY);

        // Un collègue différent se connecte sur le poste en veille : ne pas réutiliser l'écran précédent.
        if ($resumeOwnerId !== null && (int) $resumeOwnerId !== $authenticatedUserId) {
            $request->session()->forget('url.intended');

            return;
        }

        if ($resumeOwnerId === null && $clientResumeUserId !== null && $clientResumeUserId !== $authenticatedUserId) {
            $request->session()->forget('url.intended');

            return;
        }

        // Reprise de secours (ex. session expirée côté serveur avant POST /logout -> 419 CSRF).
        if (! $request->session()->has('url.intended') && $clientResumeUserId === $authenticatedUserId) {
            $sanitized = self::sanitizeInternalUrl($clientResumeUrl, $request);
            if ($sanitized) {
                $request->session()->put('url.intended', $sanitized);
            }
        }
    }

    /**
     * Efface toute trace de reprise en session lors d'une déconnexion volontaire.
     */
    public static function clear(Request $request): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $request->session()->forget(['url.intended', self::SESSION_USER_KEY]);
    }

    private static function isExcludedPath(string $path): bool
    {
        foreach (self::EXCLUDED_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
