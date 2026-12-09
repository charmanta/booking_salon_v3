<?php
/* =====================================================================
   RESERVIN — OWNER (admin/owner.php)
   1. Jadwal owner: tanggal owner bisa melayani + biaya tambahan per layanan
   2. Verifikasi: terima / tolak bukti transfer booking yang memilih owner
   3. Cetak invoice booking owner
   Semua data lewat REST API (/api/owner).
   ===================================================================== */

$page_title   = 'Owner';
$current_page = 'owner.php';

require_once __DIR__ . '/includes/init.php';
require_once __DIR__ . '/includes/header.php';
?>

<div class="ad-sapa-baris">
    <section class="ad-sapa">
        <h1>Owner</h1>
        <p>Atur tanggal owner bisa melayani, verifikasi booking owner, dan cetak invoice.</p>
    </section>
</div>

<!-- 1. JADWAL OWNER -->
<section class="ad-kartu">
    <div class="ad-kartu-head">
        <h2>Jadwal &amp; Biaya Owner</h2>
        <span class="ad-jumlah" id="jmlTanggal">memuat...</span>
    </div>
    <p class="ad-tip">Customer yang memilih Owner hanya bisa memilih tanggal yang Anda centang di bawah, dan membayar biaya tambahan untuk setiap layanan. Klik tanggal untuk memilih atau membatalkan, lalu klik Simpan.</p>

    <div style="display:flex;gap:14px;flex-wrap:wrap;margin:14px 0">
        <label style="flex:1;min-width:200px">Nama owner<br>
            <input type="text" id="oNama" maxlength="100" style="width:100%;padding:10px;border:1px solid #d9cdbd;border-radius:8px">
        </label>
        <label style="flex:1;min-width:200px">Biaya tambahan per layanan (Rp)<br>
            <input type="number" id="oBiaya" min="0" step="1000" style="width:100%;padding:10px;border:1px solid #d9cdbd;border-radius:8px">
        </label>
    </div>

    <div id="kalender" style="display:flex;gap:22px;flex-wrap:wrap"></div>

    <div style="margin-top:16px;display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <button type="button" class="ad-btn utama" id="btnSimpanOwner">Simpan</button>
        <span id="infoSimpan" style="color:var(--muted)"></span>
    </div>
</section>

<!-- 2 & 3. BOOKING OWNER -->
<section class="ad-kartu">
    <div class="ad-kartu-head">
        <h2>Booking Owner</h2>
        <span class="ad-jumlah" id="jmlPesanan">memuat...</span>
    </div>
    <p class="ad-tip">Periksa bukti transfer, lalu Terima atau Tolak. Invoice bisa dicetak setelah pembayaran diterima.</p>
    <div class="ad-tabel-box">
        <table class="ad-tabel">
            <thead>
                <tr><th>Kode</th><th>Pemesan</th><th>Layanan &amp; Jadwal</th><th>Total</th><th>Status</th><th>Aksi</th></tr>
            </thead>
            <tbody id="isiPesanan">
                <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:26px 0">Memuat...</td></tr>
            </tbody>
        </table>
    </div>
</section>

