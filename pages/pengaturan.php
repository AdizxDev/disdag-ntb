<?php require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/auth_check.php';
include __DIR__.'/../includes/header.php'; ?>
<h4>Pengaturan</h4>
<ul>
  <li>Profil: <?= htmlspecialchars($_SESSION['user']['name']) ?> (<?= htmlspecialchars($_SESSION['user']['email']) ?>)</li>
  <li><a class="text-danger" href="<?= BASE_URL ?>/auth/logout.php">Logout</a></li>
</ul>
<?php include __DIR__.'/../includes/footer.php'; ?>
