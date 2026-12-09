<?php
/* =====================================================================
   RESERVIN — RIWAYAT RESERVASI (customer/riwayat.php)
   Data booking diambil lewat REST API: GET /api/reservasi (milik customer yang login).
   - Filter tab status (Semua, Akan Datang, Selesai, Dibatalkan)
   - Kartu rincian booking & status pembayaran
   - Modal ubah jadwal fleksibel dengan kalender interaktif
   - Modal detail transaksi / invoice digital (cetak & PDF)
   ===================================================================== */
// mulai session dulu supaya login terbaca
require_once __DIR__ . '/../sesi.php';
rsv_sesi('customer');

// hanya customer yang sudah login boleh membuka halaman ini
if (empty($_SESSION['user']) || ($_SESSION['user']['peran'] ?? '') !== 'pelanggan') {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/../koneksi.php';   // supaya $pdo tersedia

$page_title   = 'Riwayat Booking';
$current_page = 'riwayat.php';
$body_class   = 'p-riwayat';
$live_refresh = 'reservasi';   // memuat ulang sendiri bila status/jadwal booking berubah


$extra_js = <<<'JS'
<script>
let bookingDipilih = "";
let namaDipilih    = "";
let tanggalDipilih = "";
let jamDipilih     = "";
let detailDipilih  = 0;
let durasiDipilih  = 60;
let idPegawaiDipilih = 0;
let idPegawaiAsal = 0;
let TUTUP_PEG = {};   // { id_pegawai: { tanggal: libur|izin|sakit|alpa|owner } }
let KUOTA_PEG = {};   // { id_pegawai: { tanggal: jumlah_orang } }
let MAKS_PEG  = 7;
let jamBuka        = 9;
let jamTutup       = 20;

let INVOICE      = {};      // data invoice per kode, diisi dari API
let filterAktif  = "semua";  // tab yang sedang dipilih
let selisihWaktu = 0;        // selisih jam server - jam browser (detik)

const HARI  = ["Min", "Sen", "Sel", "Rab", "Kam", "Jum", "Sab"];
const BULAN = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
const NAMA_STATUS = { akan: "Akan datang", selesai: "Selesai", dibatalkan: "Dibatalkan" };

function pad(n) { return String(n).padStart(2, "0"); }

function isoLokal(d) {
    return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate());
}

function rp(n) {
    return "Rp" + Math.round(Number(n) || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ".");
}

/* "2026-11-22 14:00:00" -> detik (waktu setempat, sama seperti strtotime di PHP) */
function ts(teks) {
    const m = String(teks || "").match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/);
    if (!m) return 0;
    return new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +(m[6] || 0)).getTime() / 1000;
}

function tgl(detik) {
    const d = new Date(detik * 1000);
    return HARI[d.getDay()] + ", " + d.getDate() + " " + BULAN[d.getMonth()] + " " + d.getFullYear()
        + " · " + pad(d.getHours()) + "." + pad(d.getMinutes());
}

function jm(detik) {
    const d = new Date(detik * 1000);
    return pad(d.getHours()) + "." + pad(d.getMinutes());
}

function buatEl(tag, kelas, teks) {
    const x = document.createElement(tag);
    if (kelas) x.className = kelas;
    if (teks !== undefined) x.textContent = teks;
    return x;
}

/* ===== ambil data dari REST API ===== */
function muatRiwayat() {
    // alamat dihitung dari lokasi halaman ini (customer/riwayat.php -> ../api/index.php/reservasi)
    return fetch(new URL("../api/index.php/reservasi?peran=customer", location.href), { credentials: "same-origin" })
        .then(function (r) { return r.json().then(function (j) { return { status: r.status, j: j }; }); })
        .then(function (h) {
            if (h.status === 401) { location.href = "../login.php"; return; }
            if (!h.j.ok) { tampilPesan(h.j.pesan || "Gagal memuat riwayat."); return; }
            selisihWaktu = (h.j.sekarang || 0) - Date.now() / 1000;
            gambarRiwayat(h.j.data || [], h.j.nama_akun || "");
            bukaGantiDariUrl();
        })
        .catch(function () { tampilPesan("Tidak dapat terhubung ke server."); });
}

