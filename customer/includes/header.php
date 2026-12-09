<?php
/* =====================================================================
   RESERVIN — LAYOUT HEADER CUSTOMER (customer/includes/header.php)
   Kerangka atas HTML pelanggan:
   - <head> (Meta, Fonts, theme.css, customer.css)
   - <body> opening
   - Include sidebar & overlay (sidebar.php)
   - Include topbar brand header (topbar.php)
   - Pembaruan otomatis (tanpa F5) bila halaman mengisi $live_refresh
   ===================================================================== */
$judul = isset($page_title) ? $page_title . ' — Reservin' : 'Reservin Salon Booking';
$kelasBody = isset($body_class) ? ' ' . $body_class : '';

/* pembaruan otomatis: aktif otomatis di Pilih Salon & Riwayat (tidak perlu mengubah file halamannya) */
if (empty($live_refresh) && isset($current_page)) {
    $petaLive = ['pilih_salon.php' => 'salon', 'riwayat.php' => 'reservasi'];
    $live_refresh = $petaLive[$current_page] ?? '';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($judul) ?></title>

    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- CSS Global Tema & Customer -->
    <link rel="stylesheet" href="../assets/css/theme.css">
    <link rel="stylesheet" href="css/customer.css">

    <!-- CSS Tambahan Khusus Halaman (Opsional) -->
    <?php if (!empty($extra_css)): ?>
        <?= $extra_css ?>
    <?php endif; ?>
</head>
<body class="page-customer<?= $kelasBody ?>">

    <!-- Sidebar Navigasi Customer & Mobile Overlay -->
    <?php require __DIR__ . '/sidebar.php'; ?>

    <!-- Header Atas (Brand & CTA Booking) -->
    <?php require __DIR__ . '/topbar.php'; ?>

    <?php if (!empty($live_refresh)): ?>
    <!-- Pembaruan otomatis: GET /api/versi tiap 5 detik, muat ulang hanya bila ada perubahan dan customer tidak sedang sibuk -->
    <script>
    (function () {
        var bagian = <?= json_encode((string)$live_refresh) ?>;
        var terakhir = null;
        var kunci = "rsv_posisi_" + location.pathname;
        var mouseTurun = false;
        var urlVersi = new URL("../api/index.php/versi?peran=customer", location.href).href;

        /* pulihkan posisi gulir setelah pemuatan ulang otomatis */
        try {
            var t = JSON.parse(sessionStorage.getItem(kunci) || "null");
            sessionStorage.removeItem(kunci);
            if (t) window.addEventListener("load", function () {
                window.scrollTo(0, t.y || 0);
                var c = document.getElementById("salonCarousel");
                if (c) c.scrollLeft = t.x || 0;
            });
        } catch (e) {}

        document.addEventListener("mousedown", function () { mouseTurun = true; });
        window.addEventListener("mouseup", function () { mouseTurun = false; });

        /* sibuk = customer sedang mengetik, membuka jendela, atau sedang menyeret kartu */
        function sibuk() {
            var a = document.activeElement;
            if (a && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName) && a.offsetParent !== null) return true;
            var m = document.getElementById("scheduleModal");
            if (m && getComputedStyle(m).display !== "none") return true;
            var iv = document.getElementById("invoiceModal");
            if (iv && iv.classList.contains("show")) return true;
            return mouseTurun && !!document.querySelector(".dragging");
        }

        function cek() {
            fetch(urlVersi + "&_=" + Date.now(), { credentials: "same-origin", cache: "no-store" })
                .then(function (r) { return r.json().then(function (j) { return { s: r.status, j: j }; }); })
                .then(function (h) {
                    var j = h.j;
                    if (!j || !j.ok || !j[bagian]) {
                        console.log("[pembaruan otomatis] server membalas HTTP " + h.s + ": " + ((j && j.pesan) || "data tidak lengkap"));
                        return;
                    }
                    if (terakhir === null) { terakhir = j[bagian]; console.log("[pembaruan otomatis] aktif (" + bagian + ")"); return; }
                    if (j[bagian] === terakhir) return;
                    if (sibuk()) { console.log("[pembaruan otomatis] ada perubahan, ditunda karena sedang sibuk"); return; }
                    console.log("[pembaruan otomatis] ada perubahan, memuat ulang");
                    try {
                        var c = document.getElementById("salonCarousel");
                        sessionStorage.setItem(kunci, JSON.stringify({ y: window.scrollY, x: c ? c.scrollLeft : 0 }));
                    } catch (e) {}
                    location.reload();
                })
                .catch(function (err) { console.log("[pembaruan otomatis] gagal menghubungi server: " + err); });
        }

        cek();
        setInterval(function () { if (!document.hidden) cek(); }, 3000);
        /* begitu tab ini dibuka kembali, langsung cek (tidak menunggu hitungan berikutnya) */
        document.addEventListener("visibilitychange", function () { if (!document.hidden) cek(); });
        window.addEventListener("focus", cek);
        window.addEventListener("pageshow", cek);
    })();
    </script>
    <?php endif; ?>