<?php ob_start(); ?>
<script>
(function () {
    const $ = function (id) { return document.getElementById(id); };
    const API = function (p) { return new URL("../api/index.php/" + p, location.href); };
    const HARI = ["Min", "Sen", "Sel", "Rab", "Kam", "Jum", "Sab"];
    const BULAN = ["Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli", "Agustus", "September", "Oktober", "November", "Desember"];
    const BLN = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
    const pad = function (n) { return String(n).padStart(2, "0"); };
    const rp = function (n) { return "Rp" + Number(n).toLocaleString("id-ID"); };
    const iso = function (d) { return d.getFullYear() + "-" + pad(d.getMonth() + 1) + "-" + pad(d.getDate()); };

    function el(tag, kelas, teks) {
        const x = document.createElement(tag);
        if (kelas) x.className = kelas;
        if (teks !== undefined) x.textContent = teks;
        return x;
    }
    function api(p, opsi) {
        opsi = opsi || {};
        opsi.credentials = "same-origin";
        return fetch(API(p), opsi).then(function (r) {
            if (r.status === 401) { location.href = "../login.php"; return Promise.reject(new Error("401")); }
            return r.json();
        });
    }

    /* ---------- 1. jadwal owner ---------- */
    let pilih = {};        // { "2026-12-05": true }
    let hariIni = "";
    let sudahDiisi = false;

    function gambarKalender() {
        const box = $("kalender");
        box.innerHTML = "";
        const mulai = new Date(hariIni + "T00:00:00");
        for (let b = 0; b < 3; b++) {
            const tgl1 = new Date(mulai.getFullYear(), mulai.getMonth() + b, 1);
            const kolom = el("div");
            kolom.style.minWidth = "260px";
            const jdl = el("b", "", BULAN[tgl1.getMonth()] + " " + tgl1.getFullYear());
            jdl.style.cssText = "display:block;margin-bottom:6px";
            kolom.appendChild(jdl);
            const grid = el("div");
            grid.style.cssText = "display:grid;grid-template-columns:repeat(7,1fr);gap:4px";
            HARI.forEach(function (h) {
                const th = el("small", "", h);
                th.style.cssText = "text-align:center;color:var(--muted)";
                grid.appendChild(th);
            });
            for (let k = 0; k < tgl1.getDay(); k++) grid.appendChild(el("span"));
            const jmlHari = new Date(tgl1.getFullYear(), tgl1.getMonth() + 1, 0).getDate();
            for (let d = 1; d <= jmlHari; d++) {
                const t = new Date(tgl1.getFullYear(), tgl1.getMonth(), d);
                const kunci = iso(t);
                const btn = el("button", "", String(d));
                btn.type = "button";
                const lewat = kunci < hariIni;
                btn.disabled = lewat;
                const aktif = !!pilih[kunci];
                btn.style.cssText = "padding:8px 0;border-radius:8px;border:1px solid #d9cdbd;cursor:" + (lewat ? "not-allowed" : "pointer") +
                    ";background:" + (aktif ? "#8b6b4a" : "#fff") + ";color:" + (aktif ? "#fff" : "inherit") + ";opacity:" + (lewat ? ".35" : "1");
                btn.setAttribute("aria-pressed", aktif ? "true" : "false");
                btn.addEventListener("click", function () {
                    if (pilih[kunci]) delete pilih[kunci]; else pilih[kunci] = true;
                    gambarKalender();
                    hitungTanggal();
                });
                grid.appendChild(btn);
            }
            kolom.appendChild(grid);
            box.appendChild(kolom);
        }
    }
    function hitungTanggal() { $("jmlTanggal").textContent = Object.keys(pilih).length + " tanggal dipilih"; }

    function muatOwner() {
        return api("owner").then(function (j) {
            if (!j.ok) return;
            hariIni = j.hari_ini;
            if (!sudahDiisi) {   // jangan menimpa isian yang sedang diedit admin
                $("oNama").value = j.owner.nama;
                $("oBiaya").value = j.owner.biaya;
                pilih = {};
                j.tanggal.forEach(function (t) { pilih[t] = true; });
                sudahDiisi = true;
                gambarKalender();
                hitungTanggal();
            }
        });
    }

    $("btnSimpanOwner").addEventListener("click", function () {
        const nama = $("oNama").value.trim();
        const biaya = $("oBiaya").value.trim();
        if (nama === "") { alert("Nama owner belum diisi."); return; }
        if (biaya === "" || isNaN(Number(biaya)) || Number(biaya) < 0) { alert("Biaya tambahan harus berupa angka (Rp), minimal 0."); return; }
        api("owner", { method: "PUT", headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ nama: nama, biaya: Number(biaya), tanggal: Object.keys(pilih).sort() }) })
            .then(function (j) {
                if (!j.ok) { alert(j.pesan || "Gagal menyimpan."); return; }
                $("infoSimpan").textContent = "Tersimpan " + new Date().toLocaleTimeString("id-ID");
                terakhir = "";
                muatPesanan();
            })
            .catch(function () { alert("Tidak dapat terhubung ke server."); });
    });

    /* ---------- 2. verifikasi ---------- */
    let terakhir = "";
    let DATA = [];
    const LABEL = { belum_bayar: "Belum bayar", menunggu: "Menunggu verifikasi", lunas: "Lunas", ditolak: "Ditolak / batal" };

    function tglPanjang(s) {
        const d = new Date(s.replace(" ", "T"));
        return HARI[d.getDay()] + ", " + d.getDate() + " " + BLN[d.getMonth()] + " " + d.getFullYear();
    }
    function jam(d) { return pad(d.getHours()) + "." + pad(d.getMinutes()); }

    /* layanan satu orang di jam yang sama dikerjakan berurutan: hitung mulai-selesai tiap layanan */
    function dengarWaktu(items) {
        const jalan = {};
        return items.map(function (it) {
            const kk = it.nama + "|" + it.jadwal;
            const awal = jalan[kk] || new Date(it.jadwal.replace(" ", "T"));
            const akhir = new Date(awal.getTime() + it.durasi * 60000);
            jalan[kk] = akhir;
            return Object.assign({}, it, { awal: awal, akhir: akhir });
        });
    }

    function renderPesanan() {
        const isi = $("isiPesanan");
        isi.innerHTML = "";
        $("jmlPesanan").textContent = DATA.length + " booking";
        if (!DATA.length) {
            const tr = el("tr"); const td = el("td", "", "Belum ada booking yang memilih owner.");
            td.colSpan = 6; td.style.cssText = "text-align:center;color:var(--muted);padding:26px 0";
            tr.appendChild(td); isi.appendChild(tr); return;
        }
        DATA.forEach(function (b) {
            const tr = el("tr");
            tr.appendChild(el("td", "", b.kode));
            tr.appendChild(el("td", "", b.pemesan));
            const td = el("td");
            dengarWaktu(b.items).forEach(function (it) {
                const d = el("div", "", it.layanan + " (" + it.nama + ")");
                const k = el("small", "", tglPanjang(it.jadwal) + " · " + jam(it.awal) + " – " + jam(it.akhir) + " (" + it.durasi + " menit)");
                k.style.cssText = "display:block;color:var(--muted)";
                td.appendChild(d); td.appendChild(k);
            });
            tr.appendChild(td);
            tr.appendChild(el("td", "", rp(b.total)));
            const st = el("td");
            st.appendChild(el("span", "ad-st " + (b.status === "lunas" ? "ok" : "off"), LABEL[b.status] || b.status));
            if (b.status === "ditolak" && b.alasan) { const a = el("small", "", " " + b.alasan); a.style.display = "block"; st.appendChild(a); }
            tr.appendChild(st);
            const aksi = el("td");
            aksi.style.cssText = "white-space:nowrap";
            function tombol(teks, fn) {
                const x = el("button", "ad-mini", teks); x.type = "button"; x.style.marginRight = "6px";
                x.addEventListener("click", fn); aksi.appendChild(x);
            }
            if (b.bukti) {
                tombol("Lihat bukti", function () { perbesar(b.bukti); });
            }
            if (b.status === "menunggu") {
                tombol("Terima", function () { proses(b, "terima"); });
                tombol("Tolak", function () { proses(b, "tolak"); });
            }
            if (b.status === "lunas") tombol("Cetak invoice", function () { cetak(b); });
            tr.appendChild(aksi);
            isi.appendChild(tr);
        });
    }

    function muatPesanan() {
        return api("owner?pesanan=1").then(function (j) {
            if (!j.ok) return;
            window.__ownerNama = j.owner || "";
            const sidik = JSON.stringify(j.data);
            if (sidik === terakhir) return;
            terakhir = sidik;
            DATA = j.data;
            renderPesanan();
        });
    }

    function proses(b, aksi) {
        let alasan = "";
        if (aksi === "tolak") {
            alasan = prompt("Alasan menolak booking " + b.kode + ":") || "";
            if (alasan.trim() === "") { alert("Alasan penolakan wajib diisi."); return; }
        } else if (!confirm("Terima pembayaran booking " + b.kode + "?")) return;
        api("owner/" + b.id, { method: "POST", headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ aksi: aksi, alasan: alasan }) })
            .then(function (j) {
                if (!j.ok) { alert(j.pesan || "Gagal memproses."); return; }
                terakhir = ""; muatPesanan();
            })
            .catch(function () { alert("Tidak dapat terhubung ke server."); });
    }

    /* ---------- bukti transfer diperbesar di halaman ini (tanpa tab baru) ---------- */
    function perbesar(src) {
        let z = $("zoomBukti");
        if (!z) {
            z = el("div"); z.id = "zoomBukti";
            z.style.cssText = "position:fixed;inset:0;z-index:9999;display:none;align-items:center;justify-content:center;padding:20px;background:rgba(20,12,10,.88);cursor:zoom-out";
            const x = el("span", "", "\u00d7");
            x.style.cssText = "position:absolute;top:16px;right:24px;color:#fff;font-size:38px;line-height:1";
            const im = document.createElement("img");
            im.id = "zoomBuktiImg"; im.alt = "Bukti transfer";
            im.style.cssText = "max-width:100%;max-height:100%;border-radius:10px;background:#fff;box-shadow:0 20px 60px rgba(0,0,0,.5)";
            const fr = document.createElement("iframe");
            fr.id = "zoomBuktiPdf"; fr.title = "Bukti transfer (PDF)";
            fr.style.cssText = "display:none;width:min(900px,100%);height:100%;border:0;border-radius:10px;background:#fff";
            z.appendChild(x); z.appendChild(im); z.appendChild(fr);
            z.addEventListener("click", function () { z.style.display = "none"; });
            document.body.appendChild(z);
        }
        const pdf = /\.pdf$/i.test(src);   // bukti lama berformat PDF
        $("zoomBuktiImg").style.display = pdf ? "none" : "block";
        $("zoomBuktiPdf").style.display = pdf ? "block" : "none";
        if (pdf) { $("zoomBuktiPdf").src = src; } else { $("zoomBuktiImg").src = src; }
        z.style.display = "flex";
    }
    document.addEventListener("keydown", function (e) {
        const z = $("zoomBukti");
        if (e.key === "Escape" && z) z.style.display = "none";
    });

    /* ---------- 3. cetak invoice ---------- */
    function cetak(b) {
        const lama = $("areaCetak");
        if (lama) lama.remove();
        const area = el("div"); area.id = "areaCetak";
        area.style.cssText = "max-width:720px;margin:0 auto;padding:32px;background:#fff;color:#222;font-family:inherit";
        const kepala = el("div"); kepala.style.cssText = "display:flex;justify-content:space-between;align-items:flex-end;border-bottom:2px solid #222;padding-bottom:12px";
        const kiri = el("b", "", "RESERVIN"); kiri.style.cssText = "font-size:26px;letter-spacing:6px";
        const kanan = el("div"); kanan.style.textAlign = "right";
        const jd = el("b", "", "INVOICE"); jd.style.cssText = "font-size:26px;letter-spacing:4px;display:block";
        kanan.appendChild(jd); kanan.appendChild(el("small", "", "INV-" + b.kode));
        kepala.appendChild(kiri); kepala.appendChild(kanan); area.appendChild(kepala);

        const info = el("div"); info.style.cssText = "display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:18px 0";
        [["Kode booking", b.kode], ["Tanggal booking", tglPanjang(b.dibuat) + " · " + jam(new Date(b.dibuat.replace(" ", "T")))],
         ["Pemesan", b.pemesan], ["Dilayani oleh", "Owner" + (window.__ownerNama ? " (" + window.__ownerNama + ")" : "")],
         ["Status pembayaran", LABEL[b.status]]].forEach(function (p) {
            const d = el("div"); const s = el("small", "", p[0].toUpperCase()); s.style.cssText = "display:block;color:#777;letter-spacing:1px";
            d.appendChild(s); d.appendChild(el("span", "", p[1])); info.appendChild(d);
        });
        area.appendChild(info);

        const tabel = el("table"); tabel.style.cssText = "width:100%;border-collapse:collapse";
        dengarWaktu(b.items).forEach(function (it) {
            const tr = el("tr"); tr.style.borderTop = "1px solid #ddd";
            const kiriT = el("td"); kiriT.style.padding = "10px 0";
            kiriT.appendChild(el("b", "", it.layanan));
            const k1 = el("small", "", it.nama + " · " + tglPanjang(it.jadwal) + " · " + jam(it.awal) + " – " + jam(it.akhir) + " (" + it.durasi + " menit)");
            k1.style.cssText = "display:block;color:#555"; kiriT.appendChild(k1);
            if (it.biaya > 0) { const k2 = el("small", "", "Harga layanan " + rp(it.harga) + " + biaya owner " + rp(it.biaya)); k2.style.cssText = "display:block;color:#555"; kiriT.appendChild(k2); }
            const kananT = el("td", "", rp(it.harga + it.biaya)); kananT.style.cssText = "text-align:right;font-weight:600;vertical-align:top;padding:10px 0";
            tr.appendChild(kiriT); tr.appendChild(kananT); tabel.appendChild(tr);
        });
        const trT = el("tr"); trT.style.borderTop = "2px solid #222";
        const tl = el("td", "", "TOTAL"); tl.style.cssText = "padding:12px 0;font-weight:700";
        const tn = el("td", "", rp(b.total)); tn.style.cssText = "text-align:right;font-weight:700;font-size:18px";
        trT.appendChild(tl); trT.appendChild(tn); tabel.appendChild(trT);
        area.appendChild(tabel);
        const ft = el("p", "", "Terima kasih telah memesan di Reservin."); ft.style.cssText = "margin-top:28px;text-align:center;color:#777";
        area.appendChild(ft);

        const gaya = el("style");
        gaya.id = "gayaCetak";
        gaya.textContent = "#areaCetak{display:none}@media print{body.sedang-cetak>*:not(#areaCetak){display:none!important}body.sedang-cetak #areaCetak{display:block!important}}";
        if (!$("gayaCetak")) document.head.appendChild(gaya);
        document.body.appendChild(area);
        document.body.classList.add("sedang-cetak");
        window.addEventListener("afterprint", function () { document.body.classList.remove("sedang-cetak"); }, { once: true });
        window.print();
    }

    muatOwner().then(muatPesanan);
    setInterval(muatPesanan, 5000);
})();
</script>
<?php $extra_js = ob_get_clean(); ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>