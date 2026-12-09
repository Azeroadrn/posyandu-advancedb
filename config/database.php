<?php
declare(strict_types=1);

/**
 * Konfigurasi Koneksi MariaDB (PDO) untuk Sistem Informasi Posyandu.
 *
 * Membaca override dari `config/credentials.php` jika file tersebut ada; jika tidak,
 * menggunakan default lokal XAMPP (127.0.0.1:3306, dbname 'db_posyandu') dengan
 * mapping $_SESSION['role'] ('admin', 'kader', 'viewer') sementara ke user 'root'.
 */

const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'db_posyandu';
const DB_CHARSET = 'utf8mb4';

/**
 * Memuat konfigurasi database (override dari config/credentials.php jika tersedia).
 *
 * @return array{
 *     host: string,
 *     port: int,
 *     dbname: string,
 *     charset: string,
 *     roles: array<string, array{user: string, pass: string}>
 * }
 */
function getDbConfig(): array
{
    $defaults = [
        'host' => DB_HOST,
        'port' => DB_PORT,
        'dbname' => DB_NAME,
        'charset' => DB_CHARSET,
        'roles' => [
            'admin' => [
                'user' => 'root', // Siap diganti ke user RBAC MariaDB, mis. 'posyandu_admin'
                'pass' => '',
            ],
            'kader' => [
                'user' => 'root', // Siap diganti ke user RBAC MariaDB, mis. 'posyandu_kader'
                'pass' => '',
            ],
            'viewer' => [
                'user' => 'root', // Siap diganti ke user RBAC MariaDB, mis. 'posyandu_viewer'
                'pass' => '',
            ],
        ],
    ];

    $credentialsPath = __DIR__ . '/credentials.php';
    if (is_file($credentialsPath)) {
        $custom = require $credentialsPath;
        if (is_array($custom)) {
            $defaults['host'] = (string) ($custom['host'] ?? $defaults['host']);
            $defaults['port'] = (int) ($custom['port'] ?? $defaults['port']);
            $defaults['dbname'] = (string) ($custom['dbname'] ?? $defaults['dbname']);
            $defaults['charset'] = (string) ($custom['charset'] ?? $defaults['charset']);
            if (isset($custom['roles']) && is_array($custom['roles'])) {
                $defaults['roles'] = array_replace_recursive($defaults['roles'], $custom['roles']);
            }
        }
    }

    return $defaults;
}

/**
 * Mengembalikan mapping kredensial MariaDB per role sesi.
 *
 * @return array<string, array{user: string, pass: string}>
 */
function getDbRoleMappings(): array
{
    return getDbConfig()['roles'];
}

/**
 * Membuka atau mengambil koneksi PDO sesuai role sesi aktif.
 *
 * @param string|null $role Role eksplisit; jika null akan membaca $_SESSION['role'] (default 'viewer').
 * @throws InvalidArgumentException Jika role tidak ada di whitelist mapping.
 * @throws PDOException Jika koneksi ke MariaDB gagal.
 */
function getDbConnection(?string $role = null): PDO
{
    static $connections = [];

    $config = getDbConfig();
    $mappings = $config['roles'];
    $activeRole = $role ?? ($_SESSION['role'] ?? 'viewer');

    if (!is_string($activeRole) || !array_key_exists($activeRole, $mappings)) {
        throw new InvalidArgumentException('Role database tidak valid.');
    }

    if (isset($connections[$activeRole])) {
        return $connections[$activeRole];
    }

    $creds = $mappings[$activeRole];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $config['host'],
        $config['port'],
        $config['dbname'],
        $config['charset']
    );

    $options = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];

    $connections[$activeRole] = new PDO($dsn, $creds['user'], $creds['pass'], $options);

    return $connections[$activeRole];
}

// Instansiasi default $pdo agar file yang meng-include config/database.php dapat langsung memakainya.
// Catatan: saat RBAC user MariaDB diaktifkan nanti, pastikan includes/auth_check.php di-include lebih dulu agar $_SESSION['role'] sudah terisi.
$pdo = getDbConnection();
