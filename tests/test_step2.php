<?php
declare(strict_types=1);

/**
 * Step 2 Test Suite (TDD):
 * Menguji modul Dashboard (view_laporan_transaksi_bulanan & sisa stok per posyandu),
 * Master Data Balita (JOIN warga, TIMESTAMPDIFF umur bulan, validasi berat_lahir 0.5-6.5 kg,
 * prepared statement & try-catch PDOException), dan Master Data Kader (daftar & tangkap
 * PDOException foreign key constraint saat hapus), baik di level fungsi/PDO maupun HTTP HTML polos.
 */

require_once __DIR__ . '/test_helpers.php';

$rootDir = dirname(__DIR__);
require_once $rootDir . '/config/database.php';
$pdo = getDbConnection('admin');

// ---------------------------------------------------------------------------
// 1. Keberadaan File Step 2 & Pemanggilan Wajib config/database.php + includes/auth_check.php
// ---------------------------------------------------------------------------
runTest('File dashboard.php, balita.php, kader.php, dan includes/master_data.php tersedia serta memanggil auth_check & database', function () use ($rootDir): void {
    $pages = [
        'dashboard.php' => $rootDir . '/dashboard.php',
        'balita.php' => $rootDir . '/balita.php',
        'kader.php' => $rootDir . '/kader.php',
    ];
    foreach ($pages as $name => $path) {
        assertTrue(is_file($path), "File {$name} belum tersedia");
        $src = (string) file_get_contents($path);
        assertContains('includes/auth_check.php', $src, "{$name} wajib memanggil includes/auth_check.php");
        assertContains('config/database.php', $src, "{$name} wajib memanggil config/database.php");
    }
    assertTrue(is_file($rootDir . '/includes/master_data.php'), 'File includes/master_data.php belum tersedia');
});

// ---------------------------------------------------------------------------
// 2. Uji Query & Domain Logic: view_laporan_transaksi_bulanan, stok posyandu, balita, kader
// ---------------------------------------------------------------------------
runTest('Query view_laporan_transaksi_bulanan dan total sisa stok per posyandu mengembalikan data akurat', function () use ($rootDir, $pdo): void {
    $helperPath = $rootDir . '/includes/master_data.php';
    assertTrue(is_file($helperPath), 'includes/master_data.php belum ada');
    require_once $helperPath;

    $laporan = fetchMonthlyTransactionReport($pdo);
    assertTrue(count($laporan) > 0, 'view_laporan_transaksi_bulanan harus mengembalikan baris data');
    $first = $laporan[0];
    foreach (['bulan', 'nama_posyandu', 'jumlah_pemeriksaan', 'rata_rata_bb', 'rata_rata_tb'] as $col) {
        assertTrue(array_key_exists($col, $first), "Kolom '{$col}' harus ada pada hasil view_laporan_transaksi_bulanan");
    }

    $stokList = fetchStockSummaryPerPosyandu($pdo);
    assertTrue(count($stokList) > 0, 'Query sisa stok per posyandu harus mengembalikan data');
    $byName = [];
    foreach ($stokList as $row) {
        assertTrue(isset($row['nama_posyandu']), 'Kolom nama_posyandu harus ada');
        assertTrue(array_key_exists('total_sisa_stok', $row), 'Kolom total_sisa_stok harus ada');
        $byName[$row['nama_posyandu']] = (int) $row['total_sisa_stok'];
    }
    assertSame(291, $byName['Posyandu Melati'] ?? null, 'Total sisa stok Posyandu Melati harus 291');
    assertSame(114, $byName['Posyandu Mawar'] ?? null, 'Total sisa stok Posyandu Mawar harus 114');
    assertSame(68, $byName['Posyandu Anggrek'] ?? null, 'Total sisa stok Posyandu Anggrek harus 68');
});

