<?php
declare(strict_types=1);

/**
 * Modul Simulasi Rekapitulasi Harian & Kandidat Pengarsipan (HTML Polos Standar Tanpa CSS).
 * - Menampilkan simulasi rekap harian (total pemeriksaan, total imunisasi, total sisa stok).
 * - Menampilkan daftar riwayat pemeriksaan_balita yang berusia lebih dari 30 hari dari CURDATE()
 *   sebagai kandidat pengarsipan.
 */

ob_start();
require_once __DIR__ . '/includes/auth_check.php';
$navHtml = (string) ob_get_clean();

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/layanan_data.php';

$dbError = '';
$rekap = [
    'tanggal_acuan' => '',
    'total_pemeriksaan' => 0,
    'pemeriksaan_hari_ini' => 0,
    'total_imunisasi' => 0,
    'imunisasi_hari_ini' => 0,
    'total_sisa_stok' => 0,
];
$kandidatArsip = [];

try {
    $rekap = fetchDailyRecapSimulation($pdo);
    $kandidatArsip = fetchArchiveCandidates($pdo);
} catch (PDOException $e) {
    http_response_code(500);
    $dbError = 'Gagal memuat data rekap dan kandidat arsip: ' . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap &amp; Arsip - Sistem Informasi Posyandu</title>
</head>
<body>
<?= $navHtml ?>
    <h1>Simulasi Rekapitulasi &amp; Kandidat Pengarsipan</h1>

<?php if ($dbError !== ''): ?>
    <p><strong>Error Database:</strong> <?= escapeHtml($dbError) ?></p>
<?php endif; ?>

    <h2>Simulasi Rekap Harian (Tanggal Acuan Database: <?= escapeHtml($rekap['tanggal_acuan']) ?>)</h2>
    <table border="1">
        <thead>
            <tr>
                <th>Indikator Rekapitulasi</th>
                <th>Jumlah</th>
                <th>Keterangan</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Total Pemeriksaan</td>
                <td><?= escapeHtml((string) $rekap['total_pemeriksaan']) ?></td>
                <td>Pemeriksaan hari ini (CURDATE): <?= escapeHtml((string) $rekap['pemeriksaan_hari_ini']) ?></td>
            </tr>
            <tr>
                <td>Total Imunisasi</td>
                <td><?= escapeHtml((string) $rekap['total_imunisasi']) ?></td>
                <td>Imunisasi hari ini (CURDATE): <?= escapeHtml((string) $rekap['imunisasi_hari_ini']) ?></td>
            </tr>
            <tr>
                <td>Total Sisa Stok</td>
                <td><?= escapeHtml((string) $rekap['total_sisa_stok']) ?></td>
                <td>Akumulasi seluruh batch barang &amp; vaksin aktif</td>
            </tr>
        </tbody>
    </table>

    <hr>

    <h2>Daftar Riwayat Pemeriksaan Kandidat Pengarsipan (&gt; 30 Hari dari CURDATE)</h2>
    <p>Jumlah kandidat pengarsipan ditemukan: <strong><?= escapeHtml((string) count($kandidatArsip)) ?></strong> baris.</p>
    <table border="1">
        <thead>
            <tr>
                <th>ID Pemeriksaan</th>
                <th>Tanggal Periksa</th>
                <th>Usia Data (Hari)</th>
                <th>ID Balita</th>
                <th>Nama Balita</th>
                <th>Posyandu</th>
                <th>Kader Pemeriksa</th>
                <th>BB (kg)</th>
                <th>TB (cm)</th>
                <th>LK (cm)</th>
            </tr>
        </thead>
        <tbody>
<?php if ($kandidatArsip === []): ?>
            <tr>
                <td colspan="10">Tidak ada riwayat pemeriksaan yang berusia lebih dari 30 hari.</td>
            </tr>
<?php else: ?>
<?php foreach ($kandidatArsip as $row): ?>
            <tr>
                <td><?= escapeHtml((string) ($row['id_pemeriksaan'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['tgl_periksa'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['usia_hari'] ?? '0')) ?> hari</td>
                <td><?= escapeHtml((string) ($row['id_balita'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['nama_balita'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['nama_posyandu'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['nama_kader'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['bb'] ?? '-')) ?></td>
                <td><?= escapeHtml((string) ($row['tb'] ?? '-')) ?></td>
                <td><?= escapeHtml((string) ($row['lk'] ?? '-')) ?></td>
            </tr>
<?php endforeach; ?>
<?php endif; ?>
        </tbody>
    </table>
</body>
</html>
