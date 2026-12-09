<?php require 'config.php';   

if (isset($_GET['keluar'])) {
  $_SESSION = [];
  $c = session_get_cookie_params();
  setcookie(session_name(), '', time() - 42000, $c['path'], $c['domain'], $c['secure'], $c['httponly']);
  session_destroy();
  header('Location: login.php'); exit;
}

$pesan = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $u = trim($_POST['username'] ?? '');
  $p = $_POST['password'] ?? '';
  foreach ($akun as $role => [$user, $pass]) {
    if ($u === $user && hash_equals($pass, $p)) {
      session_regenerate_id(true);
      $_SESSION['role'] = $role;
      header('Location: index.php'); exit;
    }
  }
  $pesan = 'Username atau password salah.';
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>Login | Sistem Informasi Posyandu</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body class="halaman-login">
  <div class="login-box">
    <h1>Sistem Informasi Posyandu</h1>
    <p class="sub">Masuk dengan akun MariaDB masing-masing role</p>

    <?php if ($pesan): ?><p class="err"><?= h($pesan) ?></p><?php endif; ?>

    <form method="post" class="login-form">
      <label>Username
        <input type="text" name="username" required autofocus>
      </label>
      <label>Password
        <input type="password" name="password" placeholder="••••••••" required>
      </label>
      <button type="submit">Masuk</button>
    </form>

    <p class="hint">Akun: <code>admin_posyandu</code>, <code>kader_posyandu</code>, <code>viewer_kelurahan</code></p>
  </div>
</body>
</html>