<?php
session_start();
require_once __DIR__ . '/koneksi.php';   // [BARU] koneksi database ($pdo)

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $namaSalon  = trim($_POST['nama_salon'] ?? '');
    $alamat     = trim($_POST['alamat_salon'] ?? '');
    $kota       = trim($_POST['kota'] ?? '');                 // [BARU]
    $jam        = trim($_POST['jam_operasional'] ?? '');
    $namaBank   = trim($_POST['nama_bank'] ?? '');            // [BARU]
    $noRek      = trim($_POST['nomor_rekening'] ?? '');       // [BARU]
    $atasNama   = trim($_POST['atas_nama'] ?? '');            // [BARU]
    $namaAdmin  = trim($_POST['nama_admin'] ?? '');
    $email      = trim($_POST['email'] ?? '');                // [GANTI] dulu: username
    $password   = $_POST['password'] ?? '';
    $konfirm    = $_POST['konfirmasi'] ?? '';

    if ($namaSalon === '' || $alamat === '' || $kota === '' || $jam === ''
        || $namaBank === '' || $noRek === '' || $atasNama === ''
        || $namaAdmin === '' || $email === '' || $password === '') {
        $error = 'Semua kolom wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif ($password !== $konfirm) {
        $error = 'Konfirmasi password tidak sama.';
    } else {
        // [BARU] cek email belum dipakai
        $cek = $pdo->prepare("SELECT 1 FROM user WHERE email = ?");
        $cek->execute([$email]);

        if ($cek->fetch()) {
            $error = 'Email sudah terdaftar.';
        } else {
            try {
                // dua INSERT harus berhasil bersama-sama, kalau salah satu gagal dibatalkan semua
                $pdo->beginTransaction();

                // 1) akun admin (password polos untuk tahap belajar; nanti ganti password_hash)
                $pdo->prepare(
                    "INSERT INTO user (nama, email, password, role) VALUES (?, ?, ?, 'admin')"
                )->execute([$namaAdmin, $email, $password]);
                $idUser = (int)$pdo->lastInsertId();

                // 2) salon milik admin itu
                $pdo->prepare(
                    "INSERT INTO salon (id_user, nama_salon, alamat, kota, jam_operasional,
                                        nama_bank, nomor_rekening, atas_nama)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
                )->execute([$idUser, $namaSalon, $alamat, $kota, $jam,
                            $namaBank, $noRek, $atasNama]);
                $idSalon = (int)$pdo->lastInsertId();

                $pdo->commit();

                header('Location: login.php?salon=' . $idSalon);
                exit;
            } catch (PDOException $ex) {
                $pdo->rollBack();
                $error = 'Pendaftaran gagal, coba lagi.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Salon - Reservin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body class="page-split">

<main class="split">

    <!-- ===== PANEL KIRI ===== -->
    <section class="split-left" style="--panel-img:url('assets/images/produk_salon.jpg')">
        <a class="panel-brand" href="index.php" aria-label="Reservin">
            <span class="name">RESERVIN</span>
            <span class="sub">Salon Booking</span>
        </a>

        <h2>Kelola salonmu di satu tempat</h2>
        <p>Daftarkan salon, atur layanan, pegawai, dan jadwal dalam satu aplikasi.</p>

        <a class="panel-foot" href="index.php">Kembali ke beranda</a>
    </section>

    <!-- ===== PANEL KANAN (FORM) ===== -->
    <section class="split-right">
        <a class="back-link" href="daftar.php">← Kembali ke pilihan akun</a>

        <h1>Daftar Salon</h1>
        <p class="lead">Isi data untuk mendaftarkan salonmu.</p>

        <form method="post" action="daftar_salon.php">
            <?php if ($error): ?>
                <div class="alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <h3>Data salon</h3>
            <div class="field">
                <label for="nama_salon">Nama Salon</label>
                <input type="text" id="nama_salon" name="nama_salon" placeholder="Contoh: Luna Salon" value="<?= htmlspecialchars($_POST['nama_salon'] ?? '') ?>" required>
            </div>
            <div class="field">
                <label for="alamat_salon">Alamat Salon</label>
                <input type="text" id="alamat_salon" name="alamat_salon" placeholder="Nama jalan dan nomor" value="<?= htmlspecialchars($_POST['alamat_salon'] ?? '') ?>" required>
            </div>
            <!-- [BARU] kota, dipakai di kartu "Pilihan Salon" -->
            <div class="field">
                <label for="kota">Kota</label>
                <input type="text" id="kota" name="kota" placeholder="Contoh: Bandung" value="<?= htmlspecialchars($_POST['kota'] ?? '') ?>" required>
            </div>
            <div class="field">
                <label for="jam_operasional">Jam Operasional</label>
                <input type="text" id="jam_operasional" name="jam_operasional" placeholder="Contoh: 09.00 - 20.00" value="<?= htmlspecialchars($_POST['jam_operasional'] ?? '') ?>" required>
            </div>

            <!-- [BARU] rekening tujuan transfer customer -->
            <h3>Rekening pembayaran</h3>
            <div class="field">
                <label for="nama_bank">Nama Bank</label>
                <input type="text" id="nama_bank" name="nama_bank" placeholder="Contoh: BCA" value="<?= htmlspecialchars($_POST['nama_bank'] ?? '') ?>" required>
            </div>
            <div class="field">
                <label for="nomor_rekening">Nomor Rekening</label>
                <input type="text" id="nomor_rekening" name="nomor_rekening" placeholder="Nomor rekening salon" value="<?= htmlspecialchars($_POST['nomor_rekening'] ?? '') ?>" required>
            </div>
            <div class="field">
                <label for="atas_nama">Atas Nama</label>
                <input type="text" id="atas_nama" name="atas_nama" placeholder="Nama pemilik rekening" value="<?= htmlspecialchars($_POST['atas_nama'] ?? '') ?>" required>
            </div>

            <h3>Akun admin</h3>
            <div class="field">
                <label for="nama_admin">Nama Admin</label>
                <input type="text" id="nama_admin" name="nama_admin" placeholder="Nama lengkap admin" value="<?= htmlspecialchars($_POST['nama_admin'] ?? '') ?>" required>
            </div>
            <!-- [GANTI] username -> email (tabel user memakai email untuk login) -->
            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" placeholder="Email untuk masuk" value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Buat password" required>
            </div>
            <div class="field">
                <label for="konfirmasi">Konfirmasi Password</label>
                <input type="password" id="konfirmasi" name="konfirmasi" placeholder="Ulangi password" required>
            </div>

            <button type="submit" class="btn-block">Daftarkan Salon</button>
        </form>

        <div class="form-links">
            Sudah ada akun? <a href="login.php">Masuk</a>
        </div>
        </section>

</main>

<script>
document.querySelectorAll('input[type="password"]').forEach(function (input) {
  var wrap = document.createElement('div');
  wrap.style.position = 'relative';
  input.parentNode.insertBefore(wrap, input);
  wrap.appendChild(input);
  input.style.paddingRight = '48px';

  var btn = document.createElement('button');
  btn.type = 'button';
  btn.setAttribute('aria-label', 'Tampilkan password');
  btn.style.cssText =
    'position:absolute;right:14px;top:50%;transform:translateY(-50%);' +
    'background:none;border:0;padding:0;cursor:pointer;color:#8a6a5a;display:flex;align-items:center;';

  var eye = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var eyeOff = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7S1 12 1 12z"/><circle cx="12" cy="12" r="3"/><path d="M3 3l18 18"/></svg>';

  btn.innerHTML = eye;
  btn.addEventListener('click', function () {
    var hidden = input.type === 'password';
    input.type = hidden ? 'text' : 'password';
    btn.innerHTML = hidden ? eyeOff : eye;
  });
  wrap.appendChild(btn);
});
</script>

</body>
</html>