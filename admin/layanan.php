<?php
/* =====================================================================
   RESERVIN — LAYANAN SALON ADMIN (admin/layanan.php)
   Daftar & pengelolaan layanan salon dari database, termasuk Kelola Warna
   (layanan pewarnaan) dan Kelola Model (layanan potong rambut).
   ===================================================================== */

$page_title   = 'Layanan Salon';
$current_page = 'layanan.php';

require_once __DIR__ . '/includes/init.php';

/* ===== LAYANAN SALON INI ===== */
$q = $pdo->prepare("SELECT * FROM layanan WHERE id_salon = ? ORDER BY id_layanan");
$q->execute([$ID_SALON]);
$layananDb = $q->fetchAll();

/* [nama, harga, durasi (menit), keterangan, id] */
$layanan = [];
$warnaMap = [];
$modelMap = [];
foreach ($layananDb as $l) {
    $id = (int)$l['id_layanan'];
    $layanan[] = [$l['nama_layanan'], (int)$l['harga'], (int)($l['durasi_menit'] ?? 60), $l['deskripsi'] ?? '', $id];

    $w = $pdo->prepare("SELECT nama_warna, kode_hex, tersedia FROM warna_rambut WHERE id_layanan = ? ORDER BY id_warna");
    $w->execute([$id]);
    $warnaMap[$id] = array_map(function ($r) {
        return ['nama' => $r['nama_warna'], 'hex' => $r['kode_hex'] ?: '#999999', 'tersedia' => (bool)$r['tersedia']];
    }, $w->fetchAll());

    $m = $pdo->prepare("SELECT nama_model, gambar, tersedia FROM model_rambut WHERE id_layanan = ? ORDER BY id_model");
    $m->execute([$id]);
    $modelMap[$id] = array_map(function ($r) {
        $path = (string)$r['gambar'];
        return ['nama' => $r['nama_model'], 'path' => $path, 'gambar' => $path !== '' ? '../' . ltrim($path, '/') : '', 'tersedia' => (bool)$r['tersedia']];
    }, $m->fetchAll());
}

// Muat kerangka header admin
require_once __DIR__ . '/includes/header.php';
?>

<!-- KEPALA HALAMAN & TOMBOL TAMBAH -->
<div class="ad-sapa-baris">
    <section class="ad-sapa">
        <h1>Layanan Salon</h1>
        <p>Kelola layanan yang tersedia di salon Anda.</p>
    </section>

    <button type="button" class="ad-btn utama" id="btnTambah">
        <?= ikon('plus') ?> Tambah Layanan
    </button>
</div>

<!-- DAFTAR LAYANAN -->
<section class="ad-kartu">
    <div class="ad-kartu-head">
        <h2>Daftar Layanan</h2>
        <span class="ad-jumlah"><?= count($layanan) ?> layanan</span>
    </div>

    <div class="ad-tabel-box">
        <table class="ad-tabel">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Nama Layanan</th>
                    <th>Harga</th>
                    <th>Durasi</th>
                    <th>Keterangan</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$layanan): ?>
                    <tr><td colspan="6" style="text-align:center;color:var(--muted);padding:26px 0">Belum ada layanan. Klik Tambah Layanan untuk menambahkan.</td></tr>
                <?php endif; ?>
                <?php foreach ($layanan as $i => $l): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td class="nama"><?= e($l[0]) ?></td>
                        <td class="harga"><?= e(rupiah($l[1])) ?></td>
                        <td class="durasi"><?= (int)$l[2] ?> menit</td>
                        <td class="ket"><?= e($l[3]) ?></td>
                        <td>
                            <div class="ad-aksi-sel">
                                <button type="button" class="ad-mini btn-edit"
                                    data-id="<?= (int)$l[4] ?>"
                                    data-nama="<?= e($l[0]) ?>"
                                    data-harga="<?= (int)$l[1] ?>"
                                    data-durasi="<?= (int)$l[2] ?>"
                                    data-ket="<?= e($l[3]) ?>">
                                    <?= ikon('edit') ?> Edit
                                </button>
                                <button type="button" class="ad-mini bahaya btn-hapus" data-id="<?= (int)$l[4] ?>" data-nama="<?= e($l[0]) ?>">
                                    <?= ikon('hapus') ?> Hapus
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<!-- MODAL TAMBAH / EDIT LAYANAN -->
<?php require __DIR__ . '/modals/modal_layanan.php'; ?>