/* dari popup "Ganti sekarang": riwayat.php?ganti=<id_detail> langsung membuka jendela Ganti Jadwal */
let gantiUrlSudah = false;
function bukaGantiDariUrl() {
    if (gantiUrlSudah) return;
    const id = new URLSearchParams(location.search).get("ganti");
    if (!id) return;
    gantiUrlSudah = true;
    const tombol = document.querySelectorAll(".rv-ganti");
    for (let i = 0; i < tombol.length; i++) {
        if (String(tombol[i].dataset.detail) === String(id)) { tombol[i].click(); break; }
    }
    try { history.replaceState(null, "", location.pathname); } catch (e) {}
}

function tampilPesan(teks) {
    const w = document.getElementById("daftar");
    if (!w) return;
    w.innerHTML = "";
    w.appendChild(buatEl("div", "rv-kosong", teks)).style.display = "block";
}

/* ===== kelompokkan baris API menjadi booking, hitung status & total ===== */
function susunBooking(baris, namaAkun) {
    const sekarang = Date.now() / 1000 + selisihWaktu;
    const peta = {};
    const urut = [];

    baris.forEach(function (r) {
        const id = Number(r.id_reservasi);
        if (!peta[id]) {
            peta[id] = {
                id: id,
                kode: r.kode,
                id_salon: Number(r.id_salon),
                salon: r.nama_salon,
                kota: r.kota,
                dibuat: r.tanggal_dibuat,
                bayar: r.status_bayar || "menunggu",
                batal: r.status === "batal",
                db_status: r.status,
                jam_op: r.jam_operasional || "",
                orang: []
            };
            urut.push(peta[id]);
        }
        /* satu orang bisa punya banyak layanan: kelompokkan menurut nama */
        const nama = r.nama_pelanggan + (r.nama_pelanggan === namaAkun ? " (Saya)" : " (Teman)");
        let orang = null;
        peta[id].orang.forEach(function (o) { if (o.nama === nama) orang = o; });
        if (!orang) {
            orang = { nama: nama, layanan: [], harga: 0, ts: Infinity, id_detail: Infinity };
            peta[id].orang.push(orang);
        }
        const ts1 = ts(r.jadwal);
        orang.layanan.push({
            id_detail: Number(r.id_detail),
            layanan: r.nama_layanan,
            pegawai: r.nama_pegawai || "-",
            id_pegawai: Number(r.id_pegawai) || 0,
            berhalangan: r.berhalangan || "",
            ts: ts1,
            durasi: Number(r.durasi_menit) || 60,
            harga: Number(r.harga) || 0
        });
        orang.harga += Number(r.harga) || 0;
        orang.ts = Math.min(orang.ts, ts1);
        orang.id_detail = Math.min(orang.id_detail, Number(r.id_detail));
    });

    urut.forEach(function (b) {
        b.orang.sort(function (x, y) { return x.id_detail - y.id_detail; });
        let total = 0, awal = Infinity, akhir = 0;
        b.orang.forEach(function (o) {
            o.layanan.sort(function (x, y) { return x.id_detail - y.id_detail; });
            /* layanan satu orang dengan jam & pegawai sama dikerjakan berurutan: hitung jam mulai-selesai tiap layanan */
            const berjalan = {};
            o.layanan.forEach(function (l) {
                const kk = l.ts + "|" + l.pegawai;
                const awalL = berjalan[kk] || l.ts;
                l.mulai = awalL;
                l.selesai = awalL + l.durasi * 60;
                berjalan[kk] = l.selesai;
            });
            total += o.harga;
            o.layanan.forEach(function (l) {
                awal = Math.min(awal, l.ts);
                akhir = Math.max(akhir, l.ts);
            });
        });
        b.total = total; b.awal = awal; b.akhir = akhir;

        if (b.batal) b.status = "dibatalkan";
        else if (b.db_status === "selesai" || akhir < sekarang) b.status = "selesai";
        else b.status = "akan";

        b.buka = 9; b.tutup = 20;
        const mm = String(b.jam_op).match(/(\d{1,2})[.:]\d{2}\s*[-–]\s*(\d{1,2})[.:]\d{2}/);
        if (mm) { b.buka = +mm[1]; b.tutup = +mm[2]; }
    });

    // akan datang (terdekat dulu), lalu selesai/dibatalkan (terbaru dulu)
    urut.sort(function (a, b) {
        const ga = a.status === "akan" ? 0 : 1, gb = b.status === "akan" ? 0 : 1;
        if (ga !== gb) return ga - gb;
        return ga === 0 ? a.awal - b.awal : b.akhir - a.akhir;
    });
    return { daftar: urut, sekarang: sekarang };
}

