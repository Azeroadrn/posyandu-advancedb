<?php

session_start();
$akun = [
  'admin'  => ['admin_posyandu',   'admin123'],
  'kader'  => ['kader_posyandu',   'kader123'],
  'viewer' => ['viewer_kelurahan', 'viewer123'],
];

function db() {
  global $akun; static $pdo;
  if (empty($_SESSION['role'])) { header('Location: login.php'); exit; }
  [$u, $p] = $akun[$_SESSION['role']];
  return $pdo ??= new PDO("mysql:host=localhost;dbname=db_posyandu;charset=utf8mb4", $u, $p, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => true,
  ]);
}

function h($v) { 
  return htmlspecialchars((string)$v); 
}

function tabel(array $rows) {
  if (!$rows) return '<p>Tidak ada data.</p>';
  $o = '<div class="scroll"><table><tr>';
  foreach (array_keys($rows[0]) as $k) $o .= '<th>'.h($k).'</th>';
  $o .= '</tr>';
  foreach ($rows as $r) { $o .= '<tr>'; foreach ($r as $v) $o .= '<td>'.h($v).'</td>'; $o .= '</tr>'; }
  return $o.'</table></div>';
}

function jalankan($sql, $p = []) {          // query yang mengembalikan baris
  try { $s = db()->prepare($sql); $s->execute($p); $r = $s->fetchAll(); $s->closeCursor(); return tabel($r); }
  catch (PDOException $e) { return '<p class="err">'.h($e->getMessage()).'</p>'; }
}

function aksi($sql, $p = [], $ok = 'Berhasil.') {   // query yang mengubah data
  try { db()->prepare($sql)->execute($p); return '<p class="ok">'.h($ok).'</p>'; }
  catch (PDOException $e) { return '<p class="err">'.h($e->getMessage()).'</p>'; }
}

function head($j) {
  db(); $r = $_SESSION['role'];
  $a = basename($_SERVER['PHP_SELF']);
  $menu = ['index.php'=>'Dashboard','m1.php'=>'M1 Desain','m2.php'=>'M2 Laporan',
           'm3.php'=>'M3 Logika','m4.php'=>'M4 Transaksi & Akses'];
  echo "<!DOCTYPE html><html lang=id><head><meta charset=utf-8>
  <meta name=viewport content='width=device-width,initial-scale=1'>
  <title>".h($j)."</title>
  <link rel=stylesheet href=assets/style.css>
  <script src='https://cdn.jsdelivr.net/npm/chart.js'></script></head><body>
  <header><div class=brand>Posyandu</div><nav>";
  foreach ($menu as $f => $n) echo "<a href=$f".($f === $a ? ' class=aktif' : '').">".h($n)."</a>";
  echo "</nav><span class=role>".h($r)."</span><a class=keluar href='login.php?keluar'>Keluar</a>
  </header><main><h1>".h($j)."</h1>";
}