<?php ob_start(); ?>
<style>
/* ===== PANEL KELOLA WARNA (di dalam modal layanan) ===== */
.ad-warna {
    display: none;
    margin-top: 6px;
    padding-top: 20px;
    border-top: 1px solid var(--line);
}
.ad-warna.show {
    display: block;
    animation: cmFadeUp .3s cubic-bezier(0.16, 1, 0.3, 1) both;
}
.ad-warna-head h3 {
    margin: 0;
    font-family: var(--serif);
    font-size: 21px;
    font-weight: 600;
    letter-spacing: .02em;
}
.ad-warna-head p {
    margin: 4px 0 14px;
    font-size: 13.5px;
    color: var(--muted);
}
.ad-warna-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
    margin-bottom: 18px;
}
.ad-warna-row {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 10px 14px;
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 10px;
    transition: background-color .18s ease, opacity .18s ease;
}
.ad-warna-row.off { background: #faf6f0; }
.ad-warna-row.off .ad-warna-sw,
.ad-warna-row.off .ad-warna-nama { opacity: .55; }
.ad-warna-sw {
    width: 26px;
    height: 26px;
    border-radius: 6px;
    flex: none;
    box-shadow: inset 0 0 0 1px rgba(0, 0, 0, .12);
}
.ad-warna-nama {
    flex: 1;
    min-width: 0;
    font-size: 15px;
    font-weight: 500;
    overflow-wrap: anywhere;
}
.ad-warna-st {
    font-size: 12.5px;
    color: var(--muted);
    white-space: nowrap;
}
.ad-warna-row:not(.off) .ad-warna-st { color: var(--ok-ink); }

/* Toggle tersedia */
.ad-switch {
    position: relative;
    width: 42px;
    height: 24px;
    flex: none;
    cursor: pointer;
}
.ad-switch input {
    position: absolute;
    opacity: 0;
    inset: 0;
    width: 100%;
    height: 100%;
    margin: 0;
    cursor: pointer;
}
.ad-switch .sl {
    position: absolute;
    inset: 0;
    background: #d5c8be;
    border-radius: 999px;
    transition: background-color .2s ease;
    pointer-events: none;
}
.ad-switch .sl::after {
    content: "";
    position: absolute;
    top: 3px;
    left: 3px;
    width: 18px;
    height: 18px;
    background: #fff;
    border-radius: 50%;
    box-shadow: 0 1px 3px rgba(0, 0, 0, .25);
    transition: transform .2s cubic-bezier(0.34, 1.56, 0.64, 1);
}
.ad-switch input:checked + .sl { background: var(--tan); }
.ad-switch input:checked + .sl::after { transform: translateX(18px); }
.ad-switch input:focus-visible + .sl {
    outline: 2px solid var(--tan);
    outline-offset: 2px;
}

.ad-warna-hapus {
    width: 32px;
    height: 32px;
    padding: 0;
    flex: none;
    display: grid;
    place-items: center;
    background: transparent;
    border: 0;
    border-radius: 8px;
    color: var(--bad-ink);
    cursor: pointer;
    transition: background-color .18s ease, transform .16s ease;
}
.ad-warna-hapus:hover { background: var(--bad-bg); }
.ad-warna-hapus:active { transform: scale(0.9); }
.ad-warna-hapus svg { width: 18px; height: 18px; }

.ad-warna-kosong {
    padding: 16px;
    text-align: center;
    font-size: 13.5px;
    color: var(--muted);
    border: 1px dashed var(--line);
    border-radius: 10px;
}

/* Tambah warna baru */
.ad-warna-tambah {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto auto;
    align-items: end;
    gap: 12px;
    padding: 14px;
    background: #faf6f0;
    border: 1px solid var(--line);
    border-radius: 10px;
}
.ad-warna-tambah .ad-field { margin: 0; }
.ad-warna-tambah input[type="color"] {
    width: 64px;
    height: 46px;
    padding: 4px;
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 10px;
    cursor: pointer;
}
.ad-warna-tambah .ad-btn { height: 46px; }
.ad-warna-catatan {
    margin: 12px 0 0;
    font-size: 12.5px;
    color: var(--muted);
}
/* ===== KELOLA MODEL (memakai gaya baris yang sama dengan Kelola Warna) ===== */
.ad-model-th {
    width: 44px;
    height: 56px;
    flex: none;
    object-fit: cover;
    object-position: top;
    border-radius: 6px;
    background: #f1e8dc;
    box-shadow: inset 0 0 0 1px rgba(0, 0, 0, .12);
}
.ad-warna-row.off .ad-model-th { opacity: .55; }
.ad-model-tambah {
    display: grid;
    grid-template-columns: minmax(0, 1fr) auto;
    align-items: end;
    gap: 12px;
    padding: 14px;
    background: #faf6f0;
    border: 1px solid var(--line);
    border-radius: 10px;
}
.ad-model-tambah .ad-field { margin: 0; }
.ad-model-tambah .ad-field:first-child { grid-column: 1 / -1; }
.ad-model-tambah input[type="file"] {
    width: 100%;
    padding: 10px;
    background: #fff;
    border: 1px solid var(--line);
    border-radius: 10px;
    font-family: inherit;
    font-size: 13.5px;
}
.ad-model-tambah .ad-btn { height: 46px; }
.ad-model-pratinjau {
    display: none;
    width: 46px;
    height: 58px;
    object-fit: cover;
    object-position: top;
    border-radius: 6px;
    border: 1px solid var(--line);
}
@media (max-width: 520px) {
    .ad-warna-tambah { grid-template-columns: 1fr 1fr; }
    .ad-warna-tambah .ad-field:first-child { grid-column: 1 / -1; }
}
</style>
<script>
(function () {
    const modal = document.getElementById("modal");

    /* ===== DATA DARI DATABASE: warna & model per layanan ===== */
    const WARNA_MAP = <?= json_encode((object)$warnaMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const MODEL_MAP = <?= json_encode((object)$modelMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const MAX_GAMBAR = 2 * 1024 * 1024; // 2 MB

    let idAktif    = 0;     // 0 = layanan baru
    let warnaKerja = [];
    let modelKerja = [];
    let fileModel  = null;  // file gambar yang baru dipilih (diunggah saat Simpan)

    const panelModel = document.getElementById("panelModel");
    const listModel  = document.getElementById("listModel");
    const modelNama  = document.getElementById("modelNama");
    const modelFile  = document.getElementById("modelFile");
    const modelThumb = document.getElementById("modelPratinjau");

    const panelWarna = document.getElementById("panelWarna");
    const listWarna  = document.getElementById("listWarna");
    const inputNama  = document.getElementById("nama");
    const warnaNama  = document.getElementById("warnaNama");
    const warnaHex   = document.getElementById("warnaHex");

    const IKON_HAPUS = "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"1.8\" stroke-linecap=\"round\" stroke-linejoin=\"round\" aria-hidden=\"true\"><path d=\"M4 7h16M10 11v6M14 11v6M6 7l1 12a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2l1-12M9 7V4h6v3\"/></svg>";

    function salin(a) {
        return JSON.parse(JSON.stringify(a));
    }

    function el(tag, cls, teks) {
        const e = document.createElement(tag);
        if (cls) e.className = cls;
        if (teks !== undefined) e.textContent = teks;
        return e;
    }

    /* Panel Kelola Warna hanya untuk layanan pewarnaan */
    function layananPewarnaan(nama) {
        return /color|warna/i.test(nama);
    }

    /* Panel Kelola Model hanya untuk layanan potong rambut */
    function layananPotong(nama) {
        return /potong|model|gaya/i.test(nama);
    }

    function aturPanel() {
        panelWarna.classList.toggle("show", layananPewarnaan(inputNama.value));
        panelModel.classList.toggle("show", layananPotong(inputNama.value));
    }

    function renderWarna() {
        listWarna.innerHTML = "";

        if (warnaKerja.length === 0) {
            listWarna.appendChild(el("div", "ad-warna-kosong", "Belum ada warna. Tambahkan warna pertama di bawah."));
            return;
        }

        warnaKerja.forEach(function (w, i) {
            const row = el("div", "ad-warna-row" + (w.tersedia ? "" : " off"));

            const sw = el("span", "ad-warna-sw");
            sw.style.background = w.hex;
            row.appendChild(sw);

            row.appendChild(el("span", "ad-warna-nama", w.nama));
            row.appendChild(el("span", "ad-warna-st", w.tersedia ? "Tersedia" : "Nonaktif"));

            const tg = el("label", "ad-switch");
            tg.title = w.tersedia ? "Nonaktifkan warna" : "Aktifkan warna";
            const cb = document.createElement("input");
            cb.type = "checkbox";
            cb.checked = w.tersedia;
            cb.setAttribute("aria-label", "Warna " + w.nama + " tersedia");
            cb.onchange = function () {
                w.tersedia = cb.checked;
                renderWarna();
            };
            tg.appendChild(cb);
            tg.appendChild(el("span", "sl"));
            row.appendChild(tg);

            const del = el("button", "ad-warna-hapus");
            del.type = "button";
            del.setAttribute("aria-label", "Hapus warna " + w.nama);
            del.innerHTML = IKON_HAPUS;
            del.onclick = function () {
                if (confirm("Hapus warna " + w.nama + "?")) {
                    warnaKerja.splice(i, 1);
                    renderWarna();
                }
            };
            row.appendChild(del);

            listWarna.appendChild(row);
        });
    }

    function tambahWarna() {
        const nama = warnaNama.value.trim();

        if (nama === "") {
            alert("Nama warna belum diisi.");
            warnaNama.focus();
            return;
        }

        const ganda = warnaKerja.some(function (w) {
            return w.nama.toLowerCase() === nama.toLowerCase();
        });
        if (ganda) {
            alert("Warna " + nama + " sudah ada di daftar.");
            return;
        }

        warnaKerja.push({ nama: nama, hex: warnaHex.value, tersedia: true });
        warnaNama.value = "";
        renderWarna();
    }

    /* ===== KELOLA MODEL POTONGAN ===== */
    function renderModel() {
        listModel.innerHTML = "";

        if (modelKerja.length === 0) {
            listModel.appendChild(el("div", "ad-warna-kosong", "Belum ada model. Tambahkan model pertama di bawah."));
            return;
        }

        modelKerja.forEach(function (m, i) {
            const row = el("div", "ad-warna-row" + (m.tersedia ? "" : " off"));

            const img = document.createElement("img");
            img.className = "ad-model-th";
            img.src = m.gambar;
            img.alt = m.nama;
            row.appendChild(img);

            row.appendChild(el("span", "ad-warna-nama", m.nama));
            row.appendChild(el("span", "ad-warna-st", m.tersedia ? "Tersedia" : "Nonaktif"));

            const tg = el("label", "ad-switch");
            tg.title = m.tersedia ? "Nonaktifkan model" : "Aktifkan model";
            const cb = document.createElement("input");
            cb.type = "checkbox";
            cb.checked = m.tersedia;
            cb.setAttribute("aria-label", "Model " + m.nama + " tersedia");
            cb.onchange = function () {
                m.tersedia = cb.checked;
                renderModel();
            };
            tg.appendChild(cb);
            tg.appendChild(el("span", "sl"));
            row.appendChild(tg);

            const del = el("button", "ad-warna-hapus");
            del.type = "button";
            del.setAttribute("aria-label", "Hapus model " + m.nama);
            del.innerHTML = IKON_HAPUS;
            del.onclick = function () {
                if (confirm("Hapus model " + m.nama + "?")) {
                    modelKerja.splice(i, 1);
                    renderModel();
                }
            };
            row.appendChild(del);

            listModel.appendChild(row);
        });
    }

    function resetFormModel() {
        modelNama.value = "";
        modelFile.value = "";
        fileModel = null;
        modelThumb.style.display = "none";
        modelThumb.removeAttribute("src");
    }

    function tambahModel() {
        const nama = modelNama.value.trim();

        if (nama === "") {
            alert("Nama model belum diisi.");
            modelNama.focus();
            return;
        }

        const ganda = modelKerja.some(function (m) {
            return m.nama.toLowerCase() === nama.toLowerCase();
        });
        if (ganda) {
            alert("Model " + nama + " sudah ada di daftar.");
            return;
        }

        if (!fileModel) {
            alert("Pilih gambar contoh untuk model " + nama + ".");
            return;
        }

        modelKerja.push({
            nama: nama,
            gambar: URL.createObjectURL(fileModel),
            path: "",
            tersedia: true,
            file: fileModel
        });
        resetFormModel();
        renderModel();
    }

    modelFile.addEventListener("change", function () {
        const f = modelFile.files[0];
        if (!f) { fileModel = null; modelThumb.style.display = "none"; return; }

        if (f.type !== "image/jpeg" && f.type !== "image/png") {
            alert("File harus berupa gambar (JPG atau PNG).");
            resetFormModel();
            return;
        }
        if (f.size > MAX_GAMBAR) {
            alert("Ukuran gambar maksimal 2 MB.");
            resetFormModel();
            return;
        }

        fileModel = f;
        modelThumb.src = URL.createObjectURL(f);
        modelThumb.style.display = "block";
    });

    document.getElementById("btnTambahModel").addEventListener("click", tambahModel);
    modelNama.addEventListener("keydown", function (e) {
        if (e.key === "Enter") {
            e.preventDefault();
            tambahModel();
        }
    });

    document.getElementById("btnTambahWarna").addEventListener("click", tambahWarna);
    warnaNama.addEventListener("keydown", function (e) {
        if (e.key === "Enter") {
            e.preventDefault();
            tambahWarna();
        }
    });
    inputNama.addEventListener("input", aturPanel);

    /* ===== MODAL LAYANAN ===== */
    function buka(judul, id, nama, harga, durasi, ket) {
        idAktif = id;
        document.getElementById("modalTitle").textContent = judul;
        inputNama.value = nama;
        document.getElementById("harga").value = harga;
        document.getElementById("durasi").value = durasi;
        document.getElementById("keterangan").value = ket;

        // Mulai dari data yang tersimpan di database (perubahan yang dibatalkan dibuang)
        warnaKerja = salin(WARNA_MAP[id] || []);
        modelKerja = salin(MODEL_MAP[id] || []);
        warnaNama.value = "";
        resetFormModel();
        aturPanel();
        renderWarna();
        renderModel();

        modal.classList.add("show");
        inputNama.focus();
    }

    function tutup() {
        modal.classList.remove("show");
    }

    document.getElementById("btnTambah").addEventListener("click", function () {
        buka("Tambah Layanan", 0, "", "", "", "");
    });

    document.querySelectorAll(".btn-edit").forEach(function (b) {
        b.addEventListener("click", function () {
            buka("Edit Layanan", parseInt(b.dataset.id, 10), b.dataset.nama, b.dataset.harga, b.dataset.durasi, b.dataset.ket);
        });
    });

    document.querySelectorAll(".btn-hapus").forEach(function (b) {
        b.addEventListener("click", function () {
            if (!confirm("Hapus layanan " + b.dataset.nama + "?")) return;

            /* REST: DELETE /api/layanan/{id} */
            fetch("../api/index.php/layanan/" + encodeURIComponent(b.dataset.id), { method: "DELETE", credentials: "same-origin" })
                .then(function (r) { return r.json(); })
                .then(function (j) {
                    if (!j.ok) { alert(j.pesan || "Gagal menghapus."); return; }
                    alert("Layanan " + b.dataset.nama + " berhasil dihapus.");
                    location.reload();
                })
                .catch(function () { alert("Tidak dapat terhubung ke server."); });
        });
    });

    document.getElementById("btnSimpan").addEventListener("click", function () {
        const nama = inputNama.value.trim();
        const harga = document.getElementById("harga").value;
        const durasi = document.getElementById("durasi").value;

        if (nama === "") { alert("Nama layanan belum diisi."); return; }
        if (harga === "" || Number(harga) < 0) { alert("Harga belum diisi dengan benar."); return; }
        if (durasi === "" || Number(durasi) <= 0) { alert("Durasi (menit) belum diisi dengan benar."); return; }

        const f = new FormData();
        f.append("nama", nama);
        f.append("harga", String(harga).replace(/\D/g, ""));
        f.append("durasi", String(durasi).replace(/\D/g, ""));
        f.append("ket", document.getElementById("keterangan").value);

        if (panelWarna.classList.contains("show")) {
            f.append("warna", JSON.stringify(warnaKerja));
        }
        if (panelModel.classList.contains("show")) {
            const daftar = modelKerja.map(function (m, i) {
                const baris = { nama: m.nama, path: m.path || "", tersedia: m.tersedia, file: null };
                if (m.file) {
                    baris.file = "model_file_" + i;
                    f.append("model_file_" + i, m.file);
                }
                return baris;
            });
            f.append("model", JSON.stringify(daftar));
        }

        /* REST: POST /api/layanan (baru) atau PUT /api/layanan/{id} (edit; multipart dikirim lewat POST + header override) */
        fetch("../api/index.php/layanan" + (idAktif ? "/" + idAktif : ""), {
            method: "POST", body: f, credentials: "same-origin",
            headers: idAktif ? { "X-HTTP-Method-Override": "PUT" } : {}
        })
            .then(function (r) { return r.json(); })
            .then(function (j) {
                if (!j.ok) { alert(j.pesan || "Gagal menyimpan."); return; }
                alert("Data layanan berhasil disimpan.");
                tutup();
                location.reload();
            })
            .catch(function () { alert("Tidak dapat terhubung ke server."); });
    });

    document.getElementById("btnBatal").addEventListener("click", tutup);
    document.getElementById("btnX").addEventListener("click", tutup);

    modal.addEventListener("click", function (e) {
        if (e.target === modal) tutup();
    });

    document.addEventListener("keydown", function (e) {
        if (e.key === "Escape" && modal.classList.contains("show")) tutup();
    });
})();
</script>
<?php $extra_js = ob_get_clean(); ?>

<?php
// Muat kerangka footer admin
require_once __DIR__ . '/includes/footer.php';
?>