/* ===== gambar kartu-kartu ===== */
function gambarRiwayat(baris, namaAkun) {
    const hasil = susunBooking(baris, namaAkun);
    const daftar = hasil.daftar;
    const sekarang = hasil.sekarang;

    const hitung = { akan: 0, selesai: 0, dibatalkan: 0 };
    daftar.forEach(function (b) { hitung[b.status]++; });

    // angka di tab
    const angka = { semua: daftar.length, akan: hitung.akan, selesai: hitung.selesai, dibatalkan: hitung.dibatalkan };
    document.querySelectorAll(".rv-tab").forEach(function (t) {
        const b = t.querySelector("b");
        if (b) b.textContent = angka[t.dataset.filter];
        t.classList.toggle("active", t.dataset.filter === filterAktif);
    });

    // data invoice
    INVOICE = {};
    daftar.forEach(function (b) {
        INVOICE[b.kode] = {
            kode: b.kode, salon: b.salon, kota: b.kota,
            dibuat: tgl(ts(b.dibuat)), status: NAMA_STATUS[b.status] || b.status, bayar: b.bayar,
            items: b.orang.map(function (o) {
                return {
                    nama: o.nama, harga: rp(o.harga),
                    layanan: o.layanan.map(function (l) {
                        return { layanan: l.layanan, pegawai: l.pegawai, waktu: tgl(l.mulai) + " – " + jm(l.selesai) + " (" + l.durasi + " menit)", harga: rp(l.harga) };
                    })
                };
            }),
            jumlah: b.orang.length, total: rp(b.total)
        };
    });

    const wadah = document.getElementById("daftar");
    wadah.innerHTML = "";

    daftar.forEach(function (b) {
        const kartu = buatEl("div", "rv-card");
        kartu.dataset.status = b.status;

        // kepala kartu
        const top = buatEl("div", "rv-top");
        const kiri = buatEl("div");
        kiri.appendChild(buatEl("div", "rv-kode", b.kode));
        kiri.appendChild(buatEl("div", "rv-salon", b.salon + " · " + b.kota));
        top.appendChild(kiri);

        const lencana = buatEl("div", "rv-badges");
        lencana.appendChild(buatEl("span", "rv-b " + b.status, NAMA_STATUS[b.status] || b.status));
        if (b.bayar === "lunas")        lencana.appendChild(buatEl("span", "rv-b lunas", "Lunas"));
        else if (b.bayar === "ditolak") lencana.appendChild(buatEl("span", "rv-b dibatalkan", "Pembayaran Ditolak"));
        else                            lencana.appendChild(buatEl("span", "rv-b menunggu", "Menunggu Verifikasi"));
        top.appendChild(lencana);
        kartu.appendChild(top);

        // daftar orang (satu kotak per orang, layanannya berderet di dalamnya)
        b.orang.forEach(function (o) {
            const box = buatEl("div", "rv-orang");

            const baris1 = buatEl("div", "rv-baris");
            baris1.appendChild(buatEl("div", "rv-nama", o.nama));
            baris1.appendChild(buatEl("div", "rv-harga", rp(o.harga)));
            box.appendChild(baris1);

            /* layanan dengan jadwal sama dikelompokkan: tulisan layanannya berderet ke bawah,
               tanggal/jam tampil sekali, satu tombol Ganti Jadwal */
            const kelompok = [];
            o.layanan.forEach(function (l) {
                let k = null;
                kelompok.forEach(function (x) { if (x.ts === l.ts && x.pegawai === l.pegawai) k = x; });
                if (!k) { k = { ts: l.ts, pegawai: l.pegawai, isi: [] }; kelompok.push(k); }
                k.isi.push(l);
            });

            kelompok.forEach(function (k) {
                const lay = buatEl("div", "rv-layanan");
                let durGrup = 0, akhirGrup = k.ts;
                k.isi.forEach(function (l) { durGrup += l.durasi; akhirGrup = Math.max(akhirGrup, l.selesai); });
                k.isi.forEach(function (l, i) {
                    const baris = buatEl("div", "", l.layanan + " (" + l.durasi + " menit) · dilayani " + l.pegawai);
                    lay.appendChild(baris);
                });
                box.appendChild(lay);

                /* pegawai sakit / izin pada tanggal booking: label merah */
                const hb = k.isi[0].berhalangan;
                if (hb && b.status === "akan") {
                    const lb = buatEl("div", "rv-berhalangan", "Pegawai berhalangan (" + (hb === "alpa" ? "tidak hadir" : hb) + "). Silakan ganti jadwal atau pegawai.");
                    lb.style.cssText = "margin:8px 0;padding:9px 12px;border-radius:8px;background:#fbe9e7;border:1px solid #e0a39b;color:#a63d2f;font-weight:600;font-size:13px";
                    box.appendChild(lb);
                }

                const w = buatEl("div", "rv-waktu");
                w.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="1"/><path d="M3 10h18M8 3v4M16 3v4"/></svg> ';
                w.appendChild(document.createTextNode(tgl(k.ts) + " – " + jm(akhirGrup) + " (" + durGrup + " menit)"));
                box.appendChild(w);

                if ((b.status === "akan") && ((k.ts - sekarang) > 1800)) {
                    const g = buatEl("button", "rv-ganti", "Ganti Jadwal");
                    g.type = "button";
                    g.dataset.kode = b.kode;
                    g.dataset.nama = o.nama;
                    g.dataset.pegawai = k.pegawai;
                    g.dataset.detail = k.isi[0].id_detail;
                    g.dataset.idpegawai = k.isi[0].id_pegawai;
                    g.dataset.idsalon = b.id_salon;
                    g.dataset.durasi = durGrup;
                    g.dataset.buka = b.buka;
                    g.dataset.tutup = b.tutup;
                    g.onclick = function () { bukaJadwal(g); };
                    box.appendChild(g);
                }
            });
            kartu.appendChild(box);
        });

        // total
        const tot = buatEl("div", "rv-total");
        tot.appendChild(buatEl("span", "", "Total" + (b.orang.length > 1 ? " (" + b.orang.length + " orang)" : "")));
        tot.appendChild(buatEl("b", "", rp(b.total)));
        kartu.appendChild(tot);

        // tombol aksi
        const aksi = buatEl("div", "rv-aksi");
        if (b.status === "selesai") {
            const a = buatEl("a", "rv-btn utama", "Booking Lagi");
            a.href = "booking.php?id_salon=" + b.id_salon;
            aksi.appendChild(a);
        }
        const detail = buatEl("button", "rv-btn", "Lihat Detail Transaksi");
        detail.type = "button";
        detail.onclick = function () { bukaInvoice(b.kode); };
        aksi.appendChild(detail);
        kartu.appendChild(aksi);

        if (b.status === "akan") {
            kartu.appendChild(buatEl("div", "rv-info", "Jadwal dapat diubah paling lambat 30 menit sebelum jam booking."));
        }
        wadah.appendChild(kartu);
    });

    terapkanFilter();
}

