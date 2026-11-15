<?php
session_start();
require_once __DIR__ . '/koneksi.php'; // koneksi database ($pdo)

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $login    = trim($_POST['email'] ?? '');   // bisa email (admin/customer) atau username (pegawai)
    $password = $_POST['password'] ?? '';

    if ($login === '' || $password === '') {
        $error = 'Email/username dan password wajib diisi.';
    } else {
        // 1. admin / customer -> tabel user (pakai email)
        $q = $pdo->prepare("SELECT * FROM user WHERE email = ?");
        $q->execute([$login]);
        $user = $q->fetch();

        // password polos untuk tahap belajar; nanti ganti password_verify()
        if ($user && $user['password'] === $password) {
            $peran = $user['role'] === 'customer' ? 'pelanggan' : $user['role'];

            $_SESSION['user'] = [
                'id'    => (int)$user['id_user'],
                'nama'  => $user['nama'],
                'peran' => $peran,
            ];

            if ($peran === 'admin') {
                $s = $pdo->prepare("SELECT id_salon FROM salon WHERE id_user = ?");
                $s->execute([$user['id_user']]);
                $_SESSION['id_salon'] = (int)$s->fetchColumn();
                header('Location: admin/dashboard.php');
            } else {
                header('Location: customer/dashboard.php');
            }
            exit;
        }

        // 2. pegawai -> tabel pegawai (pakai username)
        $q = $pdo->prepare("SELECT * FROM pegawai WHERE username = ?");
        $q->execute([$login]);
        $pg = $q->fetch();

        if ($pg && $pg['password'] !== null && $pg['password'] === $password) {
            $_SESSION['user'] = [
                'id'    => (int)$pg['id_pegawai'],
                'nama'  => $pg['nama_pegawai'],
                'peran' => 'pegawai',
            ];
            $_SESSION['id_salon']   = (int)$pg['id_salon'];
            $_SESSION['id_pegawai'] = (int)$pg['id_pegawai'];

            header('Location: Pegawai/dashboard.php');
            exit;
        }

        $error = 'Email/username atau password salah.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - Reservin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body class="page-split">

<main class="split">

    <!-- ===== PANEL KIRI ===== -->
    <section class="split-left" style="--panel-img:url('assets/images/alat_salon.jpg')">
        <a class="panel-brand" href="index.php" aria-label="Reservin">
            <span class="name">RESERVIN</span>
            <span class="sub">Salon Booking</span>
        </a>

        <h2>Selamat datang kembali</h2>
        <p>Masuk untuk melanjutkan. Kamu bisa login sebagai admin, pegawai, atau customer.</p>

        <a class="panel-foot" href="index.php">Kembali ke beranda</a>
    </section>

    <!-- ===== PANEL KANAN (FORM) ===== -->
    <section class="split-right">
        <a class="back-link" href="index.php">← Kembali ke beranda</a>

        <h1>Masuk</h1>
        <p class="lead">Masuk ke akun Reservin kamu.</p>

        <form method="post" action="login.php">
            <?php if ($error): ?>
                <div class="alert-error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <div class="field">
                <label>Email / Username</label>
<input type="text" name="email" placeholder="Email atau username" required>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Masukkan password" required>
            </div>

            <button type="submit" class="btn-block">Login</button>
        </form>

        <div class="form-links">
            Belum punya akun? <a href="registrasi.php">Registrasi customer</a><br>
            Punya salon? <a href="daftar_salon.php">Daftarkan salon</a><br>
            Bingung pilih? <a href="daftar.php">Lihat jenis akun</a>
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