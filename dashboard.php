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