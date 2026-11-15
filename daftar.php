<?php session_start(); ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Daftar - Reservin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/theme.css">
<link rel="stylesheet" href="assets/css/auth.css">

<style>
.pilih-akun {
  max-width: 1100px;
  margin: 0 auto;
  padding: 70px 24px 60px;
  text-align: center;
}
.pilih-akun h1 {
  font-family: 'Cormorant Garamond', serif;
  font-weight: 500;
  font-size: 3rem;
  letter-spacing: .25em;
  text-transform: uppercase;
  color: #2b1f1a;
  margin: 0 0 12px;
}
.pilih-akun .lead {
  font-family: 'Jost', sans-serif;
  color: #8a6a5a;
  letter-spacing: .04em;
  margin: 0 0 48px;
}
.akun-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 30px;
  max-width: 1030px;
  margin: 0 auto;
  text-align: left;
}
.akun-card {
  display: flex;
  flex-direction: column;
  background: #fff;
  border: 1px solid #eadfd4;
  padding: 34px 35px 36px;
}
.akun-card .tag {
  font-family: 'Jost', sans-serif;
  font-size: .72rem;
  font-weight: 600;
  letter-spacing: .2em;
  text-transform: uppercase;
  color: #8a6a5a;
}
.akun-card h2 {
  font-family: 'Cormorant Garamond', serif;
  font-weight: 500;
  font-size: 1.9rem;
  color: #2b1f1a;
  margin: 8px 0 12px;
}
.akun-card p {
  font-family: 'Jost', sans-serif;
  color: #7a6358;
  line-height: 1.7;
  margin: 0 0 18px;
}
.akun-card ul {
  font-family: 'Jost', sans-serif;
  color: #3a2b24;
  margin: 0 0 32px;
  padding-left: 20px;
  line-height: 1.9;
  flex: 1;
}
.akun-card .btn-block {
  display: block;
  text-align: center;
  text-decoration: none;
  background: #c9a075;
  color: #2b1f1a;
  font-family: 'Jost', sans-serif;
  font-weight: 600;
  font-size: .85rem;
  letter-spacing: .2em;
  text-transform: uppercase;
  padding: 20px 16px;
}
.akun-card .btn-block:hover { background: #b98f63; }
.pilih-akun .foot-note {
  font-family: 'Jost', sans-serif;
  color: #8a6a5a;
  margin-top: 44px;
  font-size: .95rem;
}
.pilih-akun .foot-note a { color: #2b1f1a; font-weight: 600; }

@media (max-width: 768px) {
  .akun-grid { grid-template-columns: 1fr; }
  .pilih-akun h1 { font-size: 2.2rem; }
}
</style>
</head>
<body class="page-home">

<header class="site-header home-header">
<nav class="site-nav">
<a href="index.php">Beranda</a>
<a href="login.php">Booking</a>
<a href="index.php#salon">Daftar Salon</a>
<a href="index.php#layanan">Layanan</a>
</nav>
<a class="brand" href="index.php" aria-label="Reservin">
<span class="brand-name">RESERVIN</span>
<span class="brand-sub"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="6" cy="18" r="3"/><circle cx="18" cy="18" r="3"/><path d="M8 16 19 3M16 16 5 3"/></svg> Salon Booking</span>
</a>
<div class="header-right">
<a href="login.php" class="btn-ghost">Masuk</a>
<a href="daftar.php" class="btn-solid">Daftar</a>
</div>
</header>

<main class="pilih-akun">
    <h1>Daftar</h1>
    <p class="lead">Pilih jenis akun yang ingin kamu buat.</p>

    <div class="akun-grid">

        <!-- Customer -->
        <article class="akun-card">
            <span class="tag">Pelanggan</span>
            <h2>Saya customer</h2>
            <p>Cari salon, pilih layanan, dan booking jadwal perawatan.</p>
            <ul>
                <li>Booking salon favorit</li>
                <li>Pilih layanan &amp; jadwal</li>
                <li>Pantau status booking</li>
            </ul>
            <a href="registrasi.php" class="btn-block">Daftar sebagai customer</a>
        </article>

        <!-- Pemilik salon -->
        <article class="akun-card">
            <span class="tag">Pemilik salon</span>
            <h2>Saya pemilik salon</h2>
            <p>Kelola salonmu, layanan, pegawai, dan jadwal dalam satu tempat.</p>
            <ul>
                <li>Atur data &amp; jam operasional</li>
                <li>Kelola layanan dan pegawai</li>
                <li>Akses dashboard admin</li>
            </ul>
            <a href="daftar_salon.php" class="btn-block">Daftarkan salon</a>
        </article>

    </div>

    <p class="foot-note">Sudah punya akun? <a href="login.php">Masuk</a> atau pilih jenis akun di atas.</p>
</main>

</body>
</html>