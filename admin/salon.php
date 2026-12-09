<?php
/* =====================================================================
   RESERVIN — DATA SALON ADMIN (admin/salon.php)
   Informasi salon, jam operasional, dan fasilitas — dari/ke database.
   ===================================================================== */

$page_title   = 'Data Salon';
$current_page = 'salon.php';

require_once __DIR__ . '/includes/init.php';

[$buka, $tutup] = pisah_jam($SALON['jam_operasional'] ?? '');

/* telepon salon: kolom salon.telepon bila ada, kalau tidak pakai no HP akun admin */
$teleponSalon = kolom_ada($pdo, 'salon', 'telepon') && !empty($SALON['telepon']) ? $SALON['telepon'] : ($AKUN['no_hp'] ?? '');

$salon = [
    'nama'      => $SALON['nama_salon'],
    'telepon'   => $teleponSalon,
    'alamat'    => $SALON['alamat'],
    'deskripsi' => $SALON['deskripsi'] ?? '',
    'buka'      => $buka,
    'tutup'     => $tutup,
];

/* foto salon (kolom salon.foto bila ada) */
$adaFoto  = kolom_ada($pdo, 'salon', 'foto');
$fotoSalon = $adaFoto ? trim((string)($SALON['foto'] ?? '')) : '';

/* fasilitas: daftar umum + yang sudah tersimpan (aktif bila ada di tabel fasilitas) */
$q = $pdo->prepare("SELECT nama_fasilitas FROM fasilitas WHERE id_salon = ?");
$q->execute([$ID_SALON]);
$aktif = array_column($q->fetchAll(), 'nama_fasilitas');

$umum = ['AC', 'WiFi', 'Ruang Tunggu', 'Parkir', 'Toilet', 'Ruang Ganti', 'Mushola', 'Minuman', 'TV'];
$semuaNama = $umum;
foreach ($aktif as $n) {
    if (!in_array($n, $semuaNama, true)) $semuaNama[] = $n;
}
$fasilitas = [];
foreach ($semuaNama as $n) {
    $fasilitas[] = [$n, in_array($n, $aktif, true)];
}

// Muat kerangka header admin
require_once __DIR__ . '/includes/header.php';
?>

<!-- SAMBUTAN / JUDUL HALAMAN -->
<section class="ad-sapa">
    <h1>Data Salon</h1>
    <p>Kelola informasi salon Anda.</p>
</section>

