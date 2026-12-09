<?php
/* =====================================================================
   RESERVIN — JADWAL PEGAWAI ADMIN (admin/jadwal.php)
   Matriks jadwal kerja mingguan pegawai (Senin–Minggu) lewat REST API
   (GET /api/jadwal untuk menampilkan, PUT /api/jadwal/{id} untuk menyimpan),
   dan pop-up untuk mengatur hari & jam kerja tiap pegawai.
   ===================================================================== */

$page_title   = 'Jadwal Pegawai';
$current_page = 'jadwal.php';

require_once __DIR__ . '/includes/init.php';

/* nomor hari: 1 = Senin ... 7 = Minggu (dipakai juga oleh pop-up jadwal) */
$namaHari = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
$pegawai  = [];   // daftar pegawai untuk pop-up diisi JavaScript dari API

/* ikon SVG dari PHP dipakai ulang oleh JavaScript */
$daftarIkon = ['edit' => ikon('edit')];

// Muat kerangka header admin
require_once __DIR__ . '/includes/header.php';
?>

<!-- KEPALA HALAMAN & TOMBOL ATUR JADWAL -->
<div class="ad-sapa-baris">
    <section class="ad-sapa">
        <h1>Jadwal Pegawai</h1>
        <p>Lihat jadwal kerja mingguan, atur jam masuk, dan atur hari libur pegawai tiap bulan.</p>
    </section>

    <button type="button" class="ad-btn utama" id="btnAtur">
        <?= ikon('kalender') ?> Atur Jam Masuk
    </button>
</div>

<!-- PERINGATAN: kolom jadwal belum ada (diisi JavaScript bila perlu) -->
<div id="peringatan"></div>

<!-- JADWAL MINGGUAN -->
<section class="ad-kartu">
    <div class="ad-kartu-head">
        <h2>Jadwal Mingguan</h2>
        <span class="ad-jumlah" id="rentang">memuat...</span>
    </div>

    <p class="ad-tip">Tabel ini menunjukkan pekan ini. Klik Ubah untuk mengatur jam masuk dan jam pulang. Hari libur pegawai diatur per bulan di kartu Jadwal Libur Bulanan di bawah. Pada kolom hari ini tampil juga status presensi yang dikirim pegawai.</p>

    <div class="ad-tabel-box" id="areaJadwal">
        <p style="text-align:center;color:var(--muted);padding:26px 0">Memuat jadwal...</p>
    </div>

    <div class="ad-legenda">
        <span><i></i> Jam kerja</span>
        <span><i class="t"></i> Kolom hari ini</span>
        <span><i class="k"></i> Kosong: tidak ada pegawai yang bertugas</span>
    </div>
</section>


<!-- PENGINGAT JADWAL BULAN DEPAN -->
<?= adm_banner_jadwal($JADWAL_PENGINGAT ?? null, false) ?>

