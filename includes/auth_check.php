<?php
declare(strict_types=1);

/**
 * Penjaga Autentikasi & Header Navigasi.
 * - Memeriksa sesi login dan role (admin, kader, viewer).
 * - Mencetak penjaga tab (sessionStorage) + header: logo, menu (halaman aktif diberi class "aktif"),
 *   badge role, dan tombol Keluar.
 */

require_once __DIR__ . '/session.php';

if (!function_exists('renderNavigationMenu')) {
    function renderNavigationMenu(string $activeRole): string
    {
        $current = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $links = [
            'dashboard.php' => ['grid', 'Dashboard'],
            'balita.php' => ['smile', 'Data Balita'],
            'kader.php' => ['users', 'Data Kader'],
            'layanan.php' => ['clipboard', 'Layanan & Imunisasi'],
            'arsip.php' => ['archive', 'Rekap & Arsip'],
        ];

        $items = '';
        foreach ($links as $href => [$icon, $label]) {
            $cls = ($href === $current) ? ' class="aktif" aria-current="page"' : '';
            $items .= sprintf(
                '        <a href="%s"%s>%s<span>%s</span></a>' . "\n",
                escapeHtml($href),
                $cls,
                iconSvg($icon),
                escapeHtml($label)
            );
        }

        $roleIcon = ['admin' => 'shield', 'kader' => 'heart', 'viewer' => 'eye'][$activeRole] ?? 'shield';
        $roleClass = 'role-' . preg_replace('/[^a-z]/', '', $activeRole);

        $guard = "<script>\n"
            . "(function () {\n"
            . "  try {\n"
            . "    if (sessionStorage.getItem('posyandu_tab') !== '1') {\n"
            . "      window.location.replace('logout.php');\n"
            . "    }\n"
            . "  } catch (e) {}\n"
            . "})();\n"
            . "</script>\n";

        return $guard
            . "<header class=\"topbar\"><div class=\"topbar-in\">\n"
            . '    <a class="brand" href="dashboard.php"><span class="brand-logo">' . iconSvg('plus-square', 18) . "</span>SI-POSYANDU</a>\n"
            . "    <nav class=\"menu\" aria-label=\"Menu Utama\">\n"
            . $items
            . "    </nav>\n"
            . '    <div class="topbar-right"><span class="role-badge ' . escapeHtml($roleClass) . '">'
            . iconSvg($roleIcon, 14) . escapeHtml(roleLabel($activeRole)) . '</span>'
            . '<a class="btn-keluar" href="logout.php">' . iconSvg('log-out', 14) . "Keluar</a></div>\n"
            . "</div></header>\n";
    }
}

startSecureSession();

if (!isAuthenticatedSession()) {
    $_SESSION = [];
    header('Location: index.php');
    exit;
}

echo renderNavigationMenu((string) $_SESSION['role']);