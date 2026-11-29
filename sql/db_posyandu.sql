-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Nov 29, 2026 at 03:38 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET FOREIGN_KEY_CHECKS = 0;
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_posyandu`
--
CREATE DATABASE IF NOT EXISTS `db_posyandu` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `db_posyandu`;

DELIMITER $$
--
-- Procedures
--
DROP PROCEDURE IF EXISTS `sp_catat_layanan_posyandu`$$
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_catat_layanan_posyandu` (IN `p_id_balita` INT, IN `p_id_posyandu` INT, IN `p_id_kader` INT, IN `p_bb` DECIMAL(5,2), IN `p_tb` DECIMAL(5,2), IN `p_lk` DECIMAL(5,2), IN `p_id_jenis_imunisasi` INT, IN `p_dosis_ke` INT, IN `p_nomor_batch` VARCHAR(30))   BEGIN
DECLARE v_id_pemeriksaan INT;
DECLARE v_id_imunisasi INT;
DECLARE v_sisa_stok INT;
DECLARE EXIT HANDLER FOR SQLEXCEPTION
BEGIN
ROLLBACK;
RESIGNAL;
END;

START TRANSACTION;

SELECT COALESCE(MAX(id_pemeriksaan), 0) + 1 INTO v_id_pemeriksaan FROM pemeriksaan_balita FOR UPDATE;
INSERT INTO pemeriksaan_balita (id_pemeriksaan, id_balita, id_posyandu, id_kader, tgl_periksa, bb, tb, lk)
VALUES (v_id_pemeriksaan, p_id_balita, p_id_posyandu, p_id_kader, CURDATE(), p_bb, p_tb, p_lk);

IF p_id_jenis_imunisasi IS NOT NULL AND p_nomor_batch IS NOT NULL THEN
SELECT jumlah_sisa INTO v_sisa_stok
FROM stok_batch
WHERE nomor_batch = p_nomor_batch
ORDER BY (id_posyandu = p_id_posyandu) DESC, id_stok_batch ASC
LIMIT 1
FOR UPDATE;

IF v_sisa_stok IS NULL OR v_sisa_stok <= 0 THEN
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'Stok batch vaksin habis!';
END IF;

SELECT COALESCE(MAX(id_imunisasi), 0) + 1 INTO v_id_imunisasi FROM imunisasi FOR UPDATE;
-- Pengurangan jumlah_sisa pada stok_batch dilakukan otomatis oleh trigger AFTER INSERT `krgi_stok_imunisasi`
INSERT INTO imunisasi (id_imunisasi, id_balita, id_jenis_imunisasi, tgl_imunisasi, dosis_ke, nomor_batch)
VALUES (v_id_imunisasi, p_id_balita, p_id_jenis_imunisasi, CURDATE(), p_dosis_ke, p_nomor_batch);
END IF;

COMMIT;
END$$

DROP PROCEDURE IF EXISTS `sp_cek_status_gizi`$$
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_cek_status_gizi` (IN `p_id_balita` INT)   BEGIN
DECLARE v_nama VARCHAR(100);
DECLARE v_usia INT;
DECLARE v_jk CHAR(1);
DECLARE v_bb DECIMAL(5,2);
DECLARE v_median DECIMAL(5,2);
DECLARE v_sd DECIMAL(5,2);
DECLARE v_zscore DECIMAL(5,2);
DECLARE v_status VARCHAR(50);

SELECT nama_balita, TIMESTAMPDIFF(MONTH, tgl_lahir, CURDATE()), jk
INTO v_nama, v_usia, v_jk
FROM balita WHERE id_balita = p_id_balita;

SELECT bb INTO v_bb
FROM pemeriksaan_balita WHERE id_balita = p_id_balita
ORDER BY tgl_periksa DESC, id_pemeriksaan DESC LIMIT 1;

SELECT median, sd INTO v_median, v_sd
FROM who_lms
WHERE parameter = 'BB/U' AND usia_bulan = v_usia AND jenis_kelamin = v_jk
LIMIT 1;

IF v_median IS NOT NULL AND v_bb IS NOT NULL THEN
SET v_zscore = (v_bb - v_median) / v_sd;
IF v_zscore < -3 THEN SET v_status = 'Gizi Buruk (Severely Underweight)';
ELSEIF v_zscore < -2 THEN SET v_status = 'Gizi Kurang (Underweight)';
ELSEIF v_zscore > 2 THEN SET v_status = 'Risiko Gizi Lebih';
ELSE SET v_status = 'Gizi Baik (Normal)';
END IF;

SELECT p_id_balita AS id_balita, v_nama AS nama_balita,
v_usia AS usia_bulan, v_bb AS berat_badan,
ROUND(v_zscore, 2) AS z_score, v_status AS status_gizi;
ELSE
SELECT 'Data pemeriksaan atau referensi usia pada tabel who_lms belum tersedia' AS pesan;
END IF;
END$$

DROP PROCEDURE IF EXISTS `sp_rekap_imunisasi_bulanan`$$
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_rekap_imunisasi_bulanan` (IN `p_bulan` VARCHAR(7), IN `p_id_posyandu` INT)   BEGIN
SELECT i.tgl_imunisasi, b.nama_balita, w.nama_ibu, ji.nama_vaksin,
ji.kategori, i.dosis_ke, i.nomor_batch
FROM imunisasi i
JOIN balita b ON i.id_balita = b.id_balita
JOIN warga w ON b.nik_ibu = w.nik_ibu
JOIN jenis_imunisasi ji ON i.id_jenis_imunisasi = ji.id_jenis_imunisasi
WHERE DATE_FORMAT(i.tgl_imunisasi, '%Y-%m') = p_bulan
AND w.id_posyandu = p_id_posyandu
ORDER BY i.tgl_imunisasi ASC, b.nama_balita ASC;
END$$

