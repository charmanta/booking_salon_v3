<?php
/* =====================================================================
   RESERVIN — DATA PEGAWAI ADMIN (admin/pegawai.php)
   Daftar & pengelolaan pegawai salon (akun login, data diri, kehadiran).
   Data dibaca lewat GET /api/pegawai?lengkap=1 (salon admin yang login);
   tambah/ubah/hapus lewat POST, PUT, DELETE /api/pegawai.
   ===================================================================== */

$page_title   = 'Pegawai Salon';
$current_page = 'pegawai.php';

require_once __DIR__ . '/includes/init.php';

/* ikon SVG dari PHP dipakai ulang oleh JavaScript */
$daftarIkon = ['edit' => ikon('edit'), 'hapus' => ikon('hapus')];

// Muat kerangka header admin
require_once __DIR__ . '/includes/header.php';
?>

<!-- KEPALA HALAMAN & TOMBOL TAMBAH -->
<div class="ad-sapa-baris">
    <section class="ad-sapa">
        <h1>Data Pegawai</h1>
        <p>Kelola data pegawai yang bekerja di salon Anda.</p>
    </section>

    <button type="button" class="ad-btn utama" id="btnTambah">
        <?= ikon('plus') ?> Tambah Pegawai
    </button>
</div>

<!-- DAFTAR PEGAWAI -->
<section class="ad-kartu">
    <div class="ad-kartu-head">
        <h2>Daftar Pegawai</h2>
        <span class="ad-jumlah" id="ringkas">memuat...</span>
    </div>

    <p class="ad-tip">Status masuk atau tidak masuk diisi oleh pegawai sendiri. Admin hanya dapat melihatnya. Jadwal kerja diatur di halaman Jadwal.</p>

    <div class="ad-tabel-box">
        <table class="ad-tabel">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Pegawai</th>
                    <th>No. HP</th>
                    <th>Jabatan</th>
                    <th>Specialist</th>
                    <th>Jadwal Masuk</th>
                    <th>Kehadiran Hari Ini</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody id="isiPegawai">
                <tr><td colspan="9" style="text-align:center;color:var(--muted);padding:26px 0">Memuat pegawai...</td></tr>
            </tbody>
        </table>
    </div>
</section>

<!-- MODAL TAMBAH / EDIT PEGAWAI -->
<?php require __DIR__ . '/modals/modal_pegawai.php'; ?>

