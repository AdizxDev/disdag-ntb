<?php require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../config/db.php';
require_once __DIR__.'/../includes/auth_check.php';
include __DIR__.'/../includes/header.php';

$rows = $mysqli->query("SELECT * FROM alerts ORDER BY is_active DESC, created_at DESC");
?>
<h4>Alert</h4>
<table class="table table-sm align-middle">
  <thead class="table-light">
    <tr><th>Level</th><th>Judul</th><th>Status</th><th>Dibuat</th></tr>
  </thead>
  <tbody>
    <?php while($r=$rows->fetch_assoc()): ?>
      <tr>
        <td><span class="badge bg-<?= $r['level']=='kritis'?'danger':($r['level']=='moderat'?'warning':'secondary') ?>">
          <?= htmlspecialchars($r['level']) ?></span></td>
        <td><?= htmlspecialchars($r['title']) ?></td>
        <td><?= $r['is_active']?'Aktif':'Nonaktif' ?></td>
        <td><?= $r['created_at'] ?></td>
      </tr>
    <?php endwhile; ?>
  </tbody>
</table>
<?php include __DIR__.'/../includes/footer.php'; ?>
