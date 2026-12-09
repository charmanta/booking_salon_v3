/* =====================================================================
   RESERVIN — POPUP PEGAWAI BERHALANGAN (customer/js/berhalangan.js)
   Bila pegawai pada booking mendatang sakit / izin / tidak hadir, customer
   mendapat popup sekali per sesi browser. "Ganti sekarang" membuka Ganti Jadwal.
   ===================================================================== */
(function () {
    var KUNCI = "rsv_berhalangan_ditutup";
    function sudah() { try { return JSON.parse(sessionStorage.getItem(KUNCI) || "[]"); } catch (e) { return []; } }
    function simpan(ids) {
        try { var a = sudah(); ids.forEach(function (i) { if (a.indexOf(i) < 0) a.push(i); }); sessionStorage.setItem(KUNCI, JSON.stringify(a)); } catch (e) {}
    }
    function el(t, css, teks) { var x = document.createElement(t); if (css) x.style.cssText = css; if (teks !== undefined) x.textContent = teks; return x; }
    var BULAN = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
    function fmt(jadwal) {
        var d = new Date(jadwal.replace(" ", "T"));
        if (isNaN(d)) return jadwal;
        var jm = ("0" + d.getHours()).slice(-2) + ":" + ("0" + d.getMinutes()).slice(-2);
        return d.getDate() + " " + BULAN[d.getMonth()] + " " + d.getFullYear() + ", " + jm;
    }

    function tampil(daftar) {
        if (document.getElementById("popBerhalangan")) return;
        var ids = daftar.map(function (x) { return x.id_detail; });
        var ov = el("div", "position:fixed;inset:0;background:rgba(40,30,25,.55);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px");
        ov.id = "popBerhalangan";
        var box = el("div", "background:#fff;border-radius:14px;max-width:440px;width:100%;max-height:85vh;overflow:auto;padding:22px 22px 18px;box-shadow:0 12px 40px rgba(0,0,0,.25)");
        box.appendChild(el("h3", "margin:0 0 6px;font-size:20px;color:#a63d2f", "Pegawai berhalangan"));
        box.appendChild(el("p", "margin:0 0 14px;color:#5b5047;font-size:14px", "Pegawai pada booking berikut tidak bisa melayani di hari yang sudah Anda pilih. Silakan ganti jadwal atau pegawai."));
        daftar.forEach(function (x) {
            var k = el("div", "border:1px solid #e0a39b;background:#fbe9e7;border-radius:10px;padding:10px 12px;margin-bottom:10px");
            k.appendChild(el("div", "font-weight:700", x.pegawai + " (" + (x.berhalangan === "alpa" ? "tidak hadir" : x.berhalangan) + ")"));
            k.appendChild(el("div", "font-size:13px;color:#5b5047;margin-top:2px", x.layanan + " · " + fmt(x.jadwal)));
            var b = el("button", "margin-top:8px;padding:8px 14px;border:0;border-radius:8px;background:#7a5a3c;color:#fff;font:inherit;font-weight:600;cursor:pointer", "Ganti sekarang");
            b.type = "button";
            b.addEventListener("click", function () { simpan(ids); location.href = "riwayat.php?ganti=" + encodeURIComponent(x.id_detail); });
            k.appendChild(b);
            box.appendChild(k);
        });
        var nanti = el("button", "width:100%;padding:11px;border:1px solid #d9cfc2;border-radius:8px;background:#fff;font:inherit;cursor:pointer", "Nanti");
        nanti.type = "button";
        function tutup() { simpan(ids); ov.remove(); document.removeEventListener("keydown", esc); }
        function esc(e) { if (e.key === "Escape") tutup(); }
        nanti.addEventListener("click", tutup);
        ov.addEventListener("click", function (e) { if (e.target === ov) tutup(); });
        document.addEventListener("keydown", esc);
        box.appendChild(nanti);
        ov.appendChild(box);
        document.body.appendChild(ov);
    }

    function cek() {
        fetch(new URL("../api/index.php/reservasi?peran=customer", location.href), { credentials: "same-origin", cache: "no-store" })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (j) {
                if (!j || !j.ok) return;
                var tutup = sudah(), lihat = {};
                var daftar = [];
                (j.data || []).forEach(function (r) {
                    if (!r.berhalangan || tutup.indexOf(Number(r.id_detail)) >= 0 || lihat[r.id_reservasi + "|" + r.id_pegawai + "|" + r.jadwal]) return;
                    lihat[r.id_reservasi + "|" + r.id_pegawai + "|" + r.jadwal] = true;
                    daftar.push({ id_detail: Number(r.id_detail), berhalangan: r.berhalangan, pegawai: r.nama_pegawai || "Pegawai", layanan: r.nama_layanan || "", jadwal: r.jadwal });
                });
                if (daftar.length) tampil(daftar);
            })
            .catch(function () {});
    }
    if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", cek); else cek();
})();