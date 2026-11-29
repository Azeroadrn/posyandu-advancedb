-- MariaDB dump 10.19  Distrib 10.4.32-MariaDB, for Win64 (AMD64)
--
-- Host: 127.0.0.1    Database: db_posyandu
-- ------------------------------------------------------
-- Server version	10.4.32-MariaDB

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Current Database: `db_posyandu`
--

CREATE DATABASE /*!32312 IF NOT EXISTS*/ `db_posyandu` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci */;

USE `db_posyandu`;

--
-- Table structure for table `balita`
--

DROP TABLE IF EXISTS `balita`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `balita` (
  `id_balita` int(11) NOT NULL,
  `nik_ibu` varchar(16) NOT NULL,
  `nama_balita` varchar(100) NOT NULL,
  `tgl_lahir` date NOT NULL,
  `jk` char(1) NOT NULL,
  `berat_lahir` decimal(4,2) DEFAULT NULL,
  `panjang_lahir` decimal(4,1) DEFAULT NULL,
  PRIMARY KEY (`id_balita`),
  KEY `nik_ibu` (`nik_ibu`),
  CONSTRAINT `balita_ibfk_1` FOREIGN KEY (`nik_ibu`) REFERENCES `warga` (`nik_ibu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `balita`
--

LOCK TABLES `balita` WRITE;
/*!40000 ALTER TABLE `balita` DISABLE KEYS */;
INSERT INTO `balita` VALUES (1,'3175014501900001','Raka Pratama','2025-03-10','L',3.20,49.0),(2,'3175014501900001','Alya Putri','2026-06-05','P',3.00,48.5),(3,'3175015203910002','Nabila Kirana','2025-08-20','P',3.10,49.0),(4,'3175014807920003','Dimas Saputra','2024-11-15','L',3.40,50.0),(5,'3175016009930004','Kirana Dewi','2026-01-12','P',2.90,48.0),(6,'3175015511940005','Fajar Ramadhan','2025-05-30','L',3.30,49.5),(7,'3175014204950006','Salsa Aulia','2026-03-03','P',3.10,49.0),(8,'3175015906960007','Bima Mahendra','2024-09-09','L',3.50,50.5),(9,'3175014312970008','Zahra Nabilah','2025-10-01','P',3.00,48.5),(10,'3175015203910002','Arka Wijaya','2026-08-14','L',3.20,49.0);
/*!40000 ALTER TABLE `balita` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `barang`
--

DROP TABLE IF EXISTS `barang`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `barang` (
  `id_barang` int(11) NOT NULL,
  `nama_barang` varchar(100) NOT NULL,
  `jenis` varchar(30) NOT NULL,
  `satuan` varchar(20) NOT NULL,
  PRIMARY KEY (`id_barang`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `barang`
--

LOCK TABLES `barang` WRITE;
/*!40000 ALTER TABLE `barang` DISABLE KEYS */;
INSERT INTO `barang` VALUES (1,'Vaksin Hepatitis B','vaksin','vial'),(2,'Vaksin BCG','vaksin','vial'),(3,'Vaksin Polio','vaksin','vial'),(4,'Vaksin DPT-HB-Hib','vaksin','vial'),(5,'Vaksin Campak','vaksin','vial'),(6,'Vitamin A','suplemen','kapsul'),(7,'PMT Biskuit','PMT','bungkus'),(8,'Vaksin Rotavirus','vaksin','vial'),(9,'Tablet Tambah Darah','suplemen','tablet'),(10,'Vaksin IPV','vaksin','vial');
/*!40000 ALTER TABLE `barang` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `imunisasi`
--

DROP TABLE IF EXISTS `imunisasi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `imunisasi` (
  `id_imunisasi` int(11) NOT NULL,
  `id_balita` int(11) NOT NULL,
  `id_jenis_imunisasi` int(11) NOT NULL,
  `tgl_imunisasi` date NOT NULL,
  `dosis_ke` int(11) NOT NULL,
  `nomor_batch` varchar(30) NOT NULL,
  PRIMARY KEY (`id_imunisasi`),
  UNIQUE KEY `id_balita` (`id_balita`,`id_jenis_imunisasi`,`dosis_ke`),
  KEY `id_jenis_imunisasi` (`id_jenis_imunisasi`),
  CONSTRAINT `imunisasi_ibfk_1` FOREIGN KEY (`id_balita`) REFERENCES `balita` (`id_balita`),
  CONSTRAINT `imunisasi_ibfk_2` FOREIGN KEY (`id_jenis_imunisasi`) REFERENCES `jenis_imunisasi` (`id_jenis_imunisasi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `imunisasi`
--

LOCK TABLES `imunisasi` WRITE;
/*!40000 ALTER TABLE `imunisasi` DISABLE KEYS */;
INSERT INTO `imunisasi` VALUES (1,1,1,'2025-03-11',1,'HB-2601'),(2,1,2,'2025-04-08',1,'BCG-2601'),(3,1,3,'2025-04-08',1,'OPV-2602'),(4,1,4,'2025-05-13',1,'DPT-2601'),(5,1,4,'2025-06-10',2,'DPT-2601'),(6,1,5,'2025-12-10',1,'MR-2601'),(7,2,1,'2026-06-06',1,'HB-2601'),(8,2,2,'2026-07-01',1,'BCG-2601'),(9,2,3,'2026-07-01',1,'OPV-2602'),(10,2,3,'2026-08-05',2,'OPV-2602'),(11,3,1,'2025-08-21',1,'HB-2601'),(12,3,2,'2025-09-17',1,'BCG-2601'),(13,3,4,'2025-10-22',1,'DPT-2601'),(14,3,5,'2026-05-20',1,'MR-2601'),(15,4,1,'2024-11-16',1,'HB-2602'),(16,4,2,'2024-12-11',1,'BCG-2602'),(17,4,4,'2025-01-15',1,'DPT-2602'),(18,4,4,'2025-02-12',2,'DPT-2602'),(19,5,1,'2026-01-13',1,'HB-2602'),(20,5,2,'2026-02-10',1,'BCG-2602'),(21,6,1,'2025-05-31',1,'HB-2602'),(22,6,3,'2025-07-01',1,'OPV-2604'),(23,7,1,'2026-03-04',1,'HB-2603'),(24,7,2,'2026-04-01',1,'BCG-2603'),(25,8,1,'2024-09-10',1,'HB-2603'),(26,8,5,'2025-06-10',1,'MR-2603'),(27,9,1,'2025-10-02',1,'HB-2603'),(28,9,3,'2025-11-05',1,'OPV-2603');
/*!40000 ALTER TABLE `imunisasi` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `jadwal`
--

DROP TABLE IF EXISTS `jadwal`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `jadwal` (
  `id_jadwal` int(11) NOT NULL,
  `id_posyandu` int(11) NOT NULL,
  `tgl_jadwal` date NOT NULL,
  `keterangan` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id_jadwal`),
  KEY `id_posyandu` (`id_posyandu`),
  CONSTRAINT `jadwal_ibfk_1` FOREIGN KEY (`id_posyandu`) REFERENCES `posyandu` (`id_posyandu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `jadwal`
--

LOCK TABLES `jadwal` WRITE;
/*!40000 ALTER TABLE `jadwal` DISABLE KEYS */;
INSERT INTO `jadwal` VALUES (1,1,'2026-09-02','Penimbangan dan imunisasi rutin'),(2,1,'2026-10-07','Penimbangan dan imunisasi rutin'),(3,2,'2026-09-09','Penimbangan dan imunisasi rutin'),(4,2,'2026-10-14','Penimbangan dan imunisasi rutin'),(5,3,'2026-09-16','Penimbangan dan imunisasi rutin'),(6,3,'2026-10-21','Penimbangan dan imunisasi rutin'),(7,4,'2026-09-23','Penimbangan rutin'),(8,5,'2026-10-28','Imunisasi dan pembagian vitamin A'),(9,1,'2026-11-04','Penimbangan dan imunisasi rutin'),(10,2,'2026-11-11','Penimbangan dan imunisasi rutin');
/*!40000 ALTER TABLE `jadwal` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `jenis_imunisasi`
--

DROP TABLE IF EXISTS `jenis_imunisasi`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `jenis_imunisasi` (
  `id_jenis_imunisasi` int(11) NOT NULL,
  `nama_vaksin` varchar(50) NOT NULL,
  `usia_target_bulan` int(11) NOT NULL,
  `jumlah_dosis` int(11) NOT NULL,
  `interval_min_hari` int(11) NOT NULL DEFAULT 0,
  `kategori` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id_jenis_imunisasi`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `jenis_imunisasi`
--

LOCK TABLES `jenis_imunisasi` WRITE;
/*!40000 ALTER TABLE `jenis_imunisasi` DISABLE KEYS */;
INSERT INTO `jenis_imunisasi` VALUES (1,'Hepatitis B',0,1,0,'Dasar'),(2,'BCG',1,1,0,'Dasar'),(3,'Polio',1,4,28,'Dasar'),(4,'DPT-HB-Hib',2,3,28,'Dasar'),(5,'Campak',9,1,0,'Dasar'),(6,'Polio Suntik (IPV)',4,1,0,'Dasar'),(7,'Rotavirus',2,3,28,'Tambahan'),(8,'PCV',2,3,28,'Tambahan'),(9,'Campak Rubella Lanjutan',18,1,0,'Lanjutan'),(10,'DPT-HB-Hib Lanjutan',18,1,0,'Lanjutan');
/*!40000 ALTER TABLE `jenis_imunisasi` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kader`
--

DROP TABLE IF EXISTS `kader`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `kader` (
  `id_kader` int(11) NOT NULL,
  `nama_kader` varchar(100) NOT NULL,
  `jabatan_kader` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id_kader`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kader`
--

LOCK TABLES `kader` WRITE;
/*!40000 ALTER TABLE `kader` DISABLE KEYS */;
INSERT INTO `kader` VALUES (1,'Siti Aminah','Ketua'),(2,'Rina Susanti','Anggota'),(3,'Dewi Kartika','Anggota'),(4,'Ani Rahmawati','Sekretaris'),(5,'Yuli Hartati','Bendahara'),(6,'Lilis Suryani','Anggota'),(7,'Tuti Handayani','Anggota'),(8,'Mega Sari','Anggota'),(9,'Nova Lestari','Sekretaris'),(10,'Wati Kusuma','Anggota');
/*!40000 ALTER TABLE `kader` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `pemeriksaan_balita`
--

DROP TABLE IF EXISTS `pemeriksaan_balita`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `pemeriksaan_balita` (
  `id_pemeriksaan` int(11) NOT NULL,
  `id_balita` int(11) NOT NULL,
  `id_posyandu` int(11) NOT NULL,
  `id_kader` int(11) NOT NULL,
  `tgl_periksa` date NOT NULL,
  `bb` decimal(4,1) NOT NULL CHECK (`bb` between 0.5 and 30),
  `tb` decimal(4,1) NOT NULL,
  `lk` decimal(4,1) DEFAULT NULL,
  PRIMARY KEY (`id_pemeriksaan`),
  UNIQUE KEY `id_balita` (`id_balita`,`tgl_periksa`),
  KEY `id_posyandu` (`id_posyandu`),
  KEY `id_kader` (`id_kader`),
  CONSTRAINT `pemeriksaan_balita_ibfk_1` FOREIGN KEY (`id_balita`) REFERENCES `balita` (`id_balita`),
  CONSTRAINT `pemeriksaan_balita_ibfk_2` FOREIGN KEY (`id_posyandu`) REFERENCES `posyandu` (`id_posyandu`),
  CONSTRAINT `pemeriksaan_balita_ibfk_3` FOREIGN KEY (`id_kader`) REFERENCES `kader` (`id_kader`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `pemeriksaan_balita`
--

LOCK TABLES `pemeriksaan_balita` WRITE;
/*!40000 ALTER TABLE `pemeriksaan_balita` DISABLE KEYS */;
INSERT INTO `pemeriksaan_balita` VALUES (1,1,1,1,'2026-09-02',10.8,82.0,47.0),(2,2,1,1,'2026-09-02',5.6,60.2,39.5),(3,3,1,1,'2026-09-02',9.4,73.0,45.5),(4,1,1,1,'2026-10-07',11.1,83.5,47.2),(5,2,1,1,'2026-10-07',6.4,62.0,40.2),(6,3,1,1,'2026-10-07',9.6,74.1,45.7),(7,10,1,1,'2026-10-07',4.4,55.0,37.5),(8,4,2,4,'2026-09-09',11.4,85.0,47.8),(9,5,2,4,'2026-09-09',7.5,68.0,43.0),(10,6,2,4,'2026-09-09',9.8,76.0,46.0),(11,4,2,4,'2026-10-14',11.6,86.2,48.0),(12,5,2,4,'2026-10-14',7.9,69.5,43.4),(13,6,2,4,'2026-10-14',10.0,77.0,46.2),(14,7,3,5,'2026-09-16',7.0,65.0,41.8),(15,8,3,5,'2026-09-16',9.6,87.0,48.5),(16,9,3,5,'2026-09-16',8.6,72.0,44.5),(17,7,3,5,'2026-10-21',7.3,66.5,42.2),(18,8,3,5,'2026-10-21',9.8,88.0,48.6),(19,9,3,5,'2026-10-21',8.8,73.0,44.8);
/*!40000 ALTER TABLE `pemeriksaan_balita` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `penugasan_kader`
--

DROP TABLE IF EXISTS `penugasan_kader`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `penugasan_kader` (
  `id_penugasan` int(11) NOT NULL,
  `id_jadwal` int(11) NOT NULL,
  `id_kader` int(11) NOT NULL,
  `peran_kader` varchar(30) NOT NULL,
  PRIMARY KEY (`id_penugasan`),
  UNIQUE KEY `id_jadwal` (`id_jadwal`,`id_kader`),
  KEY `id_kader` (`id_kader`),
  CONSTRAINT `penugasan_kader_ibfk_1` FOREIGN KEY (`id_jadwal`) REFERENCES `jadwal` (`id_jadwal`),
  CONSTRAINT `penugasan_kader_ibfk_2` FOREIGN KEY (`id_kader`) REFERENCES `kader` (`id_kader`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `penugasan_kader`
--

LOCK TABLES `penugasan_kader` WRITE;
/*!40000 ALTER TABLE `penugasan_kader` DISABLE KEYS */;
INSERT INTO `penugasan_kader` VALUES (1,1,1,'Penimbang'),(2,1,2,'Pencatat'),(3,1,3,'Petugas Imunisasi'),(4,2,1,'Penimbang'),(5,2,2,'Pencatat'),(6,2,3,'Petugas Imunisasi'),(7,3,4,'Penimbang'),(8,3,3,'Pencatat'),(9,3,1,'Petugas Imunisasi'),(10,4,4,'Penimbang'),(11,4,3,'Pencatat'),(12,4,1,'Petugas Imunisasi'),(13,5,5,'Penimbang'),(14,5,4,'Pencatat'),(15,5,2,'Petugas Imunisasi'),(16,6,5,'Penimbang'),(17,6,4,'Pencatat'),(18,6,2,'Petugas Imunisasi'),(19,7,6,'Penimbang'),(20,7,7,'Pencatat'),(21,8,8,'Penimbang'),(22,8,9,'Pencatat'),(23,9,1,'Penimbang'),(24,9,2,'Pencatat'),(25,10,4,'Penimbang'),(26,10,3,'Pencatat');
/*!40000 ALTER TABLE `penugasan_kader` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `posyandu`
--

DROP TABLE IF EXISTS `posyandu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `posyandu` (
  `id_posyandu` int(11) NOT NULL,
  `nama_posyandu` varchar(50) NOT NULL,
  `kelurahan` varchar(50) NOT NULL,
  `rw` varchar(5) NOT NULL,
  `rt` varchar(5) NOT NULL,
  PRIMARY KEY (`id_posyandu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `posyandu`
--

LOCK TABLES `posyandu` WRITE;
/*!40000 ALTER TABLE `posyandu` DISABLE KEYS */;
INSERT INTO `posyandu` VALUES (1,'Posyandu Melati','Sukamaju','01','01'),(2,'Posyandu Mawar','Sukamaju','02','03'),(3,'Posyandu Anggrek','Sukamaju','03','02'),(4,'Posyandu Dahlia','Sukamaju','04','01'),(5,'Posyandu Kenanga','Sukamaju','04','02'),(6,'Posyandu Cempaka','Sukamaju','05','01'),(7,'Posyandu Flamboyan','Sukamaju','05','03'),(8,'Posyandu Teratai','Sukamaju','06','02'),(9,'Posyandu Seruni','Sukamaju','06','04'),(10,'Posyandu Kamboja','Sukamaju','07','01');
/*!40000 ALTER TABLE `posyandu` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `stok_batch`
--

DROP TABLE IF EXISTS `stok_batch`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `stok_batch` (
  `id_stok_batch` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `id_posyandu` int(11) NOT NULL,
  `nomor_batch` varchar(30) NOT NULL,
  `tgl_kedaluwarsa` date NOT NULL,
  `jumlah_sisa` int(11) NOT NULL CHECK (`jumlah_sisa` >= 0),
  PRIMARY KEY (`id_stok_batch`),
  KEY `id_barang` (`id_barang`),
  KEY `id_posyandu` (`id_posyandu`),
  CONSTRAINT `stok_batch_ibfk_1` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`),
  CONSTRAINT `stok_batch_ibfk_2` FOREIGN KEY (`id_posyandu`) REFERENCES `posyandu` (`id_posyandu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `stok_batch`
--

LOCK TABLES `stok_batch` WRITE;
/*!40000 ALTER TABLE `stok_batch` DISABLE KEYS */;
INSERT INTO `stok_batch` VALUES (1,1,1,'HB-2601','2027-03-31',40),(2,2,1,'BCG-2601','2027-01-31',25),(3,3,1,'OPV-2602','2027-06-30',30),(4,4,1,'DPT-2601','2027-05-31',20),(5,5,1,'MR-2601','2027-02-28',15),(6,2,2,'BCG-2602','2027-01-31',3),(7,4,2,'DPT-2602','2027-04-30',12),(8,5,3,'MR-2603','2026-12-31',2),(9,3,3,'OPV-2603','2027-06-30',18),(10,6,1,'VA-2601','2027-08-31',50),(11,7,1,'PMT-2601','2027-03-31',4),(12,7,2,'PMT-2602','2027-03-31',30),(13,1,2,'HB-2602','2027-03-31',35),(14,3,2,'OPV-2604','2027-06-30',22),(15,1,3,'HB-2603','2027-03-31',28),(16,2,3,'BCG-2603','2027-01-31',20),(17,8,1,'RV-2601','2027-04-30',10),(18,9,1,'TTD-2601','2027-09-30',100),(19,10,2,'IPV-2601','2027-05-31',12);
/*!40000 ALTER TABLE `stok_batch` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Temporary table structure for view `view_laporan_transaksi_bulanan`
--

DROP TABLE IF EXISTS `view_laporan_transaksi_bulanan`;
/*!50001 DROP VIEW IF EXISTS `view_laporan_transaksi_bulanan`*/;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8;
/*!50001 CREATE VIEW `view_laporan_transaksi_bulanan` AS SELECT
 1 AS `bulan`,
  1 AS `nama_posyandu`,
  1 AS `jumlah_pemeriksaan`,
  1 AS `rata_rata_bb`,
  1 AS `rata_rata_tb` */;
SET character_set_client = @saved_cs_client;

--
-- Table structure for table `warga`
--

DROP TABLE IF EXISTS `warga`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `warga` (
  `nik_ibu` varchar(16) NOT NULL,
  `nama_ibu` varchar(100) NOT NULL,
  `no_hp` varchar(15) DEFAULT NULL,
  `alamat` varchar(150) DEFAULT NULL,
  `id_posyandu` int(11) NOT NULL,
  PRIMARY KEY (`nik_ibu`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `warga`
--

LOCK TABLES `warga` WRITE;
/*!40000 ALTER TABLE `warga` DISABLE KEYS */;
INSERT INTO `warga` VALUES ('3175014102980009','Lia Anggraini','081234500009','Jl. Cempaka No. 3',4),('3175014204950006','Fitri Handayani','081234500006','Jl. Anggrek No. 5',3),('3175014312970008','Intan Maharani','081234500008','Jl. Cempaka No. 22',3),('3175014501900001','Meylina Sarah','081234500001','Jl. Melati No. 12',1),('3175014807920003','Rina Marlina','081234500003','Jl. Mawar No. 7',2),('3175015008990010','Tika Puspita','081234500010','Jl. Kenanga No. 9',5),('3175015203910002','Dewi Lestari','081234500002','Jl. Melati No. 25',1),('3175015511940005','Maya Anggraini','081234500005','Jl. AnggrekNo. 30',2),('3175015906960007','Nur Aisyah','081234500007','Jl. Anggrek No. 14',3),('3175016009930004','Ayu Permata','081234500004','Jl. Mawar No. 18',2);
/*!40000 ALTER TABLE `warga` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `who_lms`
--

DROP TABLE IF EXISTS `who_lms`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `who_lms` (
  `id_who` int(11) NOT NULL,
  `parameter` varchar(10) NOT NULL,
  `usia_bulan` int(11) NOT NULL,
  `jenis_kelamin` char(1) NOT NULL CHECK (`jenis_kelamin` in ('L','P')),
  `median` decimal(5,2) NOT NULL,
  `sd` decimal(4,2) NOT NULL,
  PRIMARY KEY (`id_who`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `who_lms`
--

LOCK TABLES `who_lms` WRITE;
/*!40000 ALTER TABLE `who_lms` DISABLE KEYS */;
INSERT INTO `who_lms` VALUES (1,'BB/U',0,'L',3.30,0.40),(2,'BB/U',6,'L',7.90,0.90),(3,'BB/U',12,'L',9.60,1.10),(4,'BB/U',24,'L',12.20,1.30),(5,'BB/U',0,'P',3.20,0.40),(6,'BB/U',6,'P',7.30,0.90),(7,'BB/U',12,'P',8.90,1.10),(8,'BB/U',24,'P',11.50,1.40),(9,'BB/U',3,'L',6.40,0.80),(10,'BB/U',9,'L',8.90,1.00),(11,'BB/U',18,'L',11.00,1.20),(12,'BB/U',3,'P',5.80,0.80),(13,'BB/U',9,'P',8.20,1.00),(14,'BB/U',18,'P',10.20,1.30);
/*!40000 ALTER TABLE `who_lms` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'db_posyandu'
--

--
-- Current Database: `db_posyandu`
--

USE `db_posyandu`;

--
-- Final view structure for view `view_laporan_transaksi_bulanan`
--

/*!50001 DROP VIEW IF EXISTS `view_laporan_transaksi_bulanan`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */
/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */
/*!50001 VIEW `view_laporan_transaksi_bulanan` AS select date_format(`pb`.`tgl_periksa`,'%Y-%m') AS `bulan`,`po`.`nama_posyandu` AS `nama_posyandu`,count(0) AS `jumlah_pemeriksaan`,round(avg(`pb`.`bb`),2) AS `rata_rata_bb`,round(avg(`pb`.`tb`),2) AS `rata_rata_tb` from (`pemeriksaan_balita` `pb` join `posyandu` `po` on(`pb`.`id_posyandu` = `po`.`id_posyandu`)) group by date_format(`pb`.`tgl_periksa`,'%Y-%m'),`po`.`nama_posyandu` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-11-29 20:56:25
