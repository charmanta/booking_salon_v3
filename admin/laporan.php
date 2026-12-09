<?php
/* =====================================================================
   RESERVIN — LAPORAN & TRANSAKSI ADMIN (admin/laporan.php)
   Data diambil lewat REST API: GET /api/laporan?bulan=&tahun=
   (hanya salon milik admin yang login). Halaman:
   - Filter periode bulan dan tahun (tanpa memuat ulang halaman)
   - Ringkasan omset & statistik booking
   - Grafik tren penghasilan 6 bulan terakhir
   - Rincian transaksi berdasarkan hari, layanan, pegawai, dan semua
   - Modal invoice & cetak dokumen
   - Memperbarui diri sendiri bila ada data baru
   ===================================================================== */

$page_title   = 'Laporan Salon';
$current_page = 'laporan.php';

require_once __DIR__ . '/includes/init.php';

$namaBulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

/* ===== Filter Bulan & Tahun (nilai awal untuk formulir) ===== */
$bulanDipilih = isset($_GET['bulan']) ? (int)$_GET['bulan'] : (int)date('n');
$tahunDipilih = isset($_GET['tahun']) ? (int)$_GET['tahun'] : (int)date('Y');
if ($bulanDipilih < 1 || $bulanDipilih > 12) $bulanDipilih = (int)date('n');
if (!in_array($tahunDipilih, [2025, 2026, 2027], true)) $tahunDipilih = (int)date('Y');

// Muat kerangka header admin
require_once __DIR__ . '/includes/header.php';
?>

<!-- KEPALA HALAMAN & FILTER BULAN/TAHUN -->
<div class="ad-sapa-baris">
    <section class="ad-sapa">
        <h1>Laporan Salon</h1>
        <p>Pantau penghasilan, transaksi, dan aktivitas salon.</p>
    </section>

    <!-- FORM FILTER -->
    <form class="ad-filter" method="get" id="formFilter">
        <div class="ad-field">
            <label for="bulan">Bulan</label>
            <select id="bulan" name="bulan">
                <?php foreach ($namaBulan as $i => $b): ?>
                    <option value="<?= $i + 1 ?>"<?= ($i + 1) === $bulanDipilih ? ' selected' : '' ?>><?= e($b) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="ad-field">
            <label for="tahun">Tahun</label>
            <select id="tahun" name="tahun">
                <?php foreach ([2027, 2026, 2025] as $th): ?>
                    <option value="<?= $th ?>"<?= $th === $tahunDipilih ? ' selected' : '' ?>><?= $th ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <button type="submit" class="ad-btn">Tampilkan</button>
    </form>
</div>

<!-- KARTU STATISTIK RINGKASAN (diisi dari API) -->
<section class="ad-stats">
    <div class="ad-stat">
        <div class="ad-ic rose"><?= ikon('koin') ?></div>
        <div class="judul">Total Penghasilan</div>
        <div class="nilai" id="stPenghasilan">-</div>
        <div class="info"><span class="lblPeriode"></span> · sudah lunas</div>
    </div>

    <div class="ad-stat">
        <div class="ad-ic amber"><?= ikon('jam') ?></div>
        <div class="judul">Menunggu Verifikasi</div>
        <div class="nilai" id="stMenunggu">-</div>
        <div class="info">Belum dihitung sebagai penghasilan</div>
    </div>

    <div class="ad-stat">
        <div class="ad-ic green"><?= ikon('kalender') ?></div>
        <div class="judul">Total Booking</div>
        <div class="nilai" id="stBooking">-</div>
        <div class="info"><span class="lblPeriode"></span> · tanpa yang dibatalkan</div>
    </div>

    <div class="ad-stat">
        <div class="ad-ic violet"><?= ikon('kilau') ?></div>
        <div class="judul">Layanan Terlaris</div>
        <div class="nilai" id="stTerlaris">-</div>
        <div class="info"><span id="stTerlarisN">0</span> layanan dikerjakan</div>
    </div>
</section>

