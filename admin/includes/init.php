<?php
/* =====================================================================
   RESERVIN — INISIALISASI ADMIN (admin/includes/init.php)
   - timezone, helper fungsi.php, sesi & koneksi database
   - penjaga: hanya akun ber-peran admin yang boleh masuk
   - menyediakan: $pdo, $AKUN (baris user), $SALON (baris salon milik admin),
                  $ID_SALON, $admin (untuk sidebar/topbar), $menu_admin
   Semua data admin difilter dengan $ID_SALON, jadi tiap admin hanya
   melihat dan mengubah data salonnya sendiri.
   ===================================================================== */

date_default_timezone_set('Asia/Jakarta');

// sesi khusus admin (terpisah dari customer/pegawai, lihat sesi.php di folder utama)
require_once __DIR__ . '/../../sesi.php';
rsv_sesi('admin');

require_once __DIR__ . '/fungsi.php';

/* koneksi: dukung koneksi.php di folder utama maupun di includes/ */
$__koneksi = is_file(__DIR__ . '/../../koneksi.php')
    ? __DIR__ . '/../../koneksi.php'
    : __DIR__ . '/../../includes/koneksi.php';
require_once $__koneksi;


/* ---------- pembantu ---------- */

if (!function_exists('adm_json')) {
    function adm_json(array $data, int $kode = 200): void {
        http_response_code($kode);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}

/* apakah kolom ada di tabel (untuk kolom opsional) */
if (!function_exists('kolom_ada')) {
    function kolom_ada(PDO $pdo, string $tabel, string $kolom): bool {
        static $cache = [];
        $k = $tabel . '.' . $kolom;
        if (!isset($cache[$k])) {
            try {
                $pdo->query("SELECT `$kolom` FROM `$tabel` LIMIT 0");
                $cache[$k] = true;
            } catch (PDOException $ex) {
                $cache[$k] = false;
            }
        }
        return $cache[$k];
    }
}

/* "09.00 - 20.00" -> ['09:00', '20:00'] */
if (!function_exists('pisah_jam')) {
    function pisah_jam($teks): array {
        if ($teks && preg_match('/(\d{1,2})[.:](\d{2})\s*[-–]\s*(\d{1,2})[.:](\d{2})/u', $teks, $m)) {
            return [sprintf('%02d:%s', $m[1], $m[2]), sprintf('%02d:%s', $m[3], $m[4])];
        }
        return ['09:00', '17:00'];
    }
}

/* untuk halaman yang berhenti dengan pesan ramah */
function adm_berhenti(string $judul, string $pesan, string $sql = ''): void {
    if (defined('ADMIN_AJAX')) {
        adm_json(['ok' => false, 'pesan' => $judul . '. ' . $pesan], 400);
    }
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>' . htmlspecialchars($judul) . '</title></head>'
       . '<body style="font-family:system-ui,sans-serif;max-width:680px;margin:60px auto;padding:0 20px;color:#2b1e19">'
       . '<h2>' . htmlspecialchars($judul) . '</h2><p>' . htmlspecialchars($pesan) . '</p>';
    if ($sql !== '') {
        echo '<pre style="background:#f5efe6;padding:14px 16px;border-radius:10px;white-space:pre-wrap">' . htmlspecialchars($sql) . '</pre>';
    }
    echo '<p><a href="../login.php">Kembali ke halaman login</a></p></body></html>';
    exit;
}


/* ---------- penjaga: hanya admin ---------- */

$__u = $_SESSION['user'] ?? null;
if (!$__u || ($__u['peran'] ?? '') !== 'admin' || empty($__u['id'])) {
    if (defined('ADMIN_AJAX')) {
        adm_json(['ok' => false, 'pesan' => 'Silakan login sebagai admin terlebih dahulu.'], 401);
    }
    header('Location: ../login.php');
    exit;
}

$ID_USER_ADMIN = (int)$__u['id'];

$__q = $pdo->prepare("SELECT * FROM user WHERE id_user = ?");
$__q->execute([$ID_USER_ADMIN]);
$AKUN = $__q->fetch();

$__q = $pdo->prepare("SELECT * FROM salon WHERE id_user = ? LIMIT 1");
$__q->execute([$ID_USER_ADMIN]);
$SALON = $__q->fetch();

if (!$AKUN || !$SALON) {
    adm_berhenti('Akun ini belum memiliki salon', 'Daftarkan salon lebih dulu lewat halaman daftar salon, atau pastikan salon.id_user berisi id akun ini (' . $ID_USER_ADMIN . ').');
}

$ID_SALON = (int)$SALON['id_salon'];
$_SESSION['id_salon'] = $ID_SALON;


/* ---------- data admin untuk sidebar & topbar ---------- */

$admin = [
    'nama'    => $AKUN['nama'],
    'peran'   => 'Pemilik Salon',
    'inisial' => inisial($AKUN['nama']),
];

/**
 * DAFTAR MENU ADMIN TERPUSAT
 * Key  : nama file URL
 * Value: ['judul' => label menu, 'ikon' => nama ikon di fungsi.php]
 */
$menu_admin = [
    'dashboard.php' => ['judul' => 'Dashboard',  'ikon' => 'home'],
    'salon.php'     => ['judul' => 'Data Salon', 'ikon' => 'store'],
    'layanan.php'   => ['judul' => 'Layanan',    'ikon' => 'gunting'],
    'pegawai.php'   => ['judul' => 'Pegawai',    'ikon' => 'users'],
    'jadwal.php'    => ['judul' => 'Jadwal',     'ikon' => 'kalender'],
    'owner.php'     => ['judul' => 'Owner',      'ikon' => 'user'],
    'laporan.php'   => ['judul' => 'Laporan',    'ikon' => 'laporan'],
    'profil.php'    => ['judul' => 'Profil',     'ikon' => 'user'],
];

/* ---------- pengingat jadwal bulan depan (14 hari sebelum bulan baru) ---------- */
$JADWAL_PENGINGAT = null;
if (is_file(__DIR__ . '/../../tahanan.php')) {
    require_once __DIR__ . '/../../tahanan.php';
    try { $JADWAL_PENGINGAT = jadwal_pengingat($pdo, $ID_SALON); } catch (Throwable $e) { $JADWAL_PENGINGAT = null; }
    if ($JADWAL_PENGINGAT) $menu_admin['jadwal.php']['badge'] = true;
}

/* kotak pengingat (HTML siap pakai); $tombol = tampilkan tautan ke menu Jadwal */
function adm_banner_jadwal(?array $p, bool $tombol): string {
    if (!$p) return '';
    $sisa = (int)$p['sisa'];
    $kapan = $sisa <= 0 ? 'sudah dimulai' : ($sisa === 1 ? 'dimulai besok' : 'dimulai ' . $sisa . ' hari lagi');
    $h  = '<section class="ad-kartu" style="border-color:#e3b66b;background:#fff8e8">';
    $h .= '<div class="ad-kartu-head"><h2>Atur jadwal libur ' . htmlspecialchars($p['label'], ENT_QUOTES, 'UTF-8') . '</h2></div>';
    $h .= '<p class="ad-tip" style="margin:0 0 12px">Bulan ' . htmlspecialchars($p['label'], ENT_QUOTES, 'UTF-8') . ' ' . $kapan . '. Jadwal ' . (int)$p['belum'] . ' pegawai belum diatur. '
        . 'Selama belum diatur, tanggal bulan itu <b>tidak bisa dibooking</b> oleh pelanggan.</p>';
    if ($tombol) $h .= '<a class="ad-btn utama" href="jadwal.php?bulan=' . htmlspecialchars($p['bulan'], ENT_QUOTES, 'UTF-8') . '">Atur sekarang</a>';
    return $h . '</section>';
}


/* ---------- jadwal kerja pegawai ---------- */

/*
 * Jadwal kerja satu pegawai: kolom hari_kerja ("1,2,3"), jam_masuk, jam_pulang
 * di tabel pegawai bila ada; kalau tidak, pakai jam operasional salon (Sen–Sab).
 * Mengembalikan ['hari' => [..], 'masuk' => 'H:i', 'pulang' => 'H:i']
 */
function adm_jadwal(array $pegawai, array $salon): array {
    [$masuk, $pulang] = pisah_jam($salon['jam_operasional'] ?? '');
    if (!empty($pegawai['jam_masuk']))  $masuk  = substr($pegawai['jam_masuk'], 0, 5);
    if (!empty($pegawai['jam_pulang'])) $pulang = substr($pegawai['jam_pulang'], 0, 5);

    $hari = [1, 2, 3, 4, 5, 6];
    if (!empty($pegawai['hari_kerja'])) {
        $hari = array_values(array_filter(array_map('intval', explode(',', $pegawai['hari_kerja'])), function ($h) { return $h >= 1 && $h <= 7; }));
    }
    /* jadwal libur per bulan: bulan ini memakai jadwal bulanannya bila sudah diatur */
    if (!empty($pegawai['id_pegawai']) && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO && is_file(__DIR__ . '/../../tahanan.php')) {
        require_once __DIR__ . '/../../tahanan.php';
        if (jadwal_bulanan_ada($GLOBALS['pdo'])) $hari = jadwal_hari_pekan($GLOBALS['pdo'], (int)$pegawai['id_pegawai'], $pegawai['hari_kerja'] ?? '');
    }
    return ['hari' => $hari, 'masuk' => $masuk, 'pulang' => $pulang];
}

/* presensi hari ini untuk satu salon: [id_pegawai => 'H:i'] */
function adm_presensi_hari_ini(PDO $pdo, int $idSalon): array {
    $q = $pdo->prepare(
        "SELECT p.id_pegawai, p.jam_masuk FROM presensi p JOIN pegawai g ON g.id_pegawai = p.id_pegawai
         WHERE g.id_salon = ? AND p.tanggal = ? AND p.jam_masuk IS NOT NULL");
    $q->execute([$idSalon, date('Y-m-d')]);
    $hasil = [];
    foreach ($q->fetchAll() as $r) $hasil[(int)$r['id_pegawai']] = substr($r['jam_masuk'], 0, 5);
    return $hasil;
}

/* ada kolom jadwal di tabel pegawai? */
function adm_punya_kolom_jadwal(PDO $pdo): bool {
    return kolom_ada($pdo, 'pegawai', 'hari_kerja') && kolom_ada($pdo, 'pegawai', 'jam_masuk') && kolom_ada($pdo, 'pegawai', 'jam_pulang');
}

const ADM_SQL_JADWAL = "ALTER TABLE pegawai\n  ADD hari_kerja VARCHAR(20) NULL,\n  ADD jam_masuk TIME NULL,\n  ADD jam_pulang TIME NULL;";