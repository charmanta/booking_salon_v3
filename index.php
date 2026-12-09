<?php
session_start();

/* tujuan tombol Booking / Reservasi: customer yang sudah login langsung ke pilih salon,
   selain itu ke halaman login */
$peranLogin  = $_SESSION['user']['peran'] ?? '';
$linkBooking = ($peranLogin === 'pelanggan') ? 'customer/pilih_salon.php' : 'login.php';
$linkDash    = ['admin' => 'admin/dashboard.php', 'pegawai' => 'pegawai/dashboard.php'][$peranLogin] ?? 'customer/dashboard.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reservin — Booking Salon</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/theme.css">
<link rel="stylesheet" href="assets/css/auth.css">

<style>
.home-hero {
  display: flex !important;
  align-items: center;
  min-height: 600px;
  padding: 60px 8%;
  background-image:
    linear-gradient(90deg,
      rgba(96, 62, 48, 0.96) 0%,
      rgba(128, 88, 70, 0.85) 30%,
      rgba(176, 140, 118, 0.45) 52%,
      rgba(220, 200, 185, 0.10) 70%,
      rgba(255, 255, 255, 0) 85%),
    url('assets/images/model_index.jpg') !important;
  background-size: 120% auto;
  background-position: 20% 100%;
  background-repeat: no-repeat;
}