<!-- GRAFIK PENGHASILAN BULANAN -->
<section class="ad-kartu">
    <div class="ad-kartu-head">
        <h2>Penghasilan Bulanan</h2>
        <span class="ad-lencana">6 bulan terakhir</span>
    </div>
    <p class="ad-sub">Perbandingan penghasilan salon (yang sudah lunas) setiap bulan.</p>

    <div class="ad-grafik" id="grafik"></div>
</section>

<!-- DETAIL TRANSAKSI & TABEL -->
<section class="ad-kartu">
    <div class="ad-kartu-head">
        <h2>Detail Transaksi</h2>
        <span class="ad-lencana lblPeriode"></span>
    </div>
    <p class="ad-sub">Lihat transaksi berdasarkan hari, layanan, atau pegawai. Klik tombol Invoice untuk membuka detail transaksi.</p>

    <div class="ad-kosong" id="kosongData" style="display:none">Belum ada transaksi pada <span class="lblPeriode"></span>.</div>
    <div class="ad-kosong" id="memuat">Memuat laporan…</div>

    <div id="areaData" style="display:none">

        <div class="ad-tabs" id="tabs" role="tablist">
            <button type="button" class="ad-tab active" data-panel="harian" role="tab">Harian</button>
            <button type="button" class="ad-tab" data-panel="layanan" role="tab">Per Layanan</button>
            <button type="button" class="ad-tab" data-panel="pegawai" role="tab">Per Pegawai</button>
            <button type="button" class="ad-tab" data-panel="semua" role="tab">Semua Transaksi</button>
        </div>

        <div class="ad-alat">
            <input type="search" class="ad-cari" id="cari" placeholder="Cari kode, pelanggan, layanan, atau pegawai…" aria-label="Cari transaksi">
            <button type="button" class="ad-btn garis" id="bukaSemua">Buka semua</button>
            <button type="button" class="ad-btn garis" id="tutupSemua">Tutup semua</button>
        </div>

        <div class="ad-panel active" id="panel-harian"></div>
        <div class="ad-panel" id="panel-layanan"></div>
        <div class="ad-panel" id="panel-pegawai"></div>
        <div class="ad-panel" id="panel-semua"></div>

        <div class="ad-kosong" id="kosongCari" style="display:none;margin-top:12px">Tidak ada transaksi yang cocok dengan pencarian.</div>

        <p class="ad-catatan">Total penghasilan hanya menghitung transaksi berstatus lunas. Transaksi yang dibatalkan tetap ditampilkan (dicoret) tetapi tidak dihitung.</p>
    </div>
</section>

<!-- MODAL INVOICE -->
<?php require __DIR__ . '/modals/modal_invoice.php'; ?>

<?php
/* ikon SVG dari PHP dipakai ulang oleh JavaScript */
$daftarIkon = ['turun' => ikon('turun')];

