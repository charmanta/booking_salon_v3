<?php
/* =====================================================================
   RESERVIN — DASHBOARD ADMIN (admin/dashboard.php)
   Ringkasan harian salon. Angka & daftar diambil lewat REST API:
   GET /api/dashboard (hanya salon milik admin yang login).
   Halaman memperbarui diri sendiri tanpa F5.
   ===================================================================== */

$page_title   = 'Dashboard Salon';
$current_page = 'dashboard.php';

require_once __DIR__ . '/includes/init.php';

/* ikon SVG dari PHP dipakai ulang oleh JavaScript */
$daftarIkon = [];
foreach (['kalender', 'users', 'jam', 'koin', 'naik', 'wajah', 'gunting', 'tetes', 'kilau'] as $n) {
    $daftarIkon[$n] = ikon($n);
}

$extra_js = '<script>const IKON = ' . json_encode($daftarIkon, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>' . <<<'JS'
<script>
(function () {
    const HARI  = ["Min", "Sen", "Sel", "Rab", "Kam", "Jum", "Sab"];
    const BULAN = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
    const STATUS = {
        menunggu:     ["Menunggu", "tunggu"],
        dikonfirmasi: ["Dikonfirmasi", "ok"],
        selesai:      ["Selesai", "ok"],
        batal:        ["Dibatalkan", "off"]
    };
    const $ = function (id) { return document.getElementById(id); };

    function pad(n) { return String(n).padStart(2, "0"); }
    function rupiah(n) { return "Rp" + Math.round(Number(n) || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, "."); }
    function jt(v) {
        const t = (Math.round(v * 100) / 100).toString().replace(".", ",");
        return "Rp" + t + " jt";
    }
    function waktu(teks) {
        const m = String(teks || "").match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/);
        return m ? new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5]) : null;
    }
    function tglPendek(d) { return d.getDate() + " " + BULAN[d.getMonth()]; }
    function dariIso(teks) {
        const m = String(teks).match(/^(\d{4})-(\d{2})-(\d{2})/);
        return new Date(+m[1], +m[2] - 1, +m[3]);
    }

    function el(tag, kelas, teks) {
        const x = document.createElement(tag);
        if (kelas) x.className = kelas;
        if (teks !== undefined) x.textContent = teks;
        return x;
    }
    function ikonEl(tag, kelas, nama) {
        const x = el(tag, kelas);
        x.innerHTML = IKON[nama] || "";   // SVG dari server (aman), bukan input pengguna
        return x;
    }

    function teksTren(sekarang, kemarin) {
        if (kemarin === 0) return sekarang > 0 ? "Kemarin belum ada" : "Sama seperti kemarin";
        const persen = Math.round((sekarang - kemarin) / kemarin * 100);
        if (persen === 0) return "Sama seperti kemarin";
        return persen > 0 ? persen + "% dari kemarin" : "turun " + Math.abs(persen) + "% dari kemarin";
    }

    /* ---------- kartu statistik ---------- */
    function gambarStat(s) {
        const kartu = [
            ["kalender", "rose",   String(s.rsv_ini),      "Total Reservasi Hari Ini",  teksTren(s.rsv_ini, s.rsv_kemarin)],
            ["users",    "violet", String(s.pegawai),      "Total Pegawai",             s.pegawai_masuk + " masuk hari ini"],
            ["jam",      "amber",  String(s.menunggu),     "Menunggu Verifikasi",       "bukti transfer perlu dicek"],
            ["koin",     "blue",   rupiah(s.income_ini),   "Total Pendapatan Hari Ini", teksTren(s.income_ini, s.income_kemarin)]
        ];
        const w = $("kartuStat");
        w.innerHTML = "";
        kartu.forEach(function (k) {
            const box = el("div", "ad-stat");
            box.appendChild(ikonEl("div", "ad-ic " + k[1], k[0]));
            box.appendChild(el("div", "nilai", k[2]));
            box.appendChild(el("div", "judul", k[3]));
            const tren = ikonEl("div", "tren", "naik");
            tren.appendChild(document.createTextNode(" " + k[4]));
            box.appendChild(tren);
            w.appendChild(box);
        });
    }

    /* ---------- reservasi terbaru ---------- */
    function gambarTerbaru(daftar) {
        const tb = $("isiReservasi");
        tb.innerHTML = "";
        if (!daftar.length) {
            const tr = el("tr"), td = el("td", "", "Belum ada reservasi.");
            td.colSpan = 5;
            td.style.cssText = "text-align:center;color:var(--muted);padding:26px 0";
            tr.appendChild(td); tb.appendChild(tr);
            return;
        }
        daftar.forEach(function (r, i) {
            const tr = el("tr");
            tr.appendChild(el("td", "", String(i + 1)));
            tr.appendChild(el("td", "", r.nama));
            tr.appendChild(el("td", "", r.layanan));
            const d = waktu(r.jadwal);
            tr.appendChild(el("td", "", d ? tglPendek(d) + " " + d.getFullYear() + ", " + pad(d.getHours()) + ":" + pad(d.getMinutes()) : "-"));
            const st = STATUS[r.status] || [r.status, "off"];
            const td = el("td");
            td.appendChild(el("span", "ad-pil " + st[1], st[0]));
            tr.appendChild(td);
            tb.appendChild(tr);
        });
    }

    /* ---------- grafik pendapatan 7 hari (juta rupiah) ---------- */
    function gambarGrafik(hari) {
        const nilai = hari.map(function (h) { return h.jumlah / 1000000; });
        const batas = Math.max(1, Math.ceil(Math.max.apply(null, nilai)));

        const plot = $("plotGrafik");
        plot.innerHTML = "";
        for (let t = batas; t >= 0; t--) {
            const g = el("div", "ad-garis");
            g.style.top = (((batas - t) / batas) * 100) + "%";
            g.appendChild(el("span", "", t === 0 ? "0" : t + " jt"));
            plot.appendChild(g);
        }
        const batang = el("div", "ad-batang");
        nilai.forEach(function (v) {
            const b = el("div", "ad-bar");
            b.style.height = Math.min(100, (v / batas) * 100) + "%";
            b.title = jt(v);
            batang.appendChild(b);
        });
        plot.appendChild(batang);

        const x = $("sumbuX");
        x.innerHTML = "";
        hari.forEach(function (h) { x.appendChild(el("span", "", tglPendek(dariIso(h.tanggal)))); });
    }

    /* ---------- layanan terlaris ---------- */
    function ikonLayanan(nama) {
        if (/facial|wajah/i.test(nama)) return "wajah";
        if (/potong|cut|barber/i.test(nama)) return "gunting";
        if (/cream|bath/i.test(nama)) return "tetes";
        return "kilau";
    }
    function gambarTerlaris(daftar) {
        const w = $("isiTerlaris");
        w.innerHTML = "";
        if (!daftar.length) { w.appendChild(el("div", "ad-kosong", "Belum ada pesanan layanan.")); return; }
        const maks = Math.max.apply(null, daftar.map(function (l) { return l.jumlah; })) || 1;
        const grid = el("div", "ad-terlaris-grid");
        daftar.forEach(function (l) {
            const k = el("div", "ad-ter");
            k.appendChild(ikonEl("div", "ad-ic", ikonLayanan(l.nama)));
            const info = el("div", "ad-ter-info");
            info.appendChild(el("b", "", l.nama));
            info.appendChild(el("small", "", l.jumlah + " pesanan"));
            k.appendChild(info);
            const prog = el("div", "ad-prog");
            prog.setAttribute("role", "img");
            prog.setAttribute("aria-label", l.jumlah + " dari " + maks + " pesanan tertinggi");
            const i = el("i");
            i.style.width = Math.round((l.jumlah / maks) * 100) + "%";
            prog.appendChild(i);
            k.appendChild(prog);
            grid.appendChild(k);
        });
        w.appendChild(grid);
    }

    /* ---------- ambil data dari REST API ---------- */
    let terakhir = "";
    function muat() {
        return fetch(new URL("../api/index.php/dashboard?_=" + Date.now(), location.href), { credentials: "same-origin" })
            .then(function (r) { return r.json().then(function (j) { return { s: r.status, j: j }; }); })
            .then(function (h) {
                if (h.s === 401) { location.href = "../login.php"; return; }
                if (!h.j.ok) { return; }
                const kunci = JSON.stringify([h.j.stat, h.j.terbaru, h.j.pendapatan, h.j.terlaris, h.j.hari_ini]);
                if (kunci === terakhir) return;      // tidak ada perubahan: tidak digambar ulang
                terakhir = kunci;
                gambarStat(h.j.stat);
                gambarTerbaru(h.j.terbaru);
                gambarGrafik(h.j.pendapatan);
                gambarTerlaris(h.j.terlaris);
            })
            .catch(function () { /* jaringan putus sebentar: coba lagi pada giliran berikut */ });
    }

    muat();
    setInterval(function () { if (!document.hidden) muat(); }, 5000);
    document.addEventListener("visibilitychange", function () { if (!document.hidden) muat(); });
})();
</script>
JS;

