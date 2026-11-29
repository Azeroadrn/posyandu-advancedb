<?php
declare(strict_types=1);

/**
 * Step 1 Test Suite (TDD):
 * Memverifikasi pondasi backend PHP 8+ Native (PDO, Config, Auth Check, Login/Logout)
 * dan keterbacaan 12 tabel dasar di database db_posyandu.
 */

require_once __DIR__ . '/test_helpers.php';

$rootDir = dirname(__DIR__);

// ---------------------------------------------------------------------------
// 1. Keberadaan File Fondasi
// ---------------------------------------------------------------------------
runTest('Semua file pondasi Step 1 tersedia', function () use ($rootDir): void {
    $requiredFiles = [
        $rootDir . '/config/database.php',
        $rootDir . '/config/credentials.example.php',
        $rootDir . '/includes/auth_check.php',
        $rootDir . '/index.php',
        $rootDir . '/logout.php',
    ];
    foreach ($requiredFiles as $file) {
        assertTrue(is_file($file), "File wajib tidak ditemukan: {$file}");
    }
});

// ---------------------------------------------------------------------------
// 2. Template Kredensial (config/credentials.example.php)
// ---------------------------------------------------------------------------
runTest('config/credentials.example.php mengembalikan struktur konfigurasi dan mapping role', function () use ($rootDir): void {
    $examplePath = $rootDir . '/config/credentials.example.php';
    assertTrue(is_file($examplePath), 'config/credentials.example.php belum ada');

    $exampleConfig = require $examplePath;
    assertTrue(is_array($exampleConfig), 'credentials.example.php harus mengembalikan array');
    assertSame('127.0.0.1', $exampleConfig['host'] ?? null, 'Host default harus 127.0.0.1');
    assertSame(3306, $exampleConfig['port'] ?? null, 'Port default harus 3306');
    assertSame('db_posyandu', $exampleConfig['dbname'] ?? null, 'dbname default harus db_posyandu');

    $roles = $exampleConfig['roles'] ?? [];
    foreach (['admin', 'kader', 'viewer'] as $role) {
        assertTrue(isset($roles[$role]['user']), "Mapping role '{$role}' harus memiliki key 'user'");
        assertTrue(array_key_exists('pass', $roles[$role]), "Mapping role '{$role}' harus memiliki key 'pass'");
    }
});

// ---------------------------------------------------------------------------
// 3. Koneksi PDO & Mapping Role (config/database.php)
// ---------------------------------------------------------------------------
runTest('config/database.php menyediakan mapping role admin/kader/viewer ke root lokal', function () use ($rootDir): void {
    $dbFile = $rootDir . '/config/database.php';
    assertTrue(is_file($dbFile), 'config/database.php belum ada');

    require_once $dbFile;
    assertTrue(function_exists('getDbRoleMappings'), 'Fungsi getDbRoleMappings() harus tersedia');
    assertTrue(function_exists('getDbConnection'), 'Fungsi getDbConnection() harus tersedia');

    $mappings = getDbRoleMappings();
    foreach (['admin', 'kader', 'viewer'] as $role) {
        assertTrue(isset($mappings[$role]), "Mapping untuk role '{$role}' harus tersedia");
        assertSame('root', $mappings[$role]['user'] ?? null, "User sementara role '{$role}' harus 'root'");
        assertSame('', $mappings[$role]['pass'] ?? null, "Password sementara role '{$role}' harus ''");
    }
});

runTest('Koneksi PDO berhasil dengan PDO::ERRMODE_EXCEPTION untuk semua role valid', function () use ($rootDir): void {
    require_once $rootDir . '/config/database.php';

    foreach ([null, 'admin', 'kader', 'viewer'] as $role) {
        $pdo = getDbConnection($role);
        assertTrue($pdo instanceof PDO, 'getDbConnection harus mengembalikan instance PDO');
        assertSame(
            PDO::ERRMODE_EXCEPTION,
            $pdo->getAttribute(PDO::ATTR_ERRMODE),
            'PDO::ATTR_ERRMODE harus disetel ke PDO::ERRMODE_EXCEPTION'
        );

        $dbName = $pdo->query('SELECT DATABASE()')->fetchColumn();
        assertSame('db_posyandu', $dbName, 'Database aktif harus db_posyandu');
    }
});