/* ===== filter tab ===== */
function terapkanFilter() {
    let tampil = 0;
    document.querySelectorAll(".rv-card").forEach(function (card) {
        const cocok = (filterAktif === "semua" || card.dataset.status === filterAktif);
        card.style.display = cocok ? "" : "none";
        if (cocok) tampil++;
    });
    const elKosong = document.getElementById("kosong");
    if (elKosong) elKosong.style.display = (tampil === 0) ? "block" : "none";
}

document.querySelectorAll(".rv-tab").forEach(function (tab) {
    tab.onclick = function () {
        document.querySelectorAll(".rv-tab").forEach(function (t) { t.classList.remove("active"); });
        tab.classList.add("active");
        filterAktif = tab.dataset.filter;
        terapkanFilter();
    };
});

/* ===== invoice ===== */
function bukaInvoice(kode) {
    const d = INVOICE[kode];
    if (!d) return;

    const box = document.getElementById("invoiceIsi");
    if (!box) return;
    box.innerHTML = "";

    const head = buatEl("div", "iv-head");
    head.appendChild(buatEl("div", "iv-brand", "RESERVIN"));
    const judul = buatEl("div", "iv-judul");
    judul.appendChild(buatEl("b", "", "INVOICE"));
    judul.appendChild(buatEl("span", "", "INV-" + d.kode));
    head.appendChild(judul);
    box.appendChild(head);

    const meta = buatEl("div", "iv-meta");
    function baris(label, nilai, badge) {
        const w = buatEl("div");
        w.appendChild(buatEl("small", "", label));
        if (badge) w.appendChild(buatEl("span", "rv-b " + badge.kelas, nilai));
        else w.appendChild(document.createTextNode(nilai));
        meta.appendChild(w);
    }
    baris("Kode booking", d.kode);
    baris("Tanggal booking", d.dibuat);
    baris("Salon", d.salon + " · " + d.kota);
    baris("Status booking", d.status);
    baris("Status pembayaran",
        d.bayar === "lunas" ? "Lunas" : (d.bayar === "ditolak" ? "Ditolak" : "Menunggu verifikasi"),
        { kelas: d.bayar === "lunas" ? "lunas" : (d.bayar === "ditolak" ? "dibatalkan" : "menunggu") });
    baris("Metode pembayaran", "Transfer Bank (Bayar Penuh)");
    box.appendChild(meta);

    box.appendChild(buatEl("div", "iv-judul-bagian", "Rincian Layanan"));
    d.items.forEach(function (it) {
        /* nama orang (tanpa harga), lalu tiap layanan dengan harganya sendiri */
        const kepala = buatEl("div", "iv-item");
        const kk = buatEl("div");
        kk.appendChild(buatEl("div", "nm", it.nama));
        kepala.appendChild(kk);
        box.appendChild(kepala);

        it.layanan.forEach(function (l) {
            const row = buatEl("div", "iv-item");
            const kiri = buatEl("div");
            kiri.appendChild(buatEl("div", "nm", l.layanan));
            kiri.appendChild(buatEl("div", "sub", "Dilayani " + l.pegawai + " · " + l.waktu));
            row.appendChild(kiri);
            row.appendChild(buatEl("div", "hg", l.harga));
            box.appendChild(row);
        });
    });

    const tot = buatEl("div", "iv-total");
    tot.appendChild(buatEl("span", "", "Total" + (d.jumlah > 1 ? " (" + d.jumlah + " orang)" : "")));
    tot.appendChild(buatEl("b", "", d.total));
    box.appendChild(tot);

    box.appendChild(buatEl("div", "iv-catatan", "Invoice ini diterbitkan secara otomatis oleh sistem Reservin Salon Booking."));

    const aksi = buatEl("div", "iv-aksi");
    const cetak = buatEl("button", "rv-btn", "Simpan PDF");
    cetak.onclick = function () { window.print(); };
    aksi.appendChild(cetak);
    const tutup = buatEl("button", "rv-btn utama", "Tutup");
    tutup.onclick = tutupInvoice;
    aksi.appendChild(tutup);
    box.appendChild(aksi);

    const ivModal = document.getElementById("invoiceModal");
    if (ivModal) ivModal.classList.add("show");
}

