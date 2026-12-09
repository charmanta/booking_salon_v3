<?php
require_once __DIR__ . '/_pegawai.php';

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ikon garis (stroke) */
function ikon($nama) {
    $p = [
        'home'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'gunting'  => '<circle cx="6" cy="18" r="3"/><circle cx="18" cy="18" r="3"/><path d="M8 16 19 3M16 16 5 3"/>',
        'daftar'   => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 10h6M9 14h6M9 18h3"/>',
        'booking'  => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="M8 14h8M8 17.500h5"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.200 3.600-7 8-7s8 2.800 8 7"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'turun'    => '<path d="M6 9l6 6 6-6"/>',
        'menu'     => '<path d="M4 6h16M4 12h10M4 18h16"/>',
        'cari'     => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
        'cetak'    => '<path d="M7 9V3h10v6"/><rect x="4" y="9" width="16" height="8" rx="2"/><path d="M7 14h10v7H7z"/>',
        'tutup'    => '<path d="M6 6l12 12M18 6L6 18"/>',
        'kalender' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($p[$nama] ?? '') . '</svg>';
}

/* pembantu: nama fungsi lama dipertahankan agar sisa halaman tidak berubah */
function rupiah($n) { return pg_rupiah($n); }
function tglLengkap($dt) { return pg_tgl_hari($dt); }
function tglSingkat($dt) { return pg_tgl($dt); }

/* menu */
$menu = [
    ['dashboard.php',        'Dashboard',        'home',     false],
    ['detail_booking.php',   'Pesanan Masuk',    'daftar',   false],
    ['daftar_reservasi.php', 'Daftar Reservasi', 'booking',  true],
    ['jadwal_saya.php',      'Jadwal Saya',      'kalender', false],
    ['profil.php',           'Profil',           'user',     false],
];

/* daftar reservasi & isi invoice diambil JavaScript lewat GET /api/pesanan?tampil=reservasi */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reservasi Baru</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- CSS Terpadu Matching Admin & Customer -->
    <link rel="stylesheet" href="../admin/css/admin.css">
    <link rel="stylesheet" href="pegawai.css">
    <!-- Gaya cetak invoice: hanya kotak invoice yang tampil, tanpa animasi/bayangan/tombol -->
    <style>
        @media print {
            html, body, body.ad-body { height: auto !important; overflow: visible !important; background: #fff !important; }
            .ad-side, .ad-overlay, .ad-wrap, .ad-noprint { display: none !important; }
            .ad-modal {
                position: static !important; display: block !important; inset: auto !important;
                padding: 0 !important; background: none !important; overflow: visible !important;
                backdrop-filter: none !important; -webkit-backdrop-filter: none !important;
                animation: none !important; opacity: 1 !important;
            }
            .ad-modal-box {
                position: static !important; width: 100% !important; max-width: none !important;
                margin: 0 !important; padding: 0 !important; border: 0 !important; border-radius: 0 !important;
                box-shadow: none !important; animation: none !important; opacity: 1 !important; transform: none !important;
            }
            /* admin.css menyembunyikan semua anak <body> kecuali #invoiceModal; modal di sini bernama #modalInvoice */
            html body > #modalInvoice { display: block !important; }
            .ad-inv:not([hidden]) { display: block !important; }
            .ad-inv[hidden] { display: none !important; }
        }
    </style>
</head>
<body class="ad-body">

    <!-- ===== SIDEBAR ===== -->
    <aside class="ad-side" id="sidebar" aria-label="Menu pegawai">

        <a class="ad-logo" href="dashboard.php" aria-label="Reservin Salon Booking">
            <span>
                <b>RESERVIN</b>
                <small>Salon Booking</small>
            </span>
            <?= ikon('gunting') ?>
        </a>

        <nav class="ad-nav">
            <?php foreach ($menu as $m): ?>
                <a href="<?= e($m[0]) ?>" class="ad-link<?= $m[3] ? ' active' : '' ?>"<?= $m[3] ? ' aria-current="page"' : '' ?>>
                    <?= ikon($m[2]) ?>
                    <?= e($m[1]) ?>
                </a>
            <?php endforeach; ?>
        </nav>

        <div class="ad-side-bawah">

            <div class="ad-profil">
                <div class="ad-ava"><?= e($pegawai['inisial']) ?></div>
                <div>
                    <b><?= e($pegawai['nama']) ?></b>
                    <small><?= e($pegawai['peran']) ?></small>
                </div>
            </div>

            <a href="../logout.php?peran=pegawai" class="ad-link">
                <?= ikon('logout') ?>
                Logout
            </a>

        </div>

    </aside>

    <div class="ad-overlay" id="overlay"></div>


    <!-- ===== KONTEN ===== -->
    <div class="ad-wrap" id="wrap">

        <header class="ad-top">

            <button
                type="button"
                class="ad-burger"
                id="burger"
                aria-label="Buka menu"
                aria-expanded="false"
                aria-controls="sidebar">
                <?= ikon('menu') ?>
            </button>

            <div class="ad-user-wrap">

                <button
                    type="button"
                    class="ad-user"
                    id="userBtn"
                    aria-haspopup="true"
                    aria-expanded="false">

                    <span class="ad-ava"><?= e($pegawai['inisial']) ?></span>

                    <span class="ad-user-info">
                        <b><?= e($pegawai['nama']) ?></b>
                        <small><?= e($pegawai['peran']) ?></small>
                    </span>

                    <?= ikon('turun') ?>

                </button>

                <div class="ad-dd" id="userMenu">
                    <a href="profil.php"><?= ikon('user') ?> Profil</a>
                    <a href="../logout.php?peran=pegawai"><?= ikon('logout') ?> Logout</a>
                </div>

            </div>

        </header>


        <main class="ad-main">

            <section class="ad-sapa">
                <h1>Daftar Reservasi</h1>
                <p>Reservasi yang sudah dikonfirmasi. Klik Detail untuk melihat dan mencetak invoice.</p>
            </section>


            <section class="ad-kartu">

                <div class="ad-kartu-head">
                    <h2>Reservasi Dikonfirmasi</h2>
                    <span class="ad-jumlah" id="jumlah">memuat...</span>
                </div>

                <!-- FILTER -->

                <div class="ad-filter">

                    <div class="ad-field" style="flex-basis:260px">
                        <label for="cariNama">Cari pelanggan, kode, atau layanan</label>
                        <input type="text" id="cariNama" placeholder="Nama, kode, atau layanan">
                    </div>

                    <div class="ad-field">
                        <label for="filterTanggal">Tanggal</label>
                        <input type="date" id="filterTanggal">
                    </div>

                    <div class="ad-field">
                        <label for="filterBayar">Status</label>
                        <select id="filterBayar">
                            <option value="">Semua</option>
                            <option value="dikonfirmasi">Siap dilayani</option>
                            <option value="selesai">Selesai (invoice tercetak)</option>
                        </select>
                    </div>

                    <button type="button" class="ad-btn kedua" id="btnReset">Reset</button>

                </div>


                <!-- TABEL -->

                <div class="ad-tabel-box">
                    <table class="ad-tabel" id="tabel">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Pelanggan</th>
                                <th>Layanan</th>
                                <th>Tanggal</th>
                                <th>Jam</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="isiTabel"></tbody>
                    </table>

                    <div class="ad-kosong" id="dataKosong">Reservasi tidak ditemukan.</div>
                </div>

            </section>

        </main>

        <footer class="ad-foot">© RESERVIN · BOOKING SALON</footer>

    </div>


    <!-- ===== MODAL INVOICE ===== -->
    <div class="ad-modal" id="modalInvoice" role="dialog" aria-modal="true" aria-label="Invoice reservasi">

        <div class="ad-modal-box">

            <button type="button" class="ad-x ad-noprint" id="btnX" aria-label="Tutup"><?= ikon('tutup') ?></button>

            <!-- isi invoice tiap reservasi dibuat JavaScript -->
            <div id="kontenInvoice"></div>

            <div class="inv-aksi ad-noprint">
                <button type="button" class="ad-btn kedua" id="btnCetak"><?= ikon('cetak') ?> Cetak / Simpan PDF</button>
                <button type="button" class="ad-btn utama" id="btnTutup">Tutup</button>
            </div>

        </div>

    </div>


<script>

/* ===== daftar reservasi (REST: GET /api/pesanan?tampil=reservasi), filter, invoice, cetak ===== */

(function () {

    const cari = document.getElementById("cariNama");
    const tgl = document.getElementById("filterTanggal");
    const bayar = document.getElementById("filterBayar");
    const modal = document.getElementById("modalInvoice");

    let SALON = "";
    let dimuat = false;
    let terakhir = "";

    function el(tag, kelas, teks) {
        const x = document.createElement(tag);
        if (kelas) x.className = kelas;
        if (teks !== undefined) x.textContent = teks;
        return x;
    }

    function rupiah(n) {
        return "Rp" + Math.round(Number(n) || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
    }

    /* huruf kecil, tanpa spasi/strip: "RSV 004", "rsv-004" dan "rsv004" sama-sama cocok */
    function norm(t) {
        return String(t == null ? "" : t).toLowerCase().replace(/[\s\-]+/g, "");
    }

    /* satu orang bisa memesan banyak layanan: kelompokkan item menurut nama */
    function perOrang(items) {
        const hasil = [];
        items.forEach(function (it) {
            let o = null;
            hasil.forEach(function (x) { if (x.nama === it.nama) o = x; });
            if (!o) { o = { nama: it.nama, layanan: [], harga: 0 }; hasil.push(o); }
            o.layanan.push(it);
            o.harga += Number(it.harga) || 0;
        });
        return hasil;
    }

    /* ----- tabel ----- */
    function barisTabel(r) {
        const tr = el("tr", "baris");
        /* kata yang bisa dicari: nama pelanggan (pemesan), kode, dan nama layanan */
        tr.dataset.cari = norm([r.pelanggan, r.kode]
            .concat(r.items.map(function (it) { return it.layanan; })).join(" "));
        tr.dataset.tanggal = r.tanggal_iso;
        tr.dataset.bayar = r.status;
        tr.dataset.id = r.id;

        tr.appendChild(el("td", "kode", r.kode));

        const tdNama = el("td", "", r.pelanggan);
        const jmlOrang = perOrang(r.items).length;
        if (jmlOrang > 1) {
            tdNama.appendChild(document.createTextNode(" "));
            tdNama.appendChild(el("small", "", "· " + jmlOrang + " orang"));
        }
        tr.appendChild(tdNama);

        tr.appendChild(el("td", "", r.items.map(function (it) { return it.layanan; }).join(" + ")));
        tr.appendChild(el("td", "", r.tanggal));
        tr.appendChild(el("td", "", r.jam));

        const tdSt = el("td");
        tdSt.appendChild(el("span", "ad-pil " + (r.status === "selesai" ? "ok" : "dp") + " st-baris", r.status === "selesai" ? "Selesai" : "Siap dilayani"));
        tr.appendChild(tdSt);

        const tdAksi = el("td");
        const b = el("button", "ad-mini btn-detail", "Detail");
        b.type = "button";
        b.dataset.invoice = "inv-" + r.kode;
        b.dataset.id = r.id;
        b.addEventListener("click", function () { bukaInvoice("inv-" + r.kode); });
        tdAksi.appendChild(b);
        tr.appendChild(tdAksi);

        return tr;
    }

    /* ----- invoice ----- */
    function bagian(label, nilai) {
        const w = el("div");
        w.appendChild(el("small", "", label));
        w.appendChild(el("b", "", nilai));
        return w;
    }

    function invoice(r) {
        const inv = el("div", "ad-inv");
        inv.id = "inv-" + r.kode;
        inv.dataset.id = r.id;
        inv.hidden = true;

        const kop = el("div", "inv-kop");
        const merk = el("div", "inv-merk");
        merk.appendChild(el("b", "", "RESERVIN"));
        merk.appendChild(el("small", "", "Salon Booking"));
        const judul = el("div", "inv-judul");
        judul.appendChild(el("span", "", "INVOICE"));
        judul.appendChild(el("b", "", r.kode));
        kop.appendChild(merk);
        kop.appendChild(judul);
        inv.appendChild(kop);

        const g = el("div", "inv-grid");
        g.appendChild(bagian("Kode Booking", r.kode));
        g.appendChild(bagian("Tanggal Booking", r.dibuat));
        g.appendChild(bagian("Pelanggan", r.pelanggan));
        g.appendChild(bagian("No. Telepon", r.telepon));
        g.appendChild(bagian("Salon", SALON));

        const stBooking = bagian("Status Booking", r.status === "selesai" ? "Selesai" : "Dikonfirmasi");
        stBooking.querySelector("b").className = "st-booking";
        g.appendChild(stBooking);

        const stBayar = el("div");
        stBayar.appendChild(el("small", "", "Status Pembayaran"));
        stBayar.appendChild(el("span", "ad-pil ok", "Lunas"));
        g.appendChild(stBayar);

        g.appendChild(bagian("Metode Pembayaran", "Transfer bank"));

        const terbit = bagian("Tanggal Terbit", r.terbit || "Terbit saat dicetak");
        terbit.querySelector("b").className = "tgl-terbit";
        g.appendChild(terbit);
        inv.appendChild(g);

        inv.appendChild(el("h3", "inv-sub", "Rincian Layanan"));

        const orangAda = perOrang(r.items);
        orangAda.forEach(function (o) {
            const row = el("div", "inv-item");
            const kiri = el("div");
            kiri.appendChild(el("h4", "", o.nama));
            o.layanan.forEach(function (it) {
                kiri.appendChild(el("p", "", it.layanan + " · dilayani " + it.pegawai));
            });
            kiri.appendChild(el("p", "waktu", o.layanan[0].tanggal + " · " + o.layanan[0].jam));
            row.appendChild(kiri);
            row.appendChild(el("div", "harga", rupiah(o.harga)));
            inv.appendChild(row);
        });

        const tot = el("div", "inv-baris total");
        tot.appendChild(el("span", "", "TOTAL (" + orangAda.length + " ORANG)"));
        tot.appendChild(el("span", "", rupiah(r.total)));
        inv.appendChild(tot);

        inv.appendChild(el("p", "inv-catatan", "Invoice ini dibuat otomatis oleh sistem Reservin."));
        return inv;
    }

    /* ----- filter ----- */
    function filter() {
        const kata = norm(cari.value);
        let tampil = 0;

        document.querySelectorAll("tr.baris").forEach(function (tr) {
            const cocok =
                (kata === "" || tr.dataset.cari.indexOf(kata) !== -1) &&
                (tgl.value === "" || tr.dataset.tanggal === tgl.value) &&
                (bayar.value === "" || tr.dataset.bayar === bayar.value);

            /* !important: supaya tidak dikalahkan aturan tampilan tabel di admin.css */
            if (cocok) tr.style.removeProperty("display");
            else tr.style.setProperty("display", "none", "important");
            if (cocok) tampil++;
        });

        const kosong = document.getElementById("dataKosong");
        kosong.textContent = dimuat ? "Reservasi tidak ditemukan." : "Memuat reservasi...";
        kosong.style.display = tampil === 0 ? "block" : "none";
        document.getElementById("jumlah").textContent = tampil + " reservasi";
    }

    cari.addEventListener("input", filter);
    tgl.addEventListener("change", filter);
    bayar.addEventListener("change", filter);

    document.getElementById("btnReset").addEventListener("click", function () {
        cari.value = "";
        tgl.value = "";
        bayar.value = "";
        filter();
    });

    /* ----- ambil data dari API ----- */
    function muat() {
        /* saat invoice dibuka, jangan ganti isi di bawahnya */
        if (modal.classList.contains("show")) return;

        fetch(new URL("../api/index.php/pesanan?tampil=reservasi", location.href), { credentials: "same-origin" })
            .then(function (r) {
                if (r.status === 401) { window.location.href = "../login.php"; throw new Error("401"); }
                return r.json();
            })
            .then(function (j) {
                if (!j.ok) return;
                const sidik = JSON.stringify(j);
                if (dimuat && sidik === terakhir) return;       // tidak ada perubahan
                terakhir = sidik;
                SALON = j.salon;

                const isi = document.getElementById("isiTabel");
                const kontenInv = document.getElementById("kontenInvoice");
                isi.innerHTML = "";
                kontenInv.innerHTML = "";
                j.reservasi.forEach(function (r) {
                    isi.appendChild(barisTabel(r));
                    kontenInv.appendChild(invoice(r));
                });

                dimuat = true;
                filter();
            })
            .catch(function () {});
    }

    /* ----- invoice: buka, tutup, cetak ----- */
    function bukaInvoice(id) {
        document.querySelectorAll(".ad-inv").forEach(function (d) {
            d.hidden = d.id !== id;
        });
        modal.classList.add("show");
        modal.scrollTop = 0;
    }

    function tutupInvoice() {
        modal.classList.remove("show");
    }

    function idAktif() {
        const d = document.querySelector(".ad-inv:not([hidden])");
        return d ? d : null;
    }

    document.getElementById("btnCetak").addEventListener("click", function () {
        const inv = idAktif();
        if (!inv) return;

        /* catat penerbitan invoice di database (hanya pertama kali), lalu cetak */
        /* REST: POST /api/invoice/{id} */
        fetch(new URL("../api/index.php/invoice/" + inv.dataset.id, location.href), { method: "POST", credentials: "same-origin" })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) { alert(j.pesan || "Gagal menerbitkan invoice."); return; }

                inv.querySelector(".tgl-terbit").textContent = j.tanggal_terbit;
                inv.querySelector(".st-booking").textContent = "Selesai";

                const tr = document.querySelector('tr.baris[data-id="' + inv.dataset.id + '"]');
                if (tr) {
                    tr.dataset.bayar = "selesai";
                    const pil = tr.querySelector(".st-baris");
                    pil.textContent = "Selesai";
                    pil.className = "ad-pil ok st-baris";
                }
                window.print();
            })
            .catch(function () { alert("Tidak dapat terhubung ke server."); });
    });

    document.getElementById("btnTutup").addEventListener("click", function () { tutupInvoice(); terakhir = ""; });
    document.getElementById("btnX").addEventListener("click", function () { tutupInvoice(); terakhir = ""; });

    modal.addEventListener("click", function (e) {
        if (e.target === modal) { tutupInvoice(); terakhir = ""; }
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && modal.classList.contains("show")) { tutupInvoice(); terakhir = ""; }
    });

    /* mulai: ambil data, lalu perbarui tiap 5 detik (reservasi baru terlihat tanpa F5) */
    filter();
    muat();
    setInterval(muat, 5000);

})();

</script>

    <!-- Script Interaktivitas Global Admin & Ripple Wave -->
    <script src="../admin/js/admin.js"></script>
</body>
</html>