<?php
declare(strict_types=1);

/**
 * Modul Master Data Kader (HTML Polos Standar Tanpa CSS).
 * - Menampilkan daftar kader beserta tombol 'Hapus' per baris.
 * - Menangkap PDOException saat penghapusan agar terlihat jelas pesan
 *   foreign key constraint jika kader masih terikat di penugasan_kader atau pemeriksaan_balita.
 */

ob_start();
require_once __DIR__ . '/includes/auth_check.php';
$navHtml = (string) ob_get_clean();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/master_data.php';

$errorMessage = '';
$successMessage = '';
if (!empty($_SESSION['flash_kader']) && is_string($_SESSION['flash_kader'])) {
    $successMessage = $_SESSION['flash_kader'];
    unset($_SESSION['flash_kader']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        http_response_code(403);
        $errorMessage = 'Permintaan ditolak: token keamanan (CSRF) tidak valid.';
    } else {
        $rawId = trim((string) ($_POST['id_kader'] ?? ''));
        if ($rawId === '' || preg_match('/^\d+$/', $rawId) !== 1 || (int) $rawId <= 0) {
            http_response_code(400);
            $errorMessage = 'ID Kader yang akan dihapus tidak valid.';
        } else {
            $idKader = (int) $rawId;
            try {
                $deleted = deleteKaderById($pdo, $idKader);
                if ($deleted) {
                    $_SESSION['flash_kader'] = "Data kader (ID: {$idKader}) berhasil dihapus.";
                    header('Location: kader.php');
                    exit;
                }
                http_response_code(404);
                $errorMessage = "Data kader dengan ID {$idKader} tidak ditemukan.";
            } catch (PDOException $e) {
                $driverCode = (int) ($e->errorInfo[1] ?? 0);
                $sqlState = (string) $e->getCode();
                if ($driverCode === 1644 || $sqlState === '45000') {
                    http_response_code(400);
                    $errorMessage = 'Gagal menghapus kader karena ditolak Trigger cegah_hapus_kader '
                        . '(relasi foreign key pada tabel penugasan_kader). Detail: '
                        . $e->getMessage();
                } elseif ($driverCode === 1451 || $sqlState === '23000') {
                    http_response_code(400);
                    $errorMessage = 'Gagal menghapus kader karena masih terikat foreign key constraint '
                        . '(pada tabel penugasan_kader atau pemeriksaan_balita). Detail: '
                        . $e->getMessage();
                } elseif ($driverCode === 1142) {
                    http_response_code(403);
                    $errorMessage = 'Akses penghapusan kader ditolak oleh database untuk role aktif saat ini: '
                        . $e->getMessage();
                } else {
                    http_response_code(500);
                    $errorMessage = 'Terjadi kesalahan database saat menghapus kader: ' . $e->getMessage();
                }
            }
        }
    }
}

$kaderList = [];
try {
    $kaderList = fetchAllKader($pdo);
} catch (PDOException $e) {
    http_response_code(500);
    $errorMessage = 'Gagal memuat daftar kader: ' . $e->getMessage();
}

$csrfToken = getCsrfToken();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Data Kader - Sistem Informasi Posyandu</title>
    <link rel="stylesheet" href="css/gaya.css">
</head>
<body>
<?= $navHtml ?>
    <h1>Data Master Kader</h1>

<?php if ($successMessage !== ''): ?>
    <p><strong>Sukses:</strong> <?= escapeHtml($successMessage) ?></p>
<?php endif; ?>

<?php if ($errorMessage !== ''): ?>
    <p><strong>Gagal Menghapus:</strong> <?= escapeHtml($errorMessage) ?></p>
<?php endif; ?>

    <table border="1">
        <thead>
            <tr>
                <th>ID Kader</th>
                <th>Nama Kader</th>
                <th>Jabatan Kader</th>
                <th>Aksi</th>
            </tr>
        </thead>
        <tbody>
<?php if ($kaderList === []): ?>
            <tr>
                <td colspan="4">Belum ada data kader.</td>
            </tr>
<?php else: ?>
<?php foreach ($kaderList as $kader): ?>
            <tr>
                <td><?= escapeHtml((string) ($kader['id_kader'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($kader['nama_kader'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($kader['jabatan_kader'] ?? '-')) ?></td>
                <td>
                    <form method="post" action="kader.php">
                        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
                        <input type="hidden" name="id_kader" value="<?= escapeHtml((string) ($kader['id_kader'] ?? '')) ?>">
                        <button type="submit">Hapus</button>
                    </form>
                </td>
            </tr>
<?php endforeach; ?>
<?php endif; ?>
        </tbody>
    </table>
</body>
</html>