function tutupInvoice() {
    const ivModal = document.getElementById("invoiceModal");
    if (ivModal) ivModal.classList.remove("show");
}

const ivModalEl = document.getElementById("invoiceModal");
if (ivModalEl) {
    ivModalEl.addEventListener("click", function (e) {
        if (e.target === this) tutupInvoice();
    });
}

document.addEventListener("keydown", function (e) {
    if (e.key === "Escape") tutupInvoice();
});

/* ===== modal ubah jadwal ===== */
function bukaJadwal(tombol) {
    bookingDipilih = tombol.dataset.kode;
    namaDipilih    = tombol.dataset.nama;
    detailDipilih  = parseInt(tombol.dataset.detail, 10) || 0;
    durasiDipilih  = parseInt(tombol.dataset.durasi, 10) || 60;
    jamBuka        = parseInt(tombol.dataset.buka, 10) || 9;
    jamTutup       = parseInt(tombol.dataset.tutup, 10) || 20;
    idPegawaiDipilih = parseInt(tombol.dataset.idpegawai, 10) || 0;
    idPegawaiAsal = idPegawaiDipilih;
    const kotakPeg = document.getElementById("kotakGantiPegawai");
    if (kotakPeg) kotakPeg.remove();
    TUTUP_PEG = {}; KUOTA_PEG = {};
    tanggalDipilih = "";
    jamDipilih     = "";

    /* ambil tanggal yang tidak bisa dipilih (libur, izin, penuh, di luar jadwal owner) lalu gambar ulang kalender */
    const idSalonGanti = parseInt(tombol.dataset.idsalon, 10) || 0;
    if (idSalonGanti) {
        fetch(new URL("../api/index.php/booking/" + idSalonGanti + "?peran=customer", location.href), { credentials: "same-origin" })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (!d || !d.ok) return;
                TUTUP_PEG = d.tutup || {}; KUOTA_PEG = d.kuota || {}; MAKS_PEG = Number(d.maks_orang) || 7;
                pasangPilihPegawai(d.pegawai || []);
                if (!tanggalDipilih) buatKalender();
            })
            .catch(function () {});
    }

    const info = document.getElementById("infoModal");
    if (info) {
        info.innerHTML = "";
        const b = document.createElement("b");
        b.textContent = namaDipilih + " · dilayani " + tombol.dataset.pegawai;
        info.appendChild(b);
    }

    const modal = document.getElementById("scheduleModal");
    if (modal) modal.style.display = "flex";

    buatKalender();

    const timesEl = document.getElementById("times");
    if (timesEl) timesEl.innerHTML = "<div>Pilih tanggal terlebih dahulu.</div>";
}