<?php ob_start(); ?>
<script>
const $ = function (id) { return document.getElementById(id); };
const IKON = <?= json_encode($daftarIkon, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

(function () {
    const modal = $("modal");
    const idField = ["f_nama", "f_username", "f_password", "f_nik", "f_keahlian", "f_hp", "f_email", "f_alamat"];
    let modeEdit = false;
    let idEdit = 0;

    /* ===== REST: GET /api/pegawai?lengkap=1 ===== */
    const isi = $("isiPegawai");
    let terakhir = "";

    function el(tag, kelas, teks) {
        const x = document.createElement(tag);
        if (kelas) x.className = kelas;
        if (teks !== undefined) x.textContent = teks;
        return x;
    }

    function pesanTabel(teks) {
        isi.innerHTML = "";
        const tr = el("tr");
        const td = el("td", "", teks);
        td.colSpan = 9;
        td.style.cssText = "text-align:center;color:var(--muted);padding:26px 0";
        tr.appendChild(td);
        isi.appendChild(tr);
    }

    function render(j) {
        const masuk = j.pegawai.filter(function (p) { return p.hadir; }).length;
        $("ringkas").textContent = masuk + " masuk · " + (j.pegawai.length - masuk) + " tidak masuk";

        if (j.pegawai.length === 0) {
            pesanTabel("Belum ada pegawai. Klik Tambah Pegawai untuk menambahkan.");
            return;
        }
        isi.innerHTML = "";

        j.pegawai.forEach(function (p, i) {
            const tr = el("tr", "baris");
            tr.appendChild(el("td", "", String(i + 1)));
            tr.appendChild(el("td", "nama", p.nama));
            tr.appendChild(el("td", "nowrap", p.hp));
            tr.appendChild(el("td", "", p.jabatan));
            tr.appendChild(el("td", "nowrap", p.keahlian));

            const tdJ = el("td", "ad-jadwal");
            tdJ.appendChild(el("b", "", p.ringkas_hari));
            tdJ.appendChild(document.createTextNode(" "));
            tdJ.appendChild(el("small", p.kerja_hari_ini ? "hari-ini" : "", p.masuk + " – " + p.pulang + (p.kerja_hari_ini ? " · jadwal hari ini" : "")));
            tr.appendChild(tdJ);

            const tdH = el("td");
            const hadir = el("div", "ad-hadir" + (p.hadir ? "" : " off"));
            const labelSt = { izin: "Izin", sakit: "Sakit", alpa: "Alpa" };
            hadir.appendChild(el("span", "ad-hadir-teks", p.hadir ? "Masuk" : (labelSt[p.status] || "Tidak masuk")));
            if (p.waktu_hadir) {
                hadir.appendChild(document.createTextNode(" "));
                hadir.appendChild(el("small", "", "Dicatat pukul " + p.waktu_hadir));
            }
            tdH.appendChild(hadir);
            if (!p.hadir) {   /* admin bisa menandai izin / sakit / alpa */
                const pil = el("select", "ad-mini");
                pil.title = "Tandai status hari ini";
                [["", "Tandai…"], ["izin", "Izin"], ["sakit", "Sakit"], ["alpa", "Alpa"], ["hapus", "Kosongkan"]].forEach(function (o) {
                    const op = el("option", "", o[1]); op.value = o[0]; pil.appendChild(op);
                });
                pil.value = "";
                pil.addEventListener("change", function () {
                    if (!pil.value) return;
                    fetch(new URL("../api/index.php/presensi/" + p.id, location.href), {
                        method: "PUT", credentials: "same-origin",
                        headers: { "Content-Type": "application/json" },
                        body: JSON.stringify({ status: pil.value })
                    }).then(function (r) { return r.json(); })
                      .then(function (j) {
                          if (!j.ok) { alert(j.pesan || "Gagal menandai."); pil.value = ""; return; }
                          terakhir = ""; muat();
                      })
                      .catch(function () { alert("Tidak dapat terhubung ke server."); pil.value = ""; });
                });
                tdH.appendChild(pil);
            }
            tr.appendChild(tdH);

            const tdS = el("td");
            const pilS = el("button", "ad-pil " + (p.aktif ? "ok" : "off"), p.aktif ? "Aktif" : "Nonaktif");
            pilS.type = "button";
            pilS.style.cursor = "pointer";
            pilS.title = "Klik untuk mengubah status";
            pilS.addEventListener("click", function () {
                const baru = p.aktif ? "nonaktif" : "aktif";
                if (!confirm("Ubah status " + p.nama + " menjadi " + (baru === "aktif" ? "Aktif" : "Nonaktif") + "?")) return;
                fetch(new URL("../api/index.php/pegawai/" + p.id, location.href), {
                    method: "PUT", credentials: "same-origin",
                    headers: { "Content-Type": "application/json" },
                    body: JSON.stringify({ status: baru })
                }).then(function (r) { return r.json(); })
                  .then(function (j) {
                      if (!j.ok) { alert(j.pesan || "Gagal mengubah status."); return; }
                      terakhir = ""; muat();
                  })
                  .catch(function () { alert("Tidak dapat terhubung ke server."); });
            });
            tdS.appendChild(pilS);
            tr.appendChild(tdS);

            const tdA = el("td");
            const aksi = el("div", "ad-aksi-sel");

            const be = el("button", "ad-mini btn-edit");
            be.type = "button";
            be.innerHTML = IKON.edit + " Edit";   // SVG dari server, bukan input pengguna
            be.addEventListener("click", function () { buka(true, p); });

            const bh = el("button", "ad-mini bahaya btn-hapus");
            bh.type = "button";
            bh.innerHTML = IKON.hapus + " Hapus";
            bh.addEventListener("click", function () {
                if (!confirm("Apakah Anda yakin ingin menghapus pegawai " + p.nama + "?")) return;
                kirim("DELETE", p.id, null, "Data " + p.nama + " berhasil dihapus.").then(function (ok) {
                    if (ok) { terakhir = ""; muat(); }
                });
            });

            aksi.appendChild(be);
            aksi.appendChild(bh);
            tdA.appendChild(aksi);
            tr.appendChild(tdA);
            isi.appendChild(tr);
        });
    }

    function muat() {
        /* saat pop-up terbuka, jangan ganti data di bawahnya */
        if (modal.classList.contains("show")) return;
        fetch(new URL("../api/index.php/pegawai?lengkap=1", location.href), { credentials: "same-origin" })
            .then(function (r) {
                if (r.status === 401) { window.location.href = "../login.php"; throw new Error("401"); }
                return r.json();
            })
            .then(function (j) {
                if (!j.ok) { pesanTabel(j.pesan || "Gagal memuat pegawai."); return; }
                const sidik = JSON.stringify(j);
                if (sidik === terakhir) return;      // tidak ada perubahan: tampilan dibiarkan
                terakhir = sidik;
                render(j);
            })
            .catch(function (e) { if (e.message !== "401" && terakhir === "") pesanTabel("Tidak dapat terhubung ke server."); });
    }

    function aturLihat(tampil) {
        $("f_password").type = tampil ? "text" : "password";
        $("f_lihat").setAttribute("aria-label", tampil ? "Sembunyikan password" : "Tampilkan password");
    }

    function buka(edit, d) {
        modeEdit = edit;
        d = d || {};
        idEdit = edit ? parseInt(d.id, 10) : 0;

        $("modalTitle").textContent = edit ? "Edit Pegawai" : "Tambah Pegawai";
        $("f_nama").value = d.nama || "";
        $("f_username").value = d.username || "";
        $("f_password").value = "";
        $("f_nik").value = d.nik || "";
        $("f_keahlian").value = d.keahlian || "";
        $("f_hp").value = d.hp || "";
        $("f_email").value = d.email || "";
        $("f_alamat").value = d.alamat || "";

        $("f_password").placeholder = edit ? "Isi jika ingin mengubah" : "Minimal 6 karakter";
        $("f_bantuPass").hidden = !edit;
        aturLihat(false);

        modal.classList.add("show");
        $("f_nama").focus();
    }

    function tutup() {
        modal.classList.remove("show");
        idField.forEach(function (id) { $(id).value = ""; });
        aturLihat(false);
        terakhir = "";
    }

    /* REST: POST /api/pegawai, PUT /api/pegawai/{id}, DELETE /api/pegawai/{id} */
    function kirim(metode, id, data, pesanSukses) {
        const opsi = { method: metode, credentials: "same-origin" };
        if (data) { opsi.headers = { "Content-Type": "application/json" }; opsi.body = JSON.stringify(data); }
        return fetch(new URL("../api/index.php/pegawai" + (id ? "/" + id : ""), location.href), opsi)
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) { alert(j.pesan || "Gagal menyimpan."); return false; }
                alert(pesanSukses);
                return true;
            })
            .catch(function () { alert("Tidak dapat terhubung ke server."); return false; });
    }

    $("btnTambah").addEventListener("click", function () { buka(false); });

    $("f_lihat").addEventListener("click", function () {
        aturLihat($("f_password").type === "password");
    });

    ["f_nik", "f_hp"].forEach(function (id) {
        $(id).addEventListener("input", function () {
            this.value = this.value.replace(/\D/g, "");
        });
    });

    $("f_username").addEventListener("input", function () {
        this.value = this.value.toLowerCase().replace(/\s/g, "");
    });

    $("btnSimpan").addEventListener("click", function () {
        const nama = $("f_nama").value.trim();
        const user = $("f_username").value.trim();
        const pass = $("f_password").value;
        const nik = $("f_nik").value.trim();
        const ahli = $("f_keahlian").value.trim();
        const hp = $("f_hp").value.trim();
        const email = $("f_email").value.trim();
        const alamat = $("f_alamat").value.trim();

        if (nama === "") { alert("Nama lengkap belum diisi."); $("f_nama").focus(); return; }
        if (user.length < 4) { alert("Username minimal 4 karakter."); $("f_username").focus(); return; }
        if (!/^[a-z0-9._-]+$/.test(user)) { alert("Username hanya boleh huruf, angka, titik, garis bawah, dan strip."); $("f_username").focus(); return; }
        if (!modeEdit && pass === "") { alert("Password belum diisi."); $("f_password").focus(); return; }
        if (pass !== "" && pass.length < 6) { alert("Password minimal 6 karakter."); $("f_password").focus(); return; }
        if (!/^\d{16}$/.test(nik)) { alert("NIK harus 16 digit angka."); $("f_nik").focus(); return; }
        if (ahli === "") { alert("Specialist belum diisi."); $("f_keahlian").focus(); return; }
        if (!/^\d{9,15}$/.test(hp)) { alert("Nomor HP tidak valid (9 sampai 15 digit)."); $("f_hp").focus(); return; }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) { alert("Format email tidak valid."); $("f_email").focus(); return; }
        if (alamat === "") { alert("Alamat belum diisi."); $("f_alamat").focus(); return; }

        const data = { nama: nama, username: user, password: pass, nik: nik, keahlian: ahli, hp: hp, email: email, alamat: alamat };

        kirim(modeEdit ? "PUT" : "POST", modeEdit ? idEdit : 0, data, modeEdit
            ? "Data pegawai " + nama + " berhasil disimpan."
            : "Pegawai " + nama + " berhasil ditambahkan.\nUsername: " + user
        ).then(function (ok) {
            if (ok) { tutup(); terakhir = ""; muat(); }
        });
    });

    $("btnBatal").addEventListener("click", tutup);
    $("btnX").addEventListener("click", tutup);

    modal.addEventListener("click", function (e) {
        if (e.target === modal) tutup();
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && modal.classList.contains("show")) tutup();
    });

    /* mulai: ambil daftar dari API, lalu perbarui tiap 5 detik (presensi pegawai terlihat tanpa F5) */
    muat();
    setInterval(muat, 5000);
})();
</script>
<?php $extra_js = ob_get_clean(); ?>

<?php
// Muat kerangka footer admin
require_once __DIR__ . '/includes/footer.php';
?>