<form id="formSalon" onsubmit="return simpan(event)">

    <!-- FOTO SALON -->
    <?php if ($adaFoto): ?>
    <section class="ad-kartu">
        <div class="ad-kartu-head">
            <h2>Foto Salon</h2>
        </div>
        <style>
            .fs-wrap{display:flex;gap:24px;align-items:flex-start;flex-wrap:wrap}
            .fs-prev{width:280px;height:190px;border-radius:14px;border:1px dashed #d8c7b0;background:#f7f1e8 center/cover no-repeat;
                display:flex;align-items:center;justify-content:center;color:#8a7560;font-size:14px;text-align:center;padding:10px}
            .fs-info{flex:1;min-width:220px}
            .fs-info p{margin:0 0 12px;color:#6b5a48;font-size:14px;line-height:1.5}
            .fs-btns{display:flex;gap:10px;flex-wrap:wrap}
            .fs-btns input[type=file]{display:none}
        </style>
        <div class="fs-wrap">
            <div class="fs-prev" id="fsPrev"<?= $fotoSalon !== '' ? ' style="background-image:url(\'../' . e($fotoSalon) . '\');border-style:solid"' : '' ?>>
                <?= $fotoSalon === '' ? 'Belum ada foto' : '' ?>
            </div>
            <div class="fs-info">
                <p>Foto ini tampil di halaman depan dan di daftar salon yang dilihat customer.
                   Format JPG atau PNG, maksimal 2 MB. Foto landscape (melebar) paling bagus.</p>
                <div class="fs-btns">
                    <label class="ad-btn kedua" for="fotoFile" style="cursor:pointer">Pilih Foto</label>
                    <input type="file" id="fotoFile" name="foto" accept="image/jpeg,image/png">
                    <button type="button" class="ad-btn utama" id="fsSimpan" style="display:none">Simpan Foto</button>
                    <button type="button" class="ad-btn kedua" id="fsHapus"<?= $fotoSalon === '' ? ' style="display:none"' : '' ?>>Hapus Foto</button>
                </div>
                <p id="fsNama" style="margin:12px 0 0;font-size:13px"></p>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- INFORMASI DASAR SALON -->
    <section class="ad-kartu">
        <div class="ad-kartu-head">
            <h2>Informasi Salon</h2>
        </div>

        <div class="ad-form-grid">
            <div class="ad-field">
                <label for="nama">Nama Salon</label>
                <input type="text" id="nama" name="nama" value="<?= e($salon['nama']) ?>">
            </div>

            <div class="ad-field">
                <label for="telepon">No. Telepon</label>
                <input type="text" id="telepon" name="telepon" value="<?= e($salon['telepon']) ?>">
            </div>

            <div class="ad-field full">
                <label for="alamat">Alamat Salon</label>
                <textarea id="alamat" name="alamat"><?= e($salon['alamat']) ?></textarea>
            </div>

            <div class="ad-field full">
                <label for="deskripsi">Deskripsi Salon</label>
                <textarea id="deskripsi" name="deskripsi"><?= e($salon['deskripsi']) ?></textarea>
            </div>
        </div>
    </section>

    <!-- JAM OPERASIONAL -->
    <section class="ad-kartu">
        <div class="ad-kartu-head">
            <h2>Jam Operasional</h2>
        </div>

        <div class="ad-jam">
            <div class="ad-field">
                <label for="buka">Jam Buka</label>
                <input type="time" id="buka" name="buka" value="<?= e($salon['buka']) ?>">
            </div>

            <div class="ad-field">
                <label for="tutup">Jam Tutup</label>
                <input type="time" id="tutup" name="tutup" value="<?= e($salon['tutup']) ?>">
            </div>
        </div>
    </section>

    <!-- FASILITAS SALON -->
    <section class="ad-kartu">
        <div class="ad-kartu-head">
            <h2>Fasilitas Salon</h2>
        </div>

        <div class="ad-fas">
            <?php foreach ($fasilitas as $f): ?>
                <label>
                    <input type="checkbox" name="fasilitas[]" value="<?= e($f[0]) ?>"<?= $f[1] ? ' checked' : '' ?>>
                    <span class="ad-kotak"><?= ikon('cek') ?></span>
                    <?= e($f[0]) ?>
                </label>
            <?php endforeach; ?>
        </div>

        <div class="ad-aksi">
            <button type="submit" class="ad-btn utama">Simpan Perubahan</button>
            <button type="button" class="ad-btn kedua" onclick="kembali()">Kembali</button>
        </div>
    </section>

</form>

<?php ob_start(); ?>
<script>
const ID_SALON_API = <?= (int)$ID_SALON ?>;
const fotoFile = document.getElementById("fotoFile");
const fsPrev = document.getElementById("fsPrev");
const fsHapus = document.getElementById("fsHapus");
const fsSimpan = document.getElementById("fsSimpan");
let hapusFoto = false;

if (fotoFile) {
    fotoFile.addEventListener("change", function () {
        const b = fotoFile.files[0];
        if (!b) return;
        if (["image/jpeg", "image/png"].indexOf(b.type) < 0) {
            alert("Foto harus berformat JPG atau PNG."); fotoFile.value = ""; return;
        }
        if (b.size > 2 * 1024 * 1024) {
            alert("Ukuran foto maksimal 2 MB."); fotoFile.value = ""; return;
        }
        hapusFoto = false;
        fsPrev.textContent = "";
        fsPrev.style.borderStyle = "solid";
        fsPrev.style.backgroundImage = "url('" + URL.createObjectURL(b) + "')";
        document.getElementById("fsNama").textContent = "Foto dipilih: " + b.name + " - klik tombol Simpan Foto di bawah ini.";
        fsHapus.style.display = "";
        fsSimpan.style.display = "";
    });
    fsSimpan.addEventListener("click", function () { simpan(); });
    fsHapus.addEventListener("click", function () {
        if (!confirm("Hapus foto salon?")) return;
        fotoFile.value = ""; hapusFoto = true;
        fsPrev.style.backgroundImage = ""; fsPrev.style.borderStyle = "dashed";
        fsPrev.textContent = "Foto akan dihapus saat disimpan";
        fsHapus.style.display = "none";
        fsSimpan.style.display = "";
    });
}
function simpan(e) {
    if (e) e.preventDefault();

    const f = document.getElementById("formSalon");
    if (f.nama.value.trim() === "") { alert("Nama salon belum diisi."); f.nama.focus(); return false; }
    if (f.alamat.value.trim() === "") { alert("Alamat salon belum diisi."); f.alamat.focus(); return false; }
    if (f.buka.value === "" || f.tutup.value === "") { alert("Jam buka dan jam tutup belum diisi."); return false; }
    if (f.tutup.value <= f.buka.value) { alert("Jam tutup harus setelah jam buka."); return false; }

    /* REST: PUT /api/salon/{id}  (JSON biasa; bila ada foto -> multipart + override PUT) */
    const fd = new FormData(f);
    const berkas = fotoFile ? fotoFile.files[0] : null;
    let opsi;
    if (berkas || hapusFoto) {
        const m = new FormData();
        ["nama", "telepon", "alamat", "deskripsi", "buka", "tutup"].forEach(function (k) { m.append(k, fd.get(k) || ""); });
        fd.getAll("fasilitas[]").forEach(function (v) { m.append("fasilitas[]", v); });
        if (berkas) m.append("foto", berkas);
        else m.append("hapus_foto", "1");
        opsi = { method: "POST", headers: { "X-HTTP-Method-Override": "PUT" }, body: m, credentials: "same-origin" };
    } else {
        const data = {
            nama: fd.get("nama"), telepon: fd.get("telepon"), alamat: fd.get("alamat"),
            deskripsi: fd.get("deskripsi"), buka: fd.get("buka"), tutup: fd.get("tutup"),
            fasilitas: fd.getAll("fasilitas[]").concat(fd.getAll("fasilitas"))
        };
        opsi = { method: "PUT", headers: { "Content-Type": "application/json" }, body: JSON.stringify(data), credentials: "same-origin" };
    }
    fetch("../api/index.php/salon/" + ID_SALON_API, opsi)
        .then(function (r) { return r.json(); })
        .then(function (j) {
            if (j.ok) {
                alert(berkas ? "Data dan foto salon berhasil disimpan." : "Data salon berhasil disimpan.");
                if (berkas || hapusFoto) location.reload();
            } else {
                alert(j.pesan || "Gagal menyimpan.");
            }
        })
        .catch(function () { alert("Tidak dapat terhubung ke server."); });

    return false;
}

function kembali() {
    window.location.href = "dashboard.php";
}
</script>
<?php $extra_js = ob_get_clean(); ?>

<?php
// Muat kerangka footer admin
require_once __DIR__ . '/includes/footer.php';
?>