/* "Dilayani oleh": hanya untuk booking pegawai biasa, pilihannya pegawai biasa lain di salon yang sama */
function pasangPilihPegawai(daftar) {
    const lama = document.getElementById("kotakGantiPegawai");
    if (lama) lama.remove();
    const asal = daftar.filter(function (p) { return Number(p.id) === idPegawaiAsal; })[0];
    if (!asal || asal.owner) return;
    const biasa = daftar.filter(function (p) { return !p.owner; });
    if (biasa.length < 2) return;
    const info = document.getElementById("infoModal");
    if (!info || !info.parentNode) return;
    const kotak = document.createElement("div");
    kotak.id = "kotakGantiPegawai";
    kotak.style.cssText = "margin:12px 0 16px";
    const lb = document.createElement("label");
    lb.textContent = "Dilayani oleh";
    lb.htmlFor = "selGantiPegawai";
    lb.style.cssText = "display:block;font-weight:600;margin-bottom:6px";
    const sel = document.createElement("select");
    sel.id = "selGantiPegawai";
    sel.style.cssText = "width:100%;padding:12px 14px;border:1px solid #d9cfc2;border-radius:10px;background:#fff;font:inherit";
    biasa.forEach(function (p) {
        const o = document.createElement("option");
        o.value = p.id;
        o.textContent = p.nama + (Number(p.id) === idPegawaiAsal ? " (saat ini)" : "") + (p.specialist ? " - " + p.specialist : "");
        sel.appendChild(o);
    });
    sel.value = String(idPegawaiDipilih);
    sel.addEventListener("change", function () {
        idPegawaiDipilih = parseInt(sel.value, 10) || idPegawaiAsal;
        tanggalDipilih = ""; jamDipilih = "";
        buatKalender();
        const t = document.getElementById("times");
        if (t) t.innerHTML = "<div>Pilih tanggal terlebih dahulu.</div>";
    });
    kotak.appendChild(lb); kotak.appendChild(sel);
    info.parentNode.insertBefore(kotak, info.nextSibling);
}