.home-hero .hero-copy { max-width: 540px; background: none; }
.home-hero .eyebrow { color: #e4c3a7; }
.home-hero h1 { color: #fffaf3; }
.home-hero h1 em { color: #f0cfb3; }
.home-hero p { color: #f2e7dc; }

@media (max-width: 768px) {
  .home-hero {
    background-image:
      linear-gradient(180deg, rgba(96,62,48,.92) 0%, rgba(128,88,70,.75) 55%, rgba(176,140,118,.3) 100%),
      url('assets/images/model_.jpg') !important;
    background-position: 70% center;
  }
}
</style>

</head>
<body class="page-home">
<header class="site-header home-header">
<nav class="site-nav">
<a href="index.php" class="active">Beranda</a>
<a href="<?= $linkBooking ?>">Booking</a>
<a href="#salon">Daftar Salon</a>
<a href="#layanan">Layanan</a>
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

<section class="home-hero">
<div class="hero-copy">
<p class="eyebrow">BEAUTY • CARE • CONFIDENCE</p>
<h1>Temukan salon favoritmu,<br><em>booking tanpa ribet.</em></h1>
<p>Reservin membantu kamu memilih salon, layanan, stylist, dan jadwal yang paling sesuai.</p>
<a href="<?= $linkBooking ?>" class="btn btn-booking">Mulai Reservasi</a>
</div>
</section>

<section class="home-intro">
<div>
<span class="section-number">01</span>
<h2>Salon yang terasa<br><em>lebih personal.</em></h2>
</div>
<p>Dari potong rambut sampai hair treatment, pilih layanan dari salon yang kamu suka dan tentukan sendiri waktu kedatangannya.</p>
</section>

<section class="home-section" id="salon">
<div class="section-head">
<div><span class="eyebrow">EXPLORE</span><h2>Pilihan Salon</h2></div>
<div class="slider-actions"><button onclick="slide('salonTrack',-1)" aria-label="Sebelumnya">←</button><button onclick="slide('salonTrack',1)" aria-label="Berikutnya">→</button></div>
</div>
<div class="horizontal-track" id="salonTrack" data-booking="<?= htmlspecialchars($linkBooking) ?>"><p class="salon-status" id="salonStatus">Memuat salon...</p>
</div></article>
</div>
</section>

<section class="image-banner">
<img src="assets/images/produk_salon.jpg" alt="Detail rambut setelah treatment">
<div><span class="eyebrow">SELF CARE SESSION</span><h2>Good hair day<br><em>starts here.</em></h2><a href="<?= $linkBooking ?>" class="btn btn-booking">Booking Sekarang</a></div>
</section>

<section class="home-section" id="layanan">
<div class="section-head">
<div><span class="eyebrow">SERVICES</span><h2>Layanan Salon</h2></div>
<div class="slider-actions"><button onclick="slide('serviceTrack',-1)">←</button><button onclick="slide('serviceTrack',1)">→</button></div>
</div>
<div class="horizontal-track service-track" id="serviceTrack">
<div class="service-card"><span>01</span><h3>Cut & Style</h3><p>Potong dan styling yang disesuaikan dengan bentuk wajah dan gaya kamu.</p><a href="<?= $linkBooking ?>">Book now</a></div>
<div class="service-card"><span>02</span><h3>Color & Highlights</h3><p>Balayage, coloring, hingga highlight dengan pilihan warna yang bisa disesuaikan.</p><a href="<?= $linkBooking ?>">Book now</a></div>
<div class="service-card"><span>03</span><h3>Treatment & Care</h3><p>Creambath, hair spa, keratin, dan perawatan untuk rambut lebih sehat.</p><a href="<?= $linkBooking ?>">Book now</a></div>
<div class="service-card"><span>04</span><h3>Blowout & Finish</h3><p>Blowout sleek, volume, atau wave untuk acara spesial maupun sehari-hari.</p><a href="<?= $linkBooking ?>">Book now</a></div>
<div class="service-card"><span>05</span><h3>Bridal & Event</h3><p>Persiapan hairdo untuk pernikahan dan berbagai acara penting.</p><a href="<?= $linkBooking ?>">Book now</a></div>
</div>
</section>

<footer class="site-footer">
<div><h3>Reservin</h3><p class="foot-text">Booking salon lebih mudah, rapi, dan sesuai jadwal.</p></div>
<div class="foot-right"><small>Butuh perawatan?</small><a href="<?= $linkBooking ?>" class="foot-link">Book your next look →</a></div>
<div class="copy">© RESERVIN · BOOKING SALON</div>
</footer>

<script>
function slide(id,direction){
 const el=document.getElementById(id);
 el.scrollBy({left:direction*390,behavior:'smooth'});
}
document.querySelectorAll('.horizontal-track').forEach(track=>{
 let down=false,startX=0,scroll=0;
 track.addEventListener('mousedown',e=>{down=true;startX=e.pageX-track.offsetLeft;scroll=track.scrollLeft;track.classList.add('dragging')});
 window.addEventListener('mouseup',()=>{down=false;track.classList.remove('dragging')});
 track.addEventListener('mouseleave',()=>{down=false;track.classList.remove('dragging')});
 track.addEventListener('mousemove',e=>{if(!down)return;e.preventDefault();track.scrollLeft=scroll-(e.pageX-track.offsetLeft-startX)*1.2});
});
</script>

<style>
/* ===== Kartu salon: naik, bayangan, gambar membesar, garis emas di bawah (seperti kartu di dashboard) ===== */
.salon-showcase { position: relative; overflow: hidden; cursor: pointer;
    transition: transform .3s ease, box-shadow .3s ease, background-color .3s ease; }
.salon-showcase img { transition: transform .6s cubic-bezier(.16, 1, .3, 1); }
.salon-showcase::after { content: ""; position: absolute; left: 0; right: 0; bottom: 0; height: 3px;
    background: #c9a070; transform: scaleX(0); transform-origin: left; transition: transform .35s ease; }
.salon-showcase:hover { transform: translateY(-8px); box-shadow: 0 18px 34px rgba(43, 30, 25, .16); background-color: #ede4d8; }
.salon-showcase:hover img { transform: scale(1.06); }
.salon-showcase:hover::after { transform: scaleX(1); }
.salon-showcase a { transition: letter-spacing .25s ease, transform .25s ease; }
.salon-showcase:hover a { letter-spacing: .04em; }
</style>
<script>
/* klik di mana saja pada kartu salon = sama seperti klik "Pilih salon" */
document.querySelectorAll('.salon-showcase').forEach(function (k) {
    k.addEventListener('click', function (e) {
        var a = k.querySelector('a');
        if (a && !e.target.closest('a')) window.location.href = a.href;
    });
});
</script>
<script>
/* REST: GET /api/salon -> daftar salon dari database lewat API, diperbarui otomatis tiap 5 detik */
(function () {
    const track = document.getElementById("salonTrack");
    const status = document.getElementById("salonStatus");
    const linkBooking = track.dataset.booking;
    const cadangan = ["assets/images/Glow Studio.jpg", "assets/images/ayu_salon.jpg", "assets/images/produk_salon.jpg"];

    function esc(x) { const d = document.createElement("div"); d.textContent = x == null ? "" : x; return d.innerHTML; }
    function kota(s) {
        if (s.kota) return s.kota;
        const bagian = (s.alamat || "").split(",");
        return bagian[bagian.length - 1].trim() || "Indonesia";
    }

    let terakhir = null;   // sidik data terakhir; kartu digambar ulang hanya bila datanya berubah

    function gambar(data) {
        const geser = track.scrollLeft;
        track.innerHTML = "";
        data.forEach(function (s, i) {
            const img = s.foto || cadangan[i % cadangan.length];
            const a = document.createElement("article");
            a.className = "salon-showcase";
            a.innerHTML =
                '<img src="' + esc(img) + '" alt="' + esc(s.nama_salon) + '" onerror="this.onerror=null;this.src=\'' + cadangan[0] + '\'">' +
                "<div><span>" + esc(kota(s)) + "</span><h3>" + esc(s.nama_salon) + "</h3>" +
                "<p>" + esc(s.deskripsi || "Perawatan rambut dan kecantikan di " + kota(s) + ".") + "</p>" +
                '<a href="' + esc(linkBooking) + '">Pilih salon →</a></div>';
            a.addEventListener("click", function (e) { if (!e.target.closest("a")) window.location.href = linkBooking; });
            track.appendChild(a);
        });
        track.scrollLeft = geser;
    }

    function muat(pertama) {
        fetch("api/index.php/salon?_=" + Date.now(), { credentials: "same-origin", cache: "no-store" })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok || !j.data.length) {
                    if (pertama) status.textContent = "Belum ada salon yang terdaftar.";
                    return;
                }
                const sidik = JSON.stringify(j.data);
                if (sidik === terakhir) return;      // tidak ada perubahan
                terakhir = sidik;
                gambar(j.data);
            })
            .catch(function () {
                if (pertama) status.textContent = "Daftar salon tidak dapat dimuat. Pastikan folder api/ sudah terpasang.";
            });
    }

    muat(true);
    /* otomatis: cek perubahan tiap 5 detik (berhenti saat tab tidak dilihat), tanpa perlu F5 */
    setInterval(function () { if (!document.hidden) muat(false); }, 5000);
    document.addEventListener("visibilitychange", function () { if (!document.hidden) muat(false); });
})();
</script>
<style>.salon-status{padding:40px 8%;color:#8a6a5a}</style>
<style>
/* ===== Kartu layanan: naik, bayangan, garis emas di bawah, nomor & judul berubah warna ===== */
.service-card { position: relative; overflow: hidden; cursor: pointer;
    transition: transform .3s ease, box-shadow .3s ease, background-color .3s ease, border-color .3s ease; }
.service-card::after { content: ""; position: absolute; left: 0; right: 0; bottom: 0; height: 3px;
    background: #c9a070; transform: scaleX(0); transform-origin: left; transition: transform .35s ease; }
.service-card > span, .service-card h3 { transition: color .3s ease, transform .3s ease; }
.service-card:hover { transform: translateY(-8px); box-shadow: 0 18px 34px rgba(43, 30, 25, .14); background-color: #fbf7f1; border-color: #d8bd9a; }
.service-card:hover::after { transform: scaleX(1); }
.service-card:hover > span { color: #b88a55; }
.service-card:hover h3 { transform: translateX(4px); }
.service-card a { display: inline-block; transition: letter-spacing .25s ease, transform .25s ease; }
.service-card:hover a { letter-spacing: .05em; }
.service-card:active { transform: translateY(-3px) scale(.99); }
</style>
<script>
/* klik di mana saja pada kartu layanan = sama seperti klik "Book now" */
document.querySelectorAll('.service-card').forEach(function (k) {
    k.addEventListener('click', function (e) {
        var a = k.querySelector('a');
        if (a && !e.target.closest('a')) window.location.href = a.href;
    });
});
</script>
</body>
</html>