<?php
/* pegawai/versi.php — sidik data salon pegawai ini, dipanggil berkala oleh admin.js */
define('PG_AJAX', true);
require_once __DIR__ . '/_pegawai.php';
require_once __DIR__ . '/../versi_data.php';   // di folder utama, sejajar koneksi.php

header('Cache-Control: no-store');
pg_json(['ok' => true, 'v' => rsv_sidik_salon($pdo, (int)$PG['id_salon'])]);