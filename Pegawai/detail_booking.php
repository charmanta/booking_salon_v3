<?php
/* =====================================================================
   RESERVIN — PESANAN MASUK (Pegawai/detail_booking.php)
   Daftar pesanan pelanggan yang perlu diverifikasi dan dikonfirmasi.
   - Tab filter: Semua / Menunggu Konfirmasi / Dikonfirmasi / Ditolak
   - Kartu pesanan + bukti transfer
   - "Lihat Order & Konfirmasi" membuka rincian + tombol terima/tolak
   - Data dibaca lewat REST API: GET /api/pesanan
   - Terima/Tolak disimpan lewat PATCH /api/pesanan/{id}
   - Pesanan baru terdeteksi otomatis (cek ulang tiap 5 detik, tanpa F5)
   Sidebar & header memakai CSS/JS bersama yang sama dengan dashboard.php
   ===================================================================== */
require_once __DIR__ . '/_pegawai.php';

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ikon garis (stroke) */
function ikon($nama) {
    $p = [
        'home'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'gunting'  => '<circle cx="6" cy="18" r="3"/><circle cx="18" cy="18" r="3"/><path d="M8 16 19 3M16 16 5 3"/>',
        'booking'  => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="M8 14h8M8 17.500h5"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.200 3.600-7 8-7s8 2.800 8 7"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'turun'    => '<path d="M6 9l6 6 6-6"/>',
        'menu'     => '<path d="M4 6h16M4 12h10M4 18h16"/>',
        'lonceng'  => '<path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 21a2 2 0 0 0 4 0"/>',
        'kalender' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
        'kembali'  => '<path d="M19 12H5M11 6l-6 6 6 6"/>',
        'cek'      => '<path d="M5 12.500l4.500 4.500L19 7.500"/>',
        'tutup'    => '<path d="M6 6l12 12M18 6L6 18"/>',
        'gambar'   => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="1.800"/><path d="M21 16l-5-5-8 8"/>',
        'jam'      => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'telepon'  => '<path d="M5 4h4l2 5-2.500 1.500a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>',
        'mata'     => '<path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'kilau'    => '<path d="M12 3l1.800 5.200L19 10l-5.200 1.800L12 17l-1.800-5.200L5 10l5.200-1.800z"/><path d="M19 16l.7 2 2 .7-2 .7-.7 2-.7-2-2-.7 2-.7z"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($p[$nama] ?? '') . '</svg>';
}

/* menu sama persis dengan dashboard.php; di halaman ini "Pesanan Masuk" yang aktif */
$menu = [
    ['dashboard.php',        'Dashboard',        'home',     false],
    ['detail_booking.php',   'Pesanan Masuk',    'lonceng',  true],
    ['daftar_reservasi.php', 'Daftar Reservasi', 'booking',  false],
    ['jadwal_saya.php',      'Jadwal Saya',      'kalender', false],
    ['profil.php',           'Profil',           'user',     false],
];

/* data pesanan diambil JavaScript lewat GET /api/pesanan (lihat bagian script) */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan Masuk</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- CSS bersama: sama dengan dashboard.php, jadi sidebar & header otomatis sama -->
    <link rel="stylesheet" href="../admin/css/admin.css">
    <link rel="stylesheet" href="pegawai.css">

    <!-- Gaya khusus isi halaman ini saja (awalan pm-), sidebar tidak disentuh -->
    <style>
        .pm-kembali { display: inline-flex; align-items: center; gap: 10px; font-size: 16px; color: inherit; text-decoration: none; margin-bottom: 20px; }
        .pm-kembali:hover { color: #9a7850; }
        .pm-kembali svg { width: 18px; height: 18px; }

        .pm-sim {
            display: inline-flex; align-items: center; gap: 8px; margin-top: 14px; padding: 9px 14px;
            background: #fff; color: #2b1e19; border: 1px solid #2b1e19; border-radius: 6px;
            font-family: inherit; font-size: 15px; cursor: pointer;
        }
        .pm-sim:hover { background: #f7f1e8; }
        .pm-sim svg { width: 20px; height: 20px; }

        /* tab */
        .pm-tabs { display: flex; flex-wrap: wrap; gap: 12px; margin: 14px 0 24px; }
        .pm-tab {
            display: inline-flex; align-items: center; gap: 12px; padding: 12px 24px; border-radius: 14px;
            background: #fff; color: #2b1e19; border: 1px solid #eadfd1; font-family: inherit; font-size: 15.5px;
            font-weight: 500; cursor: pointer; transition: background .15s;
        }
        .pm-tab:hover { background: #fbf6ee; }
        .pm-tab b { min-width: 26px; height: 26px; padding: 0 7px; border-radius: 13px; background: #f1ece6; font-size: 13px; font-weight: 600; display: grid; place-items: center; }
        .pm-tab.aktif { background: #c9a075; border-color: #c9a075; font-weight: 600; box-shadow: 0 6px 16px rgba(176, 141, 98, .3); }
        .pm-tab.aktif b { background: #8f6d45; color: #fff; }

        /* kartu pesanan */
        .pm-card {
            background: #fff; border: 1px solid #eadfd1; border-left: 4px solid #d98a1f; border-radius: 20px;
            padding: 24px 28px 22px; margin-bottom: 22px; box-shadow: 0 6px 22px rgba(58, 38, 32, .05);
        }
        .pm-card.ok { border-left-color: #3a9a6c; }
        .pm-card.tolak { border-left-color: #c0564b; }

        .pm-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; }
        .pm-orang { display: flex; align-items: center; gap: 16px; min-width: 0; }
        .pm-ava { width: 60px; height: 60px; border-radius: 50%; background: #f4eadd; color: #b08d62; display: grid; place-items: center; font-weight: 700; font-size: 18px; flex: none; }
        .pm-pemesan { font-size: 13.5px; color: #8a7a6a; margin-top: 2px; }
        .pm-nama { font-size: 21px; font-weight: 600; line-height: 1.2; }
        .pm-info { display: flex; align-items: center; flex-wrap: wrap; gap: 8px 12px; margin-top: 8px; color: #6b5b4f; font-size: 15px; }
        .pm-info span { display: inline-flex; align-items: center; gap: 7px; }
        .pm-info svg { width: 20px; height: 20px; }
        .pm-baru { background: #fde4e4; color: #c23b3b; font-size: 12px; font-weight: 700; letter-spacing: .1em; padding: 5px 10px; border-radius: 6px; }

        .pm-kanan { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; justify-content: flex-end; }
        .pm-kode { font-family: 'Cormorant Garamond', serif; font-size: 27px; font-weight: 600; letter-spacing: .06em; }
        .pm-pil { display: inline-block; padding: 9px 18px; border-radius: 10px; font-size: 14.5px; font-weight: 600; white-space: nowrap; }
        .pm-pil.menunggu { background: #f1dfc9; color: #7a4f1f; }
        .pm-pil.dikonfirmasi { background: #dff0e4; color: #226a45; }
        .pm-pil.ditolak { background: #f8e1de; color: #a8392f; }

        .pm-data { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 18px 24px; margin-top: 20px; padding-top: 20px; border-top: 1px solid #eadfd1; }
        .pm-data small { display: block; font-size: 12.5px; font-weight: 500; letter-spacing: .1em; text-transform: uppercase; color: #6b5b4f; }
        .pm-data b { display: block; margin-top: 8px; font-size: 18px; font-weight: 600; overflow-wrap: anywhere; }
        .pm-data b.uang { font-family: 'Cormorant Garamond', serif; font-size: 25px; color: #a9824f; }

        .pm-foot { display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; margin-top: 18px; padding-top: 18px; border-top: 1px dashed #eadfd1; }
        .pm-bukti { display: flex; align-items: center; gap: 14px; min-width: 0; }
        .pm-thumb { width: 54px; height: 54px; border-radius: 10px; border: 1px solid #eadfd1; background: #f7f1e8; overflow: hidden; display: grid; place-items: center; flex: none; color: #b08d62; }
        .pm-thumb img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .pm-thumb svg { width: 24px; height: 24px; }
        .pm-bukti b { display: block; font-size: 16.5px; font-weight: 600; }
        .pm-bukti small { display: block; margin-top: 3px; font-size: 14px; color: #6b5b4f; }

        .pm-lihat {
            display: inline-flex; align-items: center; gap: 12px; padding: 17px 34px; border-radius: 14px; border: 0;
            background: #b08d62; color: #fff; font-family: inherit; font-size: 16.5px; font-weight: 600; cursor: pointer;
            box-shadow: 0 8px 18px rgba(176, 141, 98, .35); transition: background .15s, transform .15s;
        }
        .pm-lihat:hover { background: #9a7850; transform: translateY(-1px); }
        .pm-lihat svg { width: 22px; height: 22px; }

        .pm-catatan { margin-top: 14px; padding: 12px 16px; border-radius: 12px; background: #f6efe6; color: #6b4f2f; font-size: 14.5px; }
        .pm-alasan { margin-top: 14px; padding: 12px 16px; border-radius: 12px; background: #fbeceb; color: #a8392f; font-size: 14.5px; }

        .pm-kosong { display: none; padding: 40px 20px; text-align: center; color: #7b6a5d; background: #fff; border: 1px dashed #d8c8b4; border-radius: 18px; }

        /* notifikasi */
        .pm-toast {
            position: fixed; top: 22px; right: 36px; z-index: 600; display: flex; align-items: center; gap: 16px;
            min-width: 340px; max-width: calc(100vw - 32px); padding: 18px 24px 18px 20px; background: #fff;
            border-radius: 16px; border-left: 5px solid #c9a075; box-shadow: 0 14px 40px rgba(58, 38, 32, .2);
            opacity: 0; transform: translateY(-14px); pointer-events: none; transition: opacity .25s, transform .25s;
        }
        .pm-toast.show { opacity: 1; transform: none; pointer-events: auto; }
        .pm-toast .ic { width: 50px; height: 50px; border-radius: 50%; background: #fdf0d3; color: #c98a1a; display: grid; place-items: center; flex: none; }
        .pm-toast .ic svg { width: 24px; height: 24px; }
        .pm-toast b { display: block; font-size: 17px; font-weight: 600; }
        .pm-toast span { display: block; margin-top: 3px; font-size: 14px; color: #6b5b4f; }

        /* modal rincian */
        .pm-modal { display: none; position: fixed; inset: 0; z-index: 500; background: rgba(30, 18, 16, .62); align-items: flex-start; justify-content: center; padding: 28px 16px; overflow-y: auto; }
        .pm-modal.show { display: flex; }
        .pm-dlg { position: relative; width: 100%; max-width: 820px; background: #fff; border-radius: 20px; padding: 30px 32px 28px; box-shadow: 0 24px 60px rgba(0, 0, 0, .3); }
        .pm-x { position: absolute; top: 16px; right: 16px; width: 42px; height: 42px; border: 0; border-radius: 50%; background: #f4eee6; color: #2b1e19; display: grid; place-items: center; cursor: pointer; padding: 0; }
        .pm-x:hover { background: #eadfd1; }
        .pm-x svg { width: 20px; height: 20px; }
        .pm-dlg-head { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; padding-right: 50px; }
        .pm-dlg-head h2 { margin: 0; font-family: 'Cormorant Garamond', serif; font-size: 34px; font-weight: 600; letter-spacing: .04em; }
        .pm-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 16px; margin-top: 20px; }
        .pm-item { padding: 13px 18px; border: 1px solid #eadfd1; border-radius: 14px; background: #fffdfa; min-width: 0; }
        .pm-item small { display: block; font-size: 12px; font-weight: 500; letter-spacing: .1em; text-transform: uppercase; color: #7b6a5d; }
        .pm-item b { display: block; margin-top: 5px; font-size: 16.5px; font-weight: 600; overflow-wrap: anywhere; }
        .pm-sub { margin: 24px 0 10px; font-family: 'Cormorant Garamond', serif; font-size: 24px; font-weight: 600; }
        .pm-zoom { position: fixed; inset: 0; z-index: 800; display: none; align-items: center; justify-content: center; padding: 20px; background: rgba(20, 12, 10, .88); cursor: zoom-out; }
        .pm-zoom.show { display: flex; }
        .pm-zoom img { max-width: 100%; max-height: 100%; border-radius: 10px; background: #fff; box-shadow: 0 20px 60px rgba(0, 0, 0, .5); }
        .pm-zoom iframe { display: none; width: min(900px, 100%); height: 100%; border: 0; border-radius: 10px; background: #fff; box-shadow: 0 20px 60px rgba(0, 0, 0, .5); }
        .pm-zoom.pdf iframe { display: block; }
        .pm-zoom.pdf img { display: none; }
        .pm-zoom-x { position: absolute; top: 16px; right: 20px; color: #fff; font-size: 34px; line-height: 1; }
        .pm-thumb img, .pm-gambar { cursor: zoom-in; }
        .pm-gambar { display: block; width: 100%; max-width: 260px; border: 1px solid #eadfd1; border-radius: 12px; background: #fbf8f3; }
        .pm-gambar-kosong { display: none; align-items: center; gap: 12px; max-width: 260px; padding: 20px 18px; border: 1px dashed #d8c8b4; border-radius: 12px; background: #fbf8f3; color: #7b6a5d; font-size: 14.5px; }
        .pm-gambar-kosong svg { width: 26px; height: 26px; color: #b08d62; }
        .pm-baris { display: flex; justify-content: space-between; gap: 12px; padding: 12px 0; border-bottom: 1px dashed #eadfd1; font-size: 16px; }
        .pm-baris.akhir { border-bottom: 0; border-top: 1px solid #d8c8b4; margin-top: 6px; padding-top: 16px; font-size: 19px; font-weight: 700; }
        .pm-baris.akhir span:last-child { font-family: 'Cormorant Garamond', serif; font-size: 27px; color: #9a7850; }
        .pm-aksi { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 24px; }
        .pm-btn { display: inline-flex; align-items: center; justify-content: center; gap: 10px; font-family: inherit; font-size: 15px; font-weight: 600; padding: 13px 26px; border-radius: 12px; cursor: pointer; border: 1px solid transparent; transition: background .15s; }
        .pm-btn svg { width: 18px; height: 18px; }
        .pm-btn.terima { background: #b08d62; color: #fff; box-shadow: 0 6px 16px rgba(176, 141, 98, .35); }
        .pm-btn.terima:hover { background: #9a7850; }
        .pm-btn.tolak { background: #fff; color: #a8392f; border-color: #e6c3be; }
        .pm-btn.tolak:hover { background: #fbeceb; }

        @media (max-width: 1100px) { .pm-data { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 760px)  { .pm-grid { grid-template-columns: 1fr; } .pm-kanan { justify-content: flex-start; } }
        @media (max-width: 640px)  {
            .pm-data { grid-template-columns: 1fr; }
            .pm-card { padding: 20px 18px; }
            .pm-lihat { width: 100%; justify-content: center; }
            .pm-toast { right: 16px; min-width: 0; }
            .pm-dlg { padding: 24px 18px; }
            .pm-aksi .pm-btn { flex: 1; }
        }
    </style>
</head>
<body class="ad-body">

    <!-- ===== SIDEBAR (sama dengan dashboard.php) ===== -->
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

            <a href="dashboard.php" class="pm-kembali"><?= ikon('kembali') ?> Kembali ke Dashboard</a>

            <section class="ad-sapa">
                <h1>Pesanan Masuk <span id="judulHitung"></span></h1>
                <p>Daftar pesanan terbaru dari pelanggan yang memerlukan verifikasi dan konfirmasi staf.</p>
            </section>

            <div class="ad-field" style="max-width:420px;margin-top:6px">
                <label for="cariPesanan">Cari pesanan</label>
                <input type="text" id="cariPesanan" placeholder="Nama, kode, atau layanan">
            </div>

            <div class="pm-tabs" id="tabs" role="tablist">
                <button type="button" class="pm-tab aktif" data-filter="semua">Semua Pesanan <b id="cSemua">0</b></button>
                <button type="button" class="pm-tab" data-filter="menunggu">Menunggu Konfirmasi <b id="cMenunggu">0</b></button>
                <button type="button" class="pm-tab" data-filter="dikonfirmasi">Dikonfirmasi <b id="cDikonfirmasi">0</b></button>
                <button type="button" class="pm-tab" data-filter="ditolak">Ditolak <b id="cDitolak">0</b></button>
            </div>

            <!-- daftar kartu dibuat oleh JavaScript -->
            <div id="daftar"></div>

            <div class="pm-kosong" id="kosong">Belum ada pesanan di kategori ini.</div>

        </main>

        <footer class="ad-foot">© RESERVIN · BOOKING SALON</footer>

    </div>


    <!-- ===== NOTIFIKASI ===== -->
    <div class="pm-toast" id="toast" role="status">
        <div class="ic"><?= ikon('lonceng') ?></div>
        <div>
            <b>Pesanan Baru Masuk!</b>
            <span>Pelanggan baru saja melakukan booking layanan.</span>
        </div>
    </div>


    <!-- ===== PERBESAR BUKTI TRANSFER ===== -->
    <div class="pm-zoom" id="zoom" aria-label="Bukti transfer diperbesar"><span class="pm-zoom-x">&times;</span><img id="zoomImg" alt="Bukti Transfer"><iframe id="zoomPdf" title="Bukti transfer (PDF)"></iframe></div>

    <!-- ===== MODAL RINCIAN ORDER ===== -->
    <div class="pm-modal" id="modal" role="dialog" aria-modal="true" aria-label="Rincian order">
        <div class="pm-dlg">
            <button type="button" class="pm-x" id="btnTutup" aria-label="Tutup"><?= ikon('tutup') ?></button>
            <div id="modalIsi"></div>
        </div>
    </div>


<script>

(function () {

    /* ===== data dari server ===== */
    let PESANAN = [];        // diisi dari GET /api/pesanan oleh muat()
    let dimuat = false;
    let terakhir = "";
    const LABEL = { menunggu: "Menunggu Verifikasi", dikonfirmasi: "Dikonfirmasi", ditolak: "Ditolak" };
    const IKON = {
        jam: <?= json_encode(ikon('jam')) ?>,
        telepon: <?= json_encode(ikon('telepon')) ?>,
        mata: <?= json_encode(ikon('mata')) ?>,
        gambar: <?= json_encode(ikon('gambar')) ?>,
        cek: <?= json_encode(ikon('cek')) ?>,
        tutup: <?= json_encode(ikon('tutup')) ?>
    };

    let filter = "semua";
    let terbuka = null;

    const $ = function (id) { return document.getElementById(id); };

    function rupiah(n) {
        return "Rp " + Number(n).toLocaleString("id-ID");
    }

    function el(tag, kelas, teks) {
        const x = document.createElement(tag);
        if (kelas) x.className = kelas;
        if (teks !== undefined) x.textContent = teks;
        return x;
    }

    function inisial(nama) {
        const p = nama.trim().split(/\s+/);
        return ((p[0] || "")[0] + (p[1] ? p[1][0] : "")).toUpperCase();
    }

    /* huruf kecil tanpa spasi/strip: "RSV 004" dan "rsv-004" sama-sama cocok */
    function norm(t) {
        return String(t == null ? "" : t).toLowerCase().replace(/[\s\-]+/g, "");
    }

    /* klik gambar bukti transfer -> tampil besar; klik lagi / Esc untuk menutup */
    function perbesar(src) {
        const pdf = /\.pdf$/i.test(src);   // bukti lama berformat PDF tampil di dalam jendela ini juga
        $("zoom").classList.toggle("pdf", pdf);
        if (pdf) { $("zoomPdf").src = src; } else { $("zoomImg").src = src; }
        $("zoom").classList.add("show");
    }
    $("zoom").addEventListener("click", function () { this.classList.remove("show"); });

    /* ===== hitungan & judul ===== */
    function hitung() {
        const h = { semua: PESANAN.length, menunggu: 0, dikonfirmasi: 0, ditolak: 0 };
        PESANAN.forEach(function (p) { h[p.status]++; });

        $("cSemua").textContent = h.semua;
        $("cMenunggu").textContent = h.menunggu;
        $("cDikonfirmasi").textContent = h.dikonfirmasi;
        $("cDitolak").textContent = h.ditolak;

        $("judulHitung").textContent = h.menunggu > 0 ? h.menunggu + " Menunggu Konfirmasi" : "· tidak ada yang menunggu";
    }

    /* ===== kartu pesanan ===== */
    function data(label, nilai, kelas) {
        const w = el("div");
        w.appendChild(el("small", "", label));
        w.appendChild(el("b", kelas || "", nilai));
        return w;
    }

    function kartu(p) {
        const kls = p.status === "dikonfirmasi" ? " ok" : (p.status === "ditolak" ? " tolak" : "");
        const c = el("article", "pm-card" + kls);

        /* kepala */
        const head = el("div", "pm-head");

        const orang = el("div", "pm-orang");
        /* nama yang tampil: orang yang dilayani pegawai ini; bila beda dengan pemesan, pemesan ditulis kecil */
        const dilayani = p.pelanggan_saya && p.pelanggan_saya !== p.nama ? p.pelanggan_saya : p.nama;
        orang.appendChild(el("div", "pm-ava", inisial(dilayani)));

        const teks = el("div");
        teks.appendChild(el("div", "pm-nama", dilayani));
        if (dilayani !== p.nama) teks.appendChild(el("div", "pm-pemesan", "Dipesan oleh " + p.nama));

        const info = el("div", "pm-info");
        if (p.baru && p.status === "menunggu") info.appendChild(el("span", "pm-baru", "PESANAN BARU"));

        const w = el("span");
        w.innerHTML = IKON.jam;
        w.appendChild(document.createTextNode(p.waktu));
        info.appendChild(w);

        info.appendChild(document.createTextNode("·"));

        const t = el("span");
        t.innerHTML = IKON.telepon;
        t.appendChild(document.createTextNode(p.telepon));
        info.appendChild(t);

        teks.appendChild(info);
        orang.appendChild(teks);
        head.appendChild(orang);

        const kanan = el("div", "pm-kanan");
        kanan.appendChild(el("span", "pm-kode", p.kode));
        kanan.appendChild(el("span", "pm-pil " + p.status, LABEL[p.status]));
        head.appendChild(kanan);
        c.appendChild(head);

        /* data */
        const d = el("div", "pm-data");
        const gabungan = p.jml_saya < p.items.length;
        d.appendChild(data("Layanan Anda", p.layanan));
        d.appendChild(data("Jadwal Kedatangan", p.tanggal + " · " + p.jam));
        d.appendChild(data("Jumlah Layanan", gabungan ? p.jml_saya + " milik Anda (dari " + p.items.length + ")" : p.items.length + " layanan"));
        d.appendChild(data(gabungan ? "Total Reservasi" : "Total Pembayaran", rupiah(p.total), "uang"));
        c.appendChild(d);

        /* reservasi gabungan: tunjukkan bagian milik pegawai ini */
        if (gabungan) {
            c.appendChild(el("div", "pm-catatan",
                "Reservasi ini juga berisi layanan untuk pegawai lain. Bagian Anda: "
                + rupiah(p.bagian) + " dari total " + rupiah(p.total) + "."));
        }

        /* alasan penolakan */
        if (p.status === "ditolak" && p.alasan) {
            c.appendChild(el("div", "pm-alasan", "Alasan penolakan: " + p.alasan));
        }

        /* kaki */
        const foot = el("div", "pm-foot");

        const bukti = el("div", "pm-bukti");
        const thumb = el("div", "pm-thumb");
        if (p.bukti && !/\.pdf$/i.test(p.bukti)) {
            const img = document.createElement("img");
            img.alt = "Bukti";
            img.src = p.bukti;
            img.title = "Klik untuk memperbesar";
            img.addEventListener("click", function (e) { e.stopPropagation(); perbesar(p.bukti); });
            img.addEventListener("error", function () {
                thumb.innerHTML = IKON.gambar;
            });
            thumb.appendChild(img);
        } else {
            thumb.innerHTML = IKON.gambar;
            if (p.bukti) {   // PDF lama: klik untuk melihat di jendela ini
                thumb.style.cursor = "zoom-in";
                thumb.addEventListener("click", function (e) { e.stopPropagation(); perbesar(p.bukti); });
            }
        }
        bukti.appendChild(thumb);

        const bt = el("div");
        bt.appendChild(el("b", "", p.bukti ? "Bukti Transfer Terlampir" : "Belum ada bukti transfer"));
        bt.appendChild(el("small", "", "Transfer Bank " + p.bank));
        bukti.appendChild(bt);
        foot.appendChild(bukti);

        const tombol = el("button", "pm-lihat");
        tombol.type = "button";
        tombol.innerHTML = IKON.mata;
        tombol.appendChild(document.createTextNode(p.status === "menunggu" ? "Lihat Order & Konfirmasi" : "Lihat Rincian Order"));
        tombol.addEventListener("click", function () { bukaModal(p); });
        foot.appendChild(tombol);

        c.appendChild(foot);
        return c;
    }

    function render() {
        const box = $("daftar");
        box.innerHTML = "";

        let tampil = 0;
        const kata = norm($("cariPesanan").value);
        PESANAN.forEach(function (p) {
            const bahan = norm([p.nama, p.pelanggan_saya, p.kode, p.layanan, p.telepon, p.tanggal].join(" "));
            if ((filter === "semua" || p.status === filter) && (kata === "" || bahan.indexOf(kata) !== -1)) {
                box.appendChild(kartu(p));
                tampil++;
            }
        });

        $("kosong").textContent = dimuat ? "Belum ada pesanan di kategori ini." : "Memuat pesanan...";
        $("kosong").style.display = tampil === 0 ? "block" : "none";
        hitung();
    }

    $("cariPesanan").addEventListener("input", render);

    /* ===== tab ===== */
    document.querySelectorAll(".pm-tab").forEach(function (tab) {
        tab.addEventListener("click", function () {
            document.querySelectorAll(".pm-tab").forEach(function (t) { t.classList.remove("aktif"); });
            tab.classList.add("aktif");
            filter = tab.dataset.filter;
            render();
        });
    });

    /* ===== kirim keputusan ke server ===== */
    function kirim(p, aksi, alasan) {
        /* REST: PATCH /api/pesanan/{id} */
        return fetch("../api/index.php/pesanan/" + p.id, {
            method: "PATCH", headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ aksi: aksi, alasan: alasan }), credentials: "same-origin"
        })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) { alert(j.pesan || "Gagal menyimpan."); return false; }
                return true;
            })
            .catch(function () { alert("Tidak dapat terhubung ke server."); return false; });
    }

    /* ===== modal rincian ===== */
    function item(label, nilai) {
        const w = el("div", "pm-item");
        w.appendChild(el("small", "", label));
        w.appendChild(el("b", "", nilai));
        return w;
    }

    function baris(label, nilai, akhir) {
        const r = el("div", "pm-baris" + (akhir ? " akhir" : ""));
        r.appendChild(el("span", "", label));
        r.appendChild(el("span", "", nilai));
        return r;
    }

    function bukaModal(p) {
        terbuka = p;
        const isi = $("modalIsi");
        isi.innerHTML = "";

        const head = el("div", "pm-dlg-head");
        head.appendChild(el("h2", "", p.kode));
        head.appendChild(el("span", "pm-pil " + p.status, LABEL[p.status]));
        isi.appendChild(head);

        const g = el("div", "pm-grid");
        g.appendChild(item("Nama Pelanggan", p.pelanggan_saya && p.pelanggan_saya !== p.nama ? p.pelanggan_saya + " (dipesan oleh " + p.nama + ")" : p.nama));
        g.appendChild(item("No. Telepon", p.telepon));
        g.appendChild(item("Nama Salon", p.salon));
        g.appendChild(item("Tanggal Booking", p.tanggal));
        g.appendChild(item("Jam Booking", p.jam));
        g.appendChild(item("Metode Pembayaran", "Transfer Bank " + p.bank));
        g.appendChild(item("Dibuat", p.waktu));
        isi.appendChild(g);

        isi.appendChild(el("h3", "pm-sub", "Layanan yang Dipesan"));
        const daftarItem = el("div");
        p.items.forEach(function (it) {
            const b = el("div", "pm-baris");
            const kiri = el("span");
            kiri.textContent = it.nama + " — " + it.layanan
                + (it.warna ? " (" + it.warna + ")" : "")
                + (it.model ? " · " + it.model : "")
                + " · " + it.tanggal + " " + it.jam
                + " · Pegawai: " + it.pegawai + (it.saya ? " (Anda)" : "");
            b.appendChild(kiri);
            b.appendChild(el("span", "", rupiah(it.harga)));
            daftarItem.appendChild(b);
        });
        isi.appendChild(daftarItem);

        isi.appendChild(el("h3", "pm-sub", "Bukti Transfer"));

        if (!p.bukti) {
            const k = el("div", "pm-gambar-kosong");
            k.style.display = "flex";
            k.innerHTML = IKON.gambar;
            k.appendChild(document.createTextNode("Pelanggan belum mengunggah bukti transfer."));
            isi.appendChild(k);
        } else if (/\.pdf$/i.test(p.bukti)) {
            const lnk = document.createElement("button");
            lnk.type = "button";
            lnk.textContent = "Lihat bukti transfer (PDF)";
            lnk.className = "pm-btn tolak";
            lnk.addEventListener("click", function () { perbesar(p.bukti); });
            isi.appendChild(lnk);
        } else {
            const img = document.createElement("img");
            img.className = "pm-gambar";
            img.alt = "Bukti Transfer";
            img.src = p.bukti;
            img.title = "Klik untuk memperbesar";
            img.addEventListener("click", function () { perbesar(p.bukti); });

            const kosong = el("div", "pm-gambar-kosong");
            kosong.innerHTML = IKON.gambar;
            kosong.appendChild(document.createTextNode("Bukti transfer tidak ditemukan."));

            img.addEventListener("error", function () {
                img.style.display = "none";
                kosong.style.display = "flex";
            });
            isi.appendChild(img);
            isi.appendChild(kosong);
        }

        const rincian = el("div");
        rincian.style.marginTop = "22px";
        if (p.jml_saya < p.items.length) rincian.appendChild(baris("Bagian Anda", rupiah(p.bagian), false));
        rincian.appendChild(baris("Total Pembayaran (seluruh reservasi)", rupiah(p.total), true));
        isi.appendChild(rincian);

        if (p.status === "ditolak" && p.alasan) {
            isi.appendChild(el("div", "pm-alasan", "Alasan penolakan: " + p.alasan));
        }

        if (p.status === "menunggu" && p.bukti) {
            const aksi = el("div", "pm-aksi");

            const terima = el("button", "pm-btn terima");
            terima.type = "button";
            terima.innerHTML = IKON.cek;
            terima.appendChild(document.createTextNode("Terima Pembayaran"));
            terima.addEventListener("click", function () {
                if (!confirm("Apakah bukti transfer sudah benar dan pembayaran diterima?")) return;
                kirim(p, "terima", "").then(function (ok) {
                    if (ok) {
                        p.status = "dikonfirmasi";
                        p.baru = false;
                        tutupModal();
                        render();
                        alert("Pembayaran diterima. Booking " + p.kode + " berhasil dikonfirmasi.");
                    }
                });
            });

            const tolak = el("button", "pm-btn tolak");
            tolak.type = "button";
            tolak.innerHTML = IKON.tutup;
            tolak.appendChild(document.createTextNode("Tolak Pembayaran"));
            tolak.addEventListener("click", function () {
                const alasan = prompt("Masukkan alasan penolakan bukti transfer:");
                if (!alasan || alasan.trim() === "") return;
                kirim(p, "tolak", alasan.trim()).then(function (ok) {
                    if (ok) {
                        p.status = "ditolak";
                        p.baru = false;
                        p.alasan = alasan.trim();
                        tutupModal();
                        render();
                        alert("Bukti transfer ditolak.");
                    }
                });
            });

            aksi.appendChild(terima);
            aksi.appendChild(tolak);
            isi.appendChild(aksi);
        }

        $("modal").classList.add("show");
    }

    function tutupModal() {
        $("modal").classList.remove("show");
        terbuka = null;
    }

    $("btnTutup").addEventListener("click", tutupModal);

    $("modal").addEventListener("click", function (e) {
        if (e.target === this) tutupModal();
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape") {
            if ($("zoom").classList.contains("show")) { $("zoom").classList.remove("show"); return; }
            if (terbuka) tutupModal();
        }
    });

    /* ===== REST: GET /api/pesanan (awal + cek pesanan baru tiap 5 detik) ===== */
    let timerToast = null;

    function tampilToast() {
        const t = $("toast");
        t.classList.add("show");
        clearTimeout(timerToast);
        timerToast = setTimeout(function () { t.classList.remove("show"); }, 4500);
    }

    function muat() {
        if (terbuka) return;                         // jangan ganggu saat rincian dibuka
        fetch(new URL("../api/index.php/pesanan", location.href), { credentials: "same-origin" })
            .then(function (r) {
                if (r.status === 401) { window.location.href = "../login.php"; throw new Error("401"); }
                return r.json();
            })
            .then(function (j) {
                if (!j.ok) return;
                const sidik = JSON.stringify(j.pesanan);
                if (dimuat && sidik === terakhir) return;      // tidak ada perubahan
                terakhir = sidik;

                const lama = {};
                PESANAN.forEach(function (p) { lama[p.id] = true; });
                const adaBaru = dimuat && j.pesanan.some(function (p) { return !lama[p.id]; });

                PESANAN = j.pesanan;
                dimuat = true;
                render();
                if (adaBaru) tampilToast();
            })
            .catch(function () {});
    }
    setInterval(muat, 5000);

    render();
    muat();

})();

</script>

    <!-- Script sidebar, menu pengguna, dan efek: sama dengan dashboard.php -->
    <script src="../admin/js/admin.js"></script>
</body>
</html>