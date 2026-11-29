<?php
declare(strict_types=1);

/**
 * Step 3 Test Suite (TDD):
 * Menguji Modul Transaksi Pelayanan Atomik (layanan.php: COMMIT sukses, Z-Score WHO BB/U,
 * ROLLBACK otomatis saat stok vaksin = 0 maupun duplikat UNIQUE) dan Modul Rekap/Arsip (arsip.php).
 */

require_once __DIR__ . '/test_helpers.php';

$rootDir = dirname(__DIR__);
require_once $rootDir . '/config/database.php';
$pdo = getDbConnection('admin');

$testBalitaId = 99701;
$testBatchOkId = 99702;
$testBatchZeroId = 99703;
$testBatchOkCode = 'TEST-BATCH-OK';
$testBatchZeroCode = 'TEST-BATCH-ZERO';

$cleanupTestData = static function () use ($pdo, $testBalitaId, $testBatchOkId, $testBatchZeroId): void {
    $pdo->prepare('DELETE FROM imunisasi WHERE id_balita = ?')->execute([$testBalitaId]);
    $pdo->prepare('DELETE FROM pemeriksaan_balita WHERE id_balita = ?')->execute([$testBalitaId]);
    $pdo->prepare('DELETE FROM stok_batch WHERE id_stok_batch IN (?, ?)')->execute([$testBatchOkId, $testBatchZeroId]);
    $pdo->prepare('DELETE FROM balita WHERE id_balita = ?')->execute([$testBalitaId]);
};

$cleanupTestData();

