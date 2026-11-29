<?php
declare(strict_types=1);

/**
 * Template Konfigurasi Kredensial Database MariaDB (Contoh).
 *
 * Salin file ini menjadi `config/credentials.php` dan sesuaikan kredensialnya.
 * File `config/credentials.php` dan `config/database.php` diabaikan oleh Git (.gitignore) demi keamanan.
 * `config/database.php` akan otomatis membaca `config/credentials.php` jika tersedia.
 *
 * Catatan RBAC:
 * Saat ini seluruh role ('admin', 'kader', 'viewer') diarahkan ke 'root' lokal
 * agar aplikasi langsung berjalan di lingkungan development XAMPP.
 * Untuk produksi, buat user MariaDB terpisah dengan hak akses minimal per role
 * (mis. posyandu_admin, posyandu_kader, posyandu_viewer) lalu ubah mapping di bawah.
 */

return [
    'host' => '127.0.0.1',
    'port' => 3306,
    'dbname' => 'db_posyandu',
    'charset' => 'utf8mb4',
    'roles' => [
        'admin' => [
            'user' => 'root', // Ganti ke 'posyandu_admin' saat RBAC aktif
            'pass' => '',     // Isi password user RBAC admin
        ],
        'kader' => [
            'user' => 'root', // Ganti ke 'posyandu_kader' saat RBAC aktif
            'pass' => '',     // Isi password user RBAC kader
        ],
        'viewer' => [
            'user' => 'root', // Ganti ke 'posyandu_viewer' saat RBAC aktif
            'pass' => '',     // Isi password user RBAC viewer
        ],
    ],
];
