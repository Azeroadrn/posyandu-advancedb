<?php
declare(strict_types=1);

/**
 * Modul Dashboard Posyandu (HTML Polos Standar Tanpa CSS).
 * Menampilkan role aktif, hasil SELECT * FROM view_laporan_transaksi_bulanan,
 * dan total sisa stok per posyandu dari JOIN tabel posyandu dan stok_batch.
 */

ob_start();
require_once __DIR__ . '/includes/auth_check.php';
$navHtml = (string) ob_get_clean();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/master_data.php';

$activeRole = (string) ($_SESSION['role'] ?? '');
$dbError = '';
$laporanBulanan = [];
$stokPerPosyandu = [];

try {
    $laporanBulanan = fetchMonthlyTransactionReport($pdo);
    $stokPerPosyandu = fetchStockSummaryPerPosyandu($pdo);
} catch (PDOException $e) {
    http_response_code(500);
    $dbError = 'Gagal memuat data dashboard: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Dashboard - Sistem Informasi Posyandu</title>
</head>
<body>
<?= $navHtml ?>
    <h1>Dashboard Posyandu</h1>
    <p>Informasi Role Aktif: <strong><?= escapeHtml($activeRole) ?></strong></p>

<?php if ($dbError !== ''): ?>
    <p><strong>Error Database:</strong> <?= escapeHtml($dbError) ?></p>
<?php endif; ?>

    <h2>Laporan Transaksi Bulanan</h2>
    <table border="1">
        <thead>
            <tr>
                <th>Bulan</th>
                <th>Nama Posyandu</th>
                <th>Jumlah Pemeriksaan</th>
                <th>Rata-rata BB (kg)</th>
                <th>Rata-rata TB (cm)</th>
            </tr>
        </thead>
        <tbody>
<?php if ($laporanBulanan === []): ?>
            <tr>
                <td colspan="5">Belum ada data laporan transaksi bulanan.</td>
            </tr>
<?php else: ?>
<?php foreach ($laporanBulanan as $row): ?>
            <tr>
                <td><?= escapeHtml((string) ($row['bulan'] ?? '-')) ?></td>
                <td><?= escapeHtml((string) ($row['nama_posyandu'] ?? '-')) ?></td>
                <td><?= escapeHtml((string) ($row['jumlah_pemeriksaan'] ?? '0')) ?></td>
                <td><?= escapeHtml((string) ($row['rata_rata_bb'] ?? '-')) ?></td>
                <td><?= escapeHtml((string) ($row['rata_rata_tb'] ?? '-')) ?></td>
            </tr>
<?php endforeach; ?>
<?php endif; ?>
        </tbody>
    </table>

    <h2>Total Sisa Stok per Posyandu</h2>
    <table border="1">
        <thead>
            <tr>
                <th>ID Posyandu</th>
                <th>Nama Posyandu</th>
                <th>Kelurahan</th>
                <th>Total Sisa Stok</th>
            </tr>
        </thead>
        <tbody>
<?php if ($stokPerPosyandu === []): ?>
            <tr>
                <td colspan="4">Belum ada data posyandu.</td>
            </tr>
<?php else: ?>
<?php foreach ($stokPerPosyandu as $row): ?>
            <tr>
                <td><?= escapeHtml((string) ($row['id_posyandu'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['nama_posyandu'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['kelurahan'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['total_sisa_stok'] ?? '0')) ?></td>
            </tr>
<?php endforeach; ?>
<?php endif; ?>
        </tbody>
    </table>
</body>
</html>
