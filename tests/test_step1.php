<?php
declare(strict_types=1);

/**
 * Step 1 Test Suite (TDD):
 * Memverifikasi pondasi backend PHP 8+ Native (PDO, Config, Auth Check, Login/Logout)
 * dan keterbacaan 12 tabel dasar di database db_posyandu.
 */

$rootDir = dirname(__DIR__);
$passed = 0;
$failed = 0;
$failures = [];

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        $expStr = var_export($expected, true);
        $actStr = var_export($actual, true);
        throw new RuntimeException("{$message} (expected {$expStr}, got {$actStr})");
    }
}

function assertContains(string $needle, string $haystack, string $message): void
{
    if (!str_contains($haystack, $needle)) {
        throw new RuntimeException("{$message} (missing '{$needle}')");
    }
}

function assertNoCss(string $html, string $context): void
{
    assertTrue(
        stripos($html, '<style') === false,
        "{$context}: tidak boleh mengandung tag <style>"
    );
    assertTrue(
        preg_match('/\sstyle\s*=/i', $html) !== 1,
        "{$context}: tidak boleh mengandung atribut inline style="
    );
    assertTrue(
        preg_match('/<link[^>]+rel=["\']?stylesheet/i', $html) !== 1,
        "{$context}: tidak boleh mengandung link stylesheet CSS"
    );
}

function runTest(string $name, callable $fn): void
{
    global $passed, $failed, $failures;
    try {
        $fn();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        $failures[] = "{$name}: {$e->getMessage()}";
        echo "[FAIL] {$name} -> {$e->getMessage()}\n";
    }
}

/**
 * Jalankan request HTTP ke PHP built-in server lokal untuk uji integrasi end-to-end.
 *
 * @return array{status: int, headers: array<string, string>, setCookies: list<string>, body: string}
 */
function httpRequest(
    string $baseUrl,
    string $path,
    string $method = 'GET',
    array $postData = [],
    string $cookieHeader = ''
): array {
    $headers = [];
    if ($cookieHeader !== '') {
        $headers[] = "Cookie: {$cookieHeader}";
    }

    $content = '';
    if ($method === 'POST') {
        $content = http_build_query($postData);
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        $headers[] = 'Content-Length: ' . strlen($content);
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $content,
            'follow_location' => 0,
            'ignore_errors' => true,
            'timeout' => 5,
        ],
    ]);

    $body = @file_get_contents($baseUrl . $path, false, $context);
    if ($body === false) {
        throw new RuntimeException("Gagal melakukan HTTP {$method} ke {$baseUrl}{$path}");
    }

    $rawHeaders = $http_response_header ?? [];
    $status = 0;
    $parsedHeaders = [];
    $setCookies = [];

    foreach ($rawHeaders as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
            continue;
        }
        $parts = explode(':', $line, 2);
        if (count($parts) === 2) {
            $key = strtolower(trim($parts[0]));
            $val = trim($parts[1]);
            $parsedHeaders[$key] = $val;
            if ($key === 'set-cookie') {
                $cookiePair = explode(';', $val, 2)[0];
                $setCookies[] = trim($cookiePair);
            }
        }
    }

    return [
        'status' => $status,
        'headers' => $parsedHeaders,
        'setCookies' => $setCookies,
        'body' => $body,
    ];
}

function startBuiltInServer(string $docRoot): array
{
    $socket = @stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
    if ($socket === false) {
        throw new RuntimeException("Tidak dapat membuka port lokal: {$errstr}");
    }
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    [, $port] = explode(':', $name);

    $cmd = sprintf('php -S 127.0.0.1:%s -t %s', $port, escapeshellarg($docRoot));
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $proc = proc_open($cmd, $descriptors, $pipes, $docRoot);
    if (!is_resource($proc)) {
        throw new RuntimeException('Gagal menjalankan PHP built-in server');
    }

    $baseUrl = "http://127.0.0.1:{$port}";
    $ready = false;
    for ($i = 0; $i < 30; $i++) {
        usleep(100_000);
        $conn = @fsockopen('127.0.0.1', (int) $port, $e1, $e2, 0.2);
        if (is_resource($conn)) {
            fclose($conn);
            $ready = true;
            break;
        }
    }

    if (!$ready) {
        proc_terminate($proc);
        proc_close($proc);
        throw new RuntimeException('PHP built-in server timeout saat startup');
    }

    return ['proc' => $proc, 'pipes' => $pipes, 'baseUrl' => $baseUrl];
}

