# *nama-website*, Sistem Informasi Pelayanan Balita & Manajemen Stok Vaksin Terpadu

[![PHP Version](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![Database](https://img.shields.io/badge/MariaDB-10.4%2B-003545?style=flat-square&logo=mariadb&logoColor=white)](https://mariadb.org/)
[![UI Framework](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=flat-square&logo=bootstrap&logoColor=white)](https://getbootstrap.com/)

Aplikasi web berbasis **PHP Native (PDO)** dan **MariaDB** untuk mendigitalisasi pencatatan tumbuh kembang balita, layanan imunisasi, serta pengendalian logistik stok vaksin berbasis *batch* pada tingkat kelurahan (**Kelurahan Sukamaju**).

Proyek ini disusun sebagai **Tugas Akhir (UAS) Mata Kuliah Basis Data Lanjut** — Program Studi S1 Sains Data, Fakultas Ilmu Komputer, **UPN "Veteran" Jakarta**.

---

## Fitur Utama & Konsep Basis Data Lanjut

1. **Skema Relasional Ternormalisasi (3NF):** Menggunakan 14 tabel basis data yang terdiri dari 11 tabel operasional (`posyandu`, `warga`, `balita`, `kader`, `jadwal`, `penugasan_kader`, `pemeriksaan_balita`, `jenis_imunisasi`, `imunisasi`, `barang`, `stok_batch`), 1 tabel standar antropometri WHO (`who_lms`), serta 2 tabel otomasi rekap & arsip (`rekap_harian`, `arsip_pemeriksaan_balita`).
2. **Transaksi Atomik (ACID) & Stored Procedures:** Pencatatan pemeriksaan fisik dan imunisasi dieksekusi dalam blok transaksi (`BEGIN ... COMMIT / ROLLBACK`) serta didukung *Stored Procedures* (`sp_catat_layanan_posyandu`, `sp_cek_status_gizi`, `sp_rekap_imunisasi_bulanan`). Jika sisa kuota pada `stok_batch` habis (`0`) atau melanggar *constraint*, transaksi otomatis dibatalkan (*rollback*).
3. **Triggers, Stored Functions, & Scheduled Events:**
   * **Triggers:** `validasi_berat_lahir` (validasi rentang berat lahir `1.00 - 6.00 kg`), `krgi_stok_imunisasi` (pengurangan otomatis sisa stok batch saat imunisasi tercatat), dan `cegah_hapus_kader` (proteksi penghapusan kader yang memiliki penugasan).
   * **Stored Functions:** `hitungumur_bulan`, `hitung_jumlah_imunisasi`, dan `total_stok_posyandu`.
   * **Scheduled Events:** `rekap_harian` (agregasi kunjungan harian otomatis) dan `arsip_dataold` (pemindahan riwayat pemeriksaan `> 30` hari ke `arsip_pemeriksaan_balita`).
4. **Evaluasi Status Gizi (Z-Score WHO):** Menghitung skor Z-Score **BB/U** balita secara dinamis berdasarkan parameter `median` dan `sd` pada tabel referensi `who_lms`.
5. **Analitik & Pelaporan:** Menggunakan view `view_laporan_transaksi_bulanan` dan `laporan_transaksi_bulanan` untuk ringkasan kunjungan bulanan per posyandu.
6. **Simulasi Multi-Role (RBAC):** Pemisahan hak akses sesi antara **Admin**, **Kader Posyandu**, dan **Viewer Kelurahan**.

---

## Panduan Instalasi & Menjalankan Proyek di Lokal (XAMPP)

Ikuti langkah-langkah berikut secara berurutan agar aplikasi berjalan lancar di komputer masing-masing:

### Langkah 1: Persiapan Aplikasi
Pastikan komputer Anda sudah terinstal:
* **XAMPP** (versi PHP 8.0 ke atas)
* **Git** (cek dengan mengetik `git --version` di terminal/CMD)
* **VS Code** atau browser modern

---

### Langkah 2: Clone Repositori ke Folder `htdocs` XAMPP
1. Buka **Terminal / Command Prompt / PowerShell**.
2. Arahkan direktori ke folder `htdocs` di dalam instalasi XAMPP Anda (sesuaikan drive instalasi XAMPP Anda, umumnya di `C:\xampp\htdocs` atau `D:\Documents\XAMPP\htdocs`):
   ```bash
   cd C:\xampp\htdocs
   ```
3. Jalankan perintah `git clone` untuk mengunduh proyek dari GitHub:
   ```bash
   git clone https://github.com/Azeroadrn/posyandu-advancedb.git
   ```
4. Masuk ke folder proyek yang baru terunduh:
   ```bash
   cd posyandu-advancedb
   ```

---

### Langkah 3: Menyalakan Apache & MySQL di XAMPP
1. Buka aplikasi **XAMPP Control Panel**.
2. Klik tombol **Start** pada baris **Apache** dan **MySQL** hingga keduanya berubah status menjadi hijau.

---

### Langkah 4: Import Database (`db_posyandu`)
1. Buka browser dan akses **phpMyAdmin**:
   ```text
   http://localhost/phpmyadmin
   ```
2. Pada panel sebelah kiri, klik **New** (Baru).
3. Isi kolom *Database name* dengan nama **`db_posyandu`**, lalu klik **Create** (Buat).
4. Pastikan database `db_posyandu` sudah terpilih (aktif), lalu klik tab **Import** (Impor) di menu bagian atas.
5. Klik **Choose File** (Pilih File), cari file `.sql` di dalam folder proyek `posyandu-advancedb` (cek di folder `sql/` atau direktori utama proyek).
6. Gulir ke bawah dan klik **Import** (Go) hingga muncul notifikasi hijau *"Import has been successfully finished"*.

---

### Langkah 5: Konfigurasi Koneksi Database PHP
File `config/database.php` sengaja tidak diunggah ke GitHub (diabaikan oleh `.gitignore`) agar pengaturan password XAMPP lokal tiap anggota tidak saling menimpa saat melakukan `git pull`.

1. Buka folder `config/` di dalam proyek `posyandu-advancedb`.
2. Salin (*copy-paste*) file **`credentials.example.php`** dan ubah nama salinannya menjadi **`database.php`** (atau jalankan lewat terminal):
   ```bash
   copy config\credentials.example.php config\database.php
   ```
3. Buka `config/database.php` dan pastikan pengaturannya sesuai dengan XAMPP lokal Anda (bawaan standar XAMPP menggunakan user `root` dan password kosong `''`):
   ```php
   $host = '127.0.0.1';
   $port = '3306';
   $dbname = 'db_posyandu';
   $username = 'root';
   $password = '';
   ```

---

### Langkah 6: Jalankan Website di Browser
Buka browser Anda dan akses alamat berikut:
```text
http://localhost/posyandu-advancedb/
```

---

## Panduan Kolaborasi Git 

Setiap kali ingin mengambil pembaruan kode terbaru dari rekan tim atau mengirim perubahan kode Anda ke GitHub, ikuti alur aman berikut di terminal VS Code:

1. **Mengambil update terbaru dari GitHub (`git pull`):**
   ```bash
   git pull origin main
   ```
   *(Catatan: Jika terdapat pembaruan struktur database di folder `sql/`, silakan import ulang database `db_posyandu` di phpMyAdmin).*

2. **Mengunggah perubahan kode Anda ke GitHub (`git push`):**
   ```bash
   git status
   git add .
   git commit -m "feat: deskripsi singkat perubahan yang dikerjakan"
   git push origin main
   ```

---

## Troubleshooting Umum (Jika Terjadi Error)

| Masalah / Pesan Error | Penyebab | Solusi |
| :--- | :--- | :--- |
| **`SQLSTATE[HY000] [2002] No connection could be made`** | Modul MySQL di XAMPP belum dinyalakan. | Buka XAMPP Control Panel dan klik **Start** pada **MySQL**. |
| **`SQLSTATE[HY000] [1049] Unknown database 'db_posyandu'`** | Database `db_posyandu` belum dibuat di phpMyAdmin. | Buat database bernama `db_posyandu` di phpMyAdmin lalu import file `.sql`. |
| **`Failed to open stream: No such file or directory (config/database.php)`** | Belum menyalin file contoh konfigurasi. | Salin `config/credentials.example.php` menjadi `config/database.php`. |
| **Port 3306 / 80 Bentrok di XAMPP** | Ada aplikasi lain (MySQL Service / Skype / IIS) yang memakai port sama. | Ubah port di `my.ini` / `httpd.conf` XAMPP dan sesuaikan angka `$port` di `config/database.php`. |

---

## Peran Simulasi Pengujian (Login Aplikasi)

| Peran Sesi | Hak Akses Utama |
| :--- | :--- |
| **Admin** (`admin`) | Akses penuh seluruh modul master data, transaksi pelayanan, dan rekap arsip. |
| **Kader** (`kader`) | Input pemeriksaan fisik balita, pencatatan imunisasi, dan pemantauan stok vaksin. |
| **Viewer** (`viewer`) | Mode *Read-Only* untuk melihat dashboard analitik dan laporan transaksi bulanan. |

---

## Tim Pengembang (Kelompok 7 — Kelas A)

* **Anggota 1** — *Database Design, Normalization (3NF), RBAC, & Backend Integration*
* **Anggota 2** — *ERD Modeling, Stored Procedures, & Atomic Transactions*
* **Anggota 3** — *Triggers, Functions, & Master Data Modules*
* **Anggota 4** — *Dashboard Analytics, ACID Testing, & Journal Report*