<?php
declare(strict_types=1);

/**
 * Halaman Awal / Login Pemilihan Role (HTML Polos Standar Tanpa CSS).
 */

require_once __DIR__ . '/includes/session.php';

startSecureSession();

$roles = getValidRoles();
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $errorMessage = 'Permintaan ditolak: token keamanan tidak valid.';
    } else {
        $selectedRole = $_POST['role'] ?? '';
        if (!is_string($selectedRole) || !in_array($selectedRole, $roles, true)) {
            http_response_code(400);
            $errorMessage = 'Role yang dipilih tidak valid.';
        } else {
            // Regenerasi ID sesi setelah autentikasi untuk mencegah session fixation.
            session_regenerate_id(true);
            $_SESSION['role'] = $selectedRole;
            $_SESSION['logged_in_at'] = time();
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

            $redirectTarget = is_file(__DIR__ . '/dashboard.php') ? 'dashboard.php' : 'index.php';
            header('Location: ' . $redirectTarget);
            exit;
        }
    }
} elseif (isAuthenticatedSession() && is_file(__DIR__ . '/dashboard.php')) {
    header('Location: dashboard.php');
    exit;
}

$csrfToken = getCsrfToken();
$currentRole = isAuthenticatedSession() ? (string) $_SESSION['role'] : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Sistem Informasi Posyandu - Pilih Role</title>
</head>
<body>
    <h1>Sistem Informasi Posyandu</h1>

<?php if ($currentRole !== ''): ?>
<?php require __DIR__ . '/includes/auth_check.php'; ?>
    <p>Anda sedang masuk sebagai role: <strong><?= escapeHtml($currentRole) ?></strong>.</p>
<?php endif; ?>

<?php if ($errorMessage !== ''): ?>
    <p><strong>Error:</strong> <?= escapeHtml($errorMessage) ?></p>
<?php endif; ?>

    <form method="post" action="index.php">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
        <p>
            <label for="role">Pilih Role:</label>
            <select name="role" id="role" required>
                <option value="">-- Pilih Role --</option>
<?php foreach ($roles as $roleOption): ?>
                <option value="<?= escapeHtml($roleOption) ?>"<?= $currentRole === $roleOption ? ' selected' : '' ?>><?= escapeHtml(ucfirst($roleOption)) ?></option>
<?php endforeach; ?>
            </select>
        </p>
        <p>
            <button type="submit">Masuk</button>
        </p>
    </form>
</body>
</html>