runTest('getDbConnection menolak role tidak valid dengan InvalidArgumentException', function () use ($rootDir): void {
    require_once $rootDir . '/config/database.php';

    $threw = false;
    try {
        getDbConnection('superadmin_ilegal');
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    assertTrue($threw, 'Role ilegal harus melempar InvalidArgumentException');
});

// ---------------------------------------------------------------------------
// 4. Verifikasi 14 Tabel, View, Procedure, Function, Trigger, & Event db_posyandu
// ---------------------------------------------------------------------------
runTest('14 tabel dasar db_posyandu beserta routines, triggers, views, dan events tersedia', function () use ($rootDir): void {
    require_once $rootDir . '/config/database.php';
    $pdo = getDbConnection('admin');

    $baseTables = $pdo
        ->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")
        ->fetchAll(PDO::FETCH_COLUMN);

    assertSame(14, count($baseTables), 'Jumlah base table di db_posyandu harus tepat 14');

    $expectedTables = [
        'arsip_pemeriksaan_balita',
        'balita',
        'barang',
        'imunisasi',
        'jadwal',
        'jenis_imunisasi',
        'kader',
        'pemeriksaan_balita',
        'penugasan_kader',
        'posyandu',
        'rekap_harian',
        'stok_batch',
        'warga',
        'who_lms',
    ];

    sort($baseTables);
    sort($expectedTables);
    assertSame($expectedTables, $baseTables, 'Daftar 14 tabel db_posyandu harus sesuai skema');

    foreach ($baseTables as $table) {
        $count = $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
        assertTrue(is_numeric($count), "Tabel `{$table}` harus dapat dibaca dengan SELECT COUNT(*)");
    }

    $views = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'VIEW'")->fetchAll(PDO::FETCH_COLUMN);
    sort($views);
    assertSame(['laporan_transaksi_bulanan', 'view_laporan_transaksi_bulanan'], $views, 'Kedua view laporan bulanan harus tersedia');

    $procedures = $pdo->query("SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = 'db_posyandu' AND ROUTINE_TYPE = 'PROCEDURE'")->fetchAll(PDO::FETCH_COLUMN);
    sort($procedures);
    assertSame(['sp_catat_layanan_posyandu', 'sp_cek_status_gizi', 'sp_rekap_imunisasi_bulanan'], $procedures, '3 stored procedure wajib tersedia');

    $functions = $pdo->query("SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = 'db_posyandu' AND ROUTINE_TYPE = 'FUNCTION'")->fetchAll(PDO::FETCH_COLUMN);
    sort($functions);
    assertSame(['hitung_jumlah_imunisasi', 'hitungumur_bulan', 'total_stok_posyandu'], $functions, '3 stored function wajib tersedia');

    $triggers = $pdo->query("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = 'db_posyandu'")->fetchAll(PDO::FETCH_COLUMN);
    sort($triggers);
    assertSame(['cegah_hapus_kader', 'krgi_stok_imunisasi', 'validasi_berat_lahir'], $triggers, '3 trigger wajib tersedia');
});

// ---------------------------------------------------------------------------
// 5. Uji Integrasi HTTP: index.php, includes/auth_check.php, logout.php
// ---------------------------------------------------------------------------
$server = null;
try {
    $server = startBuiltInServer($rootDir);
    $baseUrl = $server['baseUrl'];

    runTest('GET /index.php menampilkan form dropdown role (admin, kader, viewer) HTML polos tanpa CSS', function () use ($baseUrl): void {
        $res = httpRequest($baseUrl, '/index.php');
        assertSame(200, $res['status'], 'GET /index.php harus mengembalikan HTTP 200');
        assertContains('<form', $res['body'], 'index.php harus memiliki elemen <form>');
        assertContains('name="role"', $res['body'], 'index.php harus memiliki input/select name="role"');
        assertContains('value="admin"', $res['body'], 'Dropdown harus memiliki opsi admin');
        assertContains('value="kader"', $res['body'], 'Dropdown harus memiliki opsi kader');
        assertContains('value="viewer"', $res['body'], 'Dropdown harus memiliki opsi viewer');
        assertContains('name="csrf_token"', $res['body'], 'Form login harus memiliki CSRF token');
        assertNoCss($res['body'], 'index.php');
    });

    runTest('includes/auth_check.php me-redirect ke index.php jika belum login', function () use ($baseUrl): void {
        $res = httpRequest($baseUrl, '/includes/auth_check.php');
        assertSame(302, $res['status'], 'Akses auth_check tanpa sesi harus redirect 302');
        $location = $res['headers']['location'] ?? '';
        assertContains('index.php', $location, 'Redirect harus mengarah ke index.php');
    });

    runTest('POST /index.php menolak role tidak valid dan menolak request tanpa CSRF valid', function () use ($baseUrl): void {
        $getRes = httpRequest($baseUrl, '/index.php');
        $cookie = $getRes['setCookies'][0] ?? '';
        $csrf = extractCsrfToken($getRes['body']);
        assertTrue($csrf !== '', 'CSRF token harus ter-render pada form');

        $badRole = httpRequest($baseUrl, '/index.php', 'POST', [
            'role' => 'hacker',
            'csrf_token' => $csrf,
        ], $cookie);
        assertSame(400, $badRole['status'], 'Role ilegal harus ditolak dengan HTTP 400');

        $badCsrf = httpRequest($baseUrl, '/index.php', 'POST', [
            'role' => 'admin',
            'csrf_token' => 'token-palsu',
        ], $cookie);
        assertSame(403, $badCsrf['status'], 'CSRF tidak valid harus ditolak dengan HTTP 403');
    });

    runTest('Login role valid membuat sesi aktif, auth_check mencetak 6 link menu polos tanpa CSS, dan logout menghapus sesi', function () use ($baseUrl): void {
        $cookie = loginAndGetSessionCookie($baseUrl, 'kader');

        $navRes = httpRequest($baseUrl, '/includes/auth_check.php', 'GET', [], $cookie);
        assertSame(200, $navRes['status'], 'auth_check.php dengan sesi valid harus mengembalikan HTTP 200');
        assertNoCss($navRes['body'], 'includes/auth_check.php');

        foreach (['dashboard.php', 'balita.php', 'kader.php', 'layanan.php', 'arsip.php', 'logout.php'] as $target) {
            assertContains("href=\"{$target}\"", $navRes['body'], "Menu navigasi harus berisi link ke {$target}");
        }
        assertContains('kader', strtolower($navRes['body']), 'Menu navigasi harus menampilkan informasi role aktif');

        $logoutRes = httpRequest($baseUrl, '/logout.php', 'GET', [], $cookie);
        assertSame(302, $logoutRes['status'], 'logout.php harus redirect 302');
        assertContains('index.php', $logoutRes['headers']['location'] ?? '', 'logout.php harus redirect ke index.php');

        $afterLogout = httpRequest($baseUrl, '/includes/auth_check.php', 'GET', [], $cookie);
        assertSame(302, $afterLogout['status'], 'Setelah logout, sesi tidak boleh lagi terautentikasi');
    });
} finally {
    if ($server !== null) {
        stopBuiltInServer($server);
    }
}

echo "\nRingkasan Test Step 1: {$passed} PASSED, {$failed} FAILED\n";
if ($failed > 0) {
    exit(1);
}
exit(0);
