<?php
/* =====================================================================
   RESERVIN — PROFIL ADMIN & SALON (admin/profil.php)
   Akun pemilik (tabel user). Data salon ada di Data Salon (salon.php).
   Data dibaca lewat GET /api/profil dan disimpan lewat PUT /api/profil.
   ===================================================================== */

$page_title   = 'Profil';
$current_page = 'profil.php';

require_once __DIR__ . '/includes/init.php';

// Muat kerangka header admin
require_once __DIR__ . '/includes/header.php';
?>

<!-- SAMBUTAN / JUDUL HALAMAN -->
<section class="ad-sapa">
    <h1>Profil</h1>
    <p>Kelola informasi akun pemilik. Data salon diatur di menu Data Salon.</p>
</section>

<form id="formProfil" onsubmit="return simpanProfil(event)">

    <!-- INFORMASI AKUN PEMILIK -->
    <section class="ad-kartu">
        <div class="ad-kartu-head">
            <h2>Informasi Akun</h2>
        </div>
        <p class="ad-sub">Informasi pemilik akun yang digunakan untuk mengelola salon.</p>

        <div class="ad-kepala">
            <div class="ad-ava"><?= e($admin['inisial']) ?></div>
            <div>
                <b id="pNama">Memuat...</b>
                <small id="pPeran"></small>
            </div>
        </div>

        <div class="ad-form-grid">
            <div class="ad-field">
                <label for="namaPemilik">Nama Pemilik</label>
                <input type="text" id="namaPemilik" value="">
            </div>

            <div class="ad-field">
                <label for="telepon">Nomor Telepon</label>
                <input type="text" id="telepon" value="">
            </div>

            <div class="ad-field full">
                <label for="email">Email</label>
                <input type="email" id="email" value="">
            </div>
        </div>
    </section>

    <div class="ad-aksi">
        <button type="button" class="ad-btn kedua" onclick="batal()">Batal</button>
        <button type="submit" class="ad-btn utama">Simpan Perubahan</button>
    </div>

</form>

<?php ob_start(); ?>
<script>
const $ = function (id) { return document.getElementById(id); };
let profilSiap = false;

/* REST: GET /api/profil */
function muatProfil() {
    return fetch(new URL("../api/index.php/profil", location.href), { credentials: "same-origin" })
        .then(function (r) {
            if (r.status === 401) { window.location.href = "../login.php"; throw new Error("401"); }
            return r.json();
        })
        .then(function (j) {
            if (!j.ok) { alert(j.pesan || "Gagal memuat profil."); return; }
            $("pNama").textContent = j.data.nama;
            $("pPeran").textContent = j.data.peran;
            $("namaPemilik").value = j.data.nama;
            $("telepon").value = j.data.telepon;
            $("email").value = j.data.email;
            profilSiap = true;
        })
        .catch(function (e) { if (e.message !== "401") alert("Tidak dapat terhubung ke server."); });
}

function simpanProfil(e) {
    if (e) e.preventDefault();

    if (!profilSiap) {
        alert("Data profil belum selesai dimuat. Tunggu sebentar.");
        return false;
    }

    if ($("namaPemilik").value.trim() === "") {
        alert("Nama pemilik wajib diisi.");
        return false;
    }

    /* REST: PUT /api/profil */
    fetch(new URL("../api/index.php/profil", location.href), {
        method: "PUT", headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ namaPemilik: $("namaPemilik").value, telepon: $("telepon").value, email: $("email").value }),
        credentials: "same-origin"
    })
        .then(function (r) { return r.json(); })
        .then(function (j) {
            if (!j.ok) { alert(j.pesan || "Gagal menyimpan."); return; }
            alert("Perubahan profil berhasil disimpan.");
            /* nama di bagian atas halaman diperbarui tanpa memuat ulang halaman */
            const nm = document.querySelector(".ad-user-info b");
            if (nm) nm.textContent = $("namaPemilik").value.trim();
            const ava = document.querySelector(".ad-ava");
            if (ava) {
                const kata = $("namaPemilik").value.trim().split(/\s+/);
                ava.textContent = ((kata[0] || "")[0] || "").toUpperCase() + ((kata[1] || "")[0] || "").toUpperCase();
            }
            muatProfil();
        })
        .catch(function () { alert("Tidak dapat terhubung ke server."); });

    return false;
}

function batal() {
    muatProfil();
}

muatProfil();
</script>
<?php $extra_js = ob_get_clean(); ?>

<?php
// Muat kerangka footer admin
require_once __DIR__ . '/includes/footer.php';
?>