--
-- Functions
--
DROP FUNCTION IF EXISTS `hitungumur_bulan`$$
CREATE DEFINER=`root`@`localhost` FUNCTION `hitungumur_bulan` (`p_id_balita` INT) RETURNS INT(11) READS SQL DATA begin
declare umur int;
select timestampdiff(month, tgl_lahir, curdate())
into umur from balita
where id_balita = p_id_balita;
return umur;
end$$

DROP FUNCTION IF EXISTS `hitung_jumlah_imunisasi`$$
CREATE DEFINER=`root`@`localhost` FUNCTION `hitung_jumlah_imunisasi` (`p_id_balita` INT) RETURNS INT(11) READS SQL DATA begin
declare jumlah int;
select count(*)
into jumlah from imunisasi 
where id_balita = p_id_balita;
return jumlah;
end$$

DROP FUNCTION IF EXISTS `total_stok_posyandu`$$
CREATE DEFINER=`root`@`localhost` FUNCTION `total_stok_posyandu` (`p_id_posyandu` INT) RETURNS INT(11) READS SQL DATA begin
declare total int;
select coalesce(sum(jumlah_sisa), 0)
into total from stok_batch
where id_posyandu = p_id_posyandu;
return total;
end$$

DELIMITER ;

-- --------------------------------------------------------
-- Drop existing views & tables safely before recreation
-- --------------------------------------------------------
DROP VIEW IF EXISTS `laporan_transaksi_bulanan`;
DROP VIEW IF EXISTS `view_laporan_transaksi_bulanan`;
DROP TABLE IF EXISTS `arsip_pemeriksaan_balita`;
DROP TABLE IF EXISTS `imunisasi`;
DROP TABLE IF EXISTS `pemeriksaan_balita`;
DROP TABLE IF EXISTS `penugasan_kader`;
DROP TABLE IF EXISTS `stok_batch`;
DROP TABLE IF EXISTS `jadwal`;
DROP TABLE IF EXISTS `balita`;
DROP TABLE IF EXISTS `barang`;
DROP TABLE IF EXISTS `jenis_imunisasi`;
DROP TABLE IF EXISTS `kader`;
DROP TABLE IF EXISTS `rekap_harian`;
DROP TABLE IF EXISTS `warga`;
DROP TABLE IF EXISTS `who_lms`;
DROP TABLE IF EXISTS `posyandu`;

-- --------------------------------------------------------

--
-- Table structure for table `arsip_pemeriksaan_balita`
--