runTest('Query daftar balita mengembalikan nama_ibu (JOIN warga), umur_bulan (hitungumur_bulan), dan jumlah_imunisasi', function () use ($rootDir, $pdo): void {
    $helperPath = $rootDir . '/includes/master_data.php';
    assertTrue(is_file($helperPath), 'includes/master_data.php belum ada');
    require_once $helperPath;

    $balitaList = fetchBalitaWithMotherAndAge($pdo);
    assertTrue(count($balitaList) >= 10, 'Daftar balita harus memuat minimal 10 data awal');
    $first = $balitaList[0];
    foreach (['id_balita', 'nik_ibu', 'nama_ibu', 'nama_balita', 'tgl_lahir', 'umur_bulan', 'jumlah_imunisasi', 'jk', 'berat_lahir', 'panjang_lahir'] as $col) {
        assertTrue(array_key_exists($col, $first), "Kolom '{$col}' harus ada pada query daftar balita");
    }
    assertTrue(is_numeric($first['umur_bulan']) && (int) $first['umur_bulan'] >= 0, 'umur_bulan harus berupa angka non-negatif');
    assertTrue(is_numeric($first['jumlah_imunisasi']) && (int) $first['jumlah_imunisasi'] >= 0, 'jumlah_imunisasi harus berupa angka non-negatif');
});

runTest('Validasi berat_lahir (1.00 - 6.00 kg) dan Trigger validasi_berat_lahir menolak nilai di luar rentang', function () use ($rootDir, $pdo): void {
    $helperPath = $rootDir . '/includes/master_data.php';
    assertTrue(is_file($helperPath), 'includes/master_data.php belum ada');
    require_once $helperPath;

    $validNik = (string) $pdo->query('SELECT nik_ibu FROM warga LIMIT 1')->fetchColumn();
    $baseInput = [
        'id_balita' => '99991',
        'nik_ibu' => $validNik,
        'nama_balita' => 'Bayi Uji Batas',
        'tgl_lahir' => '2026-05-01',
        'jk' => 'L',
        'berat_lahir' => '3.20',
        'panjang_lahir' => '49.5',
    ];

    $low = validateBalitaInput(array_merge($baseInput, ['berat_lahir' => '0.99']));
    assertSame(false, $low['valid'], 'berat_lahir 0.99 kg harus ditolak');

    $high = validateBalitaInput(array_merge($baseInput, ['berat_lahir' => '6.01']));
    assertSame(false, $high['valid'], 'berat_lahir 6.01 kg harus ditolak');

    $minEdge = validateBalitaInput(array_merge($baseInput, ['berat_lahir' => '1.00']));
    assertSame(true, $minEdge['valid'], 'berat_lahir 1.00 kg harus diterima');

    $maxEdge = validateBalitaInput(array_merge($baseInput, ['berat_lahir' => '6.00']));
    assertSame(true, $maxEdge['valid'], 'berat_lahir 6.00 kg harus diterima');

    // Verifikasi langsung trigger validasi_berat_lahir di database
    $caughtTrigger = false;
    try {
        $pdo->prepare('INSERT INTO balita (id_balita, nik_ibu, nama_balita, tgl_lahir, jk, berat_lahir, panjang_lahir) VALUES (99992, ?, ?, ?, ?, ?, ?)')
            ->execute([$validNik, 'Uji Trigger Berat', '2026-05-01', 'L', 0.80, 48.0]);
    } catch (PDOException $e) {
        $caughtTrigger = (string) $e->getCode() === '45000';
    } finally {
        $pdo->exec('DELETE FROM balita WHERE id_balita = 99992');
    }
    assertTrue($caughtTrigger, 'Trigger validasi_berat_lahir wajib menolak berat_lahir < 1.00 kg dengan SQLSTATE 45000');
});

runTest('Query daftar kader dan penghapusan kader terikat melempar PDOException (Trigger cegah_hapus_kader / FK)', function () use ($rootDir, $pdo): void {
    $helperPath = $rootDir . '/includes/master_data.php';
    assertTrue(is_file($helperPath), 'includes/master_data.php belum ada');
    require_once $helperPath;

    $kaders = fetchAllKader($pdo);
    assertTrue(count($kaders) >= 10, 'Daftar kader harus memuat minimal 10 data awal');

    $caughtConstraintError = false;
    try {
        deleteKaderById($pdo, 1);
    } catch (PDOException $e) {
        $code = (string) $e->getCode();
        $caughtConstraintError = in_array($code, ['45000', '23000'], true)
            || str_contains(strtolower($e->getMessage()), 'penugasan');
    }
    assertTrue($caughtConstraintError, 'Menghapus kader yang masih memiliki penugasan harus memicu PDOException dari trigger/FK');
});

