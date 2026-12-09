<?php
/* =====================================================================
   RESERVIN — FORM RESERVASI / BOOKING (customer/booking.php)
   Data salon, layanan, pegawai, warna, model, kuota diambil lewat REST API:
   GET /api/booking/{id_salon}. Konfirmasi reservasi dikirim ke
   POST /api/reservasi.
   Dibuka lewat: booking.php?id_salon=1
   ===================================================================== */
require_once __DIR__ . '/includes/init.php';

$page_title   = 'Reservasi';
$current_page = 'booking.php';
$body_class   = 'p-booking';

// ---- salon dari link: booking.php?id_salon=1 ----
$idSalon = (int)($_GET['id_salon'] ?? 0);
if ($idSalon <= 0) {                     // tanpa id -> balik ke pilihan salon
    header('Location: pilih_salon.php');
    exit;
}

// Style panel warna + script interaktivitas form multi-orang, kalkulasi harga, dan popup jadwal
$extra_js = '
<style>
/* ===== PANEL PILIHAN WARNA RAMBUT ===== */
.warna-panel {
    margin: 6px 0 12px;
    padding: 18px 18px 16px;
    background: #faf6f0;
    border: 1px solid var(--line, #e6dccf);
    border-radius: 6px;
    animation: cmFadeUp .3s cubic-bezier(0.16, 1, 0.3, 1) both;
}
.warna-panel .wp-judul {
    display: block;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: .1em;
    text-transform: uppercase;
    color: var(--muted, #70655e);
    margin: 0 0 4px;
}
.warna-panel .wp-info {
    font-size: 13px;
    color: var(--muted, #70655e);
    margin: 0 0 12px;
}
.warna-panel .wp-info b { color: var(--ink, #2b1e19); }
.warna-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(78px, 1fr));
    gap: 10px;
    margin-bottom: 16px;
}
.warna-item {
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 6px;
    margin: 0;
    padding: 0;
    background: none;
    border: 0;
    cursor: pointer;
    font-family: inherit;
    font-size: 12px;
    font-weight: 500;
    letter-spacing: 0;
    text-transform: none;
    color: var(--ink, #2b1e19);
}
.warna-swatch {
    width: 100%;
    height: 56px;
    box-sizing: border-box;
    display: grid;
    place-items: center;
    border-radius: 6px;
    border: 2px solid transparent;
    box-shadow: inset 0 0 0 1px rgba(0, 0, 0, .08);
    color: #fff;
    font-size: 20px;
    transition: transform .15s ease, border-color .15s ease;
}
.warna-item:hover .warna-swatch { transform: translateY(-2px); }
.warna-item.active .warna-swatch { border-color: var(--ink, #2b1e19); }
.warna-item.active .warna-swatch::after {
    content: "✓";
    font-size: 22px;
    text-shadow: 0 1px 3px rgba(0, 0, 0, .55);
}
.warna-item.custom .warna-swatch {
    background: #fff;
    border: 1px dashed var(--ink, #2b1e19);
    color: var(--ink, #2b1e19);
}
.warna-item.custom.active .warna-swatch { border-style: solid; }
.warna-item.custom input[type="color"] {
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 56px;
    padding: 0;
    border: 0;
    opacity: 0;
    cursor: pointer;
}
.jenis-row {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin: 6px 0 12px;
}
.jenis-btn {
    font-family: inherit;
    font-size: 12px;
    font-weight: 600;
    letter-spacing: .06em;
    padding: 10px 16px;
    background: #fff;
    color: var(--ink, #2b1e19);
    border: 1px solid var(--line, #e6dccf);
    cursor: pointer;
    transition: background .15s ease, color .15s ease, border-color .15s ease;
}
.jenis-btn:hover { border-color: var(--tan-dark, #b08d62); }
.jenis-btn.active {
    background: var(--ink, #2b1e19);
    border-color: var(--ink, #2b1e19);
    color: var(--cream, #faf6f0);
}
.warna-panel .wp-catatan {
    margin: 0;
    font-size: 12px;
    color: var(--muted, #70655e);
}

/* ===== KARTU PILIHAN MODEL POTONGAN ===== */
.model-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(110px, 1fr));
    gap: 10px;
    margin-bottom: 14px;
}
.model-item {
    display: flex;
    flex-direction: column;
    overflow: hidden;
    padding: 0;
    background: #fff;
    border: 1px solid var(--line, #e6dccf);
    border-radius: 8px;
    cursor: pointer;
    font-family: inherit;
    color: var(--ink, #2b1e19);
    transition: border-color .15s ease, transform .15s ease, background-color .15s ease;
}
.model-item img {
    display: block;
    width: 100%;
    height: 150px;
    object-fit: cover;
    object-position: top;
}
.model-item .model-nama {
    padding: 12px 8px;
    font-size: 13px;
    font-weight: 500;
    text-align: center;
}
.model-item:hover {
    border-color: var(--tan-dark, #b08d62);
    transform: translateY(-2px);
}
.model-item.active {
    border-color: var(--ink, #2b1e19);
    box-shadow: 0 0 0 1px var(--ink, #2b1e19);
    background: #faf6f0;
}
.model-item.active .model-nama { font-weight: 700; }
.model-item.active .model-nama::before { content: "✓ "; }
</style>
<script>
const ID_SALON      = ' . (int)$idSalon . ';
const MAX_UKURAN    = 2 * 1024 * 1024; // 2 MB

/* diisi dari GET /api/booking/{id_salon} oleh muatData() */
let SALON         = "";
let ID_LAYANAN    = {};
let ID_PEGAWAI    = {};
let BIAYA_PEG     = {};
let OWNER_PEG     = {};
let LAYANAN       = [];
let LAYANAN_WARNA = "Hair Color";
let LAYANAN_MODEL = "Potong Rambut";
let MODEL         = [];
let WARNA         = [];
let JENIS_WARNA   = ["Full Color", "Balayage", "Highlight"];
let PEGAWAI       = [];
let MAKS_ORANG    = 7;                // satu pegawai maksimal 7 orang per hari
let KUOTA         = {};
let TUTUP         = {};
let SIBUK         = {};               // jam yang sudah dipesan / ditahan customer lain: {idPegawai: {tanggal: [[mulai, selesai, jenis]]}}
let JAM_BUKA      = 9, JAM_TUTUP = 20;
const ISTIRAHAT_MULAI = 12, ISTIRAHAT_SELESAI = 13;   // jam istirahat pegawai 12.00 - 13.00

/* true bila layanan yang mulai di menit "mulai" selama "dur" menit menyentuh jam istirahat */
function kenaIstirahat(mulai, dur) {
    return mulai < ISTIRAHAT_SELESAI * 60 && mulai + dur > ISTIRAHAT_MULAI * 60;
}

/* Data tiap orang: layanan, pilihan warna, pegawai, tanggal, jam */
function orangBaru(nama, utama) {
    return {
        nama: nama, utama: utama, layanan: [],
        warna: "", warnaHex: "", jenisWarna: JENIS_WARNA[0], model: "",
        pegawai: "", tanggal: null, jam: ""
    };
}

let orang = [ orangBaru("Saya", true) ];
let aktif = -1; // Indeks orang yang sedang diatur jadwalnya
let tmp   = { tanggal: null, jam: "" };
let sedangKirim = false;

/* ===== Batas waktu pembayaran: mulai berjalan saat "Simpan Jadwal" pertama diklik ===== */
const WAKTU_BAYAR_MENIT = 15;   // ubah angka ini untuk memperpanjang / memperpendek batas waktu
let batasBayar = 0;             // waktu habis (ms); 0 = belum berjalan
let pewaktuBayar = null;

function adaJadwal() {
    return orang.some(function (o) { return o.tanggal && o.jam; });
}

function kotakPewaktu() {
    let k = document.getElementById("pewaktuBayar");
    if (!k) {
        k = document.createElement("div");
        k.id = "pewaktuBayar";
        k.style.cssText = "position:fixed;top:14px;right:14px;z-index:99998;background:#2b1e19;color:#fff;"
            + "padding:12px 16px;border-radius:12px;box-shadow:0 6px 20px rgba(0,0,0,.25);font-size:14px;line-height:1.4;max-width:260px;";
        document.body.appendChild(k);
    }
    return k;
}

function lepasTahanan() {
    try {
        fetch(new URL("../api/index.php/tahanan", location.href), { method: "DELETE", credentials: "same-origin", keepalive: true });
    } catch (e) { /* tahanan akan kedaluwarsa sendiri */ }
}

function hentikanPewaktu(lepas) {
    batasBayar = 0;
    if (pewaktuBayar) { clearInterval(pewaktuBayar); pewaktuBayar = null; }
    const k = document.getElementById("pewaktuBayar");
    if (k) k.remove();
    if (lepas !== false) lepasTahanan();   // jam yang tadi ditahan dibuka lagi untuk customer lain
}

function detakPewaktu() {
    if (!batasBayar) return;
    if (!adaJadwal()) { hentikanPewaktu(); return; }   // semua jadwal sudah dihapus pengguna

    const sisa = batasBayar - Date.now();
    if (sisa <= 0) {
        if (sedangKirim) return;                        // sedang mengirim: tunggu hasilnya
        hentikanPewaktu();
        orang.forEach(function (o) { o.tanggal = null; o.jam = ""; });
        renderOrang();
        renderRincian();
        alert("Waktu pembayaran habis. Jadwal yang dipilih dilepas, silakan pilih ulang tanggal dan jam.");
        return;
    }
    const m = Math.floor(sisa / 60000), d = Math.floor((sisa % 60000) / 1000);
    const k = kotakPewaktu();
    k.innerHTML = "";
    const a = document.createElement("div");
    a.textContent = "Selesaikan pembayaran dalam";
    const b = document.createElement("b");
    b.style.fontSize = "22px";
    b.textContent = String(m).padStart(2, "0") + ":" + String(d).padStart(2, "0");
    const c = document.createElement("div");
    c.style.cssText = "font-size:12px;opacity:.8;margin-top:4px;";
    c.textContent = "Unggah bukti transfer lalu klik Konfirmasi Reservasi. Jika habis, jadwal dilepas.";
    k.appendChild(a); k.appendChild(b); k.appendChild(c);
    if (sisa < 60000) b.style.color = "#ff9d8a";
}

/* sisaDetik berasal dari server (jam ditahan di database), jadi hitungan sama dengan batas yang sebenarnya */
function mulaiPewaktu(sisaDetik) {
    const sisa = (typeof sisaDetik === "number" && sisaDetik > 0) ? sisaDetik : WAKTU_BAYAR_MENIT * 60;
    batasBayar = Date.now() + sisa * 1000;
    detakPewaktu();
    if (!pewaktuBayar) pewaktuBayar = setInterval(detakPewaktu, 1000);
}

function rupiah(n) {
    return "Rp" + Number(n).toLocaleString("id-ID");
}

function pad(n) {
    return String(n).padStart(2, "0");
}

function isoTanggal(d) {
    return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());
}

function labelTanggal(d) {
    return d.toLocaleDateString("id-ID", { weekday: "short", day: "numeric", month: "short" });
}

function harga(namaLayanan, o) {
    const l = LAYANAN.find(function (x) { return x.nama === namaLayanan; });
    const tambah = o && o.pegawai && BIAYA_PEG[o.pegawai] ? BIAYA_PEG[o.pegawai] : 0;   // biaya tambahan bila memilih owner
    return (l ? l.harga : 0) + tambah;
}

function subtotal(o) {
    return o.layanan.reduce(function (t, n) { return t + harga(n, o); }, 0);
}

function totalSemua() {
    return orang.reduce(function (t, o) { return t + subtotal(o); }, 0);
}

function namaTampil(o, i) {
    if (o.utama) return "Saya";
    return o.nama.trim() || ("Orang " + (i + 1));
}

/* Warna rambut */
function pakaiWarna(o) {
    return o.layanan.indexOf(LAYANAN_WARNA) !== -1;
}

function teksWarna(o) {
    if (!o.warna) return "belum dipilih";
    return o.warna + " (" + o.jenisWarna + ")";
}

/* Model potongan */
function pakaiModel(o) {
    return o.layanan.indexOf(LAYANAN_MODEL) !== -1;
}

/* Estimasi Durasi */
function durasiLayanan(namaLayanan) {
    const l = LAYANAN.find(function (x) { return x.nama === namaLayanan; });
    return l ? l.durasi : 0;
}

function durasiTotal(o) {
    return o.layanan.reduce(function (t, n) { return t + durasiLayanan(n); }, 0);
}

function formatDurasi(m) {
    if (!m) return "-";
    const j = Math.floor(m / 60);
    const s = m % 60;
    if (j === 0) return s + " mnt";
    if (s === 0) return j + " jam";
    return j + " jam " + s + " mnt";
}

function menit(jam) {
    const p = jam.split(":");
    return parseInt(p[0], 10) * 60 + parseInt(p[1], 10);
}

function jamSelesai(jam, mnt) {
    const t = menit(jam) + mnt;
    return pad(Math.floor(t / 60)) + ":" + pad(t % 60);
}

function rentangJam(jam, mnt) {
    return jam + " - " + jamSelesai(jam, mnt);
}

function el(tag, cls, teks) {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    if (teks !== undefined) e.textContent = teks;
    return e;
}

/* Panel pilihan warna rambut (muncul saat Hair Color dicentang) */
function panelWarna(o) {
    const p = el("div", "warna-panel");
    p.appendChild(el("span", "wp-judul", "Warna rambut"));

    const info = el("div", "wp-info");
    info.appendChild(document.createTextNode("Pilih warna yang kamu inginkan: "));
    info.appendChild(el("b", "", o.warna || "belum dipilih"));
    p.appendChild(info);

    const grid = el("div", "warna-grid");

    WARNA.forEach(function (w) {
        const b = el("button", "warna-item" + (o.warna === w.nama ? " active" : ""));
        b.type = "button";

        const sw = el("span", "warna-swatch");
        sw.style.background = w.hex;
        b.appendChild(sw);
        b.appendChild(el("span", "", w.nama));

        b.onclick = function () {
            o.warna = w.nama;
            o.warnaHex = w.hex;
            renderOrang();
            renderRincian();
        };
        grid.appendChild(b);
    });

    // Customer hanya bisa memilih warna yang disediakan salon
    if (WARNA.length === 0) {
        p.appendChild(el("p", "wp-catatan", "Belum ada warna yang tersedia. Hubungi salon untuk informasi warna."));
    } else {
        p.appendChild(grid);
    }

    // Jenis pewarnaan
    p.appendChild(el("span", "wp-judul", "Jenis pewarnaan"));
    const row = el("div", "jenis-row");

    JENIS_WARNA.forEach(function (j) {
        const b = el("button", "jenis-btn" + (o.jenisWarna === j ? " active" : ""), j);
        b.type = "button";
        b.onclick = function () {
            o.jenisWarna = j;
            renderOrang();
            renderRincian();
        };
        row.appendChild(b);
    });
    p.appendChild(row);

    p.appendChild(el("p", "wp-catatan", "Hasil warna bisa sedikit berbeda tergantung kondisi rambut. Stylist akan berkonsultasi lebih dulu."));
    return p;
}

/* Panel pilihan model potongan (muncul saat Potong Rambut dicentang, pilih 1) */
function panelModel(o) {
    const p = el("div", "warna-panel");
    p.appendChild(el("span", "wp-judul", "Model potongan"));

    const info = el("div", "wp-info");
    info.appendChild(document.createTextNode("Pilih satu model: "));
    info.appendChild(el("b", "", o.model || "belum dipilih"));
    p.appendChild(info);

    if (MODEL.length === 0) {
        p.appendChild(el("p", "wp-catatan", "Belum ada model yang tersedia. Sampaikan model yang kamu inginkan ke stylist."));
        return p;
    }

    const grid = el("div", "model-grid");

    MODEL.forEach(function (m) {
        const b = el("button", "model-item" + (o.model === m.nama ? " active" : ""));
        b.type = "button";

        if (m.gambar) {
            const img = document.createElement("img");
            img.src = m.gambar;
            img.alt = m.nama;
            img.loading = "lazy";
            b.appendChild(img);
        }

        b.appendChild(el("span", "model-nama", m.nama));

        b.onclick = function () {
            o.model = m.nama;
            renderOrang();
            renderRincian();
        };
        grid.appendChild(b);
    });

    p.appendChild(grid);
    p.appendChild(el("p", "wp-catatan", "Hasil akhir menyesuaikan bentuk wajah dan kondisi rambut. Stylist akan berkonsultasi lebih dulu."));
    return p;
}

/* Render Kartu Tiap Orang */
function renderOrang() {
    const wrap = document.getElementById("people");
    if (!wrap) return;
    wrap.innerHTML = "";

    orang.forEach(function (o, i) {
        const card = el("div", "person");

        // Header kartu orang
        const head = el("div", "p-head");
        head.appendChild(el("b", "", o.utama ? "Saya" : "Orang " + (i + 1)));

        if (!o.utama) {
            const hapus = el("button", "p-hapus", "Hapus");
            hapus.type = "button";
            hapus.onclick = function () {
                orang.splice(i, 1);
                renderOrang();
                renderRincian();
            };
            head.appendChild(hapus);
        }
        card.appendChild(head);

        if (o.utama) {
            card.appendChild(el("div", "info", "Pemilik akun"));
        } else {
            const inp = document.createElement("input");
            inp.type = "text";
            inp.className = "p-nama";
            inp.placeholder = "Nama teman / saudara";
            inp.value = o.nama;
            inp.oninput = function () {
                o.nama = inp.value;
                renderRincian();
            };
            card.appendChild(inp);
        }

        // Pilihan Layanan
        card.appendChild(el("span", "p-sub", "Layanan"));

        if (LAYANAN.length === 0) {
            card.appendChild(el("div", "info", "Salon ini belum memiliki layanan."));
        }

        LAYANAN.forEach(function (l) {
            const row = el("label", "cb");
            const kiri = el("span");

            const cb = document.createElement("input");
            cb.type = "checkbox";
            cb.checked = o.layanan.indexOf(l.nama) !== -1;
            cb.onchange = function () {
                if (cb.checked) {
                    o.layanan.push(l.nama);
                } else {
                    o.layanan = o.layanan.filter(function (n) { return n !== l.nama; });
                }

                // Potong Rambut dilepas: hapus pilihan model
                if (l.nama === LAYANAN_MODEL && !cb.checked) {
                    o.model = "";
                }

                // Hair Color dilepas: hapus pilihan warna
                if (l.nama === LAYANAN_WARNA && !cb.checked) {
                    o.warna = "";
                    o.warnaHex = "";
                    o.jenisWarna = JENIS_WARNA[0];
                }

                // Cek apakah perubahan durasi membuat jadwal bentrok
                if (o.tanggal && (bentrok(i, o.tanggal.iso, o.jam) || menit(o.jam) + durasiTotal(o) > JAM_TUTUP * 60 || kenaIstirahat(menit(o.jam), durasiTotal(o)))) {
                    o.tanggal = null;
                    o.jam = "";
                    alert("Durasi layanan berubah dan jadwal sebelumnya tidak muat lagi. Silakan pilih ulang tanggal dan jam.");
                    renderOrang();
                    renderRincian();
                    return;
                }

                // Hair Color / Potong Rambut dicentang atau dilepas: tampilkan / sembunyikan panelnya
                if (l.nama === LAYANAN_WARNA || l.nama === LAYANAN_MODEL) {
                    renderOrang();
                    renderRincian();
                    return;
                }

                perbarui(card, o);
            };

            kiri.appendChild(cb);
            kiri.appendChild(document.createTextNode(" " + l.nama));
            row.appendChild(kiri);
            row.appendChild(el("em", "", "± " + formatDurasi(l.durasi) + " · " + rupiah(l.harga)));
            card.appendChild(row);

            // Panel warna muncul tepat di bawah baris Hair Color
            if (l.nama === LAYANAN_WARNA && cb.checked) {
                card.appendChild(panelWarna(o));
            }

            // Panel model muncul tepat di bawah baris Potong Rambut
            if (l.nama === LAYANAN_MODEL && cb.checked) {
                card.appendChild(panelModel(o));
            }
        });

        // Pilihan Pegawai
        card.appendChild(el("span", "p-sub", "Dilayani oleh"));

        const sel = document.createElement("select");
        const op0 = el("option", "", "Pilih pegawai atau owner");
        op0.value = "";
        sel.appendChild(op0);

        PEGAWAI.forEach(function (p) {
            const op = el("option", "", p);
            op.value = p;
            if (o.pegawai === p) op.selected = true;
            sel.appendChild(op);
        });

        sel.onchange = function () {
            o.pegawai = sel.value;
            if (o.tanggal && bentrok(i, o.tanggal.iso, o.jam)) {
                o.tanggal = null;
                o.jam = "";
                alert("Jadwal sebelumnya bentrok dengan pegawai ini. Silakan pilih ulang tanggal dan jam.");
            }
            renderOrang();
            renderRincian();
        };
        card.appendChild(sel);

        // Jadwal
        const jad = el("div", "p-jadwal");
        jad.appendChild(el("div", "info",
            o.tanggal ? (o.tanggal.label + " · " + rentangJam(o.jam, durasiTotal(o))) : "Jadwal belum dipilih"));

        const btn = el("button", "btn-line", o.tanggal ? "Ubah tanggal dan jam" : "Pilih tanggal dan jam");
        btn.type = "button";
        btn.onclick = function () { bukaJadwal(i); };
        jad.appendChild(btn);
        card.appendChild(jad);

        // Estimasi Durasi & Subtotal
        card.appendChild(el("div", "info p-durasi", "Estimasi durasi: " + formatDurasi(durasiTotal(o))));

        const st = el("div", "p-sub-total", "Subtotal " + rupiah(subtotal(o)));
        card.appendChild(st);

        wrap.appendChild(card);
    });
}

function perbarui(card, o) {
    const st = card.querySelector(".p-sub-total");
    const dur = card.querySelector(".p-durasi");
    if (st) st.textContent = "Subtotal " + rupiah(subtotal(o));
    if (dur) dur.textContent = "Estimasi durasi: " + formatDurasi(durasiTotal(o));
    renderRincian();
}

/* Render Rincian Pembayaran */
function renderRincian() {
    const box = document.getElementById("rincian");
    if (!box) return;
    box.innerHTML = "";

    orang.forEach(function (o, i) {
        const blok = el("div", "rc-orang");

        const head = el("div", "rc-row head");
        head.appendChild(el("span", "", namaTampil(o, i)));
        head.appendChild(el("span", "", rupiah(subtotal(o))));
        blok.appendChild(head);

        if (o.layanan.length === 0) {
            blok.appendChild(el("div", "rc-row muted", "Belum ada layanan dipilih"));
        } else {
            o.layanan.forEach(function (n) {
                const r = el("div", "rc-row");
                r.appendChild(el("span", "", n + " (± " + formatDurasi(durasiLayanan(n)) + ")"));
                r.appendChild(el("span", "", rupiah(harga(n, o))));
                blok.appendChild(r);
            });
        }

        if (pakaiModel(o)) {
            blok.appendChild(el("div", "rc-row muted", "Model potongan: " + (o.model || "belum dipilih")));
        }
        if (pakaiWarna(o)) {
            blok.appendChild(el("div", "rc-row muted", "Warna rambut: " + teksWarna(o)));
        }
        blok.appendChild(el("div", "rc-row muted", "Pegawai: " + (o.pegawai || "-")));
        blok.appendChild(el("div", "rc-row muted", "Estimasi durasi: " + formatDurasi(durasiTotal(o))));
        blok.appendChild(el("div", "rc-row muted",
            "Jadwal: " + (o.tanggal ? o.tanggal.label + ", " + rentangJam(o.jam, durasiTotal(o)) : "-")));

        box.appendChild(blok);
    });

    const tot = el("div", "rc-total");
    tot.appendChild(el("span", "", "Total bayar (" + orang.length + " orang)"));
    tot.appendChild(el("span", "", rupiah(totalSemua())));
    box.appendChild(tot);
}

function tambahOrang() {
    orang.push(orangBaru("", false));
    renderOrang();
    renderRincian();
}

/* Cek bentrok jam pegawai */
function bentrok(indeks, iso, jam) {
    const peg = orang[indeks].pegawai;
    if (!peg) return false;

    const mulai = menit(jam);
    const selesai = mulai + durasiTotal(orang[indeks]);

    return orang.some(function (o, i) {
        if (i === indeks || o.pegawai !== peg || !o.tanggal || o.tanggal.iso !== iso) {
            return false;
        }
        const m2 = menit(o.jam);
        return mulai < m2 + durasiTotal(o) && m2 < selesai;
    });
}

/* Logika Modal Jadwal */
function bukaJadwal(i) {
    const o = orang[i];

    if (o.layanan.length === 0) {
        alert("Pilih minimal satu layanan untuk " + namaTampil(o, i) + " terlebih dahulu.");
        return;
    }

    if (pakaiModel(o) && o.model === "") {
        alert("Pilih model potongan untuk " + namaTampil(o, i) + " terlebih dahulu.");
        return;
    }

    if (pakaiWarna(o) && o.warna === "") {
        alert("Pilih warna rambut untuk " + namaTampil(o, i) + " terlebih dahulu.");
        return;
    }

    if (o.pegawai === "") {
        alert("Pilih pegawai atau owner yang melayani " + namaTampil(o, i) + " terlebih dahulu.");
        return;
    }

    aktif = i;
    tmp = { tanggal: o.tanggal, jam: o.jam };

    const jmJudul = document.getElementById("jmJudul");
    const jmInfo = document.getElementById("jmInfo");
    if (jmJudul) jmJudul.textContent = "Jadwal " + namaTampil(o, i);
    if (jmInfo) {
        jmInfo.textContent = "Pegawai: " + o.pegawai + " · Estimasi durasi: " + formatDurasi(durasiTotal(o))
            + " · Salon tutup pukul " + pad(JAM_TUTUP) + ".00";
    }

    buatTanggal();
    buatJam();
    ringkasPopup();

    const jmOverlay = document.getElementById("jmOverlay");
    if (jmOverlay) jmOverlay.classList.add("show");
}

function tutupJadwal() {
    const jmOverlay = document.getElementById("jmOverlay");
    if (jmOverlay) jmOverlay.classList.remove("show");
    aktif = -1;
}

/* klik di luar kotak (area gelap) atau tekan Esc = tutup jendela jadwal. Jadwal baru tersimpan saat Simpan Jadwal ditekan */
document.addEventListener("click", function (e) {
    if (e.target && e.target.id === "jmOverlay" && aktif >= 0) tutupJadwal();
});
document.addEventListener("keydown", function (e) {
    if (e.key === "Escape" && aktif >= 0) tutupJadwal();
});

function buatTanggal() {
    const grid = document.getElementById("jmDates");
    if (!grid) return;
    grid.innerHTML = "";

    const hariIni = new Date();

    for (let n = 0; n < 30; n++) {
        const d = new Date();
        d.setDate(hariIni.getDate() + n);

        const iso = isoTanggal(d);
        const label = labelTanggal(d);

        const c = el("div", "date", d.getDate() + " " + d.toLocaleDateString("id-ID", { month: "short" }));

        if (tmp.tanggal && tmp.tanggal.iso === iso) c.classList.add("active");

        // Pegawai penuh (maks 7 orang/hari): booking di database + orang lain di form ini
        const idPeg = ID_PEGAWAI[orang[aktif].pegawai];
        let terisi = (KUOTA[idPeg] && KUOTA[idPeg][iso]) || 0;
        orang.forEach(function (o, k) {
            if (k !== aktif && o.pegawai === orang[aktif].pegawai && o.tanggal && o.tanggal.iso === iso) terisi++;
        });
        if (terisi >= MAKS_ORANG) {
            c.classList.add("off");
            c.style.opacity = ".35";
            c.style.cursor = "not-allowed";
            const sebab = (TUTUP[idPeg] && TUTUP[idPeg][iso]) || "";
            const PESAN = { libur: "Pegawai libur pada hari ini", belum: "Jadwal pegawai bulan ini belum diatur. Silakan pilih tanggal lain", izin: "Pegawai sedang izin pada tanggal ini", sakit: "Pegawai sedang sakit pada tanggal ini", alpa: "Pegawai tidak masuk pada tanggal ini", owner: "Owner tidak melayani pada tanggal ini" };
            c.title = PESAN[sebab] || "Pegawai sudah penuh pada tanggal ini";
            grid.appendChild(c);
            continue;
        }

        c.onclick = function () {
            grid.querySelectorAll(".date").forEach(function (x) { x.classList.remove("active"); });
            c.classList.add("active");

            if (!tmp.tanggal || tmp.tanggal.iso !== iso) tmp.jam = "";
            tmp.tanggal = { iso: iso, label: label };

            buatJam();
            ringkasPopup();
        };

        grid.appendChild(c);
    }
}

/* hasilnya "booking" atau "tahan" bila pegawai itu sudah terpakai pada rentang waktu tersebut, selain itu null */
function sibukDi(idPeg, iso, mulaiMenit, durMenit) {
    const daftar = (SIBUK[idPeg] && SIBUK[idPeg][iso]) || [];
    for (let i = 0; i < daftar.length; i++) {
        if (mulaiMenit < daftar[i][1] && daftar[i][0] < mulaiMenit + (durMenit || 1)) return daftar[i][2];
    }
    return null;
}


/* catatan penjelas di bawah daftar jam: kenapa ada jam yang abu-abu */
function teksDurasi(m) {
    const j = Math.floor(m / 60), s = m % 60;
    return (j ? j + " jam" : "") + (j && s ? " " : "") + (s ? s + " menit" : "");
}
function catatanJam(durasi, listIst, listTutup, jamTutupX) {
    let t = "Durasi layanan Anda " + teksDurasi(durasi) + ". Jam 12.00 - 13.00 adalah istirahat pegawai, jadi layanan harus selesai sebelum 12.00 atau mulai dari 13.00.";
    if (listIst.length) t += " Karena itu jam " + listIst.join(", ") + " tidak bisa dipilih (layanan akan terpotong istirahat).";
    if (listTutup.length) t += " Jam " + listTutup.join(", ") + " tidak bisa dipilih karena layanan akan selesai setelah salon tutup (" + pad(jamTutupX) + ".00).";
    return t;
}
function pasangCatatan(sesudah, durasi, listIst, listTutup, jamTutupX) {
    const lama = document.getElementById("catatanJam");
    if (lama) lama.remove();
    const n = document.createElement("div");
    n.id = "catatanJam";
    n.textContent = catatanJam(durasi, listIst, listTutup, jamTutupX);
    n.style.cssText = "margin-top:12px;padding:10px 12px;border-left:3px solid #c9a27e;background:#f3ece4;font-size:13px;line-height:1.5;color:#4a3b2e";
    sesudah.insertAdjacentElement("afterend", n);
}

function buatJam() {
    const grid = document.getElementById("jmTimes");
    if (!grid) return;
    grid.innerHTML = "";

    if (!tmp.tanggal) {
        grid.appendChild(el("div", "info", "Pilih tanggal terlebih dahulu."));
        return;
    }

    const sekarang = new Date();
    const menitSekarang = sekarang.getHours() * 60 + sekarang.getMinutes();
    const hariIni = isoTanggal(sekarang) === tmp.tanggal.iso;

    const listIst = [], listTutupL = [];
    for (let h = JAM_BUKA; h <= JAM_TUTUP; h++) {
        const waktu = pad(h) + ":00";
        const c = el("div", "time", waktu);

        const lewat = hariIni && h * 60 <= menitSekarang;
        const penuh = bentrok(aktif, tmp.tanggal.iso, waktu);
        const lewatTutup = h * 60 + durasiTotal(orang[aktif]) > JAM_TUTUP * 60;
        const istirahat = kenaIstirahat(h * 60, durasiTotal(orang[aktif]));
        const dipakai = sibukDi(ID_PEGAWAI[orang[aktif].pegawai], tmp.tanggal.iso, h * 60, durasiTotal(orang[aktif]));

        if (istirahat && h !== 12) listIst.push(waktu);
        if (lewatTutup && !istirahat) listTutupL.push(waktu);
        if (lewat || penuh || lewatTutup || istirahat || dipakai) {
            c.classList.add("off");
            if (istirahat && h === 12) {
                c.appendChild(el("small", "", "Istirahat"));
                c.lastChild.style.display = "block";
                c.lastChild.style.fontSize = "11px";
            }
            c.title = lewat ? "Jam sudah lewat"
                : (dipakai === "tahan" ? "Sedang ditahan customer lain (menunggu pembayaran)"
                : (dipakai === "booking" ? "Sudah dipesan customer lain"
                : (istirahat ? (h === 12 ? "Jam istirahat pegawai (12.00 - 13.00)"
                    : "Layanan " + durasiTotal(orang[aktif]) + " menit dari jam ini selesai pukul " + pad(Math.floor((h * 60 + durasiTotal(orang[aktif])) / 60)) + "." + pad((h * 60 + durasiTotal(orang[aktif])) % 60) + " dan bertabrakan dengan istirahat pegawai (12.00 - 13.00)")
                    : (lewatTutup ? "Layanan tidak selesai sebelum salon tutup"
                        : "Pegawai sudah dipakai di jam ini"))));
        } else {
            if (tmp.jam === waktu) c.classList.add("active");

            c.onclick = function () {
                grid.querySelectorAll(".time").forEach(function (x) { x.classList.remove("active"); });
                c.classList.add("active");
                tmp.jam = waktu;
                ringkasPopup();
            };
        }

        grid.appendChild(c);
    }
    pasangCatatan(grid, durasiTotal(orang[aktif]), listIst, listTutupL, JAM_TUTUP);
}

function ringkasPopup() {
    const o = orang[aktif];
    const box = document.getElementById("jmRingkas");
    if (!box) return;
    box.innerHTML = "";

    const head = el("div", "rc-row head");
    head.appendChild(el("span", "", "Ringkasan " + namaTampil(o, aktif)));
    box.appendChild(head);

    o.layanan.forEach(function (n) {
        const r = el("div", "rc-row");
        r.appendChild(el("span", "", n));
        r.appendChild(el("span", "", rupiah(harga(n, o))));
        box.appendChild(r);
    });

    if (pakaiModel(o)) {
        box.appendChild(el("div", "rc-row muted", "Model potongan: " + (o.model || "belum dipilih")));
    }
    if (pakaiWarna(o)) {
        box.appendChild(el("div", "rc-row muted", "Warna rambut: " + teksWarna(o)));
    }
    box.appendChild(el("div", "rc-row muted", "Pegawai: " + o.pegawai));
    box.appendChild(el("div", "rc-row muted", "Estimasi durasi: " + formatDurasi(durasiTotal(o))));
    box.appendChild(el("div", "rc-row muted",
        "Jadwal: " + (tmp.tanggal ? tmp.tanggal.label : "-")
        + (tmp.jam ? ", " + rentangJam(tmp.jam, durasiTotal(o)) : "")));

    const tot = el("div", "rc-total");
    tot.appendChild(el("span", "", "Total"));
    tot.appendChild(el("span", "", rupiah(subtotal(o))));
    box.appendChild(tot);

    const btnSimpan = document.getElementById("jmSimpan");
    if (btnSimpan) btnSimpan.disabled = !(tmp.tanggal && tmp.jam);
}

/* kirim semua jadwal yang sudah dipilih ke server supaya jamnya ditahan */
function tahanJadwal() {
    const items = orang.filter(function (o) { return o.tanggal && o.jam && o.pegawai; }).map(function (o) {
        return {
            pegawai: ID_PEGAWAI[o.pegawai],
            jadwal: o.tanggal.iso + " " + o.jam + ":00",
            layanan: o.layanan.map(function (n) { return ID_LAYANAN[n]; })
        };
    });
    return fetch(new URL("../api/index.php/tahanan", location.href), {
        method: "POST", credentials: "same-origin",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ id_salon: ID_SALON, lanjut: batasBayar > 0, items: items })
    }).then(function (r) {
        return r.json().then(function (j) { j.status = r.status; return j; });
    });
}

/* ambil ulang daftar jam terpakai (dipanggil kalau jam yang dipilih ternyata sudah diambil orang lain) */
function segarkanSibuk() {
    return fetch(new URL("../api/index.php/booking/" + encodeURIComponent(ID_SALON) + "?peran=customer", location.href), { credentials: "same-origin" })
        .then(function (r) { return r.json(); })
        .then(function (d) { if (d && d.ok) { SIBUK = d.sibuk || {}; KUOTA = d.kuota || {}; TUTUP = d.tutup || {}; } })
        .catch(function () {});
}

let sedangTahan = false;
function simpanJadwal() {
    if (!tmp.tanggal || !tmp.jam || sedangTahan) return;

    const o = orang[aktif];
    const lama = { tanggal: o.tanggal, jam: o.jam };
    o.tanggal = tmp.tanggal;
    o.jam = tmp.jam;
    sedangTahan = true;

    tahanJadwal().then(function (hasil) {
        sedangTahan = false;
        if (!hasil.ok) {
            o.tanggal = lama.tanggal;
            o.jam = lama.jam;
            if (hasil.status === 401) { window.location.href = "../login.php"; return; }
            alert(hasil.pesan || "Jadwal tidak bisa ditahan. Pilih jam lain.");
            segarkanSibuk().then(function () { buatJam(); });
            return;
        }
        mulaiPewaktu(hasil.sisa);   // batas waktu pembayaran mulai berjalan (atau lanjut)
        tutupJadwal();
        renderOrang();
        renderRincian();
    }).catch(function () {
        sedangTahan = false;
        o.tanggal = lama.tanggal;
        o.jam = lama.jam;
        alert("Gagal terhubung ke server. Coba simpan jadwal lagi.");
    });
}

// Konfirmasi Reservasi -> kirim ke simpan_booking.php
function konfirmasi() {
    if (sedangKirim) return;

    for (let i = 0; i < orang.length; i++) {
        const o = orang[i];
        const nama = namaTampil(o, i);

        if (!o.utama && o.nama.trim() === "") {
            alert("Isi nama untuk Orang " + (i + 1) + ".");
            return;
        }

        if (o.layanan.length === 0) {
            alert("Pilih layanan untuk " + nama + ".");
            return;
        }

        if (pakaiModel(o) && o.model === "") {
            alert("Pilih model potongan untuk " + nama + ".");
            return;
        }

        if (pakaiWarna(o) && o.warna === "") {
            alert("Pilih warna rambut untuk " + nama + ".");
            return;
        }

        if (o.pegawai === "") {
            alert("Pilih pegawai atau owner yang melayani " + nama + ".");
            return;
        }

        if (!o.tanggal || !o.jam) {
            alert("Pilih tanggal dan jam untuk " + nama + ".");
            return;
        }
    }

    const bukti = document.getElementById("bukti").files[0];
    if (!bukti) {
        alert("Upload bukti transfer terlebih dahulu.");
        return;
    }
    if (bukti.type !== "image/jpeg" && bukti.type !== "image/png") {
        alert("Bukti transfer harus berupa foto berformat JPG atau PNG.");
        return;
    }
    if (bukti.size > 2 * 1024 * 1024) {
        alert("Ukuran bukti transfer maksimal 2 MB.");
        return;
    }

    const data = orang.map(function (o, i) {
        return {
            nama: namaTampil(o, i),
            pegawai: ID_PEGAWAI[o.pegawai],
            jadwal: o.tanggal.iso + " " + o.jam + ":00",
            item: o.layanan.map(function (n) {
                return {
                    layanan: ID_LAYANAN[n],
                    warna: n === LAYANAN_WARNA ? teksWarna(o) : "",
                    model: n === LAYANAN_MODEL ? o.model : ""
                };
            })
        };
    });

    const fd = new FormData();
    fd.append("id_salon", ID_SALON);
    fd.append("orang", JSON.stringify(data));
    fd.append("bukti", bukti);

    sedangKirim = true;

    /* REST: POST /api/reservasi */
    fetch("../api/index.php/reservasi", { method: "POST", body: fd, credentials: "same-origin" })
        .then(function (r) { return r.json(); })
        .then(function (hasil) {
            sedangKirim = false;
            if (!hasil.ok) {
                alert(hasil.pesan || "Reservasi gagal disimpan.");
                return;
            }
            alert("Reservasi " + hasil.kode + " berhasil diajukan!\\n\\nTotal bayar: " + rupiah(hasil.total)
                + "\\nStatus: menunggu verifikasi pembayaran.");
            window.location.href = "riwayat.php";
        })
        .catch(function () {
            sedangKirim = false;
            alert("Gagal terhubung ke server. Coba lagi.");
        });
}

/* ===== ambil data form dari REST API ===== */
function isiTeks(id, teks) {
    const x = document.getElementById(id);
    if (x) x.textContent = teks;
}

function muatData() {
    const wrap = document.getElementById("people");
    if (wrap) wrap.appendChild(el("div", "info", "Memuat data salon..."));

    return fetch(new URL("../api/index.php/booking/" + encodeURIComponent(ID_SALON) + "?peran=customer", location.href), { credentials: "same-origin" })
        .then(function (r) { return r.json().then(function (j) { return { s: r.status, j: j }; }); })
        .then(function (h) {
            if (h.s === 401) { window.location.href = "../login.php"; return; }
            if (h.s === 404) { window.location.href = "pilih_salon.php"; return; }
            if (!h.j.ok) { if (wrap) wrap.textContent = h.j.pesan || "Gagal memuat data reservasi."; return; }
            const d = h.j;

            SALON         = d.salon.nama;
            JAM_BUKA      = d.salon.buka;
            JAM_TUTUP     = d.salon.tutup;
            MAKS_ORANG    = d.maks_orang;
            LAYANAN_WARNA = d.layanan_warna;
            LAYANAN_MODEL = d.layanan_model;
            JENIS_WARNA   = d.jenis_warna;
            KUOTA         = d.kuota || {};
            TUTUP         = d.tutup || {};
            SIBUK         = d.sibuk || {};
            WARNA         = d.warna;

            LAYANAN    = d.layanan.map(function (l) { return { nama: l.nama, harga: l.harga, durasi: l.durasi }; });
            ID_LAYANAN = {};
            d.layanan.forEach(function (l) { ID_LAYANAN[l.nama] = l.id; });

            MODEL = d.model.map(function (m) { return { nama: m.nama, gambar: m.gambar ? "../" + m.gambar : "" }; });

            PEGAWAI    = d.pegawai.map(function (p) { return p.label; });
            ID_PEGAWAI = {};
            BIAYA_PEG = {}; OWNER_PEG = {};
            d.pegawai.forEach(function (p) { ID_PEGAWAI[p.label] = p.id; BIAYA_PEG[p.label] = p.biaya || 0; OWNER_PEG[p.label] = !!p.owner; });

            // jenis pewarnaan awal tiap orang mengikuti daftar dari server
            orang.forEach(function (o) { if (!o.jenisWarna) o.jenisWarna = JENIS_WARNA[0]; });

            // info salon, pembayaran
            isiTeks("infoSalonNama", d.salon.nama);
            isiTeks("infoJam", "\u2022 Jam Buka: " + (d.salon.jam_operasional || "-") + " WIB");
            isiTeks("infoFasilitas", "\u2022 Fasilitas: " + (d.fasilitas.length ? d.fasilitas.join(" \u00b7 ") : "-"));
            isiTeks("infoBank", "Bank " + d.salon.nama_bank + " \u00b7 " + d.salon.nomor_rekening);
            isiTeks("infoAtasNama", "a.n. " + d.salon.atas_nama + " (" + d.salon.nama + ")");

            strukturSekarang = [d.salon, d.layanan, d.pegawai, d.fasilitas];
            sidikData = JSON.stringify([d.salon, d.layanan, d.pegawai, d.kuota, d.tutup, d.sibuk, d.fasilitas, d.maks_orang]);
            renderOrang();
            renderRincian();
        })
        .catch(function () { if (wrap) wrap.textContent = "Tidak dapat terhubung ke server."; });
}

/* ===== Otomatis memperbarui data (jadwal pegawai, libur, jam terpakai, harga, daftar pegawai) tanpa refresh ===== */
let sidikData = "";
let sedangSegar = false;
function segarkanOtomatis() {
    if (sedangSegar || document.hidden || !SALON) return;
    sedangSegar = true;
    fetch(new URL("../api/index.php/booking/" + encodeURIComponent(ID_SALON) + "?peran=customer", location.href), { credentials: "same-origin" })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            sedangSegar = false;
            if (!d || !d.ok) return;
            const sidik = JSON.stringify([d.salon, d.layanan, d.pegawai, d.kuota, d.tutup, d.sibuk, d.fasilitas, d.maks_orang]);
            if (sidikData === "") { sidikData = sidik; return; }
            if (sidik === sidikData) return;
            const strukturLama = JSON.stringify([d.salon, d.layanan, d.pegawai, d.fasilitas]) !== JSON.stringify(strukturSekarang);
            sidikData = sidik;

            JAM_BUKA = d.salon.buka; JAM_TUTUP = d.salon.tutup; MAKS_ORANG = d.maks_orang;
            KUOTA = d.kuota || {}; TUTUP = d.tutup || {}; SIBUK = d.sibuk || {};
            LAYANAN = d.layanan.map(function (l) { return { nama: l.nama, harga: l.harga, durasi: l.durasi }; });
            ID_LAYANAN = {}; d.layanan.forEach(function (l) { ID_LAYANAN[l.nama] = l.id; });
            PEGAWAI = d.pegawai.map(function (p) { return p.label; });
            ID_PEGAWAI = {}; BIAYA_PEG = {}; OWNER_PEG = {};
            d.pegawai.forEach(function (p) { ID_PEGAWAI[p.label] = p.id; BIAYA_PEG[p.label] = p.biaya || 0; OWNER_PEG[p.label] = !!p.owner; });
            strukturSekarang = [d.salon, d.layanan, d.pegawai, d.fasilitas];

            isiTeks("infoJam", "\u2022 Jam Buka: " + (d.salon.jam_operasional || "-") + " WIB");
            isiTeks("infoFasilitas", "\u2022 Fasilitas: " + (d.fasilitas.length ? d.fasilitas.join(" \u00b7 ") : "-"));

            if (strukturLama) {
                /* pegawai / layanan berubah: pilihan yang sudah tidak ada dikosongkan */
                orang.forEach(function (o) {
                    o.layanan = o.layanan.filter(function (n) { return ID_LAYANAN[n]; });
                    if (o.pegawai !== "" && !ID_PEGAWAI[o.pegawai]) { o.pegawai = ""; o.tanggal = null; o.jam = ""; }
                });
                if (aktif < 0) renderOrang();
            }
            renderRincian();

            /* kalau jendela pilih tanggal & jam sedang terbuka, gambar ulang */
            if (aktif >= 0 && orang[aktif]) {
                if (orang[aktif].pegawai === "") { tutupJadwal(); return; }
                buatTanggal();
                if (tmp.tanggal) buatJam();
            }
        })
        .catch(function () { sedangSegar = false; });
}
let strukturSekarang = null;
setInterval(segarkanOtomatis, 5000);

// Mulai: ambil data dari API, lalu tampilkan form
muatData();
renderRincian();
</script>
';

require __DIR__ . '/includes/header.php';
?>



<!-- ===== KONTEN FORM RESERVASI ===== -->
<div class="app">
    <div class="content">
        <div class="card">

            <label>Salon Terpilih</label>
            <div class="salon">
                <b id="infoSalonNama">Memuat...</b>
                <div class="info" id="infoJam"></div>
                <div class="info" id="infoFasilitas"></div>
            </div>

            <label>Orang yang Dibooking</label>
            <!-- Kontainer kartu tiap orang dimuat oleh JavaScript -->
            <div id="people"></div>

            <button type="button" class="add" onclick="tambahOrang()">+ Tambah orang</button>

            <label style="margin-top: 30px;">Rincian Pembayaran</label>
            <div class="pay-box" id="rincian"></div>

            <label style="margin-top: 20px;">Metode Pembayaran</label>
            <div class="pay-box">
                <b>Transfer Bank (Bayar Penuh)</b>
                <div class="info" id="infoBank"></div>
                <div class="info" id="infoAtasNama"></div>
            </div>

            <label style="margin-top: 20px;" for="bukti">Upload Bukti Transfer</label>
            <div class="upload-box">
                <input type="file" id="bukti" accept="image/jpeg,image/png">
                <div class="info" id="namaFile">Belum ada file dipilih (JPG atau PNG, maks. 2 MB).</div>
                <img id="previewBukti" alt="Pratinjau bukti transfer">
            </div>

            <button type="button" class="btn" onclick="konfirmasi()">Konfirmasi Reservasi</button>

        </div>
    </div>
</div>

<!-- Modal Jadwal Reservasi -->
<?php require __DIR__ . '/modals/modal_jadwal_booking.php'; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>