function tutupJadwal() {
    const modal = document.getElementById("scheduleModal");
    if (modal) modal.style.display = "none";
}

/* klik di luar kotak (area gelap) atau tekan Esc = tutup jendela ganti jadwal */
document.addEventListener("click", function (e) {
    if (e.target && e.target.id === "scheduleModal") tutupJadwal();
});
document.addEventListener("keydown", function (e) {
    const m = document.getElementById("scheduleModal");
    if (e.key === "Escape" && m && m.style.display !== "none") tutupJadwal();
});

function buatKalender() {
    const calendar = document.getElementById("calendar");
    if (!calendar) return;
    calendar.innerHTML = "";

    const sekarang = new Date();

    for (let k = 0; k < sekarang.getDay(); k++) {
        const kosong = document.createElement("div");
        kosong.className = "date kosong";
        calendar.appendChild(kosong);
    }

    for (let i = 0; i < 31; i++) {
        const tanggal = new Date();
        tanggal.setDate(sekarang.getDate() + i);

        const tombol = document.createElement("div");
        tombol.className = "date";
        tombol.textContent = tanggal.getDate();

        const kunciTgl = isoLokal(tanggal);
        const sebab = (TUTUP_PEG[idPegawaiDipilih] && TUTUP_PEG[idPegawaiDipilih][kunciTgl]) || "";
        const terisiTgl = (KUOTA_PEG[idPegawaiDipilih] && KUOTA_PEG[idPegawaiDipilih][kunciTgl]) || 0;
        if (sebab || terisiTgl >= MAKS_PEG) {
            const PESAN = { libur: "Pegawai libur pada hari ini", belum: "Jadwal pegawai bulan ini belum diatur. Silakan pilih tanggal lain", izin: "Pegawai sedang izin pada tanggal ini", sakit: "Pegawai sedang sakit pada tanggal ini", alpa: "Pegawai tidak masuk pada tanggal ini", owner: "Owner tidak melayani pada tanggal ini" };
            tombol.classList.add("off");
            tombol.style.opacity = ".35";
            tombol.style.cursor = "not-allowed";
            tombol.title = PESAN[sebab] || "Pegawai sudah penuh pada tanggal ini";
            calendar.appendChild(tombol);
            continue;
        }

        tombol.onclick = function () {
            document.querySelectorAll("#calendar .date").forEach(function (item) {
                item.classList.remove("active");
            });
            tombol.classList.add("active");

            tanggalDipilih = isoLokal(tanggal);
            jamDipilih = "";
            buatJam();
        };

        calendar.appendChild(tombol);
    }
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
    const times = document.getElementById("times");
    if (!times) return;
    times.innerHTML = "";

    const sekarang = new Date();
    const hariIni = (tanggalDipilih === isoLokal(sekarang));
    const menitSekarang = sekarang.getHours() * 60 + sekarang.getMinutes();

    const listIst = [], listTutupL = [];
    for (let jam = jamBuka; jam <= jamTutup; jam++) {
        const waktu = pad(jam) + ":00";
        const tombol = document.createElement("div");
        tombol.className = "time";
        tombol.textContent = waktu;
        const matikan = function () { tombol.classList.add("off"); tombol.style.opacity = "0.45"; tombol.style.cursor = "not-allowed"; };

        /* jam 12.00 - 13.00 = istirahat pegawai; layanan yang selesainya melewati 12.00 juga bentrok */
        if (jam * 60 < 13 * 60 && jam * 60 + durasiDipilih > 12 * 60) {
            matikan();
            if (jam === 12) {
                tombol.textContent = "";
                tombol.appendChild(document.createTextNode(waktu));
                const ket = document.createElement("small");
                ket.textContent = "Istirahat";
                ket.style.display = "block";
                ket.style.fontSize = "11px";
                tombol.appendChild(ket);
                tombol.title = "Jam istirahat pegawai (12.00 - 13.00)";
            } else {
                listIst.push(waktu);
                tombol.title = "Layanan " + durasiDipilih + " menit dari jam ini bertabrakan dengan jam istirahat pegawai (12.00 - 13.00)";
            }
            times.appendChild(tombol);
            continue;
        }
        if (jam * 60 + durasiDipilih > jamTutup * 60) {
            matikan();
            tombol.title = "Layanan selesai setelah salon tutup";
            listTutupL.push(waktu);
            times.appendChild(tombol);
            continue;
        }

        if (hariIni && jam * 60 <= menitSekarang) {
            tombol.classList.add("off");
            times.appendChild(tombol);
            continue;
        }

        tombol.onclick = function () {
            document.querySelectorAll("#times .time").forEach(function (item) {
                item.classList.remove("active");
            });
            tombol.classList.add("active");
            jamDipilih = waktu;
        };

        times.appendChild(tombol);
    }
    pasangCatatan(times, durasiDipilih, listIst, listTutupL, jamTutup);
}

