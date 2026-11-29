# 🏥 Pengembangan Basis Data dan Aplikasi Dashboard Posyandu Terintegrasi dengan Optimasi Query, Transaksi, dan Otomatisasi Arsip

[![PHP Version](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net/)
[![Database](https://img.shields.io/badge/MariaDB-10.4%2B-003545?style=flat-square&logo=mariadb&logoColor=white)](https://mariadb.org/)
[![UI Framework](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=flat-square&logo=bootstrap&logoColor=white)](https://getbootstrap.com/)

Repositori ini berisi kode sumber aplikasi web **Dashboard Posyandu Terintegrasi** berbasis **PHP Native (PDO)** dan **MariaDB** (`db_posyandu`). Sistem ini dirancang untuk mendigitalisasi pencatatan pelayanan kesehatan balita, imunisasi, dan pengelolaan stok vaksin multi-posyandu dengan menitikberatkan pada penerapan mekanisme **Basis Data Lanjut** secara langsung di sisi DBMS.

---

## 🎯 Arsitektur & Fitur Utama Basis Data

1. **Skema Relasional Ternormalisasi (3NF):**
   Terdiri dari **11 tabel operasional** (`posyandu`, `warga`, `balita`, `kader`, `jadwal`, `penugasan_kader`, `pemeriksaan_balita`, `jenis_imunisasi`, `imunisasi`, `barang`, `stok_batch`) serta **1 tabel standar referensi antropometri WHO (`who_lms`)**[cite: 4].
2. **Optimasi Query & Pelaporan Analitik:**
   - Penerapan *indexing* (`idx_tgl_periksa`) untuk mempercepat pencarian riwayat pemeriksaan berdasarkan rentang tanggal.
   - Penggunaan *Common Table Expression* (CTE) dan `view_laporan_transaksi_bulanan` untuk agregasi cakupan pelayanan, rata-rata pertumbuhan balita, dan frekuensi distribusi vaksin per posyandu.
3. **Manajemen Transaksi Atomik (ACID):**
   - Pencatatan layanan pemeriksaan fisik (`pemeriksaan_balita`) dan penyuntikan vaksin (`imunisasi`) dibungkus dalam satu transaksi atomik (`BEGIN ... COMMIT / ROLLBACK`).
   - Jika kuota `stok_batch` habis (`jumlah_sisa = 0`) atau melanggar *constraint*, transaksi otomatis dibatalkan (*rollback*) guna mencegah inkonsistensi data.
4. **Otomasi Bisnis & Kalkulasi Status Gizi (Trigger, Procedure, & Function):**
   - **Trigger:** Validasi batas wajar berat lahir balita (`validasi_berat_lahir`), perlindungan data kader aktif (`cegah_hapus_kader`), dan pemotongan kuota stok vaksin otomatis per *batch* (`krgi_stok_imunisasi`).
   - **Stored Procedure & Function:** Kalkulasi usia balita dalam satuan bulan (`hitung_umur_bulan`), agregasi sisa stok posyandu (`total_stok_posyandu`), serta evaluasi status gizi **Z-Score (BB/U)** berdasarkan standar `who_lms` (`sp_cek_status_gizi`)[cite: 4].
5. **Kontrol Hak Akses (RBAC) & Otomatisasi Arsip:**
   - Pemisahan hak akses pengguna tingkat database (`GRANT` & `REVOKE`) untuk peran **Admin**, **Kader**, dan **Viewer**.
   - Prosedur rekapitulasi harian dan pengarsipan otomatis data pemeriksaan yang berusia lebih dari 30 hari (`> 30 hari`) ke tabel arsip agar kinerja tabel operasional utama tetap ringan.

---

## 📂 Struktur Direktori

```text
posyandu-advancedb/
├── config/
│   └── credentials.example.php   # Template konfigurasi koneksi PDO
├── includes/
│   ├── auth_check.php            # Validasi sesi login multi-role
│   ├── header.php                # Template navigasi & layout antarmuka
│   └── footer.php                # Template footer & komponen grafik
├── sql/
│   └── db_posyandu.sql           # Dump struktur tabel, data awal, & view
├── tests/
│   └── test_core.php             # Skrip pengujian koneksi & kueri database
├── index.php                     # Halaman login simulasi multi-role
├── dashboard.php                 # Dashboard ringkasan, View bulanan, & grafik
├── balita.php                    # Manajemen data balita & uji validasi berat lahir
├── kader.php                     # Manajemen data kader & uji integritas relasi
├── layanan.php                   # Form transaksi pelayanan atomik & Z-Score WHO
├── arsip.php                     # Rekap harian & pengarsipan data lama (> 30 hari)
├── logout.php                    # Penghancur sesi pengguna
├── .gitignore                    # Pengecualian file konfigurasi lokal
└── README.md                     # Dokumentasi repositori
```

---

## 🛠️ Panduan Instalasi Lokal (XAMPP)

1. **Clone Repositori**
   Masuk ke direktori `htdocs` XAMPP Anda, lalu jalankan:
   ```bash
   git clone [https://github.com/Azeroadrn/posyandu-advancedb.git](https://github.com/Azeroadrn/posyandu-advancedb.git)
   cd posyandu-advancedb
   ```

2. **Persiapan Database (`db_posyandu`)**
   - Buka **XAMPP Control Panel**, aktifkan modul **Apache** dan **MySQL**.
   - Akses `http://localhost/phpmyadmin`, buat database baru bernama **`db_posyandu`**.
   - Pilih database `db_posyandu`, buka tab **Import**, lalu impor file `sql/db_posyandu.sql`.

3. **Konfigurasi Koneksi PHP**
   Salin file templat kredensial menjadi file konfigurasi aktif:
   ```bash
   cp config/credentials.example.php config/database.php
   ```
   Sesuaikan pengaturan koneksi MariaDB lokal Anda di dalam `config/database.php` (default XAMPP: host `127.0.0.1`, port `3306`, user `root`, password kosong `""`).

4. **Akses Aplikasi**
   Buka browser dan kunjungi:
   ```text
   http://localhost/posyandu-advancedb/
   ```

---

## 🔐 Akun Simulasi Pengujian (Multi-Role)

| Peran Operasional | Role Sesi | Hak Akses Utama |
| :--- | :--- | :--- |
| **Admin Posyandu** | `admin` | Akses penuh (`SELECT, INSERT, UPDATE, DELETE`) serta eksekusi prosedur rekap & arsip. |
| **Kader Posyandu** | `kader` | Pencatatan kunjungan pemeriksaan, imunisasi, dan pemantauan stok vaksin (tanpa hak hapus). |
| **Viewer Kelurahan** | `viewer` | Mode *Read-Only* (`SELECT`) untuk pemantauan dashboard dan laporan transaksi bulanan. |

---

## 👥 Tim Pengembang (Kelompok 7 — Kelas A)

Disusun untuk memenuhi tugas akhir mata kuliah **Basis Data Lanjut** (Dosen Pengampu: *Nindy Irzavika, S.Si., M.T.*), Program Studi S1 Sains Data, Fakultas Ilmu Komputer, **UPN "Veteran" Jakarta**:

| Nama Mahasiswa | NIM | Fokus Kontribusi |
| :--- | :--- | :--- |
| **Anggota 1** | `2510514033` | Normalisasi 3NF, Implementasi RBAC (`GRANT`/`REVOKE`), & Pengembangan Backend PHP |
| **Anggota 2** | `2510514xxx` | Perancangan Skema Relasional, DDL/DML, & Optimasi Query (CTE/Index) |
| **Anggota 3** | `2510514xxx` | Pemodelan ERD, Stored Procedure, Trigger, & Stored Function |
| **Anggota 4** | `2510514xxx` | Manajemen Transaksi ACID, Event Scheduler/Arsip, & Penyusunan Laporan Jurnal |
