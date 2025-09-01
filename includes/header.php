<?php if (session_status() === PHP_SESSION_NONE) session_start(); ?>
<?php require_once __DIR__.'/../config/config.php'; ?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Disdag Dashboard</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- Bootstrap 5 -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
  <link href="<?= BASE_URL ?>/assets/css/custom.css" rel="stylesheet">
</head>
<body>
<div class="d-flex">
  <!-- Sidebar -->
  <aside class="sidebar p-3 border-end">
    <div class="d-flex align-items-center mb-3">
      <i class="bi bi-shop-window fs-3 me-2"></i>
      <strong>Disdag Dashboard</strong>
    </div>
    <div class="small text-secondary mb-2">Pelayanan Publik</div>
    <ul class="nav nav-pills flex-column gap-1">
      <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/pages/dashboard.php"><i class="bi bi-speedometer2 me-2"></i>Ringkasan</a></li>
      <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/pages/analisis_harga.php"><i class="bi bi-graph-up me-2"></i>Analisis Harga</a></li>
      <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/pages/dampak_kebijakan.php"><i class="bi bi-sliders me-2"></i>Dampak Kebijakan</a></li>
      <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/pages/perbandingan_pasar.php"><i class="bi bi-geo-alt me-2"></i>Perbandingan Pasar</a></li>
      <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/pages/unggah_dan_etl.php"><i class="bi bi-cloud-upload me-2"></i>Unggah Data & ETL</a></li>
      <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/pages/alert.php"><i class="bi bi-exclamation-triangle me-2"></i>Alert</a></li>
      <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/pages/umpan_balik.php"><i class="bi bi-chat-dots me-2"></i>Umpan Balik</a></li>
      <li class="nav-item"><a class="nav-link" href="<?= BASE_URL ?>/pages/pengaturan.php"><i class="bi bi-gear me-2"></i>Pengaturan</a></li>
      <li class="nav-item"><a class="nav-link text-danger" href="<?= BASE_URL ?>/auth/logout.php"><i class="bi bi-box-arrow-right me-2"></i>Logout</a></li>
    </ul>
  </aside>

  <!-- Main -->
  <main class="flex-grow-1">
    <!-- Topbar -->
    <div class="topbar d-flex align-items-center justify-content-between px-3 py-2 border-bottom bg-white">
      <form class="d-none d-md-flex" role="search">
        <input class="form-control form-control-sm" type="search"
               placeholder="Cari komoditas, pasar, kebijakan..." aria-label="Search">
      </form>
      <div class="d-flex align-items-center gap-2">
        <a class="btn btn-sm btn-outline-secondary" href="#"><i class="bi bi-box-arrow-up"></i> Ekspor</a>
        <a class="btn btn-sm btn-dark" href="#"><i class="bi bi-bell"></i> Notifikasi</a>
        <div class="vr"></div>
        <div class="small text-muted">
          <?php if (isset($_SESSION['user'])): ?>
            <i class="bi bi-person-circle"></i> <?= htmlspecialchars($_SESSION['user']['name']) ?>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <div class="container-fluid py-3">