function simpanJadwal() {
    if (!tanggalDipilih) { alert("Silakan pilih tanggal terlebih dahulu."); return; }
    if (!jamDipilih)     { alert("Silakan pilih jam terlebih dahulu."); return; }

    /* REST: PUT /api/reservasi/{id_detail} */
    fetch("../api/index.php/reservasi/" + encodeURIComponent(detailDipilih), {
        method: "PUT",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ tanggal: tanggalDipilih, jam: jamDipilih, id_pegawai: idPegawaiDipilih }),
        credentials: "same-origin"
    })
        .then(function (r) { return r.json(); })
        .then(function (j) {
            if (!j.ok) { alert(j.pesan || "Jadwal gagal diubah."); return; }
            alert("Jadwal berhasil diubah!\n\n"
                + "Booking: " + bookingDipilih + "\n"
                + "Atas nama: " + namaDipilih + "\n"
                + "Tanggal baru: " + tanggalDipilih + "\n"
                + "Jam baru: " + jamDipilih
            );
            tutupJadwal();
            muatRiwayat();   // ambil ulang dari API, tanpa memuat ulang halaman
        })
        .catch(function () { alert("Tidak dapat terhubung ke server."); });
}

/* muat data saat halaman dibuka */
muatRiwayat();
</script>
JS;

require __DIR__ . '/includes/header.php';
?>

<!-- ===== KONTEN UTAMA RIWAYAT BOOKING ===== -->
<div class="app">
    <div class="content">

        <div class="rv-judul">
            <h2>Booking Anda</h2>
            <span>Diurutkan berdasarkan jadwal terdekat</span>
        </div>

        <!-- Filter Tab Kategori Booking -->
        <div class="rv-tabs" id="tabs">
            <button type="button" class="rv-tab active" data-filter="semua">Semua <b>0</b></button>
            <button type="button" class="rv-tab" data-filter="akan">Akan Datang <b>0</b></button>
            <button type="button" class="rv-tab" data-filter="selesai">Selesai <b>0</b></button>
            <button type="button" class="rv-tab" data-filter="dibatalkan">Dibatalkan <b>0</b></button>
        </div>

        <!-- Daftar kartu: diisi JavaScript dari GET /api/reservasi -->
        <div id="daftar"><div class="rv-kosong" style="display:block">Memuat riwayat booking…</div></div>

        <!-- Notifikasi Kategori Kosong -->
        <div class="rv-kosong" id="kosong">
            Belum ada booking di kategori ini.
        </div>

    </div>
</div>

<!-- Modal Kalender Ganti Jadwal -->
<?php require __DIR__ . '/modals/modal_ganti_jadwal.php'; ?>

<!-- Modal Popup Invoice / Struk Digital -->
<?php require __DIR__ . '/modals/modal_invoice.php'; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>