function stopBuiltInServer(array $server): void
{
    foreach ($server['pipes'] as $pipe) {
        if (is_resource($pipe)) {
            fclose($pipe);
        }
    }
    proc_terminate($server['proc']);
    proc_close($server['proc']);
}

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
// 4. Verifikasi 12 Tabel db_posyandu Terbaca
// ---------------------------------------------------------------------------
runTest('12 tabel dasar db_posyandu terbaca dan dapat di-query melalui PDO', function () use ($rootDir): void {
    require_once $rootDir . '/config/database.php';
    $pdo = getDbConnection('admin');

    $baseTables = $pdo
        ->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")
        ->fetchAll(PDO::FETCH_COLUMN);

    assertSame(12, count($baseTables), 'Jumlah base table di db_posyandu harus tepat 12');

    $expectedTables = [
        'balita',
        'barang',
        'imunisasi',
        'jadwal',
        'jenis_imunisasi',
        'kader',
        'pemeriksaan_balita',
        'penugasan_kader',
        'posyandu',
        'stok_batch',
        'warga',
        'who_lms',
    ];

    sort($baseTables);
    sort($expectedTables);
    assertSame($expectedTables, $baseTables, 'Daftar 12 tabel db_posyandu harus sesuai skema');

    foreach ($baseTables as $table) {
        $count = $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
        assertTrue(is_numeric($count), "Tabel `{$table}` harus dapat dibaca dengan SELECT COUNT(*)");
    }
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

        preg_match('/name="csrf_token"\s+value="([^"]+)"/', $getRes['body'], $m);
        $csrf = $m[1] ?? '';
        assertTrue($csrf !== '', 'CSRF token harus ter-render pada form');

        // Role ilegal dengan CSRF valid -> harus ditolak (400)
        $badRole = httpRequest($baseUrl, '/index.php', 'POST', [
            'role' => 'hacker',
            'csrf_token' => $csrf,
        ], $cookie);
        assertSame(400, $badRole['status'], 'Role ilegal harus ditolak dengan HTTP 400');

        // Role valid dengan CSRF salah -> harus ditolak (403)
        $badCsrf = httpRequest($baseUrl, '/index.php', 'POST', [
            'role' => 'admin',
            'csrf_token' => 'token-palsu',
        ], $cookie);
        assertSame(403, $badCsrf['status'], 'CSRF tidak valid harus ditolak dengan HTTP 403');
    });

    runTest('Login role valid membuat sesi aktif, auth_check mencetak 6 link menu polos tanpa CSS, dan logout menghapus sesi', function () use ($baseUrl): void {
        $getRes = httpRequest($baseUrl, '/index.php');
        $cookie = $getRes['setCookies'][0] ?? '';
        preg_match('/name="csrf_token"\s+value="([^"]+)"/', $getRes['body'], $m);
        $csrf = $m[1] ?? '';

        $loginRes = httpRequest($baseUrl, '/index.php', 'POST', [
            'role' => 'kader',
            'csrf_token' => $csrf,
        ], $cookie);

        // Bisa 200 (jika dashboard.php belum ada) atau 302 -> dashboard.php
        assertTrue(in_array($loginRes['status'], [200, 302], true), 'Login valid harus sukses (200 atau 302)');
        if (!empty($loginRes['setCookies'])) {
            $cookie = $loginRes['setCookies'][0];
        }

        // Akses auth_check.php dengan sesi aktif -> 200 dan tampil 6 link menu
        $navRes = httpRequest($baseUrl, '/includes/auth_check.php', 'GET', [], $cookie);
        assertSame(200, $navRes['status'], 'auth_check.php dengan sesi valid harus mengembalikan HTTP 200');
        assertNoCss($navRes['body'], 'includes/auth_check.php');

        foreach (['dashboard.php', 'balita.php', 'kader.php', 'layanan.php', 'arsip.php', 'logout.php'] as $target) {
            assertContains("href=\"{$target}\"", $navRes['body'], "Menu navigasi harus berisi link ke {$target}");
        }
        assertContains('kader', strtolower($navRes['body']), 'Menu navigasi harus menampilkan informasi role aktif');

        // Logout -> redirect ke index.php dan sesi terhapus
        $logoutRes = httpRequest($baseUrl, '/logout.php', 'GET', [], $cookie);
        assertSame(302, $logoutRes['status'], 'logout.php harus redirect 302');
        assertContains('index.php', $logoutRes['headers']['location'] ?? '', 'logout.php harus redirect ke index.php');

        // Setelah logout, auth_check.php harus kembali menolak (redirect 302 ke index.php)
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
