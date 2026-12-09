<?php
/* Registrasi.php: formulir saja. Penyimpanan dilakukan REST API: POST /api/daftar (api/index.php) */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registrasi - Reservin</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body class="page-split">

<main class="split">

    <!-- ===== PANEL KIRI ===== -->
    <section class="split-left" style="--panel-img:url('assets/images/warna_rambut.jpg')">
        <a class="panel-brand" href="index.php" aria-label="Reservin">
            <span class="name">RESERVIN</span>
            <span class="sub">Salon Booking</span>
        </a>

        <h2>Booking jadi lebih mudah</h2>
        <p>Buat akun untuk memilih salon dan menentukan jadwal perawatanmu.</p>

        <a class="panel-foot" href="index.php">Kembali ke beranda</a>
    </section>

    <!-- ===== PANEL KANAN (FORM) ===== -->
    <section class="split-right">
        <a class="back-link" href="daftar.php">← Kembali ke pilihan akun</a>

        <h1>Registrasi</h1>
        <p class="lead">Isi data pelangganmu di Reservin.</p>

        <form id="formReg" novalidate>
            <div class="alert-error" id="pesan" style="display:none"></div>

            <div class="field">
                <label for="nama">Nama Lengkap</label>
                <input type="text" id="nama" name="nama" placeholder="Masukkan nama lengkap" required>
            </div>
            <div class="field">
                <label for="hp">No. HP</label>
                <input type="tel" id="hp" name="hp" placeholder="Masukkan nomor HP" required>
            </div>
            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" placeholder="Email untuk masuk" required>
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" placeholder="Buat password (min. 6 karakter)" required>
            </div>
            <div class="field">
                <label for="konfirmasi">Konfirmasi Password</label>
                <input type="password" id="konfirmasi" name="konfirmasi" placeholder="Ulangi password" required>
            </div>

            <button type="submit" class="btn-block" id="btnDaftar">Daftar</button>
        </form>

        <div class="form-links">
            Sudah punya akun? <a href="login.php">Masuk</a>
        </div>
    </section>

</main>

<script>
window.addEventListener("error", function (e) {
    const p = document.getElementById("pesan");
    if (p) { p.textContent = "Error JavaScript: " + e.message; p.style.display = "block"; }
});
/* REST: POST /api/daftar -> membuat akun customer di database */
document.getElementById("formReg").addEventListener("submit", function (e) {
    e.preventDefault();
    const pesan = document.getElementById("pesan"), btn = document.getElementById("btnDaftar");
    function salah(t) { pesan.textContent = t; pesan.style.display = "block"; btn.disabled = false; }
    pesan.style.display = "none";
    const v = function (id) { return document.getElementById(id).value; };
    const data = { nama: v("nama").trim(), hp: v("hp").trim(), email: v("email").trim(), password: v("password"), konfirmasi: v("konfirmasi") };
    if (!data.nama || !data.hp || !data.email || !data.password) { salah("Semua kolom wajib diisi."); return; }
    if (data.password !== data.konfirmasi) { salah("Konfirmasi password tidak sama."); return; }
    btn.disabled = true;
    fetch("api/index.php/daftar", {
        method: "POST", headers: { "Content-Type": "application/json" },
        body: JSON.stringify(data), credentials: "same-origin"
    })
        .then(function (r) {
            return r.text().then(function (teks) {
                let j = null;
                try { j = JSON.parse(teks); } catch (x) {}
                if (!j) { salah("Server membalas HTTP " + r.status + " (bukan JSON). Pastikan folder api/ dan file api/index.php terbaru sudah terpasang. Awal balasan: " + teks.replace(/<[^>]*>/g, " ").trim().slice(0, 120)); return; }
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