<?php 
require 'config.php'; head('Milestone 2: Laporan Query');

$q = [
 'JOIN multi-tabel: laporan transaksi imunisasi' =>
  "SELECT i.tgl_imunisasi, b.nama_balita, ji.nama_vaksin, i.dosis_ke, i.nomor_batch, br.nama_barang, po.nama_posyandu
   FROM imunisasi i JOIN balita b ON i.id_balita=b.id_balita
   JOIN jenis_imunisasi ji ON i.id_jenis_imunisasi=ji.id_jenis_imunisasi
   JOIN stok_batch sb ON i.nomor_batch=sb.nomor_batch JOIN barang br ON sb.id_barang=br.id_barang
   JOIN posyandu po ON sb.id_posyandu=po.id_posyandu ORDER BY i.tgl_imunisasi",
 'Subquery: BB di atas rata-rata' =>
  "SELECT b.nama_balita, pb.tgl_periksa, pb.bb FROM pemeriksaan_balita pb
   JOIN balita b ON pb.id_balita=b.id_balita
   WHERE pb.bb > (SELECT AVG(bb) FROM pemeriksaan_balita) ORDER BY pb.bb DESC",
 'CTE: vaksin paling sering diberikan' =>
  "WITH pemakaian_vaksin AS (SELECT id_jenis_imunisasi, COUNT(*) jumlah_pemberian FROM imunisasi GROUP BY id_jenis_imunisasi)
   SELECT ji.nama_vaksin, p.jumlah_pemberian FROM pemakaian_vaksin p
   JOIN jenis_imunisasi ji ON p.id_jenis_imunisasi=ji.id_jenis_imunisasi ORDER BY p.jumlah_pemberian DESC",
 'View: ringkasan transaksi bulanan' => "SELECT * FROM view_laporan_transaksi_bulanan",
];
foreach ($q as $judul => $sql) echo "<h3>$judul</h3><pre>".h($sql)."</pre>".jalankan($sql);