<?php
/* logout.php: keluar lewat REST API: DELETE /api/sesi
   Pakai ?peran=admin | pegawai | customer untuk keluar dari satu peran saja (tanpa itu: semua peran). */
$peran = $_GET['peran'] ?? '';
$qs = in_array($peran, ['admin', 'pegawai', 'customer'], true) ? '?peran=' . $peran : '';
?>
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"><title>Keluar - Reservin</title></head>
<body style="font-family:system-ui,sans-serif;text-align:center;padding:60px;color:#2b1e19">
<p>Sedang keluar...</p>
<noscript><p><a href="index.php">Lanjut ke beranda</a></p></noscript>
<script>
fetch("api/index.php/sesi<?= $qs ?>", { method: "DELETE", credentials: "same-origin" })
    .catch(function () {})
    .then(function () { window.location.href = "index.php"; });
</script>
</body>
</html>