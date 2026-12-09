<?php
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
        'daftar'   => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 10h6M9 14h6M9 18h3"/>',
        'jam'      => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'cek'      => '<circle cx="12" cy="12" r="9"/><path d="M8 12.500l3 3 5-6"/>',
        'bintang'  => '<path d="M12 3.500l2.600 5.300 5.800.8-4.200 4.100 1 5.800-5.200-2.700-5.200 2.700 1-5.800L3.600 9.600l5.800-.8z"/>',
        'panah'    => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'kamera'   => '<path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/><circle cx="12" cy="13.500" r="3.500"/>',
        'kirim'    => '<path d="M4 12l16-8-6 17-3-7z"/><path d="M11 14l9-10"/>',
        'lonceng'  => '<path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 21a2 2 0 0 0 4 0"/>',
        'kalender' => '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    ];
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . ($p[$nama] ?? '') . '</svg>';
}

/* data dashboard (booking hari ini, statistik, presensi) diambil lewat REST API:
   GET /api/dashboard?peran=pegawai  — digambar oleh JavaScript di bawah */

$menu = [
    ['dashboard.php',        'Dashboard',        'home',    true],
    ['detail_booking.php',   'Pesanan Masuk',    'lonceng', false],
    ['daftar_reservasi.php', 'Daftar Reservasi', 'booking', false],
    ['jadwal_saya.php',      'Jadwal Saya',      'kalender', false],
    ['profil.php',           'Profil',           'user',    false],
];

/* ikon SVG dipakai ulang oleh JavaScript */
$daftarIkon = [];
foreach (['daftar', 'jam', 'cek', 'bintang'] as $n) { $daftarIkon[$n] = ikon($n); }
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Pegawai</title>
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

            <!-- SAMBUTAN -->

            <section class="ad-sapa">
                <h1>Halo, <?= e($pegawai['panggilan']) ?>!</h1>
                <p>Berikut informasi booking salon hari ini · <?= e($PG['nama_salon']) ?>.</p>
            </section>


            <!-- STATISTIK (diisi dari API) -->

            <section class="ad-stats" id="kartuStat"></section>


            <!-- PRESENSI KERJA (ringkas) -->

            <section class="ad-kartu ad-pres" id="presensi" aria-labelledby="judulPresensi">

                <!-- pengingat: diatur oleh script di bawah -->
                <div class="ad-ingat" id="pengingat" role="alert" hidden>
                    <?= ikon('lonceng') ?>
                    <span id="teksPengingat"></span>
                    <button type="button" class="ad-mini" id="btnPengingat">Kirim presensi</button>
                </div>

                <div class="ad-pres-isi">

                    <div>
                        <div class="ad-pres-judul">
                            <h2 id="judulPresensi">Presensi Kerja</h2>
                            <span class="ad-pil off" id="pilPresensi">Memuat…</span>
                        </div>

                        <p class="ad-pres-data">
                            <span id="teksTanggal"></span>
                            <span>Jadwal <b id="teksJadwal">-</b></span>
                            <span>Status <b id="teksStatus">-</b></span>
                        </p>

                        <p class="ad-aturan">Foto diambil di dalam salon · JPG atau PNG · maks. 5 MB · sekali sehari.</p>

                        <div class="ad-pesan" id="pesan" role="status"></div>
                    </div>

                    <div class="ad-pres-aksi">

                        <label class="ad-drop mati" id="drop" for="fotoPresensi">
                            <?= ikon('kamera') ?>
                            <b>Ambil foto</b>
                            <input type="file" id="fotoPresensi" accept="image/jpeg,image/png" capture="user" disabled>
                        </label>

                        <div class="ad-thumb" id="preview" hidden>
                            <img id="gambarPreview" alt="Foto presensi">
                            <button type="button" id="btnGanti">Ganti</button>
                        </div>

                        <div class="ad-pres-tombol">
                            <button type="button" class="ad-btn utama" id="btnKirim" disabled>
                                <?= ikon('kirim') ?> Kirim Presensi
                            </button>
                            <button type="button" class="ad-btn" id="btnIzin" disabled>Izin</button>
                            <button type="button" class="ad-btn" id="btnSakit" disabled>Sakit</button>
                        </div>

                    </div>

                </div>

                <div class="ad-pres-riwayat" id="riwayatBox" hidden>
                    <span>Terakhir:</span>
                    <span id="riwayatIsi" style="display:contents"></span>
                </div>

            </section>


            <!-- BOOKING HARI INI -->

            <section class="ad-kartu">

                <div class="ad-kartu-head">
                    <h2>Booking Hari Ini <small id="jmlBooking" style="font-weight:500;font-size:15px;color:#7b6a5d"></small></h2>
                    <a class="ad-semua" href="daftar_reservasi.php">Lihat Semua <?= ikon('panah') ?></a>
                </div>

                <div class="ad-tabel-box">
                    <table class="ad-tabel">
                        <thead>
                            <tr>
                                <th>Kode</th>
                                <th>Pelanggan</th>
                                <th>Layanan</th>
                                <th>Jam</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="isiBooking">
                            <tr><td colspan="6" style="text-align:center;padding:26px 0;color:#7b6a5d">Memuat…</td></tr>
                        </tbody>
                    </table>
                </div>

            </section>

        </main>

        <footer class="ad-foot">© RESERVIN · BOOKING SALON</footer>

    </div>


