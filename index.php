<?php
declare(strict_types=1);

/**
 * Halaman Login: username + password (akun MariaDB per role).
 * Halaman ini sengaja tidak memanggil database.
 * Membuka halaman ini selalu membersihkan sesi lama, sehingga login wajib diulang.
 */

require_once __DIR__ . '/includes/session.php';

startSecureSession();

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isAuthenticatedSession()) {
    $_SESSION = [];
    session_regenerate_id(true);
}

$credentials = require __DIR__ . '/config/credentials.php';
$roleMap = is_array($credentials['roles'] ?? null) ? $credentials['roles'] : [];
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $errorMessage = 'Permintaan ditolak: token keamanan tidak valid.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $matchedRole = null;
        foreach ($roleMap as $role => $cred) {
            if (hash_equals((string) $cred['user'], $username) && hash_equals((string) $cred['pass'], $password)) {
                $matchedRole = (string) $role;
                break;
            }
        }

        if ($matchedRole === null || !in_array($matchedRole, getValidRoles(), true)) {
            http_response_code(401);
            $errorMessage = 'Username atau password salah.';
        } else {
            session_regenerate_id(true);
            $_SESSION['role'] = $matchedRole;
            $_SESSION['logged_in_at'] = time();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Masuk...</title></head><body>'
                . '<script>try{sessionStorage.setItem("posyandu_tab","1");}catch(e){}'
                . 'window.location.replace("dashboard.php");</script>'
                . '<noscript><a href="dashboard.php">Lanjut ke Dashboard</a></noscript>'
                . '</body></html>';
            exit;
        }
    }
}

$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - SI-POSYANDU</title>
    <link rel="stylesheet" href="css/gaya.css">
</head>
<body class="halaman-login">
    <main class="login-wrap">
    <div class="login-card">
        <div class="login-logo"><?= iconSvg('plus-square', 28) ?></div>
        <h1>SI-POSYANDU</h1>
        <p class="sub">Sistem Informasi Pelayanan Balita &amp; Manajemen Stok Vaksin Terpadu</p>

<?php if ($errorMessage !== ''): ?>
        <p class="err"><?= escapeHtml($errorMessage) ?></p>
<?php endif; ?>

        <form method="post" action="index.php" autocomplete="off">
            <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
            <p>
                <label for="username">Username</label><br>
                <input type="text" name="username" id="username" required autofocus autocomplete="off">
            </p>
            <p>
                <label for="password">Password</label><br>
                <input type="password" name="password" id="password" required autocomplete="new-password">
            </p>
            <p><button class="btn-block" type="submit"><?= iconSvg('log-in', 16) ?>Masuk ke Sistem</button></p>
        </form>

        <div class="role-info">
            <h3>Hak Akses Peran:</h3>
            <div class="role-item"><?= iconSvg('shield', 16) ?><span><strong>Admin Puskesmas:</strong> Akses penuh seluruh modul master data, transaksi pelayanan, serta rekap &amp; arsip.</span></div>
            <div class="role-item"><?= iconSvg('heart', 16) ?><span><strong>Kader Posyandu:</strong> Pencatatan pemeriksaan fisik balita, imunisasi, dan pemantauan stok vaksin.</span></div>
            <div class="role-item"><?= iconSvg('eye', 16) ?><span><strong>Viewer Kelurahan:</strong> Mode read-only untuk memantau dashboard analitik dan laporan bulanan.</span></div>
        </div>
    </div>
    </main>
</body>
</html>