<!-- JADWAL LIBUR BULANAN (kalender) -->
<section class="ad-kartu" id="kartuBulan">
    <div class="ad-kartu-head">
        <h2>Jadwal Libur Bulanan</h2>
        <span class="ad-jumlah" id="statusBulan">memuat...</span>
    </div>

    <p class="ad-tip">Pilih bulan dan pegawai, lalu <b>klik tanggal libur</b> di kalender (tanggal jadi merah). Klik lagi untuk membatalkan. Pelanggan hanya bisa membooking tanggal pada bulan yang jadwal pegawainya sudah disimpan, jadi atur jadwal bulan depan sebelum bulannya tiba.</p>

    <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:0 0 14px">
        <label for="selBulan" style="font-weight:600">Bulan</label>
        <select id="selBulan" style="padding:10px 14px;border:1px solid var(--line);border-radius:10px;background:#fff;font:inherit"></select>
    </div>

    <div id="peringatanBulan"></div>
    <div id="chipPegawai" style="display:flex;flex-wrap:wrap;gap:8px;margin:0 0 16px"></div>

    <div id="areaBulan" style="max-width:520px">
        <p style="color:var(--muted);padding:18px 0">Memuat jadwal bulan...</p>
    </div>

    <div id="alatBulan" style="display:none;flex-wrap:wrap;gap:10px;align-items:center;margin:14px 0 0;max-width:520px">
        <select id="selHariPintas" style="padding:9px 12px;border:1px solid var(--line);border-radius:10px;background:#fff;font:inherit">
            <option value="1">Senin</option><option value="2">Selasa</option><option value="3">Rabu</option><option value="4">Kamis</option>
            <option value="5">Jumat</option><option value="6">Sabtu</option><option value="7" selected>Minggu</option>
        </select>
        <button type="button" class="ad-btn" id="btnPintas">Libur tiap hari ini</button>
        <button type="button" class="ad-btn" id="btnBersih">Hapus semua libur</button>
    </div>

    <div id="ringkasBulan" class="ad-tip" style="margin-top:12px"></div>
    <div style="margin-top:12px"><button type="button" class="ad-btn utama" id="btnSimpanBulan">Simpan</button></div>
    <p class="ad-tip" style="margin-top:12px;display:flex;flex-wrap:wrap;gap:14px;align-items:center">
        <span><i style="display:inline-block;width:14px;height:14px;border-radius:4px;background:#e8b4ae;vertical-align:-2px"></i> libur</span>
        <span><i style="display:inline-block;width:14px;height:14px;border-radius:4px;background:#e4e0da;vertical-align:-2px"></i> sudah ada booking (tidak bisa diliburkan)</span>
        <span><i style="display:inline-block;width:14px;height:14px;border-radius:4px;border:1px solid #cfc5b8;background:#fff;vertical-align:-2px"></i> bertugas</span>
    </p>
</section>

<!-- MODAL ATUR / UBAH JADWAL -->
<?php require __DIR__ . '/modals/modal_jadwal.php'; ?>

<?php ob_start(); ?>
<script>
const $ = function (id) { return document.getElementById(id); };

