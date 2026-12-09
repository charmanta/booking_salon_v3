<?php
require_once __DIR__ . '/_pegawai.php';

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ikon garis (stroke) */
function ikon($nama) {
    $p = [
        'home'     => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
        'gunting'  => '<circle cx="6" cy="18" r="3"/><circle cx="18" cy="18" r="3"/><path d="M8 16 19 3M16 16 5 3"/>',
        'booking'  => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="M8 14h8M8 17.500h5"/>',
        'kalender' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.200 3.600-7 8-7s8 2.800 8 7"/>',
        'logout'   => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'turun'    => '<path d="M6 9l6 6 6-6"/>',
        'menu'     => '<path d="M4 6h16M4 12h10M4 18h16"/>',
        'daftar'   => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 10h6M9 14h6M9 18h3"/>',
        'jam'      => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'cek'      => '<circle cx="12" cy="12" r="9"/><path d="M8 12.500l3 3 5-6"/>',
        'panah'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($p[$nama] ?? '') . '</svg>';
}

$menu = [
    ['dashboard.php',        'Dashboard',        'home',     false],
    ['detail_booking.php',   'Pesanan Masuk',    'daftar',   false],
    ['daftar_reservasi.php', 'Daftar Reservasi', 'booking',  false],
    ['jadwal_saya.php',      'Jadwal Saya',      'kalender', true],
    ['profil.php',           'Profil',           'user',     false],
];

/* jadwal, presensi, tanggal pekan ini: diambil JavaScript lewat GET /api/jadwal?peran=pegawai */
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Jadwal Saya</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@400;500;600;700&family=Jost:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- CSS Terpadu Matching Admin & Customer -->
    <link rel="stylesheet" href="../admin/css/admin.css">
    <link rel="stylesheet" href="pegawai.css">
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
                <h1>Jadwal Saya</h1>
                <p>Jadwal kerja mingguan Anda, diatur oleh admin salon.</p>
            </section>


            <!-- RINGKASAN -->

            <section class="ad-stats">
                <div class="ad-stat">
                    <div class="ad-ic tan"><?= ikon('kalender') ?></div>
                    <div>
                        <div class="nilai" id="stHari">-</div>
                        <div class="judul">Kerja per pekan</div>
                    </div>
                </div>
                <div class="ad-stat">
                    <div class="ad-ic amber"><?= ikon('jam') ?></div>
                    <div>
                        <div class="nilai" id="stJam">-</div>
                        <div class="judul">Total jam per pekan</div>
                    </div>
                </div>
                <div class="ad-stat">
                    <div class="ad-ic green"><?= ikon('cek') ?></div>
                    <div>
                        <div class="nilai" id="stLibur">-</div>
                        <div class="judul">Hari libur</div>
                    </div>
                </div>
            </section>


            <!-- JADWAL PEKAN INI -->

            <section class="ad-kartu">

                <div class="ad-kartu-head">
                    <h2>Jadwal Pekan Ini</h2>
                    <span class="ad-jumlah" id="rentang">memuat...</span>
                </div>

                <p class="ad-tip">Jadwal ini berulang setiap pekan. Kirim presensi di Dashboard pada hari kerja Anda.</p>

                <div class="ad-pekan" id="pekan"></div>

                <p class="ad-catatan">Ingin menukar hari atau mengubah jam kerja? Hubungi admin salon.</p>

            </section>

        </main>

        <footer class="ad-foot">© RESERVIN · BOOKING SALON</footer>

    </div>




<script>
(function () {
    const $ = function (id) { return document.getElementById(id); };
    let terakhir = "";

    function el(tag, kelas, teks) {
        const x = document.createElement(tag);
        if (kelas) x.className = kelas;
        if (teks !== undefined) x.textContent = teks;
        return x;
    }

    function render(j) {
        $("stHari").textContent = j.jml_hari + " hari";
        $("stJam").textContent = j.total_jam + " jam";
        $("stLibur").textContent = j.libur;
        $("rentang").textContent = j.rentang;

        const box = $("pekan");
        box.innerHTML = "";

        j.nama_hari.forEach(function (nama, k) {
            const no = k + 1;
            const kerja = j.hari.indexOf(no) !== -1;
            const ini = no === j.hari_ini;
            const kelas = ((ini ? "ini " : "") + (kerja ? "" : "libur")).trim();
            const kartu = el("div", "ad-hr" + (kelas ? " " + kelas : ""));

            if (ini) kartu.appendChild(el("span", "tag", "Hari ini"));
            kartu.appendChild(el("span", "nm", nama));
            kartu.appendChild(el("span", "tg", j.tgl[no]));

            if (kerja) {
                kartu.appendChild(el("span", "jam", j.masuk + " – " + j.pulang));
                kartu.appendChild(el("span", "dur", j.jam_sehari + " jam"));
            } else {
                kartu.appendChild(el("span", "jam", "Libur"));
            }

            if (ini && kerja) {
                const pres = el("div", "pres");
                if (j.presensi) {
                    pres.appendChild(el("span", "ad-pil ok", "Presensi " + j.presensi.jam));
                } else if (j.status_hari_ini) {
                    pres.appendChild(el("span", "ad-pil off", j.status_hari_ini.charAt(0).toUpperCase() + j.status_hari_ini.slice(1)));
                } else {
                    pres.appendChild(el("span", "ad-pil off", "Belum presensi"));
                    const a = el("a", "", "Kirim presensi");
                    a.href = "dashboard.php#presensi";
                    pres.appendChild(a);
                }
                kartu.appendChild(pres);
            }
            box.appendChild(kartu);
        });
    }

    /* REST: GET /api/jadwal?peran=pegawai (diperbarui tiap 5 detik: presensi langsung terlihat) */
    function muat() {
        fetch(new URL("../api/index.php/jadwal?peran=pegawai", location.href), { credentials: "same-origin" })
            .then(function (r) {
                if (r.status === 401) { window.location.href = "../login.php"; throw new Error("401"); }
                return r.json();
            })
            .then(function (j) {
                if (!j.ok) return;
                const sidik = JSON.stringify(j);
                if (sidik === terakhir) return;
                terakhir = sidik;
                render(j);
            })
            .catch(function () {});
    }

    muat();
    setInterval(muat, 5000);
})();
</script>

    <!-- Script Interaktivitas Global Admin & Ripple Wave -->
    <script src="../admin/js/admin.js"></script>
</body>
</html>