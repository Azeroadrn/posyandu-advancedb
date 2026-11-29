<?php
declare(strict_types=1);

/**
 * Helper Bersama untuk Keamanan Sesi, Validasi Role, CSRF, dan Escaping HTML.
 */

/**
 * Daftar role resmi yang diizinkan pada aplikasi.
 *
 * @return list<string>
 */
function getValidRoles(): array
{
    return ['admin', 'kader', 'viewer'];
}

/**
 * Memulai sesi PHP dengan parameter cookie yang aman (HttpOnly, SameSite=Lax, Strict Mode).
 */
function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        ini_set('session.use_strict_mode', '1');
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    session_start();
}

/**
 * Memeriksa apakah sesi saat ini memiliki role yang valid.
 */
function isAuthenticatedSession(): bool
{
    return isset($_SESSION['role'])
        && is_string($_SESSION['role'])
        && in_array($_SESSION['role'], getValidRoles(), true);
}

/**
 * Mengambil atau membuat CSRF token pada sesi aktif.
 */
function getCsrfToken(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Memvalidasi CSRF token secara constant-time.
 */
function verifyCsrfToken(mixed $submittedToken): bool
{
    if (!is_string($submittedToken) || $submittedToken === '') {
        return false;
    }

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '') {
        return false;
    }

    return hash_equals($sessionToken, $submittedToken);
}

/**
 * Menghapus seluruh data dan cookie sesi secara bersih.
 */
function destroySessionAndLogout(): void
{
    startSecureSession();

    $_SESSION = [];

    if (PHP_SAPI !== 'cli' && !headers_sent() && ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool) ($params['secure'] ?? false),
                'httponly' => (bool) ($params['httponly'] ?? true),
                'samesite' => $params['samesite'] ?? 'Lax',
            ]
        );
    }

    session_destroy();
}

/**
 * Escape teks sebelum dicetak ke HTML untuk mencegah XSS.
 */
function escapeHtml(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
