<?php 
require 'config.php'; head('Milestone 1: Desain Basis Data'); 
?>

<h3>Kebutuhan Fungsional</h3>
<ul>
   <li>Mencatat data warga, balita, posyandu</li>
   <li>Mencatat jadwal dan pemeriksaan balita</li>
   <li>Mencatat imunisasi per dosis</li>
   <li>Mencatat pengurangan stok vaksin</li>
   <li>Laporan transaksi bulanan per posyandu</li>
</ul>

<h3>ERD</h3>
<img src="assets/erd_unf.png" width="48%"> <img src="assets/erd_3nf.png" width="48%">
<h3>Struktur Tabel 3NF (dibaca langsung dari database)</h3>
<?= jalankan("SELECT TABLE_NAME tabel, GROUP_CONCAT(CONCAT(COLUMN_NAME,
   IF(COLUMN_KEY='PRI',' (PK)',IF(COLUMN_KEY='MUL',' (FK)','')))
   ORDER BY ORDINAL_POSITION SEPARATOR ', ') kolom
   FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='db_posyandu' GROUP BY TABLE_NAME") ?>