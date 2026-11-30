<?php
declare(strict_types=1);

/**
 * Modul Rekap, Arsip, Rekap Imunisasi Bulanan, dan Sistem (khusus admin).
 * - Rekap harian aktif & log tabel rekap_harian (Event rekap_harian).
 * - Kandidat pengarsipan & isi tabel arsip_pemeriksaan_balita (Event arsip_dataold).
 * - Rekap imunisasi bulanan lewat Stored Procedure sp_rekap_imunisasi_bulanan.
 * - Sistem (admin): hak akses, status event, indexing + uji waktu, struktur tabel.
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

$defaultBulan = '2025-04';
$filterBulan = trim((string) ($_GET['bulan'] ?? $defaultBulan));
if (preg_match('/^\d{4}-\d{2}$/', $filterBulan) !== 1) {
    $filterBulan = $defaultBulan;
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

// ===== Bagian Sistem (khusus admin): hak akses, event, indexing, struktur tabel =====
$isAdmin = (($_SESSION['role'] ?? '') === 'admin');
$sukses = '';
$errMsg = '';
$uji = null;
$grants = $events = $indexes = $struktur = [];
$csrfToken = getCsrfToken();

if ($isAdmin) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
            http_response_code(403);
            $errMsg = 'Permintaan ditolak: token keamanan (CSRF) tidak valid.';
        } else {
            try {
                $op = (string) ($_POST['op'] ?? 'uji');
                if ($op === 'drop') {
                    $pdo->exec('DROP INDEX idx_tgl_periksa ON pemeriksaan_balita');
                    $sukses = 'Index idx_tgl_periksa dihapus.';
                } elseif ($op === 'create') {
                    $pdo->exec('CREATE INDEX idx_tgl_periksa ON pemeriksaan_balita (tgl_periksa)');
                    $sukses = 'Index idx_tgl_periksa dibuat.';
                }

                $sqlUji = "SELECT * FROM pemeriksaan_balita WHERE tgl_periksa BETWEEN '2026-09-10' AND '2026-10-14'";
                $ulang = 500;
                $mulai = microtime(true);
                for ($i = 0; $i < $ulang; $i++) {
                    $pdo->query($sqlUji)->fetchAll(PDO::FETCH_ASSOC);
                }
                $uji = [
                    'rata2_ms' => round((microtime(true) - $mulai) * 1000 / $ulang, 4),
                    'ulang' => $ulang,
                    'explain' => $pdo->query('EXPLAIN ' . $sqlUji)->fetchAll(PDO::FETCH_ASSOC),
                ];
            } catch (PDOException $e) {
                $errMsg = 'Gagal: ' . $e->getMessage();
            }
        }
    }

    try {
        $grants = $pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_ASSOC);
        $events = $pdo->query("SELECT EVENT_NAME, STATUS, INTERVAL_VALUE, INTERVAL_FIELD, STARTS, LAST_EXECUTED
                               FROM information_schema.EVENTS WHERE EVENT_SCHEMA = 'db_posyandu'")->fetchAll(PDO::FETCH_ASSOC);
        $indexes = $pdo->query('SHOW INDEX FROM pemeriksaan_balita')->fetchAll(PDO::FETCH_ASSOC);
        $struktur = $pdo->query("SELECT TABLE_NAME AS tabel,
                                        GROUP_CONCAT(COLUMN_NAME ORDER BY ORDINAL_POSITION SEPARATOR ', ') AS kolom
                                 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = 'db_posyandu'
                                 GROUP BY TABLE_NAME")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $errMsg = 'Gagal memuat data sistem: ' . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap &amp; Arsip - Sistem Informasi Posyandu</title>
    <link rel="stylesheet" href="css/gaya.css">
</head>
<body>
<?= $navHtml ?>
    <h1>Simulasi Rekapitulasi &amp; Kandidat Pengarsipan</h1>

<?php if ($dbError !== ''): ?>
    <p class="err"><strong>Error Database:</strong> <?= escapeHtml($dbError) ?></p>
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

<?php if ($isAdmin): ?>
    <hr>
    <h1>Sistem (Khusus Admin)</h1>

<?php if ($sukses !== ''): ?>
    <p class="ok"><strong>Sukses:</strong> <?= escapeHtml($sukses) ?></p>
<?php endif; ?>
<?php if ($errMsg !== ''): ?>
    <p class="err"><strong>Error:</strong> <?= escapeHtml($errMsg) ?></p>
<?php endif; ?>

    <h2>Hak Akses Akun Aktif (GRANT)</h2>
    <?= renderTable($grants) ?>

    <h2>Status Event Scheduler</h2>
    <?= renderTable($events, 'Belum ada event.') ?>

    <h2>Indexing &amp; Uji Waktu Eksekusi</h2>
    <form method="post" action="arsip.php">
        <input type="hidden" name="csrf_token" value="<?= escapeHtml($csrfToken) ?>">
        <button type="submit" name="op" value="drop">DROP INDEX</button>
        <button type="submit" name="op" value="create">CREATE INDEX</button>
        <button type="submit" name="op" value="uji">Uji Query</button>
    </form>
<?php if ($uji !== null): ?>
    <p>Rata-rata waktu eksekusi (<?= escapeHtml((string) $uji['ulang']) ?> kali): <strong><?= escapeHtml((string) $uji['rata2_ms']) ?> ms</strong></p>
    <?= renderTable($uji['explain']) ?>
<?php endif; ?>

    <h2>Daftar Index pemeriksaan_balita</h2>
    <?= renderTable($indexes) ?>

    <h2>Struktur Tabel (Desain 3NF)</h2>
    <?= renderTable($struktur) ?>
<?php endif; ?>
</body>
</html>