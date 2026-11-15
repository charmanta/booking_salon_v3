<?php
/* =====================================================================
   RESERVIN — SIMPAN PROFIL (pegawai/simpan_profil.php)
   POST: nama, telepon, email, alamat, password (boleh kosong)
   Memperbarui tabel pegawai (nama_pegawai, no_hp, email, alamat, password);
   tabel user ikut diperbarui hanya bila login lewat tabel user.
   Catatan: password masih disimpan polos, sama seperti login.php saat ini.
   ===================================================================== */
define('PG_AJAX', true);
require_once __DIR__ . '/_pegawai.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    pg_json(['ok' => false, 'pesan' => 'Metode tidak diizinkan.'], 405);
}

$nama    = trim((string)($_POST['nama'] ?? ''));
$telepon = trim((string)($_POST['telepon'] ?? ''));
$email   = trim((string)($_POST['email'] ?? ''));
$alamat  = trim((string)($_POST['alamat'] ?? ''));
$sandi   = (string)($_POST['password'] ?? '');

if ($nama === '') {
    pg_json(['ok' => false, 'pesan' => 'Nama lengkap wajib diisi.'], 422);
}
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    pg_json(['ok' => false, 'pesan' => 'Format email tidak valid.'], 422);
}
if ($sandi !== '' && mb_strlen($sandi) < 8) {
    pg_json(['ok' => false, 'pesan' => 'Password baru minimal 8 karakter.'], 422);
}

try {
    /* kolom yang benar-benar ada di tabel pegawai (struktur tiap database bisa beda) */
    $set = ['nama_pegawai' => $nama, 'no_hp' => $telepon, 'email' => $email, 'alamat' => $alamat];
    if ($sandi !== '') $set['password'] = $sandi;

    $kolom = []; $nilai = [];
    foreach ($set as $k => $v) {
        if (pg_punya_kolom($pdo, 'pegawai', $k)) { $kolom[] = "`$k` = ?"; $nilai[] = $v; }
    }

    /* email tidak boleh dipakai pegawai lain */
    if (pg_punya_kolom($pdo, 'pegawai', 'email')) {
        $c = $pdo->prepare("SELECT COUNT(*) FROM pegawai WHERE email = ? AND id_pegawai <> ?");
        $c->execute([$email, $ID_PEGAWAI]);
        if ((int)$c->fetchColumn() > 0) {
            pg_json(['ok' => false, 'pesan' => 'Email sudah dipakai pegawai lain.'], 409);
        }
    }

    $pdo->beginTransaction();

    $nilai[] = $ID_PEGAWAI;
    $pdo->prepare("UPDATE pegawai SET " . implode(', ', $kolom) . " WHERE id_pegawai = ?")->execute($nilai);

    /* bila login lewat tabel user, akun user ikut diperbarui */
    if ($ID_USER_AKUN > 0) {
        if ($sandi !== '') {
            $pdo->prepare("UPDATE user SET nama = ?, email = ?, no_hp = ?, alamat = ?, password = ? WHERE id_user = ?")
                ->execute([$nama, $email, $telepon, $alamat, $sandi, $ID_USER_AKUN]);
        } else {
            $pdo->prepare("UPDATE user SET nama = ?, email = ?, no_hp = ?, alamat = ? WHERE id_user = ?")
                ->execute([$nama, $email, $telepon, $alamat, $ID_USER_AKUN]);
        }
    }

    $pdo->commit();
    $_SESSION['user']['nama'] = $nama;

    pg_json(['ok' => true]);

} catch (PDOException $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    pg_json(['ok' => false, 'pesan' => 'Gagal menyimpan profil.'], 500);
}