DROP TABLE IF EXISTS `arsip_pemeriksaan_balita`;
CREATE TABLE `arsip_pemeriksaan_balita` (
  `id_pemeriksaan` int(11) NOT NULL,
  `id_balita` int(11) NOT NULL,
  `id_posyandu` int(11) NOT NULL,
  `id_kader` int(11) NOT NULL,
  `tgl_periksa` date NOT NULL,
  `bb` decimal(4,1) NOT NULL CHECK (`bb` between 0.5 and 30),
  `tb` decimal(4,1) NOT NULL,
  `lk` decimal(4,1) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `balita`
--

DROP TABLE IF EXISTS `balita`;
CREATE TABLE `balita` (
  `id_balita` int(11) NOT NULL,
  `nik_ibu` varchar(16) NOT NULL,
  `nama_balita` varchar(100) NOT NULL,
  `tgl_lahir` date NOT NULL,
  `jk` char(1) NOT NULL,
  `berat_lahir` decimal(4,2) DEFAULT NULL,
  `panjang_lahir` decimal(4,1) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `balita`
--

INSERT INTO `balita` (`id_balita`, `nik_ibu`, `nama_balita`, `tgl_lahir`, `jk`, `berat_lahir`, `panjang_lahir`) VALUES
(1, '3175014501900001', 'Raka Pratama', '2025-03-10', 'L', 3.20, 49.0),
(2, '3175014501900001', 'Alya Putri', '2026-06-05', 'P', 3.00, 48.5),
(3, '3175015203910002', 'Nabila Kirana', '2025-08-20', 'P', 3.10, 49.0),
(4, '3175014807920003', 'Dimas Saputra', '2024-11-15', 'L', 3.40, 50.0),
(5, '3175016009930004', 'Kirana Dewi', '2026-01-12', 'P', 2.90, 48.0),
(6, '3175015511940005', 'Fajar Ramadhan', '2025-05-30', 'L', 3.30, 49.5),
(7, '3175014204950006', 'Salsa Aulia', '2026-03-03', 'P', 3.10, 49.0),
(8, '3175015906960007', 'Bima Mahendra', '2024-09-09', 'L', 3.50, 50.5),
(9, '3175014312970008', 'Zahra Nabilah', '2025-10-01', 'P', 3.00, 48.5),
(10, '3175015203910002', 'Arka Wijaya', '2026-08-14', 'L', 3.20, 49.0);

--
-- Triggers `balita`
--
DROP TRIGGER IF EXISTS `validasi_berat_lahir`;
DELIMITER $$
CREATE TRIGGER `validasi_berat_lahir` BEFORE INSERT ON `balita` FOR EACH ROW BEGIN
IF NEW.berat_lahir < 1.00 OR NEW.berat_lahir > 6.00 THEN
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'Berat lahir balita harus berada dalam rentang 1.00-6.00 kg!';
END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `barang`
--

DROP TABLE IF EXISTS `barang`;
CREATE TABLE `barang` (
  `id_barang` int(11) NOT NULL,
  `nama_barang` varchar(100) NOT NULL,
  `jenis` varchar(30) NOT NULL,
  `satuan` varchar(20) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `barang`
--

INSERT INTO `barang` (`id_barang`, `nama_barang`, `jenis`, `satuan`) VALUES
(1, 'Vaksin Hepatitis B', 'vaksin', 'vial'),
(2, 'Vaksin BCG', 'vaksin', 'vial'),
(3, 'Vaksin Polio', 'vaksin', 'vial'),
(4, 'Vaksin DPT-HB-Hib', 'vaksin', 'vial'),
(5, 'Vaksin Campak', 'vaksin', 'vial'),
(6, 'Vitamin A', 'suplemen', 'kapsul'),
(7, 'PMT Biskuit', 'PMT', 'bungkus'),
(8, 'Vaksin Rotavirus', 'vaksin', 'vial'),
(9, 'Tablet Tambah Darah', 'suplemen', 'tablet'),
(10, 'Vaksin IPV', 'vaksin', 'vial');

-- --------------------------------------------------------

--
-- Table structure for table `imunisasi`
--

DROP TABLE IF EXISTS `imunisasi`;
CREATE TABLE `imunisasi` (
  `id_imunisasi` int(11) NOT NULL,
  `id_balita` int(11) NOT NULL,
  `id_jenis_imunisasi` int(11) NOT NULL,
  `tgl_imunisasi` date NOT NULL,
  `dosis_ke` int(11) NOT NULL,
  `nomor_batch` varchar(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `imunisasi`
--

INSERT INTO `imunisasi` (`id_imunisasi`, `id_balita`, `id_jenis_imunisasi`, `tgl_imunisasi`, `dosis_ke`, `nomor_batch`) VALUES
(1, 1, 1, '2025-03-11', 1, 'HB-2601'),
(2, 1, 2, '2025-04-08', 1, 'BCG-2601'),
(3, 1, 3, '2025-04-08', 1, 'OPV-2602'),
(4, 1, 4, '2025-05-13', 1, 'DPT-2601'),
(5, 1, 4, '2025-06-10', 2, 'DPT-2601'),
(6, 1, 5, '2025-12-10', 1, 'MR-2601'),
(7, 2, 1, '2026-06-06', 1, 'HB-2601'),
(8, 2, 2, '2026-07-01', 1, 'BCG-2601'),
(9, 2, 3, '2026-07-01', 1, 'OPV-2602'),
(10, 2, 3, '2026-08-05', 2, 'OPV-2602'),
(11, 3, 1, '2025-08-21', 1, 'HB-2601'),
(12, 3, 2, '2025-09-17', 1, 'BCG-2601'),
(13, 3, 4, '2025-10-22', 1, 'DPT-2601'),
(14, 3, 5, '2026-05-20', 1, 'MR-2601'),
(15, 4, 1, '2024-11-16', 1, 'HB-2602'),
(16, 4, 2, '2024-12-11', 1, 'BCG-2602'),
(17, 4, 4, '2025-01-15', 1, 'DPT-2602'),
(18, 4, 4, '2025-02-12', 2, 'DPT-2602'),
(19, 5, 1, '2026-01-13', 1, 'HB-2602'),
(20, 5, 2, '2026-02-10', 1, 'BCG-2602'),
(21, 6, 1, '2025-05-31', 1, 'HB-2602'),
(22, 6, 3, '2025-07-01', 1, 'OPV-2604'),
(23, 7, 1, '2026-03-04', 1, 'HB-2603'),
(24, 7, 2, '2026-04-01', 1, 'BCG-2603'),
(25, 8, 1, '2024-09-10', 1, 'HB-2603'),
(26, 8, 5, '2025-06-10', 1, 'MR-2603'),
(27, 9, 1, '2025-10-02', 1, 'HB-2603'),
(28, 9, 3, '2025-11-05', 1, 'OPV-2603'),
(31, 5, 1, '2026-11-24', 2, 'HB-2601');

--
-- Triggers `imunisasi`
--
DROP TRIGGER IF EXISTS `krgi_stok_imunisasi`;
DELIMITER $$
CREATE TRIGGER `krgi_stok_imunisasi` AFTER INSERT ON `imunisasi` FOR EACH ROW BEGIN
UPDATE stok_batch
SET jumlah_sisa = jumlah_sisa - 1
WHERE nomor_batch = NEW.nomor_batch;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `jadwal`
--

DROP TABLE IF EXISTS `jadwal`;
CREATE TABLE `jadwal` (
  `id_jadwal` int(11) NOT NULL,
  `id_posyandu` int(11) NOT NULL,
  `tgl_jadwal` date NOT NULL,
  `keterangan` varchar(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `jadwal`
--

INSERT INTO `jadwal` (`id_jadwal`, `id_posyandu`, `tgl_jadwal`, `keterangan`) VALUES
(1, 1, '2026-09-02', 'Penimbangan dan imunisasi rutin'),
(2, 1, '2026-10-07', 'Penimbangan dan imunisasi rutin'),
(3, 2, '2026-09-09', 'Penimbangan dan imunisasi rutin'),
(4, 2, '2026-10-14', 'Penimbangan dan imunisasi rutin'),
(5, 3, '2026-09-16', 'Penimbangan dan imunisasi rutin'),
(6, 3, '2026-10-21', 'Penimbangan dan imunisasi rutin'),
(7, 4, '2026-09-23', 'Penimbangan rutin'),
(8, 5, '2026-10-28', 'Imunisasi dan pembagian vitamin A'),
(9, 1, '2026-11-04', 'Penimbangan dan imunisasi rutin'),
(10, 2, '2026-11-11', 'Penimbangan dan imunisasi rutin');

-- --------------------------------------------------------

--
-- Table structure for table `jenis_imunisasi`
--

DROP TABLE IF EXISTS `jenis_imunisasi`;
CREATE TABLE `jenis_imunisasi` (
  `id_jenis_imunisasi` int(11) NOT NULL,
  `nama_vaksin` varchar(50) NOT NULL,
  `usia_target_bulan` int(11) NOT NULL,
  `jumlah_dosis` int(11) NOT NULL,
  `interval_min_hari` int(11) NOT NULL DEFAULT 0,
  `kategori` varchar(20) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `jenis_imunisasi`
--

INSERT INTO `jenis_imunisasi` (`id_jenis_imunisasi`, `nama_vaksin`, `usia_target_bulan`, `jumlah_dosis`, `interval_min_hari`, `kategori`) VALUES
(1, 'Hepatitis B', 0, 1, 0, 'Dasar'),
(2, 'BCG', 1, 1, 0, 'Dasar'),
(3, 'Polio', 1, 4, 28, 'Dasar'),
(4, 'DPT-HB-Hib', 2, 3, 28, 'Dasar'),
(5, 'Campak', 9, 1, 0, 'Dasar'),
(6, 'Polio Suntik (IPV)', 4, 1, 0, 'Dasar'),
(7, 'Rotavirus', 2, 3, 28, 'Tambahan'),
(8, 'PCV', 2, 3, 28, 'Tambahan'),
(9, 'Campak Rubella Lanjutan', 18, 1, 0, 'Lanjutan'),
(10, 'DPT-HB-Hib Lanjutan', 18, 1, 0, 'Lanjutan');

-- --------------------------------------------------------

--
-- Table structure for table `kader`
--

DROP TABLE IF EXISTS `kader`;
CREATE TABLE `kader` (
  `id_kader` int(11) NOT NULL,
  `nama_kader` varchar(100) NOT NULL,
  `jabatan_kader` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `kader`
--

INSERT INTO `kader` (`id_kader`, `nama_kader`, `jabatan_kader`) VALUES
(1, 'Siti Aminah', 'Ketua'),
(2, 'Rina Susanti', 'Anggota'),
(3, 'Dewi Kartika', 'Anggota'),
(4, 'Ani Rahmawati', 'Sekretaris'),
(5, 'Yuli Hartati', 'Bendahara'),
(6, 'Lilis Suryani', 'Anggota'),
(7, 'Tuti Handayani', 'Anggota'),
(8, 'Mega Sari', 'Anggota'),
(9, 'Nova Lestari', 'Sekretaris'),
(10, 'Wati Kusuma', 'Anggota');

--
-- Triggers `kader`
--
DROP TRIGGER IF EXISTS `cegah_hapus_kader`;
DELIMITER $$
CREATE TRIGGER `cegah_hapus_kader` BEFORE DELETE ON `kader` FOR EACH ROW BEGIN
DECLARE v_jumlah_penugasan INT;
SELECT COUNT(*) INTO v_jumlah_penugasan
FROM penugasan_kader WHERE id_kader = OLD.id_kader;

IF v_jumlah_penugasan > 0 THEN
SIGNAL SQLSTATE '45000'
SET MESSAGE_TEXT = 'Kader ini tidak dapat dihapus karena masih memiliki penugasan!';
END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `pemeriksaan_balita`
--

DROP TABLE IF EXISTS `pemeriksaan_balita`;
CREATE TABLE `pemeriksaan_balita` (
  `id_pemeriksaan` int(11) NOT NULL,
  `id_balita` int(11) NOT NULL,
  `id_posyandu` int(11) NOT NULL,
  `id_kader` int(11) NOT NULL,
  `tgl_periksa` date NOT NULL,
  `bb` decimal(4,1) NOT NULL CHECK (`bb` between 0.5 and 30),
  `tb` decimal(4,1) NOT NULL,
  `lk` decimal(4,1) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `pemeriksaan_balita`
--

INSERT INTO `pemeriksaan_balita` (`id_pemeriksaan`, `id_balita`, `id_posyandu`, `id_kader`, `tgl_periksa`, `bb`, `tb`, `lk`) VALUES
(1, 1, 1, 1, '2026-09-02', 10.8, 82.0, 47.0),
(2, 2, 1, 1, '2026-09-02', 5.6, 60.2, 39.5),
(3, 3, 1, 1, '2026-09-02', 9.4, 73.0, 45.5),
(4, 1, 1, 1, '2026-10-07', 11.1, 83.5, 47.2),
(5, 2, 1, 1, '2026-10-07', 6.4, 62.0, 40.2),
(6, 3, 1, 1, '2026-10-07', 9.6, 74.1, 45.7),
(7, 10, 1, 1, '2026-10-07', 4.4, 55.0, 37.5),
(8, 4, 2, 4, '2026-09-09', 11.4, 85.0, 47.8),
(9, 5, 2, 4, '2026-09-09', 7.5, 68.0, 43.0),
(10, 6, 2, 4, '2026-09-09', 9.8, 76.0, 46.0),
(11, 4, 2, 4, '2026-10-14', 11.6, 86.2, 48.0),
(12, 5, 2, 4, '2026-10-14', 7.9, 69.5, 43.4),
(13, 6, 2, 4, '2026-10-14', 10.0, 77.0, 46.2),
(14, 7, 3, 5, '2026-09-16', 7.0, 65.0, 41.8),
(15, 8, 3, 5, '2026-09-16', 9.6, 87.0, 48.5),
(16, 9, 3, 5, '2026-09-16', 8.6, 72.0, 44.5),
(17, 7, 3, 5, '2026-10-21', 7.3, 66.5, 42.2),
(18, 8, 3, 5, '2026-10-21', 9.8, 88.0, 48.6),
(19, 9, 3, 5, '2026-10-21', 8.8, 73.0, 44.8);

-- --------------------------------------------------------

--
-- Table structure for table `penugasan_kader`
--

DROP TABLE IF EXISTS `penugasan_kader`;
CREATE TABLE `penugasan_kader` (
  `id_penugasan` int(11) NOT NULL,
  `id_jadwal` int(11) NOT NULL,
  `id_kader` int(11) NOT NULL,
  `peran_kader` varchar(30) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `penugasan_kader`
--

INSERT INTO `penugasan_kader` (`id_penugasan`, `id_jadwal`, `id_kader`, `peran_kader`) VALUES
(1, 1, 1, 'Penimbang'),
(2, 1, 2, 'Pencatat'),
(3, 1, 3, 'Petugas Imunisasi'),
(4, 2, 1, 'Penimbang'),
(5, 2, 2, 'Pencatat'),
(6, 2, 3, 'Petugas Imunisasi'),
(7, 3, 4, 'Penimbang'),
(8, 3, 3, 'Pencatat'),
(9, 3, 1, 'Petugas Imunisasi'),
(10, 4, 4, 'Penimbang'),
(11, 4, 3, 'Pencatat'),
(12, 4, 1, 'Petugas Imunisasi'),
(13, 5, 5, 'Penimbang'),
(14, 5, 4, 'Pencatat'),
(15, 5, 2, 'Petugas Imunisasi'),
(16, 6, 5, 'Penimbang'),
(17, 6, 4, 'Pencatat'),
(18, 6, 2, 'Petugas Imunisasi'),
(19, 7, 6, 'Penimbang'),
(20, 7, 7, 'Pencatat'),
(21, 8, 8, 'Penimbang'),
(22, 8, 9, 'Pencatat'),
(23, 9, 1, 'Penimbang'),
(24, 9, 2, 'Pencatat'),
(25, 10, 4, 'Penimbang'),
(26, 10, 3, 'Pencatat');

-- --------------------------------------------------------

--
-- Table structure for table `posyandu`
--

DROP TABLE IF EXISTS `posyandu`;
CREATE TABLE `posyandu` (
  `id_posyandu` int(11) NOT NULL,
  `nama_posyandu` varchar(50) NOT NULL,
  `kelurahan` varchar(50) NOT NULL,
  `rw` varchar(5) NOT NULL,
  `rt` varchar(5) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `posyandu`
--

INSERT INTO `posyandu` (`id_posyandu`, `nama_posyandu`, `kelurahan`, `rw`, `rt`) VALUES
(1, 'Posyandu Melati', 'Sukamaju', '01', '01'),
(2, 'Posyandu Mawar', 'Sukamaju', '02', '03'),
(3, 'Posyandu Anggrek', 'Sukamaju', '03', '02'),
(4, 'Posyandu Dahlia', 'Sukamaju', '04', '01'),
(5, 'Posyandu Kenanga', 'Sukamaju', '04', '02'),
(6, 'Posyandu Cempaka', 'Sukamaju', '05', '01'),
(7, 'Posyandu Flamboyan', 'Sukamaju', '05', '03'),
(8, 'Posyandu Teratai', 'Sukamaju', '06', '02'),
(9, 'Posyandu Seruni', 'Sukamaju', '06', '04'),
(10, 'Posyandu Kamboja', 'Sukamaju', '07', '01');

-- --------------------------------------------------------

--
-- Table structure for table `rekap_harian`
--

DROP TABLE IF EXISTS `rekap_harian`;
CREATE TABLE `rekap_harian` (
  `tanggal` date NOT NULL,
  `total_pemeriksaan` int(11) DEFAULT NULL,
  `total_imunisasi` int(11) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rekap_harian`
--

INSERT INTO `rekap_harian` (`tanggal`, `total_pemeriksaan`, `total_imunisasi`) VALUES
('2026-11-24', 0, 1);

-- --------------------------------------------------------

--
-- Table structure for table `stok_batch`
--

DROP TABLE IF EXISTS `stok_batch`;
CREATE TABLE `stok_batch` (
  `id_stok_batch` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `id_posyandu` int(11) NOT NULL,
  `nomor_batch` varchar(30) NOT NULL,
  `tgl_kedaluwarsa` date NOT NULL,
  `jumlah_sisa` int(11) NOT NULL CHECK (`jumlah_sisa` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `stok_batch`
--

INSERT INTO `stok_batch` (`id_stok_batch`, `id_barang`, `id_posyandu`, `nomor_batch`, `tgl_kedaluwarsa`, `jumlah_sisa`) VALUES
(1, 1, 1, 'HB-2601', '2027-03-31', 38),
(2, 2, 1, 'BCG-2601', '2027-01-31', 24),
(3, 3, 1, 'OPV-2602', '2027-06-30', 30),
(4, 4, 1, 'DPT-2601', '2027-05-31', 20),
(5, 5, 1, 'MR-2601', '2027-02-28', 15),
(6, 2, 2, 'BCG-2602', '2027-01-31', 3),
(7, 4, 2, 'DPT-2602', '2027-04-30', 12),
(8, 5, 3, 'MR-2603', '2026-12-31', 2),
(9, 3, 3, 'OPV-2603', '2027-06-30', 18),
(10, 6, 1, 'VA-2601', '2027-08-31', 50),
(11, 7, 1, 'PMT-2601', '2027-03-31', 4),
(12, 7, 2, 'PMT-2602', '2027-03-31', 30),
(13, 1, 2, 'HB-2602', '2027-03-31', 35),
(14, 3, 2, 'OPV-2604', '2027-06-30', 22),
(15, 1, 3, 'HB-2603', '2027-03-31', 28),
(16, 2, 3, 'BCG-2603', '2027-01-31', 20),
(17, 8, 1, 'RV-2601', '2027-04-30', 10),
(18, 9, 1, 'TTD-2601', '2027-09-30', 100),
(19, 10, 2, 'IPV-2601', '2027-05-31', 12);

-- --------------------------------------------------------

--
-- Table structure for table `warga`
--

DROP TABLE IF EXISTS `warga`;
CREATE TABLE `warga` (
  `nik_ibu` varchar(16) NOT NULL,
  `nama_ibu` varchar(100) NOT NULL,
  `no_hp` varchar(15) DEFAULT NULL,
  `alamat` varchar(150) DEFAULT NULL,
  `id_posyandu` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `warga`
--

INSERT INTO `warga` (`nik_ibu`, `nama_ibu`, `no_hp`, `alamat`, `id_posyandu`) VALUES
('3175014102980009', 'Lia Anggraini', '081234500009', 'Jl. Cempaka No. 3', 4),
('3175014204950006', 'Fitri Handayani', '081234500006', 'Jl. Anggrek No. 5', 3),
('3175014312970008', 'Intan Maharani', '081234500008', 'Jl. Cempaka No. 22', 3),
('3175014501900001', 'Meylina Sarah', '081234500001', 'Jl. Melati No. 12', 1),
('3175014807920003', 'Rina Marlina', '081234500003', 'Jl. Mawar No. 7', 2),
('3175015008990010', 'Tika Puspita', '081234500010', 'Jl. Kenanga No. 9', 5),
('3175015203910002', 'Dewi Lestari', '081234500002', 'Jl. Melati No. 25', 1),
('3175015511940005', 'Maya Anggraini', '081234500005', 'Jl. AnggrekNo. 30', 2),
('3175015906960007', 'Nur Aisyah', '081234500007', 'Jl. Anggrek No. 14', 3),
('3175016009930004', 'Ayu Permata', '081234500004', 'Jl. Mawar No. 18', 2);

-- --------------------------------------------------------

--
-- Table structure for table `who_lms`
--

DROP TABLE IF EXISTS `who_lms`;
CREATE TABLE `who_lms` (
  `id_who` int(11) NOT NULL,
  `parameter` varchar(10) NOT NULL,
  `usia_bulan` int(11) NOT NULL,
  `jenis_kelamin` char(1) NOT NULL CHECK (`jenis_kelamin` in ('L','P')),
  `median` decimal(5,2) NOT NULL,
  `sd` decimal(4,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `who_lms`
--

INSERT INTO `who_lms` (`id_who`, `parameter`, `usia_bulan`, `jenis_kelamin`, `median`, `sd`) VALUES
(1, 'BB/U', 0, 'L', 3.30, 0.40),
(2, 'BB/U', 6, 'L', 7.90, 0.90),
(3, 'BB/U', 12, 'L', 9.60, 1.10),
(4, 'BB/U', 24, 'L', 12.20, 1.30),
(5, 'BB/U', 0, 'P', 3.20, 0.40),
(6, 'BB/U', 6, 'P', 7.30, 0.90),
(7, 'BB/U', 12, 'P', 8.90, 1.10),
(8, 'BB/U', 24, 'P', 11.50, 1.40),
(9, 'BB/U', 3, 'L', 6.40, 0.80),
(10, 'BB/U', 9, 'L', 8.90, 1.00),
(11, 'BB/U', 18, 'L', 11.00, 1.20),
(12, 'BB/U', 3, 'P', 5.80, 0.80),
(13, 'BB/U', 9, 'P', 8.20, 1.00),
(14, 'BB/U', 18, 'P', 10.20, 1.30);

-- --------------------------------------------------------

--
-- Structure for view `laporan_transaksi_bulanan`
--
DROP TABLE IF EXISTS `laporan_transaksi_bulanan`;
DROP VIEW IF EXISTS `laporan_transaksi_bulanan`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `laporan_transaksi_bulanan`  AS SELECT date_format(`pb`.`tgl_periksa`,'%Y-%m') AS `bulan`, `po`.`nama_posyandu` AS `nama_posyandu`, count(0) AS `jumlah_pemeriksaan`, round(avg(`pb`.`bb`),2) AS `rata_rata_bb`, round(avg(`pb`.`tb`),2) AS `rata_rata_tb` FROM (`pemeriksaan_balita` `pb` join `posyandu` `po` on(`pb`.`id_posyandu` = `po`.`id_posyandu`)) GROUP BY date_format(`pb`.`tgl_periksa`,'%Y-%m'), `po`.`nama_posyandu` ;

-- --------------------------------------------------------

--
-- Structure for view `view_laporan_transaksi_bulanan`
--
DROP TABLE IF EXISTS `view_laporan_transaksi_bulanan`;
DROP VIEW IF EXISTS `view_laporan_transaksi_bulanan`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `view_laporan_transaksi_bulanan`  AS SELECT date_format(`pb`.`tgl_periksa`,'%Y-%m') AS `bulan`, `po`.`nama_posyandu` AS `nama_posyandu`, count(0) AS `jumlah_pemeriksaan`, round(avg(`pb`.`bb`),2) AS `rata_rata_bb`, round(avg(`pb`.`tb`),2) AS `rata_rata_tb` FROM (`pemeriksaan_balita` `pb` join `posyandu` `po` on(`pb`.`id_posyandu` = `po`.`id_posyandu`)) GROUP BY date_format(`pb`.`tgl_periksa`,'%Y-%m'), `po`.`nama_posyandu` ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `arsip_pemeriksaan_balita`
--
ALTER TABLE `arsip_pemeriksaan_balita`
  ADD PRIMARY KEY (`id_pemeriksaan`),
  ADD UNIQUE KEY `id_balita` (`id_balita`,`tgl_periksa`),
  ADD KEY `id_posyandu` (`id_posyandu`),
  ADD KEY `id_kader` (`id_kader`),
  ADD KEY `idx_tgl_periksa` (`tgl_periksa`);

--
-- Indexes for table `balita`
--
ALTER TABLE `balita`
  ADD PRIMARY KEY (`id_balita`),
  ADD KEY `nik_ibu` (`nik_ibu`);

--
-- Indexes for table `barang`
--
ALTER TABLE `barang`
  ADD PRIMARY KEY (`id_barang`);

--
-- Indexes for table `imunisasi`
--
ALTER TABLE `imunisasi`
  ADD PRIMARY KEY (`id_imunisasi`),
  ADD UNIQUE KEY `id_balita` (`id_balita`,`id_jenis_imunisasi`,`dosis_ke`),
  ADD KEY `id_jenis_imunisasi` (`id_jenis_imunisasi`);

--
-- Indexes for table `jadwal`
--
ALTER TABLE `jadwal`
  ADD PRIMARY KEY (`id_jadwal`),
  ADD KEY `id_posyandu` (`id_posyandu`);

--
-- Indexes for table `jenis_imunisasi`
--
ALTER TABLE `jenis_imunisasi`
  ADD PRIMARY KEY (`id_jenis_imunisasi`);

--
-- Indexes for table `kader`
--
ALTER TABLE `kader`
  ADD PRIMARY KEY (`id_kader`);

--
-- Indexes for table `pemeriksaan_balita`
--
ALTER TABLE `pemeriksaan_balita`
  ADD PRIMARY KEY (`id_pemeriksaan`),
  ADD UNIQUE KEY `id_balita` (`id_balita`,`tgl_periksa`),
  ADD KEY `id_posyandu` (`id_posyandu`),
  ADD KEY `id_kader` (`id_kader`),
  ADD KEY `idx_tgl_periksa` (`tgl_periksa`);

--
-- Indexes for table `penugasan_kader`
--
ALTER TABLE `penugasan_kader`
  ADD PRIMARY KEY (`id_penugasan`),
  ADD UNIQUE KEY `id_jadwal` (`id_jadwal`,`id_kader`),
  ADD KEY `id_kader` (`id_kader`);

--
-- Indexes for table `posyandu`
--
ALTER TABLE `posyandu`
  ADD PRIMARY KEY (`id_posyandu`);

--
-- Indexes for table `rekap_harian`
--
ALTER TABLE `rekap_harian`
  ADD PRIMARY KEY (`tanggal`);

--
-- Indexes for table `stok_batch`
--
ALTER TABLE `stok_batch`
  ADD PRIMARY KEY (`id_stok_batch`),
  ADD KEY `id_barang` (`id_barang`),
  ADD KEY `id_posyandu` (`id_posyandu`);

--
-- Indexes for table `warga`
--
ALTER TABLE `warga`
  ADD PRIMARY KEY (`nik_ibu`);

--
-- Indexes for table `who_lms`
--
ALTER TABLE `who_lms`
  ADD PRIMARY KEY (`id_who`);

--
-- Constraints for dumped tables
--

--
-- Constraints for table `balita`
--
ALTER TABLE `balita`
  ADD CONSTRAINT `balita_ibfk_1` FOREIGN KEY (`nik_ibu`) REFERENCES `warga` (`nik_ibu`);

--
-- Constraints for table `imunisasi`
--
ALTER TABLE `imunisasi`
  ADD CONSTRAINT `imunisasi_ibfk_1` FOREIGN KEY (`id_balita`) REFERENCES `balita` (`id_balita`),
  ADD CONSTRAINT `imunisasi_ibfk_2` FOREIGN KEY (`id_jenis_imunisasi`) REFERENCES `jenis_imunisasi` (`id_jenis_imunisasi`);

--
-- Constraints for table `jadwal`
--
ALTER TABLE `jadwal`
  ADD CONSTRAINT `jadwal_ibfk_1` FOREIGN KEY (`id_posyandu`) REFERENCES `posyandu` (`id_posyandu`);

--
-- Constraints for table `pemeriksaan_balita`
--
ALTER TABLE `pemeriksaan_balita`
  ADD CONSTRAINT `pemeriksaan_balita_ibfk_1` FOREIGN KEY (`id_balita`) REFERENCES `balita` (`id_balita`),
  ADD CONSTRAINT `pemeriksaan_balita_ibfk_2` FOREIGN KEY (`id_posyandu`) REFERENCES `posyandu` (`id_posyandu`),
  ADD CONSTRAINT `pemeriksaan_balita_ibfk_3` FOREIGN KEY (`id_kader`) REFERENCES `kader` (`id_kader`);

--
-- Constraints for table `penugasan_kader`
--
ALTER TABLE `penugasan_kader`
  ADD CONSTRAINT `penugasan_kader_ibfk_1` FOREIGN KEY (`id_jadwal`) REFERENCES `jadwal` (`id_jadwal`),
  ADD CONSTRAINT `penugasan_kader_ibfk_2` FOREIGN KEY (`id_kader`) REFERENCES `kader` (`id_kader`);

--
-- Constraints for table `stok_batch`
--
ALTER TABLE `stok_batch`
  ADD CONSTRAINT `stok_batch_ibfk_1` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`),
  ADD CONSTRAINT `stok_batch_ibfk_2` FOREIGN KEY (`id_posyandu`) REFERENCES `posyandu` (`id_posyandu`);

DELIMITER $$
--
-- Events
--
DROP EVENT IF EXISTS `rekap_harian`$$
CREATE DEFINER=`root`@`localhost` EVENT `rekap_harian` ON SCHEDULE EVERY 1 DAY STARTS '2026-11-23 23:59:00' ON COMPLETION NOT PRESERVE ENABLE DO insert into rekap_harian (tanggal, total_pemeriksaan, total_imunisasi)
select curdate(),
(select count(*) from pemeriksaan_balita WHERE tgl_periksa = CURDATE()),
(select count(*) from imunisasi where tgl_imunisasi = curdate())
on duplicate key update
total_pemeriksaan = values(total_pemeriksaan),
total_imunisasi = values(total_imunisasi)$$

DROP EVENT IF EXISTS `arsip_dataold`$$
CREATE DEFINER=`root`@`localhost` EVENT `arsip_dataold` ON SCHEDULE EVERY 1 DAY STARTS '2026-11-23 23:59:00' ON COMPLETION NOT PRESERVE ENABLE DO begin
insert into arsip_pemeriksaan_balita
select * from pemeriksaan_balita
where tgl_periksa < curdate() - interval 30 day;
delete from pemeriksaan_balita
where tgl_periksa < curdate() - interval 30 day;
end$$

DELIMITER ;

SET FOREIGN_KEY_CHECKS = 1;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