// Muat kerangka header admin
require_once __DIR__ . '/includes/header.php';
?>

<!-- SAMBUTAN -->
<section class="ad-sapa">
    <h1>Selamat datang, <?= e($admin['nama']) ?>!</h1>
    <p>Berikut ringkasan aktivitas <?= e($SALON['nama_salon']) ?> hari ini.</p>
</section>

<!-- KARTU STATISTIK (diisi dari API) -->
<section class="ad-stats" id="kartuStat"></section>

<!-- RESERVASI TERBARU + PENDAPATAN -->
<section class="ad-baris">

    <!-- Tabel Reservasi -->
    <div class="ad-kartu">
        <div class="ad-kartu-head">
            <h2>Reservasi Terbaru</h2>
            <a class="ad-semua" href="laporan.php">Lihat Semua <?= ikon('panah') ?></a>
        </div>

        <div class="ad-tabel-box">
            <table class="ad-tabel">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Nama Pelanggan</th>
                        <th>Layanan</th>
                        <th>Tanggal &amp; Waktu</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody id="isiReservasi">
                    <tr><td colspan="5" style="text-align:center;color:var(--muted);padding:26px 0">Memuat…</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Grafik Pendapatan 7 Hari -->
    <div class="ad-kartu">
        <div class="ad-kartu-head">
            <h2>Pendapatan 7 Hari Terakhir</h2>
        </div>

        <div class="ad-plot" id="plotGrafik"></div>
        <div class="ad-sumbu-x" id="sumbuX"></div>
    </div>

</section>

<!-- LAYANAN TERLARIS -->
<section class="ad-kartu ad-terlaris">
    <div class="ad-kartu-head">
        <h2>Layanan Paling Banyak Dipesan</h2>
        <a class="ad-semua" href="layanan.php">Lihat Semua <?= ikon('panah') ?></a>
    </div>

    <div id="isiTerlaris"></div>
</section>

<?php
// Muat kerangka footer admin
require_once __DIR__ . '/includes/footer.php';
?>