const NAMA_HARI = <?= json_encode(array_values($namaHari), JSON_UNESCAPED_UNICODE) ?>;
const IKON = <?= json_encode($daftarIkon, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

/* data jadwal tiap pegawai (dari REST API, diisi oleh muat()) */
let DATA = [];

(function () {
    const modal = $("modal");

    /* ===== REST: GET /api/jadwal ===== */
    let terakhir = "";

    function el(tag, kelas, teks) {
        const x = document.createElement(tag);
        if (kelas) x.className = kelas;
        if (teks !== undefined) x.textContent = teks;
        return x;
    }

    function totalJam(p) {
        const menit = (jamKeMenit(p.pulang) - jamKeMenit(p.masuk));
        const jam = p.hari.length * menit / 60;
        return (Math.round(jam * 10) / 10).toFixed(1).replace(".", ",").replace(/0+$/, "").replace(/,$/, "");
    }

    function jamKeMenit(t) {
        const x = String(t).split(":");
        return parseInt(x[0], 10) * 60 + parseInt(x[1], 10);
    }

    function isiPilihanPegawai() {
        const sel = $("j_pegawai");
        const dipilih = sel.value;
        while (sel.options.length > 1) sel.remove(1);
        DATA.forEach(function (p, i) {
            const o = el("option", "", p.nama + " · " + p.keahlian);
            o.value = String(i);
            sel.appendChild(o);
        });
        sel.value = dipilih;
    }

    function renderPeringatan(j) {
        const box = $("peringatan");
        box.innerHTML = "";
        if (j.kolom_ada) return;
        const sec = el("section", "ad-kartu");
        sec.style.cssText = "border-color:var(--warn-bg);background:#fffaf3";
        const head = el("div", "ad-kartu-head");
        head.appendChild(el("h2", "", "Satu langkah lagi"));
        sec.appendChild(head);
        const p = el("p", "ad-sub", "Jadwal belum bisa disimpan karena tabel pegawai belum punya kolom jadwal. Sementara ini jadwal memakai jam operasional salon (Senin–Sabtu). Jalankan SQL berikut di phpMyAdmin, lalu muat ulang halaman ini:");
        p.style.marginBottom = "12px";
        sec.appendChild(p);
        const pre = el("pre", "", j.sql);
        pre.style.cssText = "margin:0;background:#f5efe6;padding:14px 16px;border-radius:10px;white-space:pre-wrap";
        sec.appendChild(pre);
        box.appendChild(sec);
    }

    function renderTabel(j) {
        const area = $("areaJadwal");
        area.innerHTML = "";
        $("rentang").textContent = "Pekan ini: " + j.rentang;

        const tabel = el("table", "ad-tabel");

        /* kepala */
        const thead = el("thead");
        const trh = el("tr");
        trh.appendChild(el("th", "", "Pegawai"));
        NAMA_HARI.forEach(function (h, k) {
            const no = k + 1;
            const th = el("th", "hr" + (no === j.hari_ini ? " ini" : ""), h);
            th.appendChild(document.createTextNode(" "));
            th.appendChild(el("small", "", j.tgl[no]));
            trh.appendChild(th);
        });
        trh.appendChild(el("th", "", "Total / Pekan"));
        trh.appendChild(el("th", "", "Aksi"));
        thead.appendChild(trh);
        tabel.appendChild(thead);

        /* isi */
        const tbody = el("tbody");
        const jumlah = [0, 0, 0, 0, 0, 0, 0, 0];
        if (j.pegawai.length === 0) {
            const tr = el("tr");
            const td = el("td", "", "Belum ada pegawai.");
            td.colSpan = 10;
            td.style.cssText = "text-align:center;color:var(--muted);padding:26px 0";
            tr.appendChild(td);
            tbody.appendChild(tr);
        }
        j.pegawai.forEach(function (p, i) {
            const tr = el("tr");

            const orang = el("td", "ad-orang");
            orang.appendChild(el("b", "", p.nama));
            orang.appendChild(document.createTextNode(" "));
            orang.appendChild(el("small", "", p.keahlian));
            tr.appendChild(orang);

            NAMA_HARI.forEach(function (h, k) {
                const no = k + 1;
                const kerja = p.hari.indexOf(no) !== -1;
                const td = el("td", "sel" + (no === j.hari_ini ? " ini" : ""));
                if (kerja) {
                    jumlah[no]++;
                    td.appendChild(el("span", "ad-slot", p.masuk + " – " + p.pulang));
                    if (no === j.hari_ini) {
                        td.appendChild(document.createTextNode(" "));
                        if (p.hadir) td.appendChild(el("span", "ad-st ok", "Masuk · " + p.waktu_hadir));
                        else if (p.status === "izin" || p.status === "sakit" || p.status === "alpa")
                            td.appendChild(el("span", "ad-st off", p.status.charAt(0).toUpperCase() + p.status.slice(1)));
                        else td.appendChild(el("span", "ad-st off", "Belum presensi"));
                    }
                } else {
                    td.appendChild(el("span", "ad-libur", "Libur"));
                }
                tr.appendChild(td);
            });

            const tot = el("td", "ad-total", totalJam(p) + " jam ");
            tot.appendChild(el("small", "", p.hari.length + " hari kerja"));
            tr.appendChild(tot);

            const aksi = el("td");
            const b = el("button", "ad-mini btn-ubah");
            b.type = "button";
            b.innerHTML = IKON.edit + " Ubah";   // SVG dari server, bukan input pengguna
            b.addEventListener("click", function () { buka(String(i)); });
            aksi.appendChild(b);
            tr.appendChild(aksi);

            tbody.appendChild(tr);
        });
        tabel.appendChild(tbody);

        /* kaki: jumlah pegawai bertugas per hari */
        const tfoot = el("tfoot");
        const trf = el("tr");
        trf.appendChild(el("td", "", "Pegawai bertugas"));
        NAMA_HARI.forEach(function (h, k) {
            const no = k + 1;
            const td = el("td", no === j.hari_ini ? "ini" : "");
            td.appendChild(jumlah[no] === 0 ? el("span", "ad-jml kosong", "Kosong") : el("span", "ad-jml", String(jumlah[no])));
            trf.appendChild(td);
        });
        trf.appendChild(el("td"));
        trf.appendChild(el("td"));
        tfoot.appendChild(trf);
        tabel.appendChild(tfoot);

        area.appendChild(tabel);
    }

    function muat() {
        /* saat pop-up terbuka, jangan ganti data di bawahnya */
        if (modal.classList.contains("show")) return Promise.resolve();
        return fetch(new URL("../api/index.php/jadwal", location.href), { credentials: "same-origin" })
            .then(function (r) {
                if (r.status === 401) { window.location.href = "../login.php"; throw new Error("401"); }
                return r.json();
            })
            .then(function (j) {
                if (!j.ok) { $("areaJadwal").textContent = j.pesan || "Gagal memuat jadwal."; return; }
                const sidik = JSON.stringify(j);
                if (sidik === terakhir) return;      // tidak ada perubahan: tampilan dibiarkan
                terakhir = sidik;
                DATA = j.pegawai;
                renderPeringatan(j);
                renderTabel(j);
                isiPilihanPegawai();
            })
            .catch(function (e) { if (e.message !== "401" && terakhir === "") $("areaJadwal").textContent = "Tidak dapat terhubung ke server."; });
    }

    function setHari(daftar) {
        document.querySelectorAll('input[name="hari"]').forEach(function (c) {
            c.checked = daftar.indexOf(c.value) !== -1;
        });
    }

    function isiForm(idx) {
        if (idx === "" || !DATA[idx]) {
            setHari(["1", "2", "3", "4", "5", "6"]);
            $("jamMasuk").value = "09:00";
            $("jamPulang").value = "17:00";
            return;
        }
        setHari(DATA[idx].hari.map(String));
        $("jamMasuk").value = DATA[idx].masuk;
        $("jamPulang").value = DATA[idx].pulang;
    }

    function buka(idx) {
        const dariUbah = idx !== null;

        $("modalTitle").textContent = dariUbah ? "Ubah Jam Masuk" : "Atur Jam Masuk";
        $("j_pegawai").value = dariUbah ? String(idx) : "";
        $("j_pegawai").disabled = dariUbah;

        isiForm(dariUbah ? String(idx) : "");

        modal.classList.add("show");
        if (dariUbah) { $("jamMasuk").focus(); } else { $("j_pegawai").focus(); }
    }

    function tutup() {
        modal.classList.remove("show");
    }

    $("btnAtur").addEventListener("click", function () { buka(null); });

    $("j_pegawai").addEventListener("change", function () {
        isiForm(this.value);
    });

    $("btnSimpan").addEventListener("click", function () {
        const idx = $("j_pegawai").value;

        if (idx === "") { alert("Pilih pegawai terlebih dahulu."); $("j_pegawai").focus(); return; }

        if ($("jamMasuk").value === "" || $("jamPulang").value === "") {
            alert("Jam masuk dan jam pulang belum diisi.");
            return;
        }
        if ($("jamPulang").value <= $("jamMasuk").value) {
            alert("Jam pulang harus setelah jam masuk.");
            return;
        }

        /* REST: PUT /api/jadwal/{id_pegawai} */
        fetch("../api/index.php/jadwal/" + DATA[idx].id, {
            method: "PUT", headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ masuk: $("jamMasuk").value, pulang: $("jamPulang").value }),
            credentials: "same-origin"
        })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) { alert(j.pesan || "Gagal menyimpan."); return; }
                alert("Jam kerja " + DATA[idx].nama + " berhasil disimpan.");
                tutup();
                terakhir = "";
                muat();
            })
            .catch(function () { alert("Tidak dapat terhubung ke server."); });
    });

    $("btnBatal").addEventListener("click", tutup);
    $("btnX").addEventListener("click", tutup);

    modal.addEventListener("click", function (e) {
        if (e.target === modal) tutup();
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && modal.classList.contains("show")) tutup();
    });

    /* mulai: ambil jadwal dari API, lalu perbarui tiap 5 detik (presensi masuk terlihat tanpa F5) */
    muat();
    setInterval(muat, 5000);
})();

