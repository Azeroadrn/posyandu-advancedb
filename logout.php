<?php
declare(strict_types=1);

/**
 * Proses Logout: Menghapus seluruh sesi aktif dan mengarahkan kembali ke index.php.
 */

require_once __DIR__ . '/includes/session.php';

destroySessionAndLogout();

header('Location: index.php');
exit;
