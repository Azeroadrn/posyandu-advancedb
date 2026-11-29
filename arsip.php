<?php
declare(strict_types=1);

/**
 * Modul Simulasi Rekapitulasi Harian, Kandidat & Tabel Arsip, serta Rekap Imunisasi Bulanan
 * (HTML Polos Standar Tanpa CSS).
 * - Menampilkan simulasi rekap harian aktif & log tabel rekap_harian (Event `rekap_harian`).
 * - Menampilkan kandidat pengarsipan (> 30 hari di pemeriksaan_balita) & isi tabel arsip_pemeriksaan_balita (Event `arsip_dataold`).
 * - Menampilkan rekap imunisasi bulanan per posyandu melalui Stored Procedure `sp_rekap_imunisasi_bulanan`.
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
$rekapHarianLog = [];
$kandidatArsip = [];
$arsipTersimpan = [];
$posyanduOptions = [];
$rekapImunisasiBulanan = [];

$filterBulan = trim((string) ($_GET['bulan'] ?? date('Y-m')));
if (preg_match('/^\d{4}-\d{2}$/', $filterBulan) !== 1) {
    $filterBulan = date('Y-m');
}
$rawPosyandu = trim((string) ($_GET['id_posyandu'] ?? '1'));
$filterIdPosyandu = (preg_match('/^\d+$/', $rawPosyandu) === 1 && (int) $rawPosyandu > 0)
    ? (int) $rawPosyandu
    : 1;

try {
    $rekap = fetchDailyRecapSimulation($pdo);
    $rekapHarianLog = fetchRekapHarianLog($pdo);
    $kandidatArsip = fetchArchiveCandidates($pdo);
    $arsipTersimpan = fetchArchivedPemeriksaan($pdo);
    $posyanduOptions = fetchFormMasterOptions($pdo)['posyandu'];
    $rekapImunisasiBulanan = fetchMonthlyImmunizationRecap($pdo, $filterBulan, $filterIdPosyandu);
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

    <h2>Log Tabel Rekap Harian Terjadwal (Event rekap_harian)</h2>
    <table border="1">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Total Pemeriksaan</th>
                <th>Total Imunisasi</th>
            </tr>
        </thead>
        <tbody>
<?php if ($rekapHarianLog === []): ?>
            <tr>
                <td colspan="3">Belum ada catatan pada tabel rekap_harian.</td>
            </tr>
<?php else: ?>
<?php foreach ($rekapHarianLog as $log): ?>
            <tr>
                <td><?= escapeHtml((string) ($log['tanggal'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($log['total_pemeriksaan'] ?? '0')) ?></td>
                <td><?= escapeHtml((string) ($log['total_imunisasi'] ?? '0')) ?></td>
            </tr>
<?php endforeach; ?>
<?php endif; ?>
        </tbody>
    </table>

    <hr>

    <h2>Rekap Imunisasi Bulanan per Posyandu (Prosedur sp_rekap_imunisasi_bulanan)</h2>
    <form method="get" action="arsip.php">
        <p>
            <label for="bulan">Bulan (YYYY-MM):</label>
            <input type="month" name="bulan" id="bulan" value="<?= escapeHtml($filterBulan) ?>" required>
            <label for="id_posyandu">Posyandu:</label>
            <select name="id_posyandu" id="id_posyandu">
<?php foreach ($posyanduOptions as $pos): ?>
<?php
    $idP = (int) ($pos['id_posyandu'] ?? 0);
    $selP = ($idP === $filterIdPosyandu) ? ' selected' : '';
?>
                <option value="<?= escapeHtml((string) $idP) ?>"<?= $selP ?>><?= escapeHtml((string) $idP . ' - ' . (string) ($pos['nama_posyandu'] ?? '')) ?></option>
<?php endforeach; ?>
            </select>
            <button type="submit">Tampilkan</button>
        </p>
    </form>
    <table border="1">
        <thead>
            <tr>
                <th>Tanggal Imunisasi</th>
                <th>Nama Balita</th>
                <th>Nama Ibu</th>
                <th>Nama Vaksin</th>
                <th>Kategori</th>
                <th>Dosis Ke-</th>
                <th>Nomor Batch</th>
            </tr>
        </thead>
        <tbody>
<?php if ($rekapImunisasiBulanan === []): ?>
            <tr>
                <td colspan="7">Tidak ada data imunisasi pada bulan dan posyandu terpilih.</td>
            </tr>
<?php else: ?>
<?php foreach ($rekapImunisasiBulanan as $imun): ?>
            <tr>
                <td><?= escapeHtml((string) ($imun['tgl_imunisasi'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($imun['nama_balita'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($imun['nama_ibu'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($imun['nama_vaksin'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($imun['kategori'] ?? '-')) ?></td>
                <td><?= escapeHtml((string) ($imun['dosis_ke'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($imun['nomor_batch'] ?? '')) ?></td>
            </tr>
<?php endforeach; ?>
<?php endif; ?>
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

    <hr>

    <h2>Data Pemeriksaan Terarsip (Tabel arsip_pemeriksaan_balita - Event arsip_dataold)</h2>
    <p>Jumlah baris di tabel arsip: <strong><?= escapeHtml((string) count($arsipTersimpan)) ?></strong> baris.</p>
    <table border="1">
        <thead>
            <tr>
                <th>ID Pemeriksaan</th>
                <th>Tanggal Periksa</th>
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
<?php if ($arsipTersimpan === []): ?>
            <tr>
                <td colspan="9">Belum ada riwayat pemeriksaan yang dipindahkan ke tabel arsip_pemeriksaan_balita.</td>
            </tr>
<?php else: ?>
<?php foreach ($arsipTersimpan as $row): ?>
            <tr>
                <td><?= escapeHtml((string) ($row['id_pemeriksaan'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['tgl_periksa'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['id_balita'] ?? '')) ?></td>
                <td><?= escapeHtml((string) ($row['nama_balita'] ?? '-')) ?></td>
                <td><?= escapeHtml((string) ($row['nama_posyandu'] ?? '-')) ?></td>
                <td><?= escapeHtml((string) ($row['nama_kader'] ?? '-')) ?></td>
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
