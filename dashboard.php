<?php
declare(strict_types=1);

/**
 * Dashboard Posyandu: kartu ringkasan, grafik, view bulanan, stored function stok,
 * serta Laporan M2 (JOIN, Subquery, CTE).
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
$totalBalita = 0;
$totalPemeriksaan = 0;

$laporan = [
    'JOIN multi-tabel: laporan transaksi imunisasi' => "
        SELECT i.tgl_imunisasi, b.nama_balita, ji.nama_vaksin, i.dosis_ke, i.nomor_batch, br.nama_barang, po.nama_posyandu
        FROM imunisasi i
        JOIN balita b ON i.id_balita = b.id_balita
        JOIN jenis_imunisasi ji ON i.id_jenis_imunisasi = ji.id_jenis_imunisasi
        JOIN stok_batch sb ON i.nomor_batch = sb.nomor_batch
        JOIN barang br ON sb.id_barang = br.id_barang
        JOIN posyandu po ON sb.id_posyandu = po.id_posyandu
        ORDER BY i.tgl_imunisasi",
    'Subquery: pemeriksaan dengan BB di atas rata-rata' => "
        SELECT b.nama_balita, pb.tgl_periksa, pb.bb
        FROM pemeriksaan_balita pb
        JOIN balita b ON pb.id_balita = b.id_balita
        WHERE pb.bb > (SELECT AVG(bb) FROM pemeriksaan_balita)
        ORDER BY pb.bb DESC",
    'CTE: vaksin paling sering diberikan' => "
        WITH pemakaian_vaksin AS (
            SELECT id_jenis_imunisasi, COUNT(*) AS jumlah_pemberian
            FROM imunisasi
            GROUP BY id_jenis_imunisasi
        )
        SELECT ji.nama_vaksin, p.jumlah_pemberian
        FROM pemakaian_vaksin p
        JOIN jenis_imunisasi ji ON p.id_jenis_imunisasi = ji.id_jenis_imunisasi
        ORDER BY p.jumlah_pemberian DESC",
];

try {
    $laporanBulanan = fetchMonthlyTransactionReport($pdo);
    $stokPerPosyandu = fetchStockSummaryPerPosyandu($pdo);
    $totalBalita = (int) $pdo->query('SELECT COUNT(*) FROM balita')->fetchColumn();
    $totalPemeriksaan = (int) $pdo->query(
        'SELECT (SELECT COUNT(*) FROM pemeriksaan_balita) + (SELECT COUNT(*) FROM arsip_pemeriksaan_balita)'
    )->fetchColumn();
} catch (PDOException $e) {
    http_response_code(500);
    $dbError = 'Gagal memuat data dashboard: ' . $e->getMessage();
}

$totalStok = 0;
foreach ($stokPerPosyandu as $r) {
    $totalStok += (int) ($r['total_sisa_stok'] ?? 0);
}

$chartLabels = [];
$chartValues = [];
foreach ($laporanBulanan as $r) {
    $chartLabels[] = ($r['bulan'] ?? '') . ' (' . ($r['nama_posyandu'] ?? '') . ')';
    $chartValues[] = (int) ($r['jumlah_pemeriksaan'] ?? 0);
}
$jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard - SI-POSYANDU</title>
    <link rel="stylesheet" href="css/gaya.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>
<?= $navHtml ?>
    <div class="page-head">
        <div>
            <h1>Dashboard Posyandu</h1>
            <p>Ringkasan layanan tumbuh kembang balita dan ketersediaan stok vaksin.</p>
            <?php if (in_array($activeRole, ['admin', 'kader'], true)): ?>
                <a class="tombol-utama" href="layanan.php">Catat Kunjungan</a>
            <?php elseif ($activeRole === 'viewer'): ?>
                <a class="tombol-utama" href="#laporan-bulanan">Lihat Laporan Bulanan</a>
            <?php endif; ?>
        </div>
        <span class="chip">Role Aktif: <strong><?= escapeHtml(roleLabel($activeRole)) ?></strong></span>
    </div>

<?php if ($dbError !== ''): ?>
    <p class="err"><strong>Error Database:</strong> <?= escapeHtml($dbError) ?></p>
<?php endif; ?>

    <div class="stats">
        <div class="stat">
            <div class="stat-ic"><?= iconSvg('smile', 26) ?></div>
            <div><div class="stat-label">Total Balita Terdaftar</div><div class="stat-val"><?= escapeHtml((string) $totalBalita) ?></div></div>
        </div>
        <div class="stat">
            <div class="stat-ic"><?= iconSvg('clipboard', 26) ?></div>
            <div><div class="stat-label">Total Pemeriksaan</div><div class="stat-val"><?= escapeHtml((string) $totalPemeriksaan) ?></div></div>
        </div>
        <div class="stat">
            <div class="stat-ic"><?= iconSvg('droplet', 26) ?></div>
            <div><div class="stat-label">Total Sisa Stok</div><div class="stat-val"><?= escapeHtml((string) $totalStok) ?><small>unit</small></div></div>
        </div>
    </div>

    <div class="card">
        <div class="card-h"><?= iconSvg('bar-chart', 16) ?>Pemeriksaan per Bulan<span class="tag">Sumber: view_laporan_transaksi_bulanan</span></div>
        <div class="card-b"><div class="chart-box"><canvas id="grafik"></canvas></div></div>
    </div>

    <div class="grid2" id="laporan-bulanan">
        <div class="card">
            <div class="card-h"><?= iconSvg('list', 16) ?>Laporan Transaksi Bulanan</div>
            <table>
                <thead>
                    <tr>
                        <th>Bulan</th>
                        <th>Nama Posyandu</th>
                        <th>Jml Pemeriksaan</th>
                        <th class="num">Rata-rata BB</th>
                        <th class="num">Rata-rata TB</th>
                    </tr>
                </thead>
                <tbody>
<?php if ($laporanBulanan === []): ?>
                    <tr><td colspan="5">Belum ada data laporan transaksi bulanan.</td></tr>
<?php else: ?>
<?php foreach ($laporanBulanan as $row): ?>
                    <tr>
                        <td><?= escapeHtml((string) ($row['bulan'] ?? '-')) ?></td>
                        <td><?= escapeHtml((string) ($row['nama_posyandu'] ?? '-')) ?></td>
                        <td><span class="badge"><?= escapeHtml((string) ($row['jumlah_pemeriksaan'] ?? '0')) ?></span></td>
                        <td class="num"><?= escapeHtml((string) ($row['rata_rata_bb'] ?? '-')) ?></td>
                        <td class="num"><?= escapeHtml((string) ($row['rata_rata_tb'] ?? '-')) ?></td>
                    </tr>
<?php endforeach; ?>
<?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="card">
            <div class="card-h"><?= iconSvg('droplet', 16) ?>Total Sisa Stok per Posyandu<span class="tag">Stored function</span></div>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Nama Posyandu</th>
                        <th>Kelurahan</th>
                        <th class="num">Total Sisa Stok</th>
                    </tr>
                </thead>
                <tbody>
<?php if ($stokPerPosyandu === []): ?>
                    <tr><td colspan="4">Belum ada data posyandu.</td></tr>
<?php else: ?>
<?php foreach ($stokPerPosyandu as $row): ?>
                    <tr>
                        <td><?= escapeHtml((string) ($row['id_posyandu'] ?? '')) ?></td>
                        <td><?= escapeHtml((string) ($row['nama_posyandu'] ?? '')) ?></td>
                        <td><?= escapeHtml((string) ($row['kelurahan'] ?? '')) ?></td>
                        <td class="num"><?= escapeHtml((string) ($row['total_sisa_stok'] ?? '0')) ?></td>
                    </tr>
<?php endforeach; ?>
<?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <details class="detail-teknis">
        <summary>Detail teknis: JOIN, Subquery, dan CTE</summary>
<?php foreach ($laporan as $judul => $sql): ?>
<?php
    $rows = [];
    $err = '';
    try {
        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $err = $e->getMessage();
    }
?>
    <h3><?= escapeHtml($judul) ?></h3>
    <pre><?= escapeHtml(trim($sql)) ?></pre>
<?php if ($err !== ''): ?>
    <p class="err"><strong>Error:</strong> <?= escapeHtml($err) ?></p>
<?php else: ?>
    <?= renderTable($rows) ?>
<?php endif; ?>
<?php endforeach; ?>
    </details>

    <script>
    new Chart(document.getElementById('grafik'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($chartLabels, $jsonFlags) ?>,
            datasets: [{
                label: 'Jumlah Pemeriksaan',
                data: <?= json_encode($chartValues, $jsonFlags) ?>,
                backgroundColor: <?= json_encode(array_map(fn($i) => $i % 2 === 0 ? '#0d9488' : '#10b981', array_keys($chartValues)), $jsonFlags) ?>,
                borderRadius: 6,
                maxBarThickness: 44
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
    });
    </script>
</body>
</html>