/* ===================== JADWAL LIBUR BULANAN (kalender) ===================== */
(function () {
    const sel = $("selBulan"), area = $("areaBulan"), chips = $("chipPegawai");
    let B = null;          /* data bulan dari API */
    let pilih = 0;         /* id pegawai yang sedang dikalender */
    let libur = {};        /* id pegawai -> Set tanggal libur (hasil edit) */
    let kotor = {};        /* id pegawai -> ada perubahan belum disimpan */

    function el(tag, kelas, teks) {
        const x = document.createElement(tag);
        if (kelas) x.className = kelas;
        if (teks !== undefined) x.textContent = teks;
        return x;
    }
    function urlApi(path) { return new URL("../api/index.php/" + path, location.href); }
    function adaKotor() { return Object.keys(kotor).some(function (k) { return kotor[k]; }); }
    function pegawai() { return B.pegawai.filter(function (p) { return p.id === pilih; })[0]; }
    function iso(tgl) { return B.bulan + "-" + String(tgl).padStart(2, "0"); }

    function gambarChip() {
        chips.innerHTML = "";
        B.pegawai.forEach(function (p) {
            const b = el("button", "ad-btn" + (p.id === pilih ? " utama" : ""), (p.diatur && !kotor[p.id] ? "✓ " : "") + p.nama + (kotor[p.id] ? " •" : ""));
            b.type = "button";
            b.addEventListener("click", function () { pilih = p.id; gambarChip(); gambarKalender(); });
            chips.appendChild(b);
        });
    }

    function ringkas() {
        const set = libur[pilih] || new Set();
        const p = pegawai();
        const n = Array.from(set).filter(function (t) { return t >= B.hari_ini; }).length;
        $("ringkasBulan").textContent = p ? (p.nama + ": " + (set.size ? set.size + " hari libur bulan ini." : "tidak ada hari libur bulan ini.")
            + (p.diatur && !kotor[p.id] ? " Sudah disimpan." : " Belum disimpan, tekan Simpan.")) : "";
        $("btnSimpanBulan").textContent = p ? "Simpan jadwal " + p.nama : "Simpan";
        const semua = B.pegawai.length > 0 && B.pegawai.every(function (q) { return q.diatur; });
        const belum = B.pegawai.filter(function (q) { return !q.diatur; }).length;
        $("statusBulan").textContent = B.label + (B.bulan <= B.bulan_ini && !semua ? " · memakai jadwal mingguan"
            : (semua ? " · semua pegawai sudah diatur" : " · " + belum + " pegawai belum diatur"));
    }

    function gambarKalender() {
        area.innerHTML = "";
        const j = B, p = pegawai();
        if (!p) { area.appendChild(el("p", "", "Belum ada pegawai.")); $("alatBulan").style.display = "none"; return; }
        $("alatBulan").style.display = "flex";
        const set = libur[pilih];
        const grid = el("div"); grid.style.cssText = "display:grid;grid-template-columns:repeat(7,1fr);gap:6px;text-align:center";
        NAMA_HARI.forEach(function (h) { const c = el("div", "", h); c.style.cssText = "font-size:12px;font-weight:700;color:var(--muted);padding:4px 0"; grid.appendChild(c); });
        for (let k = 1; k < j.awal_hari; k++) grid.appendChild(el("div"));
        for (let t = 1; t <= j.jml_hari; t++) {
            const tg = iso(t);
            const c = el("button", "", String(t)); c.type = "button";
            c.style.cssText = "padding:11px 0;border-radius:8px;border:1px solid #cfc5b8;background:#fff;font:inherit;cursor:pointer";
            const lalu = tg < j.hari_ini;
            const jmlBk = Number(p.terkunci[tg] || 0);
            if (lalu) { c.disabled = true; c.style.opacity = ".4"; c.style.cursor = "default"; c.title = "Tanggal sudah lewat"; }
            else if (jmlBk > 0) { c.disabled = true; c.style.background = "#e4e0da"; c.style.cursor = "not-allowed"; c.title = "Sudah ada " + jmlBk + " booking, tidak bisa diliburkan"; }
            else if (set.has(tg)) { c.style.background = "#e8b4ae"; c.style.borderColor = "#c9867d"; c.style.fontWeight = "700"; c.title = "Libur. Klik untuk membatalkan"; }
            if (set.has(tg) && (lalu || jmlBk > 0)) { c.style.background = lalu ? "#f1d6d2" : "#e8b4ae"; }
            c.addEventListener("click", function () {
                if (set.has(tg)) set.delete(tg); else set.add(tg);
                kotor[pilih] = true; gambarChip(); gambarKalender();
            });
            grid.appendChild(c);
        }
        area.appendChild(grid);
        ringkas();
    }

    function isiDari(j) {
        B = j;
        libur = {}; kotor = {};
        B.pegawai.forEach(function (p) { libur[p.id] = new Set(p.libur); });
        if (!B.pegawai.some(function (p) { return p.id === pilih; })) {
            const belum = B.pegawai.filter(function (p) { return !p.diatur; })[0] || B.pegawai[0];
            pilih = belum ? belum.id : 0;
        }
        sel.innerHTML = "";
        B.pilihan.forEach(function (o) {
            const op = el("option", "", o.label + (o.lengkap ? "" : " · belum diatur")); op.value = o.nilai; sel.appendChild(op);
        });
        sel.value = B.bulan;
    }

    function tampilSql(j) {
        const box = $("peringatanBulan"); box.innerHTML = "";
        if (j.tabel_ada) { $("btnSimpanBulan").disabled = false; return; }
        const sec = el("div"); sec.style.cssText = "border:1px solid var(--warn-bg);background:#fffaf3;padding:14px 16px;border-radius:10px;margin-bottom:14px";
        sec.appendChild(el("p", "ad-tip", "Satu langkah lagi: tabel jadwal belum lengkap di database. Jalankan SQL ini di phpMyAdmin (database reservin, tab SQL), lalu muat ulang halaman ini."));
        const pre = el("pre", "", j.sql); pre.style.cssText = "margin:8px 0 0;background:#f5efe6;padding:12px 14px;border-radius:10px;white-space:pre-wrap";
        sec.appendChild(pre); box.appendChild(sec);
        $("btnSimpanBulan").disabled = true;
    }

    function muat(bulan) {
        return fetch(urlApi("jadwal?bulan=" + encodeURIComponent(bulan)), { credentials: "same-origin" })
            .then(function (r) {
                if (r.status === 401) { window.location.href = "../login.php"; throw new Error("401"); }
                return r.json();
            })
            .then(function (j) {
                if (!j.ok) { area.textContent = j.pesan || "Gagal memuat jadwal bulan."; return; }
                isiDari(j); tampilSql(j); gambarChip(); gambarKalender();
            })
            .catch(function (e) { if (e.message !== "401") area.textContent = "Tidak dapat terhubung ke server."; });
    }

    sel.addEventListener("change", function () {
        if (adaKotor() && !confirm("Ada perubahan yang belum disimpan. Pindah bulan dan buang perubahan?")) { sel.value = B.bulan; return; }
        muat(sel.value);
    });

    $("btnPintas").addEventListener("click", function () {
        if (!B || !pilih) return;
        const hari = Number($("selHariPintas").value), p = pegawai(), set = libur[pilih];
        for (let t = 1; t <= B.jml_hari; t++) {
            const tg = iso(t);
            if (tg < B.hari_ini || Number(p.terkunci[tg] || 0) > 0) continue;
            const hr = new Date(tg + "T00:00:00").getDay() || 7;
            if (hr === hari) set.add(tg);
        }
        kotor[pilih] = true; gambarChip(); gambarKalender();
    });

    $("btnBersih").addEventListener("click", function () {
        if (!B || !pilih) return;
        const set = libur[pilih];
        Array.from(set).forEach(function (tg) { if (tg >= B.hari_ini) set.delete(tg); });
        kotor[pilih] = true; gambarChip(); gambarKalender();
    });

    $("btnSimpanBulan").addEventListener("click", function () {
        if (!B || !pilih) return;
        const p = pegawai();
        const daftar = Array.from(libur[pilih]).filter(function (t) { return t >= B.hari_ini; }).sort();
        fetch(urlApi("jadwal/" + pilih + "?bulan=" + encodeURIComponent(B.bulan)), {
            method: "PUT", headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ libur: daftar }), credentials: "same-origin"
        })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) { alert(j.pesan || "Gagal menyimpan."); return; }
                alert("Jadwal " + p.nama + " bulan " + B.label + " berhasil disimpan.");
                const simpanPilih = pilih;
                muat(B.bulan).then(function () { pilih = simpanPilih; gambarChip(); gambarKalender(); });
            })
            .catch(function () { alert("Tidak dapat terhubung ke server."); });
    });

    const dariUrl = new URLSearchParams(location.search).get("bulan");
    muat(/^\d{4}-\d{2}$/.test(dariUrl || "") ? dariUrl : "<?= date('Y-m', strtotime('first day of next month')) ?>");
})();
</script>
<?php $extra_js = ob_get_clean(); ?>

<?php
// Muat kerangka footer admin
require_once __DIR__ . '/includes/footer.php';
?>