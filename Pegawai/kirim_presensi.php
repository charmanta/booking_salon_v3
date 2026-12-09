<?php
/* =====================================================================
   RESERVIN — KIRIM PRESENSI (pegawai/kirim_presensi.php)
   POST: foto (JPG/PNG/WEBP, maks 5 MB). Sekali sehari, hanya hari kerja.
   Mencatat baris di tabel presensi (jam_masuk = sekarang) dan menyimpan foto
   di uploads/presensi/ (nama file dicatat di presensi.foto bila kolomnya ada).
   ===================================================================== */
define('PG_AJAX', true);
require_once __DIR__ . '/_pegawai.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    pg_json(['ok' => false, 'pesan' => 'Metode tidak diizinkan.'], 405);
}

$jadwal = pg_jadwal($PG);
if (!in_array((int)date('N'), $jadwal['hari'], true)) {
    pg_json(['ok' => false, 'pesan' => 'Hari ini bukan hari kerja Anda.'], 409);
}
if (pg_presensi_hari_ini($pdo, $ID_PEGAWAI)) {
    pg_json(['ok' => false, 'pesan' => 'Presensi hari ini sudah terkirim.'], 409);
}

/* izin / sakit: tanpa foto, jam_masuk dikosongkan, status dicatat di status_hadir */
$status = strtolower(trim((string)($_POST['status'] ?? 'hadir')));
if ($status === 'izin' || $status === 'sakit') {
    if (!pg_punya_kolom($pdo, 'presensi', 'status_hadir')) {
        pg_json(['ok' => false, 'pesan' => 'Kolom status_hadir belum ada di tabel presensi. Hubungi admin.'], 500);
    }
    $ada = $pdo->prepare("SELECT COUNT(*) FROM presensi WHERE id_pegawai = ? AND tanggal = ?");
    $ada->execute([$ID_PEGAWAI, date('Y-m-d')]);
    if ((int)$ada->fetchColumn()) {
        pg_json(['ok' => false, 'pesan' => 'Status hari ini sudah tercatat.'], 409);
    }
    try {
        $pdo->prepare("INSERT INTO presensi (id_pegawai, tanggal, jam_masuk, status_hadir) VALUES (?, ?, NULL, ?)")
            ->execute([$ID_PEGAWAI, date('Y-m-d'), $status]);
    } catch (PDOException $ex) {
        pg_json(['ok' => false, 'pesan' => 'Gagal mencatat status.'], 500);
    }
    pg_json(['ok' => true, 'status' => $status]);
}
if ($status !== 'hadir' && $status !== '') {
    pg_json(['ok' => false, 'pesan' => 'Status tidak dikenal.'], 422);
}

$f = $_FILES['foto'] ?? null;
if (!$f || $f['error'] !== UPLOAD_ERR_OK) {
    pg_json(['ok' => false, 'pesan' => 'Foto belum terunggah. Coba lagi.'], 422);
}
if ($f['size'] > 5 * 1024 * 1024) {
    pg_json(['ok' => false, 'pesan' => 'Ukuran foto maksimal 5 MB.'], 422);
}

/* cek jenis berkas dari isinya, bukan dari nama */
$info  = @getimagesize($f['tmp_name']);
$jenis = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'];
if (!$info || !isset($jenis[$info[2]])) {
    pg_json(['ok' => false, 'pesan' => 'Format foto harus JPG atau PNG.'], 422);
}

$folder = __DIR__ . '/../uploads/presensi';
if (!is_dir($folder) && !@mkdir($folder, 0775, true)) {
    pg_json(['ok' => false, 'pesan' => 'Folder uploads/presensi tidak bisa dibuat.'], 500);
}
$nama = 'presensi_' . $ID_PEGAWAI . '_' . date('Ymd_His') . '.' . $jenis[$info[2]];
if (!move_uploaded_file($f['tmp_name'], $folder . '/' . $nama)) {
    pg_json(['ok' => false, 'pesan' => 'Foto gagal disimpan di server.'], 500);
}

$sekarang = date('H:i:s');
try {
    if (pg_punya_kolom($pdo, 'presensi', 'foto')) {
        $pdo->prepare("INSERT INTO presensi (id_pegawai, tanggal, jam_masuk, foto) VALUES (?, ?, ?, ?)")
            ->execute([$ID_PEGAWAI, date('Y-m-d'), $sekarang, 'uploads/presensi/' . $nama]);
    } else {
        $pdo->prepare("INSERT INTO presensi (id_pegawai, tanggal, jam_masuk) VALUES (?, ?, ?)")
            ->execute([$ID_PEGAWAI, date('Y-m-d'), $sekarang]);
    }
} catch (PDOException $ex) {
    pg_json(['ok' => false, 'pesan' => 'Gagal mencatat presensi.'], 500);
}

pg_json(['ok' => true, 'jam' => substr($sekarang, 0, 5)]);