// ---------------------------------------------------------------------------
// 3. Uji Integrasi End-to-End HTTP (HTML Polos Tanpa CSS, Auth Guard, Form & Error Handling)
// ---------------------------------------------------------------------------
$server = null;
$testBalitaId = 99887;
$testKaderId = 99888;

try {
    $server = startBuiltInServer($rootDir);
    $baseUrl = $server['baseUrl'];

    runTest('Akses dashboard.php, balita.php, dan kader.php tanpa sesi login me-redirect ke index.php', function () use ($baseUrl): void {
        foreach (['/dashboard.php', '/balita.php', '/kader.php'] as $path) {
            $res = httpRequest($baseUrl, $path);
            assertSame(302, $res['status'], "GET {$path} tanpa login harus redirect 302");
            assertContains('index.php', $res['headers']['location'] ?? '', "Redirect {$path} harus ke index.php");
        }
    });

    $cookie = loginAndGetSessionCookie($baseUrl, 'admin');

    runTest('HTTP GET /dashboard.php menampilkan role aktif, tabel view_laporan_transaksi_bulanan, dan sisa stok posyandu tanpa CSS', function () use ($baseUrl, $cookie): void {
        $res = httpRequest($baseUrl, '/dashboard.php', 'GET', [], $cookie);
        assertSame(200, $res['status'], 'GET /dashboard.php harus 200');
        assertNoCss($res['body'], 'dashboard.php');
        assertContains('admin', strtolower($res['body']), 'dashboard.php harus menampilkan role aktif');
        assertContains('Posyandu Melati', $res['body'], 'dashboard.php harus memuat nama posyandu');
        assertContains('291', $res['body'], 'dashboard.php harus menampilkan total sisa stok 291 untuk Posyandu Melati');
        assertContains('href="balita.php"', $res['body'], 'dashboard.php harus memuat navigasi dari auth_check.php');
    });

    runTest('HTTP /balita.php menampilkan daftar balita + form, menolak berat_lahir tidak valid & duplikat ID, serta menyimpan data valid', function () use ($baseUrl, $cookie, $pdo, $testBalitaId): void {
        $pdo->prepare('DELETE FROM balita WHERE id_balita = ?')->execute([$testBalitaId]);

        $getRes = httpRequest($baseUrl, '/balita.php', 'GET', [], $cookie);
        assertSame(200, $getRes['status'], 'GET /balita.php harus 200');
        assertNoCss($getRes['body'], 'balita.php');
        assertContains('Raka Pratama', $getRes['body'], 'balita.php harus menampilkan data balita');
        assertContains('<select name="nik_ibu"', $getRes['body'], 'balita.php harus memiliki dropdown nik_ibu');

        $csrf = extractCsrfToken($getRes['body']);
        assertTrue($csrf !== '', 'Form balita.php harus memiliki CSRF token');
        $validNik = (string) $pdo->query('SELECT nik_ibu FROM warga LIMIT 1')->fetchColumn();

        $invalidWeightRes = httpRequest($baseUrl, '/balita.php', 'POST', [
            'csrf_token' => $csrf,
            'id_balita' => (string) $testBalitaId,
            'nik_ibu' => $validNik,
            'nama_balita' => 'Balita Invalid Berat',
            'tgl_lahir' => '2026-04-10',
            'jk' => 'P',
            'berat_lahir' => '8.00',
            'panjang_lahir' => '48.0',
        ], $cookie);
        assertSame(400, $invalidWeightRes['status'], 'Input berat_lahir > 6.00 kg harus mengembalikan HTTP 400');
        assertContains('1.00', $invalidWeightRes['body'], 'Pesan validasi berat_lahir 1.00 - 6.00 kg harus tampil');

        $validRes = httpRequest($baseUrl, '/balita.php', 'POST', [
            'csrf_token' => $csrf,
            'id_balita' => (string) $testBalitaId,
            'nik_ibu' => $validNik,
            'nama_balita' => 'Balita Test Step2',
            'tgl_lahir' => '2026-04-10',
            'jk' => 'P',
            'berat_lahir' => '3.15',
            'panjang_lahir' => '49.0',
        ], $cookie);
        assertTrue(in_array($validRes['status'], [200, 302], true), 'Tambah balita valid harus berhasil');

        $checkStmt = $pdo->prepare('SELECT nama_balita FROM balita WHERE id_balita = ?');
        $checkStmt->execute([$testBalitaId]);
        assertSame('Balita Test Step2', $checkStmt->fetchColumn(), 'Data balita baru harus tersimpan di tabel balita');

        $getRes2 = httpRequest($baseUrl, '/balita.php', 'GET', [], $cookie);
        $csrf2 = extractCsrfToken($getRes2['body']);
        $dupRes = httpRequest($baseUrl, '/balita.php', 'POST', [
            'csrf_token' => $csrf2,
            'id_balita' => '1',
            'nik_ibu' => $validNik,
            'nama_balita' => 'Balita Duplikat PK',
            'tgl_lahir' => '2026-04-10',
            'jk' => 'L',
            'berat_lahir' => '3.10',
            'panjang_lahir' => '48.5',
        ], $cookie);
        assertSame(400, $dupRes['status'], 'Duplikat PK pada balita.php harus ditangani try-catch PDOException (HTTP 400)');
        assertNoCss($dupRes['body'], 'balita.php error view');
    });

    runTest('HTTP /kader.php menampilkan tombol Hapus per baris, menangkap PDOException FK constraint, dan menghapus kader bebas ikatan', function () use ($baseUrl, $cookie, $pdo, $testKaderId): void {
        $pdo->prepare('DELETE FROM kader WHERE id_kader = ?')->execute([$testKaderId]);
        $pdo->prepare('INSERT INTO kader (id_kader, nama_kader, jabatan_kader) VALUES (?, ?, ?)')
            ->execute([$testKaderId, 'Kader Sementara Uji', 'Relawan']);

        $getRes = httpRequest($baseUrl, '/kader.php', 'GET', [], $cookie);
        assertSame(200, $getRes['status'], 'GET /kader.php harus 200');
        assertNoCss($getRes['body'], 'kader.php');
        assertContains('Siti Aminah', $getRes['body'], 'kader.php harus menampilkan daftar kader');
        assertContains('>Hapus</button>', $getRes['body'], 'kader.php harus menampilkan tombol Hapus');

        $csrf = extractCsrfToken($getRes['body']);
        assertTrue($csrf !== '', 'Form hapus pada kader.php harus memiliki CSRF token');

        $fkRes = httpRequest($baseUrl, '/kader.php', 'POST', [
            'csrf_token' => $csrf,
            'id_kader' => '1',
        ], $cookie);
        assertSame(400, $fkRes['status'], 'Gagal hapus karena FK constraint harus mengembalikan HTTP 400 (tanpa fatal 500)');
        $lowerBody = strtolower($fkRes['body']);
        assertTrue(
            str_contains($lowerBody, 'foreign key')
            && (str_contains($lowerBody, 'penugasan_kader') || str_contains($lowerBody, 'pemeriksaan_balita')),
            'Pesan error pada kader.php harus memperlihatkan informasi foreign key constraint (penugasan_kader / pemeriksaan_balita)'
        );
        assertNoCss($fkRes['body'], 'kader.php FK error view');

        $csrf2 = extractCsrfToken($fkRes['body']);
        $delOkRes = httpRequest($baseUrl, '/kader.php', 'POST', [
            'csrf_token' => $csrf2,
            'id_kader' => (string) $testKaderId,
        ], $cookie);
        assertTrue(in_array($delOkRes['status'], [200, 302], true), 'Hapus kader tanpa ikatan FK harus berhasil');

        $checkKader = $pdo->prepare('SELECT COUNT(*) FROM kader WHERE id_kader = ?');
        $checkKader->execute([$testKaderId]);
        assertSame(0, (int) $checkKader->fetchColumn(), 'Kader sementara harus sudah terhapus dari database');
    });
} finally {
    $pdo->prepare('DELETE FROM balita WHERE id_balita = ?')->execute([$testBalitaId]);
    $pdo->prepare('DELETE FROM kader WHERE id_kader = ?')->execute([$testKaderId]);
    if ($server !== null) {
        stopBuiltInServer($server);
    }
}

echo "\nRingkasan Test Step 2: {$passed} PASSED, {$failed} FAILED\n";
if ($failed > 0) {
    exit(1);
}
exit(0);