<script>
const IKON = <?= json_encode($daftarIkon, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

(function () {

    const HARI = ["Min", "Sen", "Sel", "Rab", "Kam", "Jum", "Sab"];
    const MAKS = 5 * 1024 * 1024;
    const JENIS = ["image/jpeg", "image/png"];
    const API_DASHBOARD = "../api/index.php/dashboard?peran=pegawai";

    const $ = function (id) { return document.getElementById(id); };
    const input = $("fotoPresensi");
    const drop = $("drop");
    const preview = $("preview");
    const gambar = $("gambarPreview");
    const pesan = $("pesan");
    const btnKirim = $("btnKirim");
    const btnGanti = $("btnGanti");
    const pengingat = $("pengingat");

    /* waktu dalam milidetik (epoch) dari server, jadi tidak terpengaruh zona waktu perangkat */
    const JADWAL = { kerja: false, masuk: 0, pulang: 0, jamMasuk: "", menitAwal: 30 };

    let berkas = null;
    let urlSementara = null;
    let sudahPresensi = false;
    let terakhir = "";

    function el(tag, kelas, teks) {
        const x = document.createElement(tag);
        if (kelas) x.className = kelas;
        if (teks !== undefined) x.textContent = teks;
        return x;
    }

    /* ---------- gambar dari data API ---------- */

    function gambarStat(s) {
        const kartu = [
            ["daftar",  "tan",   s.total,        "Total Booking"],
            ["jam",     "amber", s.menunggu,     "Menunggu"],
            ["cek",     "green", s.dikonfirmasi, "Dikonfirmasi"],
            ["bintang", "gold",  s.selesai,      "Selesai"]
        ];
        const w = $("kartuStat");
        w.innerHTML = "";
        kartu.forEach(function (k) {
            const box = el("div", "ad-stat");
            const ic = el("div", "ad-ic " + k[1]);
            ic.innerHTML = IKON[k[0]] || "";   // SVG dari server (aman)
            box.appendChild(ic);
            box.appendChild(el("div", "nilai", String(k[2])));
            box.appendChild(el("div", "judul", k[3]));
            w.appendChild(box);
        });
    }

    function gambarBooking(daftar, maks) {
        $("jmlBooking").textContent = "· " + daftar.length + " dari " + maks + " orang" + (daftar.length >= maks ? " (penuh)" : "");
        const tb = $("isiBooking");
        tb.innerHTML = "";
        if (!daftar.length) {
            const tr = el("tr"), td = el("td", "", "Belum ada booking untuk hari ini.");
            td.colSpan = 6;
            td.style.cssText = "text-align:center;padding:26px 0;color:#7b6a5d";
            tr.appendChild(td); tb.appendChild(tr);
            return;
        }
        daftar.forEach(function (b) {
            const tr = el("tr");
            tr.appendChild(el("td", "kode", b.kode));
            tr.appendChild(el("td", "", b.pelanggan));
            tr.appendChild(el("td", "", b.layanan));
            tr.appendChild(el("td", "", b.jam));
            const tdS = el("td");
            tdS.appendChild(el("span", "ad-pil " + (b.status === "Menunggu" ? "tunggu" : "ok"), b.status));
            tr.appendChild(tdS);
            const tdA = el("td");
            const a = el("a", "ad-mini", "Detail");
            a.href = "detail_booking.php";
            tdA.appendChild(a);
            tr.appendChild(tdA);
            tb.appendChild(tr);
        });
    }

    const LABEL_STATUS = { izin: "Izin", sakit: "Sakit", alpa: "Alpa" };

    function gambarRiwayat(daftar) {
        const box = $("riwayatBox"), isi = $("riwayatIsi");
        isi.innerHTML = "";
        box.hidden = !daftar.length;
        daftar.forEach(function (r) {
            const ket = r.jam ? r.jam : (r.status ? LABEL_STATUS[r.status] : "tidak masuk");
            isi.appendChild(el("span", "ad-chip " + (r.jam ? "ok" : "off"), r.hari + " · " + ket));
            isi.appendChild(document.createTextNode(" "));
        });
    }

    /* status presensi & jadwal; foto yang sedang dipilih tidak disentuh */
    function terapkanPresensi(d) {
        JADWAL.kerja = d.jadwal.kerja;
        JADWAL.masuk = d.jadwal.masuk_ts * 1000;
        JADWAL.pulang = d.jadwal.pulang_ts * 1000;
        JADWAL.jamMasuk = d.jadwal.masuk;
        JADWAL.menitAwal = d.menit_pengingat;
        const stHari = d.status_hari_ini || "";            // izin / sakit / alpa
        const adaCatatan = !!d.presensi || !!stHari;
        sudahPresensi = adaCatatan;

        $("teksTanggal").textContent = d.tanggal_teks;
        $("teksJadwal").textContent = d.jadwal.kerja ? d.jadwal.masuk + " – " + d.jadwal.pulang : "libur";
        const teksSt = d.presensi ? "Aktif · terkirim " + d.presensi.jam
            : (LABEL_STATUS[stHari] ? LABEL_STATUS[stHari] : (d.jadwal.kerja ? "Belum presensi" : "Libur"));
        $("teksStatus").textContent = teksSt;

        const pil = $("pilPresensi");
        pil.textContent = d.presensi ? "Aktif" : (LABEL_STATUS[stHari] ? LABEL_STATUS[stHari] : (d.jadwal.kerja ? "Belum presensi" : "Libur"));
        pil.className = "ad-pil " + (d.presensi ? "ok" : "off");

        const boleh = d.jadwal.kerja && !adaCatatan;
        input.disabled = !boleh;
        btnKirim.disabled = !boleh;
        $("btnIzin").disabled = !boleh;
        $("btnSakit").disabled = !boleh;
        drop.classList.toggle("mati", !d.jadwal.kerja);
        if (adaCatatan) drop.hidden = true;
        else if (!berkas) drop.hidden = false;

        perbaruiPengingat();
    }

    function muat() {
        return fetch(new URL(API_DASHBOARD + "&_=" + Date.now(), location.href), { credentials: "same-origin" })
            .then(function (r) { return r.json().then(function (j) { return { s: r.status, j: j }; }); })
            .then(function (h) {
                if (h.s === 401) { location.href = "../login.php"; return; }
                if (!h.j.ok) return;
                const d = h.j;
                const kunci = JSON.stringify([d.stat, d.booking, d.jadwal, d.presensi, d.status_hari_ini, d.riwayat, d.tanggal_teks]);
                if (kunci === terakhir) return;      // tidak ada perubahan
                terakhir = kunci;
                gambarStat(d.stat);
                gambarBooking(d.booking, d.maks_orang);
                gambarRiwayat(d.riwayat);
                terapkanPresensi(d);
            })
            .catch(function () { /* jaringan putus sebentar: coba lagi pada giliran berikut */ });
    }

    /* ---------- pengingat ---------- */

    function durasi(menit) {
        if (menit < 60) return menit + " menit";
        const j = Math.floor(menit / 60), m = menit % 60;
        return j + " jam" + (m ? " " + m + " menit" : "");
    }

    function perbaruiPengingat() {

        const sekarang = Date.now();
        const selisih = JADWAL.masuk - sekarang;
        const menitLagi = Math.ceil(selisih / 60000);

        if (sudahPresensi || !JADWAL.kerja || sekarang > JADWAL.pulang || menitLagi > JADWAL.menitAwal) {
            pengingat.hidden = true;
            return;
        }

        if (selisih > 0) {
            pengingat.className = "ad-ingat hampir";
            $("teksPengingat").textContent =
                "Jam masuk (" + JADWAL.jamMasuk + ") tinggal " + durasi(menitLagi) + " lagi. Jangan lupa kirim presensi.";
        } else {
            const lewat = Math.floor(-selisih / 60000);
            pengingat.className = "ad-ingat telat";
            $("teksPengingat").textContent = lewat === 0
                ? "Sudah waktunya masuk kerja (" + JADWAL.jamMasuk + "). Kirim presensi sekarang."
                : "Anda belum presensi, sudah lewat " + durasi(lewat) + " dari jam masuk (" + JADWAL.jamMasuk + ").";
        }

        pengingat.hidden = false;

    }

    setInterval(perbaruiPengingat, 30000);

    $("btnPengingat").addEventListener("click", function () {
        if (!input.disabled) {
            if (berkas) { btnKirim.focus(); } else { input.click(); }
        }
    });

    /* ---------- foto ---------- */

    function tampilPesan(teks, jenis) {
        pesan.textContent = teks;
        pesan.className = "ad-pesan " + jenis;
    }

    function hapusPesan() {
        pesan.className = "ad-pesan";
        pesan.textContent = "";
    }

    function pilih(file) {

        hapusPesan();

        if (!file) return;

        if (JENIS.indexOf(file.type) === -1) {
            tampilPesan("Format foto harus JPG atau PNG.", "salah");
            return;
        }

        if (file.size > MAKS) {
            tampilPesan("Ukuran foto maksimal 5 MB.", "salah");
            return;
        }

        if (urlSementara) URL.revokeObjectURL(urlSementara);

        berkas = file;
        urlSementara = URL.createObjectURL(file);
        gambar.src = urlSementara;

        drop.hidden = true;
        preview.hidden = false;

    }

    input.addEventListener("change", function () {
        pilih(input.files[0]);
    });

    /* seret & lepas */
    ["dragenter", "dragover"].forEach(function (n) {
        drop.addEventListener(n, function (e) { e.preventDefault(); if (!input.disabled) drop.classList.add("seret"); });
    });
    ["dragleave", "drop"].forEach(function (n) {
        drop.addEventListener(n, function (e) { e.preventDefault(); drop.classList.remove("seret"); });
    });
    drop.addEventListener("drop", function (e) {
        if (!input.disabled && e.dataTransfer.files.length) pilih(e.dataTransfer.files[0]);
    });

    btnGanti.addEventListener("click", function () {
        input.value = "";
        input.click();
    });

    btnKirim.addEventListener("click", function () {

        if (!berkas) {
            tampilPesan("Pilih atau ambil foto di salon terlebih dahulu.", "salah");
            return;
        }

        btnKirim.disabled = true;

        const f = new FormData();
        f.append("foto", berkas);

        /* REST: POST /api/presensi */
        fetch("../api/index.php/presensi", { method: "POST", body: f, credentials: "same-origin" })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) {
                    btnKirim.disabled = false;
                    tampilPesan(j.pesan || "Presensi gagal dikirim.", "salah");
                    return;
                }
                sudahPresensi = true;
                perbaruiPengingat();

                $("pilPresensi").textContent = "Aktif";
                $("pilPresensi").className = "ad-pil ok";
                $("teksStatus").textContent = "Aktif · terkirim " + j.jam;

                btnGanti.hidden = true;
                tampilPesan("Presensi terkirim pukul " + j.jam + ". Status Anda sekarang Aktif.", "benar");
                terakhir = "";   // paksa ambil ulang data (riwayat & status) dari API
                muat();
            })
            .catch(function () {
                btnKirim.disabled = false;
                tampilPesan("Tidak dapat terhubung ke server.", "salah");
            });
    });

    /* ---------- izin / sakit (tanpa foto) ---------- */
    function kirimStatus(st) {
        if (!confirm("Catat hari ini sebagai " + LABEL_STATUS[st] + "? Tidak bisa diubah sendiri setelahnya.")) return;
        $("btnIzin").disabled = true; $("btnSakit").disabled = true;
        fetch("../api/index.php/presensi", {
            method: "POST", credentials: "same-origin",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ status: st })
        })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) {
                    $("btnIzin").disabled = false; $("btnSakit").disabled = false;
                    tampilPesan(j.pesan || "Gagal mencatat status.", "salah");
                    return;
                }
                tampilPesan("Status hari ini dicatat: " + LABEL_STATUS[st] + ".", "benar");
                terakhir = "";
                muat();
            })
            .catch(function () {
                $("btnIzin").disabled = false; $("btnSakit").disabled = false;
                tampilPesan("Tidak dapat terhubung ke server.", "salah");
            });
    }
    $("btnIzin").addEventListener("click", function () { kirimStatus("izin"); });
    $("btnSakit").addEventListener("click", function () { kirimStatus("sakit"); });

    /* ---------- mulai ---------- */
    muat();
    setInterval(function () { if (!document.hidden) muat(); }, 5000);
    document.addEventListener("visibilitychange", function () { if (!document.hidden) muat(); });

})();

</script>

    <!-- Script Interaktivitas Global Admin & Ripple Wave -->
    <script src="../admin/js/admin.js"></script>
</body>
</html>