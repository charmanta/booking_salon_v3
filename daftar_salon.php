<?php
/* daftar_salon.php: formulir saja. Penyimpanan dilakukan REST API: POST /api/daftar_salon (api/index.php) */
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

        <form id="formSalon" novalidate>
            <div class="alert-error" id="pesan" style="display:none"></div>

            <h3>Data salon</h3>
            <div class="field">
                <label for="nama_salon">Nama Salon</label>
                <input type="text" id="nama_salon" name="nama_salon" placeholder="Contoh: Luna Salon" required>
            </div>
            <div class="field">
                <label for="alamat_salon">Alamat Salon</label>
                <input type="text" id="alamat_salon" name="alamat_salon" placeholder="Nama jalan dan nomor" required>
            </div>
            <!-- [BARU] kota, dipakai di kartu "Pilihan Salon" -->
            <div class="field">
                <label for="kota">Kota</label>
                <input type="text" id="kota" name="kota" placeholder="Contoh: Bandung" required>
            </div>
            <div class="field">
                <label for="jam_operasional">Jam Operasional</label>
                <input type="text" id="jam_operasional" name="jam_operasional" placeholder="Contoh: 09.00 - 20.00" required>
            </div>

            <!-- [BARU] rekening tujuan transfer customer -->
            <h3>Rekening pembayaran</h3>
            <div class="field">
                <label for="nama_bank">Nama Bank</label>
                <input type="text" id="nama_bank" name="nama_bank" placeholder="Contoh: BCA" required>
            </div>
            <div class="field">
                <label for="nomor_rekening">Nomor Rekening</label>
                <input type="text" id="nomor_rekening" name="nomor_rekening" placeholder="Nomor rekening salon" required>
            </div>
            <div class="field">
                <label for="atas_nama">Atas Nama</label>
                <input type="text" id="atas_nama" name="atas_nama" placeholder="Nama pemilik rekening" required>
            </div>

            <h3>Akun admin</h3>
            <div class="field">
                <label for="nama_admin">Nama Admin</label>
                <input type="text" id="nama_admin" name="nama_admin" placeholder="Nama lengkap admin" required>
            </div>
            <!-- [GANTI] username -> email (tabel user memakai email untuk login) -->
            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" placeholder="Email untuk masuk" required>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Buat password" required>
            </div>
            <div class="field">
                <label for="konfirmasi">Konfirmasi Password</label>
                <input type="password" id="konfirmasi" name="konfirmasi" placeholder="Ulangi password" required>
            </div>

            <button type="submit" class="btn-block" id="btnDaftar">Daftarkan Salon</button>
        </form>

        <div class="form-links">
            Sudah ada akun? <a href="login.php">Masuk</a>
        </div>
        </section>

</main>

<script>
window.addEventListener("error", function (e) {
    const p = document.getElementById("pesan");
    if (p) { p.textContent = "Error JavaScript: " + e.message; p.style.display = "block"; }
});
/* REST: POST /api/daftar_salon -> membuat akun admin + salon di database */
document.getElementById("formSalon").addEventListener("submit", function (e) {
    e.preventDefault();
    const pesan = document.getElementById("pesan"), btn = document.getElementById("btnDaftar");
    function salah(t) { pesan.textContent = t; pesan.style.display = "block"; btn.disabled = false; pesan.scrollIntoView({ block: "center" }); }
    pesan.style.display = "none";
    const kolom = ["nama_salon", "alamat_salon", "kota", "jam_operasional", "nama_bank", "nomor_rekening", "atas_nama", "nama_admin", "email", "password", "konfirmasi"];
    const data = {};
    kolom.forEach(function (k) { const v = document.getElementById(k).value; data[k] = (k === "password" || k === "konfirmasi") ? v : v.trim(); });
    for (let i = 0; i < kolom.length; i++) {
        if (kolom[i] !== "konfirmasi" && data[kolom[i]] === "") { salah("Semua kolom wajib diisi."); return; }
    }
    if (data.password !== data.konfirmasi) { salah("Konfirmasi password tidak sama."); return; }
    btn.disabled = true;
    fetch("api/index.php/daftar_salon", {
        method: "POST", headers: { "Content-Type": "application/json" },
        body: JSON.stringify(data), credentials: "same-origin"
    })
        .then(function (r) {
            return r.text().then(function (teks) {
                let j = null;
                try { j = JSON.parse(teks); } catch (x) {}
                if (!j) { salah("Server membalas HTTP " + r.status + " (bukan JSON). Pastikan api/index.php terbaru sudah terpasang. Awal balasan: " + teks.replace(/<[^>]*>/g, " ").trim().slice(0, 120)); return; }
                if (!j.ok) { salah(j.pesan || "Gagal (HTTP " + r.status + ")."); return; }
                window.location.href = j.redirect;
            });
        })
        .catch(function (err) { salah("Tidak dapat terhubung ke server: " + err.message); });
});
</script>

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