$extra_js = '<script>const IKON = ' . json_encode($daftarIkon, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
          . ';const NAMA_BULAN = ' . json_encode($namaBulan, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';</script>' . <<<'JS'
<script>
(function () {
    const HARI  = ["Min", "Sen", "Sel", "Rab", "Kam", "Jum", "Sab"];
    const BULAN = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
    const NAMA_STATUS = { akan: "Akan datang", selesai: "Selesai", dibatalkan: "Dibatalkan" };
    const $ = function (id) { return document.getElementById(id); };

    let D = null;              // data terakhir dari API
    let INVOICE = {};
    let terakhir = "";         // sidik data terakhir (agar tidak menggambar ulang tanpa perubahan)
    let panelNama = "harian";  // tab aktif

    /* ---------- pembantu format ---------- */
    function pad(n) { return String(n).padStart(2, "0"); }
    function rupiah(n) { return "Rp" + Math.round(Number(n) || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, "."); }
    function jt(v) { return "Rp" + (Math.round(v * 100) / 100).toString().replace(".", ",") + " jt"; }
    function ts(teks) {
        const m = String(teks || "").match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/);
        return m ? new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0)).getTime() / 1000 : 0;
    }
    function tgl(detik) {
        const d = new Date(detik * 1000);
        return HARI[d.getDay()] + ", " + d.getDate() + " " + BULAN[d.getMonth()] + " " + d.getFullYear() + " · " + pad(d.getHours()) + "." + pad(d.getMinutes());
    }
    function tglHari(detik) {
        const d = new Date(detik * 1000);
        return HARI[d.getDay()] + ", " + d.getDate() + " " + BULAN[d.getMonth()] + " " + d.getFullYear();
    }
    function inisial(nama) {
        const k = String(nama || "").trim().split(/\s+/);
        if (!k[0]) return "AD";
        let i = k[0].charAt(0).toUpperCase();
        if (k.length > 1) i += k[k.length - 1].charAt(0).toUpperCase();
        return i;
    }
    function tanggalKunci(detik) {
        const d = new Date(detik * 1000);
        return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());
    }
    function el(tag, kelas, teks) {
        const x = document.createElement(tag);
        if (kelas) x.className = kelas;
        if (teks !== undefined) x.textContent = teks;
        return x;
    }

    /* ---------- hitungan ---------- */
    function hitungGrup(its) {
        let jml = 0, total = 0;
        const kode = {};
        its.forEach(function (i) {
            if (i.batal) return;
            jml++;
            kode[i.kode] = true;
            if (i.bayar === "lunas") total += i.harga;
        });
        return { jumlah: jml, booking: Object.keys(kode).length, total: total };
    }

    /* ---------- blok HTML ---------- */
    function badgeBayar(it) {
        if (it.batal) return el("span", "bd batal", "Dibatalkan");
        return it.bayar === "lunas" ? el("span", "bd lunas", "Lunas") : el("span", "bd tunggu", "Menunggu");
    }

    function tabelItem(its) {
        if (!its.length) return el("div", "ad-kosong-grup", "Belum ada transaksi.");

        const box = el("div", "ad-tabel-box");
        const tb = el("table", "ad-tabel");
        const head = el("thead");
        const trh = el("tr");
        [["Waktu", ""], ["Kode", ""], ["Pelanggan", ""], ["Layanan", ""], ["Pegawai", ""], ["Harga", "kanan"], ["Pembayaran", ""], ["", ""]].forEach(function (h) {
            trh.appendChild(el("th", h[1], h[0]));
        });
        head.appendChild(trh);
        tb.appendChild(head);

        const body = el("tbody");
        its.forEach(function (i) {
            const tr = el("tr", "ad-row" + (i.batal ? " dibatal" : ""));
            tr.appendChild(el("td", "", tgl(i.ts)));
            tr.appendChild(el("td", "tebal", i.kode));
            tr.appendChild(el("td", "", i.nama));
            tr.appendChild(el("td", "", i.layanan));
            tr.appendChild(el("td", "", i.pegawai));
            tr.appendChild(el("td", "kanan tebal", rupiah(i.harga)));
            const tdb = el("td"); tdb.appendChild(badgeBayar(i)); tr.appendChild(tdb);
            const tdi = el("td", "kanan");
            const btn = el("button", "ad-mini", "Invoice");
            btn.type = "button";
            btn.dataset.invoice = i.kode;
            tdi.appendChild(btn);
            tr.appendChild(tdi);
            body.appendChild(tr);
        });
        tb.appendChild(body);
        box.appendChild(tb);
        return box;
    }

    /* judul: string biasa atau fungsi yang mengisi node .g-nama */
    function grup(kunci, isiJudul, its, tambahan) {
        const s = hitungGrup(its);
        const d = el("details", "ad-grup");
        d.dataset.kunci = kunci;
        const sum = el("summary");
        const nama = el("span", "g-nama");
        isiJudul(nama);
        sum.appendChild(nama);
        sum.appendChild(el("span", "g-meta", s.jumlah + " layanan · " + s.booking + " booking"));
        sum.appendChild(el("span", "g-total", rupiah(s.total)));
        const chev = el("span", "g-chev");
        chev.innerHTML = IKON.turun || "";   // SVG dari server (aman)
        sum.appendChild(chev);
        d.appendChild(sum);
        if (tambahan) d.appendChild(tambahan);
        d.appendChild(tabelItem(its));
        return d;
    }

    function ringkas(label, pasangan, akhiran) {
        const w = el("div", "ad-ringkas");
        w.appendChild(el("i", "", label));
        pasangan.forEach(function (p) { w.appendChild(el("span", "", p[0] + " ×" + p[1])); });
        if (akhiran) w.appendChild(akhiran);
        return w;
    }

    function hitungPer(its, medan) {
        const peta = {}, urut = [];
        its.forEach(function (i) {
            if (i.batal) return;
            if (!(i[medan] in peta)) { peta[i[medan]] = 0; urut.push(i[medan]); }
            peta[i[medan]]++;
        });
        return urut.map(function (k) { return [k, peta[k]]; }).sort(function (a, b) { return b[1] - a[1]; });
    }

    function jumlahBaris(tl) {
        const w = el("div", "ad-jumlah");
        w.appendChild(el("span", "", "Total (" + tl.jumlah + " layanan)"));
        w.appendChild(el("span", "", rupiah(tl.total)));
        return w;
    }

    /* ---------- gambar semuanya ---------- */
    function gambar(data) {
        D = data;

        const namaLay = {}, hargaLay = {}, namaPeg = {};
        data.layanan.forEach(function (l) { namaLay[l.id] = l.nama; hargaLay[l.id] = l.harga; });
        data.pegawai.forEach(function (p) { namaPeg[p.id] = p.nama; });

        const items = data.items.map(function (i) {
            return {
                kode: i.kode, pemesan: i.pemesan, ts: ts(i.jadwal), nama: i.nama,
                lk: i.id_layanan, layanan: namaLay[i.id_layanan] || "-",
                pid: i.id_pegawai, pegawai: namaPeg[i.id_pegawai] || "-",
                harga: i.harga, bayar: i.bayar, batal: i.batal, status: i.status
            };
        });
        const adaData = items.length > 0;
        const label = NAMA_BULAN[data.bulan - 1] + " " + data.tahun;

        document.querySelectorAll(".lblPeriode").forEach(function (x) { x.textContent = label; });

        // ----- ringkasan -----
        let penghasilan = 0, menunggu = 0;
        const perLay = {};
        data.layanan.forEach(function (l) { perLay[l.id] = 0; });
        items.forEach(function (i) {
            if (i.batal) return;
            if (i.bayar === "lunas") penghasilan += i.harga; else menunggu += i.harga;
            perLay[i.lk] = (perLay[i.lk] || 0) + 1;
        });
        let terlaris = data.layanan.length ? data.layanan[0].id : null;
        data.layanan.forEach(function (l) { if (perLay[l.id] > perLay[terlaris]) terlaris = l.id; });

        $("stPenghasilan").textContent = rupiah(penghasilan);
        $("stMenunggu").textContent = rupiah(menunggu);
        $("stBooking").textContent = data.booking_bulan;
        $("stTerlaris").textContent = (adaData && terlaris !== null) ? namaLay[terlaris] : "-";
        $("stTerlarisN").textContent = perLay[terlaris] || 0;

        // ----- grafik -----
        let skala = 0.5;
        data.grafik.forEach(function (g) { if (g.jumlah / 1000000 > skala) skala = g.jumlah / 1000000; });
        const gr = $("grafik");
        gr.innerHTML = "";
        data.grafik.forEach(function (g, i) {
            const v = g.jumlah / 1000000;
            const kol = el("div", "ad-kol" + (i === data.grafik.length - 1 ? " sekarang" : ""));
            kol.appendChild(el("div", "nilai-bar", jt(v)));
            const area = el("div", "ad-area");
            const bar = el("div", "ad-bar");
            bar.style.height = Math.max(2, Math.min(100, Math.round((v / skala) * 100))) + "%";
            bar.title = jt(v);
            area.appendChild(bar);
            kol.appendChild(area);
            kol.appendChild(el("div", "bln", g.label));
            gr.appendChild(kol);
        });

        // ----- data invoice -----
        INVOICE = {};
        Object.keys(data.invoice).forEach(function (kode) {
            const v = data.invoice[kode];
            const baris = items.filter(function (i) { return i.kode === kode; });
            INVOICE[kode] = {
                kode: kode, pemesan: v.pemesan, salon: data.salon.nama, kota: data.salon.kota,
                dibuat: tgl(ts(v.dibuat)), status: NAMA_STATUS[v.status], bayar: v.bayar,
                items: baris.map(function (i) { return { nama: i.nama, layanan: i.layanan, pegawai: i.pegawai, waktu: tgl(i.ts), harga: rupiah(i.harga) }; }),
                jumlah: baris.length,
                total: rupiah(baris.reduce(function (a, i) { return a + i.harga; }, 0))
            };
        });

        $("memuat").style.display = "none";
        $("kosongData").style.display = adaData ? "none" : "block";
        $("areaData").style.display = adaData ? "" : "none";
        if (!adaData) return;

        // simpan keadaan: grup yang terbuka & posisi gulir
        const terbuka = {};
        document.querySelectorAll("details.ad-grup[open]").forEach(function (d) { terbuka[d.dataset.kunci] = true; });
        const gulir = window.scrollY;

        const tl = hitungGrup(items);

        // harian
        const harian = {};
        items.forEach(function (i) { (harian[tanggalKunci(i.ts)] = harian[tanggalKunci(i.ts)] || []).push(i); });
        const pHarian = $("panel-harian"); pHarian.innerHTML = "";
        Object.keys(harian).sort().forEach(function (tg) {
            const its = harian[tg];
            pHarian.appendChild(grup("h:" + tg, function (n) {
                n.appendChild(document.createTextNode(tglHari(ts(tg + " 00:00:00"))));
                if (tg === data.hari_ini) n.appendChild(el("span", "ad-juara", "Hari ini"));
            }, its));
        });

        // per layanan
        const pLay = $("panel-layanan"); pLay.innerHTML = "";
        data.layanan.forEach(function (l) {
            const its = items.filter(function (i) { return i.lk === l.id; });
            const per = hitungPer(its, "pegawai");
            pLay.appendChild(grup("l:" + l.id, function (n) {
                n.appendChild(document.createTextNode(l.nama + " "));
                const sp = el("span", "", "· " + rupiah(l.harga));
                sp.style.cssText = "font-weight:400;color:#6b6470";
                n.appendChild(sp);
            }, its, per.length ? ringkas("Dikerjakan oleh:", per) : null));
        });
        pLay.appendChild(jumlahBaris(tl));

        // per pegawai (total tertinggi dulu)
        const pPeg = $("panel-pegawai"); pPeg.innerHTML = "";
        const gp = data.pegawai.map(function (p) {
            const its = items.filter(function (i) { return i.pid === p.id; });
            return { p: p, its: its, s: hitungGrup(its) };
        }).sort(function (a, b) { return b.s.total - a.s.total; });
        gp.forEach(function (g, urut) {
            const per = hitungPer(g.its, "layanan");
            let akhiran = null;
            if (per.length) {
                const persen = penghasilan > 0 ? Math.round(g.s.total / penghasilan * 100) : 0;
                akhiran = el("span");
                akhiran.appendChild(el("i", "", "Kontribusi:"));
                akhiran.appendChild(document.createTextNode(" " + persen + "%"));
            }
            pPeg.appendChild(grup("p:" + g.p.id, function (n) {
                const org = el("span", "ad-org");
                org.appendChild(el("span", "ad-ava", inisial(g.p.nama)));
                const kol = el("span");
                kol.appendChild(el("b", "", g.p.nama));
                if (urut === 0 && g.s.total > 0) kol.appendChild(el("span", "ad-juara", "Tertinggi"));
                kol.appendChild(el("small", "", g.p.keahlian));
                org.appendChild(kol);
                n.appendChild(org);
            }, g.its, per.length ? ringkas("Layanan:", per, akhiran) : null));
        });
        pPeg.appendChild(jumlahBaris(tl));

        // semua
        const pSemua = $("panel-semua"); pSemua.innerHTML = "";
        const kotak = el("div", "ad-grup");
        kotak.style.padding = "4px 8px 8px";
        kotak.appendChild(tabelItem(items));
        pSemua.appendChild(kotak);
        pSemua.appendChild(jumlahBaris(tl));

        // pulihkan keadaan
        document.querySelectorAll("details.ad-grup").forEach(function (d) { if (terbuka[d.dataset.kunci]) d.open = true; });
        pilihTab(panelNama, true);
        window.scrollTo(0, gulir);
    }

    /* ---------- tab, pencarian, buka/tutup ---------- */
    function panelAktif() { return document.querySelector(".ad-panel.active"); }

    function pilihTab(nama, tanpaHash) {
        panelNama = nama;
        document.querySelectorAll(".ad-tab").forEach(function (t) { t.classList.toggle("active", t.dataset.panel === nama); });
        document.querySelectorAll(".ad-panel").forEach(function (p) { p.classList.toggle("active", p.id === "panel-" + nama); });
        if (!tanpaHash) { try { history.replaceState(null, "", location.search + "#" + nama); } catch (e) {} }
        saring();
    }

    function saring() {
        const cari = $("cari");
        const panel = panelAktif();
        if (!cari || !panel) return;
        const q = cari.value.trim().toLowerCase();
        let tampil = 0;

        panel.querySelectorAll(".ad-row").forEach(function (tr) {
            const cocok = q === "" || tr.textContent.toLowerCase().indexOf(q) !== -1;
            tr.style.display = cocok ? "" : "none";
            if (cocok) tampil++;
        });

        panel.querySelectorAll("details.ad-grup").forEach(function (d) {
            const ada = d.querySelectorAll(".ad-row").length > 0;
            const cocokBaris = Array.prototype.some.call(d.querySelectorAll(".ad-row"), function (tr) { return tr.style.display !== "none"; });
            if (q === "") d.style.display = "";
            else if (ada) { d.style.display = cocokBaris ? "" : "none"; if (cocokBaris) d.open = true; }
            else d.style.display = "none";
        });

        const kosong = $("kosongCari");
        if (kosong) kosong.style.display = (q !== "" && tampil === 0) ? "block" : "none";
    }

    document.querySelectorAll(".ad-tab").forEach(function (t) {
        t.addEventListener("click", function () { pilihTab(t.dataset.panel); });
    });
    $("bukaSemua").addEventListener("click", function () {
        panelAktif().querySelectorAll("details").forEach(function (d) { d.open = true; });
    });
    $("tutupSemua").addEventListener("click", function () {
        panelAktif().querySelectorAll("details").forEach(function (d) { d.open = false; });
    });
    $("cari").addEventListener("input", saring);

    /* ---------- invoice ---------- */
    function bukaInvoice(kode) {
        const d = INVOICE[kode];
        if (!d) return;

        const box = $("invoiceIsi");
        box.innerHTML = "";

        const head = el("div", "iv-head");
        head.appendChild(el("div", "iv-brand", "RESERVIN"));
        const judul = el("div", "iv-judul");
        judul.appendChild(el("b", "", "INVOICE"));
        judul.appendChild(el("span", "", d.kode));
        head.appendChild(judul);
        box.appendChild(head);

        const meta = el("div", "iv-meta");
        function baris(label, nilai, badge) {
            const w = el("div");
            w.appendChild(el("small", "", label));
            if (badge) w.appendChild(el("span", "bd " + badge, nilai));
            else w.appendChild(document.createTextNode(nilai));
            meta.appendChild(w);
        }
        baris("Kode booking", d.kode);
        baris("Tanggal booking", d.dibuat);
        baris("Pemesan", d.pemesan);
        baris("Salon", d.salon + " · " + d.kota);
        baris("Status booking", d.status);
        if (d.bayar === "lunas")      baris("Status pembayaran", "Lunas", "lunas");
        else if (d.bayar === "batal") baris("Status pembayaran", "Dibatalkan", "batal");
        else                          baris("Status pembayaran", "Menunggu verifikasi", "tunggu");
        baris("Metode pembayaran", "Transfer bank");
        box.appendChild(meta);

        box.appendChild(el("div", "iv-judul-bagian", "Rincian layanan"));
        d.items.forEach(function (it) {
            const row = el("div", "iv-item");
            const kiri = el("div");
            kiri.appendChild(el("div", "nm", it.nama));
            kiri.appendChild(el("div", "sub", it.layanan + " · dilayani " + it.pegawai));
            kiri.appendChild(el("div", "sub", it.waktu));
            row.appendChild(kiri);
            row.appendChild(el("div", "hg", it.harga));
            box.appendChild(row);
        });

        const tot = el("div", "iv-total");
        tot.appendChild(el("span", "", "Total" + (d.jumlah > 1 ? " (" + d.jumlah + " orang)" : "")));
        tot.appendChild(el("b", "", d.total));
        box.appendChild(tot);

        box.appendChild(el("div", "iv-catatan", "Invoice ini dibuat otomatis oleh sistem Reservin."));

        const aksi = el("div", "iv-aksi");
        const cetak = el("button", "iv-btn", "Cetak / simpan PDF");
        cetak.type = "button";
        cetak.onclick = function () { window.print(); };
        aksi.appendChild(cetak);
        const tutup = el("button", "iv-btn utama", "Tutup");
        tutup.type = "button";
        tutup.onclick = tutupInvoice;
        aksi.appendChild(tutup);
        box.appendChild(aksi);

        $("invoiceModal").classList.add("show");
    }
    function tutupInvoice() { $("invoiceModal").classList.remove("show"); }

    $("invoiceModal").addEventListener("click", function (e) { if (e.target === this) tutupInvoice(); });
    document.addEventListener("click", function (e) {
        const tombol = e.target.closest("[data-invoice]");
        if (tombol) bukaInvoice(tombol.dataset.invoice);
    });
    document.addEventListener("keydown", function (e) { if (e.key === "Escape") tutupInvoice(); });

    /* ---------- ambil data dari REST API ---------- */
    function muat(paksa) {
        const bulan = $("bulan").value, tahun = $("tahun").value;
        const alamat = new URL("../api/index.php/laporan?bulan=" + encodeURIComponent(bulan) + "&tahun=" + encodeURIComponent(tahun) + "&_=" + Date.now(), location.href);
        return fetch(alamat, { credentials: "same-origin" })
            .then(function (r) { return r.json().then(function (j) { return { s: r.status, j: j }; }); })
            .then(function (h) {
                if (h.s === 401) { location.href = "../login.php"; return; }
                if (!h.j.ok) { $("memuat").textContent = h.j.pesan || "Gagal memuat laporan."; return; }
                const kunci = JSON.stringify([h.j.bulan, h.j.tahun, h.j.hari_ini, h.j.items, h.j.invoice, h.j.grafik, h.j.layanan, h.j.pegawai]);
                if (!paksa && kunci === terakhir) return;
                terakhir = kunci;
                gambar(h.j);
            })
            .catch(function () { if (paksa) $("memuat").textContent = "Tidak dapat terhubung ke server."; });
    }

    // filter bulan/tahun: ambil ulang tanpa memuat ulang halaman
    $("formFilter").addEventListener("submit", function (e) {
        e.preventDefault();
        try { history.replaceState(null, "", "?bulan=" + $("bulan").value + "&tahun=" + $("tahun").value + location.hash); } catch (x) {}
        $("cari").value = "";
        muat(true);
    });

    const awal = (location.hash || "").replace("#", "");
    if (["harian", "layanan", "pegawai", "semua"].indexOf(awal) !== -1) panelNama = awal;

    muat(true);
    setInterval(function () { if (!document.hidden) muat(false); }, 5000);
    document.addEventListener("visibilitychange", function () { if (!document.hidden) muat(false); });
})();
</script>
JS;

// Muat kerangka footer admin
require_once __DIR__ . '/includes/footer.php';
?>