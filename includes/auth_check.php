<?php
declare(strict_types=1);

/**
 * Penjaga Autentikasi & Menu Navigasi HTML Polos (Tanpa CSS).
 *
 * - Memeriksa apakah sesi login aktif dan role termasuk whitelist ('admin', 'kader', 'viewer').
 * - Jika belum login, menghapus sesi invalid dan mengarahkan ke index.php.
 * - Jika sudah login, mencetak menu navigasi link HTML polos ke halaman modul utama.
 */

require_once __DIR__ . '/session.php';

if (!function_exists('renderNavigationMenu')) {
    /**
     * Menghasilkan markup HTML polos untuk menu navigasi tanpa CSS sama sekali.
     */
    function renderNavigationMenu(string $activeRole): string
    {
        $links = [
            'dashboard.php' => 'Dashboard',
            'balita.php' => 'Data Balita',
            'kader.php' => 'Data Kader',
            'layanan.php' => 'Layanan',
            'arsip.php' => 'Arsip',
            'logout.php' => 'Logout',
        ];

        $escapedRole = escapeHtml($activeRole);
        $itemsHtml = '';
        foreach ($links as $href => $label) {
            $itemsHtml .= sprintf(
                '        <li><a href="%s">%s</a></li>' . "\n",
                escapeHtml($href),
                escapeHtml($label)
            );
        }

        return "<nav aria-label=\"Menu Utama\">\n"
            . "    <p>Role aktif: <strong>{$escapedRole}</strong></p>\n"
            . "    <ul>\n"
            . $itemsHtml
            . "    </ul>\n"
            . "</nav>\n"
            . "<hr>\n";
    }
}

startSecureSession();

if (!isAuthenticatedSession()) {
    $_SESSION = [];
    header('Location: index.php');
    exit;
}

echo renderNavigationMenu((string) $_SESSION['role']);