try {
    // Siapkan data uji terisolasi (balita usia 6 bulan L, 1 batch stok=5, 1 batch stok=0)
    $validNik = (string) $pdo->query('SELECT nik_ibu FROM warga LIMIT 1')->fetchColumn();
    $pdo->prepare('INSERT INTO balita (id_balita, nik_ibu, nama_balita, tgl_lahir, jk, berat_lahir, panjang_lahir) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$testBalitaId, $validNik, 'Balita Uji Transaksi Step3', '2026-05-29', 'L', '3.20', '49.5']);

    $pdo->prepare('INSERT INTO stok_batch (id_stok_batch, id_barang, id_posyandu, nomor_batch, tgl_kedaluwarsa, jumlah_sisa) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$testBatchOkId, 1, 1, $testBatchOkCode, '2027-12-31', 5]);

    $pdo->prepare('INSERT INTO stok_batch (id_stok_batch, id_barang, id_posyandu, nomor_batch, tgl_kedaluwarsa, jumlah_sisa) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$testBatchZeroId, 2, 1, $testBatchZeroCode, '2027-12-31', 0]);

    // -----------------------------------------------------------------------
    // 1. Keberadaan File Step 3 & Pemanggilan Wajib auth_check + database
    // -----------------------------------------------------------------------
    runTest('File layanan.php, arsip.php, dan includes/layanan_data.php tersedia serta memanggil auth_check & database', function () use ($rootDir): void {
        foreach (['layanan.php', 'arsip.php'] as $page) {
            $path = $rootDir . '/' . $page;
            assertTrue(is_file($path), "File {$page} belum tersedia");
            $src = (string) file_get_contents($path);
            assertContains('includes/auth_check.php', $src, "{$page} wajib memanggil includes/auth_check.php");
            assertContains('config/database.php', $src, "{$page} wajib memanggil config/database.php");
        }
        assertTrue(is_file($rootDir . '/includes/layanan_data.php'), 'File includes/layanan_data.php belum tersedia');
    });

    // -----------------------------------------------------------------------
    // 2. Kalkulasi Z-Score BB/U Berdasarkan Tabel who_lms Terdekat
    // -----------------------------------------------------------------------
    runTest('Kalkulasi Z-Score BB/U mencocokkan jk & usia_bulan terdekat di who_lms secara akurat', function () use ($rootDir, $pdo, $testBalitaId): void {
        $helperPath = $rootDir . '/includes/layanan_data.php';
        assertTrue(is_file($helperPath), 'includes/layanan_data.php belum ada');
        require_once $helperPath;

        // Balita L lahir 2026-05-29 diperiksa 2026-11-29 -> umur 6 bulan -> who_lms L 6 bln: median=7.90, sd=0.90
        // bb = 8.80 -> z_score = (8.80 - 7.90) / 0.90 = +1.00 -> Berat Badan Normal
        $resNormal = calculateNutritionalStatusBbu($pdo, $testBalitaId, '2026-11-29', 8.80);
        assertSame(6, $resNormal['umur_bulan'], 'Umur balita harus 6 bulan');
        assertSame(6, $resNormal['ref_usia_bulan'], 'Usia referensi WHO terdekat harus 6 bulan');
        assertSame(1.0, $resNormal['z_score'], 'Z-Score harus 1.0');
        assertContains('Normal', $resNormal['status_gizi'], 'Z-Score 1.0 harus berstatus Normal');

        // bb = 5.00 -> z_score = (5.00 - 7.90) / 0.90 = -3.22 -> Sangat Kurang
        $resSevere = calculateNutritionalStatusBbu($pdo, $testBalitaId, '2026-11-29', 5.00);
        assertTrue($resSevere['z_score'] < -3.0, 'Z-Score harus < -3.0');
        assertContains('Sangat Kurang', $resSevere['status_gizi'], 'Z-Score < -3.0 harus Sangat Kurang');
    });

    // -----------------------------------------------------------------------
    // 3. Skenario COMMIT Sukses (Pemeriksaan + Pengurangan Stok + Insert Imunisasi)
    // -----------------------------------------------------------------------
    runTest('Skenario COMMIT atomik menyimpan pemeriksaan & imunisasi, mengurangi stok_batch 1 unit, dan menghitung Z-Score', function () use ($rootDir, $pdo, $testBalitaId, $testBatchOkId, $testBatchOkCode): void {
        $helperPath = $rootDir . '/includes/layanan_data.php';
        assertTrue(is_file($helperPath), 'includes/layanan_data.php belum ada');
        require_once $helperPath;

        $result = processAtomicServiceVisit($pdo, [
            'id_balita' => $testBalitaId,
            'id_posyandu' => 1,
            'id_kader' => 1,
            'tgl_periksa' => '2026-11-20',
            'bb' => '8.35',
            'tb' => '67.5',
            'lk' => '43.0',
            'with_imunisasi' => true,
            'id_jenis_imunisasi' => 1,
            'dosis_ke' => 1,
            'nomor_batch' => $testBatchOkCode,
        ]);

        assertSame(false, $pdo->inTransaction(), 'Transaksi harus sudah selesai (committed)');
        assertTrue(($result['id_pemeriksaan'] ?? 0) > 0, 'id_pemeriksaan baru harus dihasilkan');
        assertTrue(($result['id_imunisasi'] ?? 0) > 0, 'id_imunisasi baru harus dihasilkan');
        assertTrue(isset($result['z_score'], $result['status_gizi']), 'Hasil harus menyertakan z_score dan status_gizi');

        $sisaStok = (int) $pdo->query("SELECT jumlah_sisa FROM stok_batch WHERE id_stok_batch = {$testBatchOkId}")->fetchColumn();
        assertSame(4, $sisaStok, 'jumlah_sisa pada stok_batch harus berkurang dari 5 menjadi 4');

        $cntPeriksa = (int) $pdo->query("SELECT COUNT(*) FROM pemeriksaan_balita WHERE id_balita = {$testBalitaId} AND tgl_periksa = '2026-11-20'")->fetchColumn();
        assertSame(1, $cntPeriksa, 'Baris pemeriksaan_balita harus tersimpan');

        $cntImun = (int) $pdo->query("SELECT COUNT(*) FROM imunisasi WHERE id_balita = {$testBalitaId} AND id_jenis_imunisasi = 1 AND dosis_ke = 1")->fetchColumn();
        assertSame(1, $cntImun, 'Baris imunisasi harus tersimpan');

        // Kunjungan tanpa imunisasi (opsional dikosongkan) -> stok tetap 4, pemeriksaan tersimpan
        $resNoImun = processAtomicServiceVisit($pdo, [
            'id_balita' => $testBalitaId,
            'id_posyandu' => 1,
            'id_kader' => 1,
            'tgl_periksa' => '2026-11-23',
            'bb' => '8.60',
            'tb' => '68.0',
            'lk' => null,
            'with_imunisasi' => false,
            'id_jenis_imunisasi' => null,
            'dosis_ke' => null,
            'nomor_batch' => null,
        ]);
        assertSame(null, $resNoImun['id_imunisasi'], 'Tanpa imunisasi id_imunisasi harus null');
        $sisaStokAfterNoImun = (int) $pdo->query("SELECT jumlah_sisa FROM stok_batch WHERE id_stok_batch = {$testBatchOkId}")->fetchColumn();
        assertSame(4, $sisaStokAfterNoImun, 'Kunjungan tanpa imunisasi tidak boleh mengurangi stok vaksin');
    });

    // -----------------------------------------------------------------------
    // 4. Skenario ROLLBACK Otomatis Saat Stok Vaksin = 0
    // -----------------------------------------------------------------------
    runTest('Skenario ROLLBACK otomatis saat stok vaksin = 0 membatalkan INSERT pemeriksaan_balita & imunisasi', function () use ($rootDir, $pdo, $testBalitaId, $testBatchZeroCode): void {
        $helperPath = $rootDir . '/includes/layanan_data.php';
        assertTrue(is_file($helperPath), 'includes/layanan_data.php belum ada');
        require_once $helperPath;

        $caughtMessage = '';
        try {
            processAtomicServiceVisit($pdo, [
                'id_balita' => $testBalitaId,
                'id_posyandu' => 1,
                'id_kader' => 1,
                'tgl_periksa' => '2026-11-21',
                'bb' => '8.40',
                'tb' => '67.8',
                'lk' => '43.1',
                'with_imunisasi' => true,
                'id_jenis_imunisasi' => 2,
                'dosis_ke' => 1,
                'nomor_batch' => $testBatchZeroCode,
            ]);
        } catch (Throwable $e) {
            $caughtMessage = $e->getMessage();
        }

        assertContains('Stok batch vaksin habis!', $caughtMessage, 'Harus melempar exception Stok batch vaksin habis!');
        assertSame(false, $pdo->inTransaction(), 'Transaksi aktif harus sudah di-rollBack()');

        $cntPeriksa = (int) $pdo->query("SELECT COUNT(*) FROM pemeriksaan_balita WHERE id_balita = {$testBalitaId} AND tgl_periksa = '2026-11-21'")->fetchColumn();
        assertSame(0, $cntPeriksa, 'INSERT pemeriksaan_balita tanggal 2026-11-21 wajib ter-ROLLBACK (0 baris)');

        $cntImun = (int) $pdo->query("SELECT COUNT(*) FROM imunisasi WHERE id_balita = {$testBalitaId} AND id_jenis_imunisasi = 2")->fetchColumn();
        assertSame(0, $cntImun, 'INSERT imunisasi wajib tidak tersimpan (0 baris)');
    });

    // -----------------------------------------------------------------------
    // 5. Skenario ROLLBACK Otomatis Saat Pelanggaran UNIQUE Dosis Imunisasi
    // -----------------------------------------------------------------------
    runTest('Skenario ROLLBACK otomatis saat duplikat UNIQUE imunisasi mengembalikan sisa stok seperti semula', function () use ($rootDir, $pdo, $testBalitaId, $testBatchOkId, $testBatchOkCode): void {
        $helperPath = $rootDir . '/includes/layanan_data.php';
        assertTrue(is_file($helperPath), 'includes/layanan_data.php belum ada');
        require_once $helperPath;

        $threw = false;
        try {
            // id_jenis_imunisasi=1, dosis_ke=1 sudah diberikan pada test #3 -> melanggar UNIQUE KEY
            processAtomicServiceVisit($pdo, [
                'id_balita' => $testBalitaId,
                'id_posyandu' => 1,
                'id_kader' => 1,
                'tgl_periksa' => '2026-11-22',
                'bb' => '8.50',
                'tb' => '68.0',
                'lk' => '43.2',
                'with_imunisasi' => true,
                'id_jenis_imunisasi' => 1,
                'dosis_ke' => 1,
                'nomor_batch' => $testBatchOkCode,
            ]);
        } catch (PDOException) {
            $threw = true;
        }

        assertTrue($threw, 'Duplikat dosis imunisasi harus memicu PDOException');
        assertSame(false, $pdo->inTransaction(), 'Transaksi harus sudah di-rollBack()');

        // Sisa stok tidak boleh ikut berkurang (harus tetap 4!)
        $sisaStok = (int) $pdo->query("SELECT jumlah_sisa FROM stok_batch WHERE id_stok_batch = {$testBatchOkId}")->fetchColumn();
        assertSame(4, $sisaStok, 'Pengurangan stok harus ikut ter-ROLLBACK kembali ke 4');

        $cntPeriksa = (int) $pdo->query("SELECT COUNT(*) FROM pemeriksaan_balita WHERE id_balita = {$testBalitaId} AND tgl_periksa = '2026-11-22'")->fetchColumn();
        assertSame(0, $cntPeriksa, 'Pemeriksaan 2026-11-22 harus ikut ter-ROLLBACK');
    });

    // -----------------------------------------------------------------------
    // 6. Query Rekapitulasi Harian & Kandidat Pengarsipan (> 30 Hari)
    // -----------------------------------------------------------------------
    runTest('Query simulasi rekap harian dan kandidat arsip (> 30 hari dari CURDATE) akurat', function () use ($rootDir, $pdo): void {
        $helperPath = $rootDir . '/includes/layanan_data.php';
        assertTrue(is_file($helperPath), 'includes/layanan_data.php belum ada');
        require_once $helperPath;

        $rekap = fetchDailyRecapSimulation($pdo);
        assertTrue(($rekap['total_pemeriksaan'] ?? 0) >= 19, 'Total pemeriksaan harus >= 19');
        assertTrue(($rekap['total_imunisasi'] ?? 0) >= 28, 'Total imunisasi harus >= 28');
        assertTrue(($rekap['total_sisa_stok'] ?? 0) > 0, 'Total sisa stok harus > 0');

        $arsipList = fetchArchiveCandidates($pdo);
        assertTrue(count($arsipList) >= 19, 'Kandidat pengarsipan > 30 hari harus memuat riwayat lama');
        foreach ($arsipList as $row) {
            assertTrue((int) ($row['usia_hari'] ?? 0) > 30, 'Setiap kandidat arsip wajib berusia > 30 hari dari CURDATE()');
        }

        $rekapLog = fetchRekapHarianLog($pdo);
        assertTrue(count($rekapLog) >= 1, 'Tabel rekap_harian harus memuat minimal 1 log awal');

        $imunRecap = fetchMonthlyImmunizationRecap($pdo, '2026-08', 1);
        assertTrue(count($imunRecap) >= 1, 'sp_rekap_imunisasi_bulanan harus mengembalikan data imunisasi Posyandu 1 bulan 2026-08');
    });

    runTest('Stored Procedure sp_catat_layanan_posyandu mengurangi stok tepat 1 unit (tanpa pengurangan ganda)', function () use ($pdo, $testBatchOkId, $testBatchOkCode): void {
        $spBalitaId = 99704;
        $validNik = (string) $pdo->query('SELECT nik_ibu FROM warga LIMIT 1')->fetchColumn();
        $pdo->prepare('DELETE FROM imunisasi WHERE id_balita = ?')->execute([$spBalitaId]);
        $pdo->prepare('DELETE FROM pemeriksaan_balita WHERE id_balita = ?')->execute([$spBalitaId]);
        $pdo->prepare('DELETE FROM balita WHERE id_balita = ?')->execute([$spBalitaId]);

        try {
            $pdo->prepare('INSERT INTO balita (id_balita, nik_ibu, nama_balita, tgl_lahir, jk, berat_lahir, panjang_lahir) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$spBalitaId, $validNik, 'Balita Uji SP', '2026-05-15', 'P', '3.10', '49.0']);

            $stokSebelum = (int) $pdo->query("SELECT jumlah_sisa FROM stok_batch WHERE id_stok_batch = {$testBatchOkId}")->fetchColumn();

            $stmtSp = $pdo->prepare('CALL sp_catat_layanan_posyandu(?, ?, ?, ?, ?, ?, ?, ?, ?)');
            $stmtSp->execute([$spBalitaId, 1, 1, '7.80', '66.0', '42.0', 2, 1, $testBatchOkCode]);
            $stmtSp->closeCursor();

            $stokSesudah = (int) $pdo->query("SELECT jumlah_sisa FROM stok_batch WHERE id_stok_batch = {$testBatchOkId}")->fetchColumn();
            assertSame($stokSebelum - 1, $stokSesudah, 'sp_catat_layanan_posyandu + trigger hanya boleh mengurangi stok 1 unit');

            // Kembalikan stok batch uji ke angka semula agar test berikutnya konsisten
            $pdo->prepare('UPDATE stok_batch SET jumlah_sisa = ? WHERE id_stok_batch = ?')->execute([$stokSebelum, $testBatchOkId]);
        } finally {
            $pdo->prepare('DELETE FROM imunisasi WHERE id_balita = ?')->execute([$spBalitaId]);
            $pdo->prepare('DELETE FROM pemeriksaan_balita WHERE id_balita = ?')->execute([$spBalitaId]);
            $pdo->prepare('DELETE FROM balita WHERE id_balita = ?')->execute([$spBalitaId]);
        }
    });

    // -----------------------------------------------------------------------
    // 7. Uji Integrasi End-to-End HTTP (layanan.php & arsip.php HTML Polos Tanpa CSS)
    // -----------------------------------------------------------------------
    $server = null;
    try {
        $server = startBuiltInServer($rootDir);
        $baseUrl = $server['baseUrl'];

        runTest('Akses layanan.php dan arsip.php tanpa login me-redirect 302 ke index.php', function () use ($baseUrl): void {
            foreach (['/layanan.php', '/arsip.php'] as $path) {
                $res = httpRequest($baseUrl, $path);
                assertSame(302, $res['status'], "GET {$path} tanpa sesi harus redirect 302");
                assertContains('index.php', $res['headers']['location'] ?? '', "Redirect {$path} harus ke index.php");
            }
        });

        $cookie = loginAndGetSessionCookie($baseUrl, 'kader');

        runTest('HTTP /layanan.php menampilkan tabel stok_batch, sukses COMMIT menampilkan Z-Score, dan ROLLBACK saat stok = 0 tanpa CSS', function () use ($baseUrl, $cookie, $pdo, $testBalitaId, $testBatchOkCode, $testBatchZeroCode): void {
            $getRes = httpRequest($baseUrl, '/layanan.php', 'GET', [], $cookie);
            assertSame(200, $getRes['status'], 'GET /layanan.php harus 200');
            assertNoCss($getRes['body'], 'layanan.php');
            assertContains($testBatchOkCode, $getRes['body'], 'Tabel stok_batch harus menampilkan nomor_batch');
            assertContains('name="id_balita"', $getRes['body'], 'Form harus memuat select id_balita');

            $csrf = extractCsrfToken($getRes['body']);
            assertTrue($csrf !== '', 'Form layanan.php wajib memiliki CSRF token');

            // 1) POST COMMIT sukses via HTTP
            $commitRes = httpRequest($baseUrl, '/layanan.php', 'POST', [
                'csrf_token' => $csrf,
                'id_balita' => (string) $testBalitaId,
                'id_posyandu' => '1',
                'id_kader' => '1',
                'tgl_periksa' => '2026-11-25',
                'bb' => '8.80',
                'tb' => '68.2',
                'lk' => '43.5',
                'id_jenis_imunisasi' => '3',
                'dosis_ke' => '1',
                'nomor_batch' => $testBatchOkCode,
            ], $cookie);
            assertSame(200, $commitRes['status'], 'POST COMMIT layanan.php harus mengembalikan 200 beserta hasil Z-Score');
            assertNoCss($commitRes['body'], 'layanan.php hasil COMMIT');
            assertContains('Z-Score', $commitRes['body'], 'Hasil COMMIT wajib menampilkan Z-Score');
            assertContains('Normal', $commitRes['body'], 'Hasil COMMIT wajib menampilkan Status Gizi');

            // 2) POST ROLLBACK saat stok = 0 via HTTP
            $csrf2 = extractCsrfToken($commitRes['body']);
            $rollbackRes = httpRequest($baseUrl, '/layanan.php', 'POST', [
                'csrf_token' => $csrf2,
                'id_balita' => (string) $testBalitaId,
                'id_posyandu' => '1',
                'id_kader' => '1',
                'tgl_periksa' => '2026-11-26',
                'bb' => '8.80',
                'tb' => '68.4',
                'lk' => '43.6',
                'id_jenis_imunisasi' => '2',
                'dosis_ke' => '1',
                'nomor_batch' => $testBatchZeroCode,
            ], $cookie);
            assertSame(400, $rollbackRes['status'], 'POST dengan stok vaksin = 0 harus mengembalikan HTTP 400');
            assertNoCss($rollbackRes['body'], 'layanan.php hasil ROLLBACK');
            assertContains('Stok batch vaksin habis!', $rollbackRes['body'], 'Pesan error Stok batch vaksin habis! harus tampil');

            $cntRolledBack = (int) $pdo->query("SELECT COUNT(*) FROM pemeriksaan_balita WHERE id_balita = {$testBalitaId} AND tgl_periksa = '2026-11-26'")->fetchColumn();
            assertSame(0, $cntRolledBack, 'Pemeriksaan 2026-11-26 melalui HTTP wajib ter-ROLLBACK');
        });

        runTest('HTTP GET /arsip.php menampilkan simulasi rekap harian dan kandidat arsip > 30 hari dalam HTML polos tanpa CSS', function () use ($baseUrl, $cookie): void {
            $res = httpRequest($baseUrl, '/arsip.php', 'GET', [], $cookie);
            assertSame(200, $res['status'], 'GET /arsip.php harus 200');
            assertNoCss($res['body'], 'arsip.php');
            assertContains('Total Pemeriksaan', $res['body'], 'arsip.php harus menampilkan Total Pemeriksaan');
            assertContains('Total Imunisasi', $res['body'], 'arsip.php harus menampilkan Total Imunisasi');
            assertContains('Total Sisa Stok', $res['body'], 'arsip.php harus menampilkan Total Sisa Stok');
            assertContains('2026-09-02', $res['body'], 'arsip.php harus menampilkan kandidat riwayat pemeriksaan > 30 hari');
        });
    } finally {
        if ($server !== null) {
            stopBuiltInServer($server);
        }
    }
} finally {
    $cleanupTestData();
}

echo "\nRingkasan Test Step 3: {$passed} PASSED, {$failed} FAILED\n";
if ($failed > 0) {
    exit(1);
}
exit(0);
