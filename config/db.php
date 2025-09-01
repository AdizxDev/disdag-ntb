<?php
$host = 'localhost';
$user = 'root';
$pass = '';         // ganti jika ada password MySQL
$db   = 'disdag_ntb';

$mysqli = new mysqli($host, $user, $pass, $db);
if ($mysqli->connect_errno) {
  die('Gagal konek DB: '.$mysqli->connect_error);
}
$mysqli->set_charset('utf8mb4');
