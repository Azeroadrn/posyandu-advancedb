<?php
declare(strict_types=1);

/**
 * Helper Bersama untuk Test Suite TDD (Asersi & HTTP Built-in Server).
 */

$passed = 0;
$failed = 0;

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
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] {$name} -> {$e->getMessage()}\n";
    }
}

/**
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
        throw new RuntimeException("Gagal HTTP {$method} {$baseUrl}{$path}");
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
                $setCookies[] = trim(explode(';', $val, 2)[0]);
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
        throw new RuntimeException("Gagal membuka port lokal: {$errstr}");
    }
    $name = stream_socket_get_name($socket, false);
    fclose($socket);
    [, $port] = explode(':', $name);

    $cmd = sprintf('%s -S 127.0.0.1:%s -t %s', escapeshellarg(PHP_BINARY), $port, escapeshellarg($docRoot));
    $nullTarget = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['file', $nullTarget, 'w'],
        2 => ['file', $nullTarget, 'w'],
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
        throw new RuntimeException('Server lokal timeout saat startup');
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

function extractCsrfToken(string $html): string
{
    if (preg_match('/name="csrf_token"\s+value="([^"]+)"/', $html, $m)) {
        return $m[1];
    }
    return '';
}

function loginAndGetSessionCookie(string $baseUrl, string $role = 'admin'): string
{
    $getRes = httpRequest($baseUrl, '/index.php');
    $cookie = $getRes['setCookies'][0] ?? '';
    $csrf = extractCsrfToken($getRes['body']);
    assertTrue($csrf !== '', 'CSRF token pada index.php tidak ditemukan');

    $postRes = httpRequest($baseUrl, '/index.php', 'POST', [
        'role' => $role,
        'csrf_token' => $csrf,
    ], $cookie);
    assertTrue(in_array($postRes['status'], [200, 302], true), 'Login ke index.php gagal');

    if (!empty($postRes['setCookies'])) {
        return $postRes['setCookies'][0];
    }
    return $cookie;
}
