<?php
/* =====================================================================
   RESERVIN — PILIH SALON (customer/pilih_salon.php)
   Klik "Pilih Salon" -> langsung ke halaman reservasi (booking.php)
   Daftar salon & fasilitas diambil lewat REST API: GET /api/salon
   ===================================================================== */
require_once __DIR__ . '/includes/init.php';

$page_title   = 'Pilih Salon';
$current_page = 'pilih_salon.php';
$body_class   = 'p-pilih';
$live_refresh = 'salon';   // halaman memuat ulang sendiri bila data salon berubah

// Script: ambil salon dari API, gambar kartunya, lalu carousel (tombol geser + drag).
// Perpindahan halaman TIDAK lewat JS.
$extra_js = <<<'JS'
<script>
function slide(d) {
    var c = document.getElementById("salonCarousel");
    if (c) c.scrollBy({ left: d * 390, behavior: "smooth" });
}

/* ===== ambil daftar salon dari REST API ===== */
(function () {
    var wadah = document.getElementById("salonCarousel");
    if (!wadah) return;

    function el(tag, kelas, teks) {
        var x = document.createElement(tag);
        if (kelas) x.className = kelas;
        if (teks !== undefined) x.textContent = teks;
        return x;
    }

    function pesan(teks) {
        wadah.innerHTML = "";
        wadah.appendChild(el("p", "", teks));
    }

    function gambar(daftar) {
        wadah.innerHTML = "";
        if (!daftar.length) { pesan("Belum ada salon terdaftar."); return; }

        daftar.forEach(function (s) {
            var jam = String(s.jam_operasional || "").trim();
            var kotaJam = (s.kota || "") + (jam !== "" ? " · " + jam : "");

            var kartu = el("article", "salon-card-new");

            var img = el("img");
            img.src = "../" + (s.foto || "assets/images/luna_salon.jpg");
            img.alt = s.nama_salon;
            img.loading = "lazy";
            img.draggable = false;
            kartu.appendChild(img);

            var isi = el("div", "salon-card-body");
            isi.appendChild(el("span", "", kotaJam));
            isi.appendChild(el("h2", "", s.nama_salon));
            isi.appendChild(el("p", "", s.alamat || ""));

            var chips = el("div", "chips");
            (s.fasilitas || []).forEach(function (f) { chips.appendChild(el("b", "", f)); });
            isi.appendChild(chips);

            /* link biasa langsung ke halaman reservasi */
            var a = el("a", "btn-pilih-salon", "Pilih Salon \u2192");
            a.href = "booking.php?id_salon=" + encodeURIComponent(s.id_salon);
            a.draggable = false;
            isi.appendChild(a);

            kartu.appendChild(isi);
            wadah.appendChild(kartu);
        });
    }

    pesan("Memuat salon…");
    fetch(new URL("../api/index.php/salon", location.href), { credentials: "same-origin" })
        .then(function (r) { return r.json(); })
        .then(function (j) {
            if (!j.ok) { pesan(j.pesan || "Gagal memuat daftar salon."); return; }
            gambar(j.data || []);
        })
        .catch(function () { pesan("Tidak dapat terhubung ke server."); });
})();

function slide(d) {
    var c = document.getElementById("salonCarousel");
    if (c) c.scrollBy({ left: d * 390, behavior: "smooth" });
}

(function () {
    var c = document.getElementById("salonCarousel");
    if (!c) return;

    var down = false, moved = false, startX = 0, scrollLeft = 0;

    c.addEventListener("mousedown", function (e) {
        down = true;
        moved = false;
        startX = e.pageX - c.offsetLeft;
        scrollLeft = c.scrollLeft;
    });

    window.addEventListener("mouseup", function () {
        down = false;
        c.classList.remove("dragging");
    });

    c.addEventListener("mousemove", function (e) {
        if (!down) return;
        var jarak = e.pageX - c.offsetLeft - startX;
        if (Math.abs(jarak) > 5) {
            moved = true;
            c.classList.add("dragging");
        }
        if (moved) {
            e.preventDefault();
            c.scrollLeft = scrollLeft - jarak * 1.2;
        }
    });

    // Kalau user habis menggeser (drag), jangan anggap itu klik link
    c.addEventListener("click", function (e) {
        if (moved) {
            e.preventDefault();
            e.stopPropagation();
            moved = false;
        }
    }, true);
})();
</script>
JS;

require __DIR__ . '/includes/header.php';
?>

<main class="select-page">

    <div class="select-heading">
        
        <h1>Pilih salon yang kamu suka.</h1>
        <p>Geser ke samping untuk melihat salon dan cabang lainnya.</p>
    </div>

    <div class="slider-actions select-actions">
        <button type="button" onclick="slide(-1)" aria-label="Geser salon ke kiri">&larr;</button>
        <button type="button" onclick="slide(1)" aria-label="Geser salon ke kanan">&rarr;</button>
    </div>

    <!-- Kartu salon diisi JavaScript dari GET /api/salon -->
    <div class="salon-carousel" id="salonCarousel"></div>

</main>

<?php require __DIR__ . '/includes/footer.php'; ?>