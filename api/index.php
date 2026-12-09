<?php
/* =====================================================================
   RESERVIN — REST API (api/index.php)
   Satu pintu untuk semua resource. Format: JSON.
     POST   /api/login                    masuk {email,password} -> sesi sesuai peran
     POST   /api/daftar                   registrasi customer
     POST   /api/daftar_salon             daftar salon baru + akun admin (publik)
     DELETE /api/sesi                     keluar (logout), opsional ?peran=admin|pegawai|customer
     GET    /api/sesi                     diagnosa: login apa saja yang dikenali server
     GET    /api/salon                    daftar salon (publik)
     GET    /api/salon/{id}               detail salon + layanan + pegawai (publik)
     GET    /api/layanan?id_salon=1       daftar layanan (publik)
     GET    /api/layanan/{id}             detail layanan + warna + model (publik)
     GET    /api/layanan?lengkap=1        layanan salon sendiri + warna + model (admin)
     POST   /api/layanan                  tambah layanan        (admin)
     PUT    /api/layanan/{id}             ubah layanan          (admin)
     DELETE /api/layanan/{id}             hapus layanan         (admin)
     GET    /api/pegawai?id_salon=1       daftar pegawai (publik, tanpa password)
     GET    /api/pegawai?lengkap=1        pegawai salon sendiri + jadwal + kehadiran hari ini (admin, tanpa password)
     GET    /api/salon?milik=1            data lengkap salon sendiri + fasilitas (admin)
     PUT    /api/salon/{id}               ubah data salon + fasilitas (admin)
     POST   /api/pegawai                  tambah pegawai (admin)
     PUT    /api/pegawai/{id}             ubah pegawai (admin)
     DELETE /api/pegawai/{id}             hapus pegawai (admin)
     GET    /api/jadwal                   jadwal mingguan semua pegawai + presensi hari ini (admin); ?peran=pegawai = jadwal sendiri
     PUT    /api/jadwal/{id_pegawai}      ubah jadwal kerja pegawai (admin)
     GET    /api/profil                   data akun admin sendiri; ?peran=pegawai = data diri pegawai
     PUT    /api/profil                   ubah profil akun admin
     GET    /api/pesanan                  pesanan masuk milik pegawai; ?tampil=reservasi = daftar reservasi + isi invoice (pegawai)
     PATCH  /api/pesanan/{id}             pegawai terima/tolak pembayaran: {"aksi":"terima|tolak"}
     POST   /api/presensi                 pegawai kirim foto presensi
     POST   /api/invoice/{id}             pegawai terbitkan invoice
     GET    /api/versi                    sidik data untuk pembaruan otomatis (admin/pegawai)
     GET    /api/reservasi                reservasi milik akun (customer / pegawai / admin)
     GET    /api/dashboard                ringkasan dashboard salon (admin); ?peran=pegawai = dashboard pegawai
     GET    /api/laporan?bulan=&tahun=    laporan transaksi salon per bulan (admin)
     POST   /api/chat                     tanya asisten AI (login; key di rahasia.php)
     GET    /api/booking/{id_salon}       data form reservasi: layanan, pegawai, warna, model, kuota (customer)
     POST   /api/tahanan                  tahan jam yang dipilih selama batas waktu pembayaran (customer); DELETE melepas
     POST   /api/reservasi                buat booking (customer, multipart: id_salon, orang, bukti)
     PUT    /api/reservasi/{id_detail}    ganti jadwal (customer, JSON: tanggal, jam)
     PATCH  /api/reservasi/{id}           ubah status (admin): {"status":"dikonfirmasi|selesai|batal"}
   Sesi: login lewat POST /api/login (sesi terpisah per peran: admin, pegawai, customer); API membaca sesi itu.
   ===================================================================== */
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../sesi.php';
require_once __DIR__ . '/../koneksi.php';

header('Content-Type: application/json; charset=utf-8');

function api_out($data, int $kode = 200): void {
    http_response_code($kode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function api_err(string $pesan, int $kode = 400): void { api_out(['ok' => false, 'pesan' => $pesan], $kode); }

/* ---------- permintaan ---------- */
$metode = $_SERVER['REQUEST_METHOD'];
if (isset($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE'])) $metode = strtoupper($_SERVER['HTTP_X_HTTP_METHOD_OVERRIDE']);

$path  = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path .= '/';
$pos   = stripos($path, '/api/');
$rest  = trim($pos === false ? '' : substr($path, $pos + 5), '/');
$rest  = preg_replace('#^index\.php/?#', '', $rest);
$bagian = $rest === '' ? [] : explode('/', $rest);
$sumber = strtolower($bagian[0] ?? '');
$id     = isset($bagian[1]) && ctype_digit($bagian[1]) ? (int)$bagian[1] : 0;

/* badan JSON (PUT/PATCH/POST berformat JSON) dijadikan $_POST agar bisa dipakai ulang */
$body = [];
$tipe = $_SERVER['CONTENT_TYPE'] ?? '';
if (stripos($tipe, 'application/json') !== false) {
    $body = json_decode(file_get_contents('php://input'), true) ?: [];
    $_POST = $body;
} elseif (!empty($_POST)) {
    $body = $_POST;   // form / multipart (method bisa di-override lewat header X-HTTP-Method-Override)
}

/* ---------- siapa yang memanggil ---------- */
function api_akun(?string $perluPeran = null): ?array {
    static $cache = [];
    $order = $perluPeran ? [$perluPeran] : ['admin', 'pegawai', 'customer'];
    foreach ($order as $area) {
        if (isset($cache[$area])) { if ($cache[$area]) return $cache[$area]; continue; }
        $akun = null;
        /* cari di sesi khusus peran (RSV_*), lalu di sesi bawaan PHPSESSID (login yang belum dipindah / halaman lama) */
        foreach ([RSV_NAMA_SESI[$area], 'PHPSESSID'] as $nama) {
            $sid = rsv_id_sesi_valid($_COOKIE[$nama] ?? '');
            if ($sid === '') continue;
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            session_name($nama); session_id($sid); session_start();
            if (($_SESSION['user']['peran'] ?? '') === RSV_PERAN[$area]) {
                $akun = $_SESSION['user'] + ['area' => $area, 'id_pegawai' => $_SESSION['id_pegawai'] ?? null];
            }
            session_write_close();
            if ($akun) break;
        }
        $cache[$area] = $akun;
        if ($akun) return $akun;
    }
    return null;
}
function api_wajib(string $area): array {
    $a = api_akun($area);
    if (!$a) api_err('Perlu login sebagai ' . $area . '.', 401);
    return $a;
}
function api_salon_admin(PDO $pdo, array $akun): int {
    $q = $pdo->prepare("SELECT id_salon FROM salon WHERE id_user = ? LIMIT 1");
    $q->execute([(int)$akun['id']]);
    $s = (int)$q->fetchColumn();
    if ($s <= 0) api_err('Salon admin tidak ditemukan.', 404);
    return $s;
}

/* "09.00 - 20.00" -> ['09:00', '20:00'] */
function api_pisah_jam($teks): array {
    if ($teks && preg_match('/(\d{1,2})[.:](\d{2})\s*[-–]\s*(\d{1,2})[.:](\d{2})/u', $teks, $m)) {
        return [sprintf('%02d:%s', $m[1], $m[2]), sprintf('%02d:%s', $m[3], $m[4])];
    }
    return ['09:00', '17:00'];
}

function kolom_ada(PDO $pdo, string $tabel, string $kolom): bool {
    try { $pdo->query("SELECT `$kolom` FROM `$tabel` LIMIT 0"); return true; }
    catch (PDOException $ex) { return false; }
}

/* presensi hari ini satu salon: [pid => jam masuk (yang hadir), pid => status hadir|izin|sakit|alpa] */
function api_presensi_map(PDO $pdo, int $idSalon): array {
    $hadir = []; $status = [];
    $adaStatus = kolom_ada($pdo, 'presensi', 'status_hadir');
    try {
        $pr = $pdo->prepare("SELECT p.id_pegawai, p.jam_masuk" . ($adaStatus ? ", p.status_hadir" : "") . "
                             FROM presensi p JOIN pegawai g ON g.id_pegawai = p.id_pegawai
                             WHERE g.id_salon = ? AND p.tanggal = ?");
        $pr->execute([$idSalon, date('Y-m-d')]);
        foreach ($pr->fetchAll() as $r) {
            $pid = (int)$r['id_pegawai'];
            if (!empty($r['jam_masuk'])) { $hadir[$pid] = substr($r['jam_masuk'], 0, 5); $status[$pid] = 'hadir'; }
            elseif ($adaStatus && in_array($r['status_hadir'], ['izin', 'sakit', 'alpa'], true)) $status[$pid] = $r['status_hadir'];
        }
    } catch (PDOException $ex) { /* tabel presensi belum ada */ }
    return [$hadir, $status];
}

/* folder halaman pegawai (di Windows "Pegawai" atau "pegawai" sama saja) */
function api_pegawai_file(string $nama): string {
    foreach (['Pegawai', 'pegawai'] as $d) {
        if (is_file(__DIR__ . '/../' . $d . '/' . $nama)) return __DIR__ . '/../' . $d . '/' . $nama;
    }
    api_err('File pegawai/' . $nama . ' tidak ditemukan.', 500);
}
/* muat helper halaman pegawai (_pegawai.php): $PG, $ID_PEGAWAI, $pegawai, pg_*() — dipakai endpoint baca (GET) */
function api_muat_pegawai(): void {
    global $pdo, $PG, $ID_PEGAWAI, $ID_SALON, $pegawai, $ID_USER, $ID_USER_AKUN, $LEWAT_PEGAWAI;
    api_wajib('pegawai');
    if (!defined('PG_AJAX')) define('PG_AJAX', true);   // _pegawai.php menjawab JSON (bukan redirect) bila belum login
    rsv_sesi('pegawai');
    error_reporting(E_ALL & ~E_NOTICE);
    require_once api_pegawai_file('_pegawai.php');
    header('Cache-Control: no-store');
}

/* jalankan skrip pegawai yang sudah ada (validasi & aturannya dipakai ulang) */
function api_jalankan_pegawai(string $nama, string $metodeAsli = 'POST'): void {
    global $pdo;   // koneksi database dipakai juga oleh skrip yang di-require di bawah
    $file = api_pegawai_file($nama);
    rsv_sesi('pegawai');
    error_reporting(E_ALL & ~E_NOTICE);
    $_SERVER['REQUEST_METHOD'] = $metodeAsli;
    require $file;
    exit;
}

try {
switch ($sumber) {

/* ============================== SALON ============================== */
case 'salon':
    if ($metode === 'PUT') {
        $akun = api_wajib('admin');
        $idSalon = api_salon_admin($pdo, $akun);
        if ($id !== $idSalon) {
            api_err("Anda hanya boleh mengubah salon sendiri. Server mengenali Anda sebagai admin '" . ($akun['nama'] ?? '?')
                . "' (salon nomor $idSalon), sedangkan halaman ini untuk salon nomor $id. "
                . "Tutup semua tab, login ulang sebagai admin yang benar, lalu coba lagi.", 403);
        }
        $nama = trim((string)($body['nama'] ?? '')); $telepon = trim((string)($body['telepon'] ?? ''));
        $alamat = trim((string)($body['alamat'] ?? '')); $deskripsi = trim((string)($body['deskripsi'] ?? ''));
        $buka = (string)($body['buka'] ?? ''); $tutup = (string)($body['tutup'] ?? '');
        $fas = $body['fasilitas'] ?? []; if (!is_array($fas)) $fas = [];
        if ($nama === '' || $alamat === '') api_err('Nama dan alamat salon wajib diisi.', 422);
        if (!preg_match('/^\d{2}:\d{2}$/', $buka) || !preg_match('/^\d{2}:\d{2}$/', $tutup) || $tutup <= $buka) api_err('Jam operasional tidak valid.', 422);
        $jam = str_replace(':', '.', $buka) . ' - ' . str_replace(':', '.', $tutup);

        /* foto salon (opsional): JPG/PNG maks 2 MB -> assets/images/, alamatnya ke kolom salon.foto */
        $fotoBaru = null; $fotoFile = null; $hapusFoto = !empty($body['hapus_foto']);
        $adaKolomFoto = kolom_ada($pdo, 'salon', 'foto');
        if (!empty($_FILES['foto']) && $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE) {
            if (!$adaKolomFoto) api_err("Kolom 'foto' belum ada di tabel salon.", 500);
            $f = $_FILES['foto'];
            if ($f['error'] !== UPLOAD_ERR_OK) api_err('Foto gagal diunggah (maksimal 2 MB).', 422);
            if ($f['size'] > 2 * 1024 * 1024) api_err('Foto salon maksimal 2 MB.', 422);
            $info = @getimagesize($f['tmp_name']);
            $jenisFoto = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'];
            if (!$info || !isset($jenisFoto[$info[2]])) api_err('Foto harus berformat JPG atau PNG.', 422);
            $folderFoto = __DIR__ . '/../assets/images';
            if (!is_dir($folderFoto) && !@mkdir($folderFoto, 0775, true)) api_err('Folder assets/images tidak bisa dibuat.', 500);
            $nf = 'salon_s' . $idSalon . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $jenisFoto[$info[2]];
            if (!move_uploaded_file($f['tmp_name'], $folderFoto . '/' . $nf)) api_err('Foto gagal disimpan di server.', 500);
            $fotoFile = $folderFoto . '/' . $nf;
            $fotoBaru = 'assets/images/' . $nf;
        }
        $fotoLama = '';
        if ($adaKolomFoto && ($fotoBaru !== null || $hapusFoto)) {
            $q = $pdo->prepare("SELECT foto FROM salon WHERE id_salon=?"); $q->execute([$idSalon]);
            $fotoLama = (string)$q->fetchColumn();
        }

        $pdo->beginTransaction();
        if ($adaKolomFoto && $fotoBaru !== null) {
            $pdo->prepare("UPDATE salon SET foto=? WHERE id_salon=?")->execute([$fotoBaru, $idSalon]);
        } elseif ($adaKolomFoto && $hapusFoto) {
            $pdo->prepare("UPDATE salon SET foto=NULL WHERE id_salon=?")->execute([$idSalon]);
        }
        if (kolom_ada($pdo, 'salon', 'telepon')) {
            $pdo->prepare("UPDATE salon SET nama_salon=?, alamat=?, deskripsi=?, jam_operasional=?, telepon=? WHERE id_salon=?")
                ->execute([$nama, $alamat, $deskripsi, $jam, $telepon, $idSalon]);
        } else {
            $pdo->prepare("UPDATE salon SET nama_salon=?, alamat=?, deskripsi=?, jam_operasional=? WHERE id_salon=?")
                ->execute([$nama, $alamat, $deskripsi, $jam, $idSalon]);
            $pdo->prepare("UPDATE user SET no_hp=? WHERE id_user=?")->execute([$telepon, (int)$akun['id']]);
        }
        $pdo->prepare("DELETE FROM fasilitas WHERE id_salon=?")->execute([$idSalon]);
        $ins = $pdo->prepare("INSERT INTO fasilitas (id_salon, nama_fasilitas) VALUES (?,?)");
        $sudah = [];
        foreach ($fas as $f) {
            $f = trim((string)$f);
            if ($f === '' || isset($sudah[$f])) continue;
            $sudah[$f] = true;
            $ins->execute([$idSalon, mb_substr($f, 0, 100)]);
        }
        $pdo->commit();
        /* hapus foto lama hanya bila itu hasil unggahan sendiri (salon_s...), bukan gambar bawaan */
        if ($fotoLama !== '' && ($fotoBaru !== null || $hapusFoto) && strpos($fotoLama, 'assets/images/salon_s') === 0 && strpos($fotoLama, '..') === false) {
            @unlink(__DIR__ . '/../' . $fotoLama);
        }
        api_out(['ok' => true] + (($fotoBaru !== null || $hapusFoto) ? ['foto' => (string)$fotoBaru] : []));
    }
    if ($metode !== 'GET') api_err('Metode tidak diizinkan.', 405);
    if ($id === 0 && isset($_GET['milik'])) {   /* admin: data lengkap salonnya sendiri + fasilitas */
        $akun = api_wajib('admin');
        $idSalon = api_salon_admin($pdo, $akun);
        $q = $pdo->prepare("SELECT * FROM salon WHERE id_salon = ?");
        $q->execute([$idSalon]);
        $s = $q->fetch();
        [$buka, $tutup] = api_pisah_jam($s['jam_operasional'] ?? '');
        $u = $pdo->prepare("SELECT no_hp FROM user WHERE id_user = ?");
        $u->execute([(int)$akun['id']]);
        $telepon = (kolom_ada($pdo, 'salon', 'telepon') && !empty($s['telepon'])) ? $s['telepon'] : (string)$u->fetchColumn();
        $adaFoto = kolom_ada($pdo, 'salon', 'foto');
        $f = $pdo->prepare("SELECT nama_fasilitas FROM fasilitas WHERE id_salon = ?");
        $f->execute([$idSalon]);
        $aktif = array_column($f->fetchAll(), 'nama_fasilitas');
        $semua = ['AC', 'WiFi', 'Ruang Tunggu', 'Parkir', 'Toilet', 'Ruang Ganti', 'Mushola', 'Minuman', 'TV'];
        foreach ($aktif as $n) if (!in_array($n, $semua, true)) $semua[] = $n;
        $fas = [];
        foreach ($semua as $n) $fas[] = ['nama' => $n, 'aktif' => in_array($n, $aktif, true)];
        api_out(['ok' => true, 'data' => [
            'id' => $idSalon, 'nama' => $s['nama_salon'], 'telepon' => $telepon, 'alamat' => (string)$s['alamat'],
            'deskripsi' => (string)($s['deskripsi'] ?? ''), 'buka' => $buka, 'tutup' => $tutup,
            'ada_foto' => $adaFoto, 'foto' => $adaFoto ? trim((string)($s['foto'] ?? '')) : '',
            'fasilitas' => $fas,
        ]]);
    }
    /* kolom kota & foto dikirim kalau ada di tabel salon */
    $kolomSalon = 'id_salon, nama_salon, alamat, deskripsi, jam_operasional';
    foreach (['kota', 'foto'] as $kx) if (kolom_ada($pdo, 'salon', $kx)) $kolomSalon .= ', ' . $kx;
    if ($id === 0) {
        $daftarSalon = $pdo->query("SELECT $kolomSalon FROM salon ORDER BY id_salon")->fetchAll();
        /* fasilitas tiap salon ikut dikirim (dipakai halaman Pilih Salon) */
        $fasPer = [];
        foreach ($pdo->query("SELECT id_salon, nama_fasilitas FROM fasilitas ORDER BY id_fasilitas") as $fr) {
            $fasPer[(int)$fr['id_salon']][] = $fr['nama_fasilitas'];
        }
        foreach ($daftarSalon as &$sl) $sl['fasilitas'] = $fasPer[(int)$sl['id_salon']] ?? [];
        unset($sl);
        api_out(['ok' => true, 'data' => $daftarSalon]);
    }
    $q = $pdo->prepare("SELECT $kolomSalon FROM salon WHERE id_salon = ?");
    $q->execute([$id]);
    $s = $q->fetch();
    if (!$s) api_err('Salon tidak ditemukan.', 404);
    $l = $pdo->prepare("SELECT id_layanan, nama_layanan, harga, durasi_menit, deskripsi FROM layanan WHERE id_salon = ?");
    $l->execute([$id]);
    $p = $pdo->prepare("SELECT id_pegawai, nama_pegawai, specialist FROM pegawai WHERE id_salon = ?");
    $p->execute([$id]);
    $s['layanan'] = $l->fetchAll();
    $s['pegawai'] = $p->fetchAll();
    api_out(['ok' => true, 'data' => $s]);

/* ============================= LAYANAN ============================= */
case 'layanan':
    if ($metode === 'GET') {
        if ($id === 0 && isset($_GET['lengkap'])) {   /* admin: layanan salonnya + warna + model */
            $akun = api_wajib('admin');
            $idSalon = api_salon_admin($pdo, $akun);
            $q = $pdo->prepare("SELECT * FROM layanan WHERE id_salon = ? ORDER BY id_layanan");
            $q->execute([$idSalon]);
            $hasil = [];
            foreach ($q->fetchAll() as $l) {
                $lid = (int)$l['id_layanan'];
                $w = $pdo->prepare("SELECT nama_warna, kode_hex, tersedia FROM warna_rambut WHERE id_layanan = ? ORDER BY id_warna");
                $w->execute([$lid]);
                $m = $pdo->prepare("SELECT nama_model, gambar, tersedia FROM model_rambut WHERE id_layanan = ? ORDER BY id_model");
                $m->execute([$lid]);
                $hasil[] = [
                    'id' => $lid, 'nama' => $l['nama_layanan'], 'harga' => (int)$l['harga'],
                    'durasi' => (int)($l['durasi_menit'] ?? 60), 'ket' => (string)($l['deskripsi'] ?? ''),
                    'warna' => array_map(function ($r) {
                        return ['nama' => $r['nama_warna'], 'hex' => $r['kode_hex'] ?: '#999999', 'tersedia' => (bool)$r['tersedia']];
                    }, $w->fetchAll()),
                    'model' => array_map(function ($r) {
                        $path = (string)$r['gambar'];
                        return ['nama' => $r['nama_model'], 'path' => $path, 'gambar' => $path !== '' ? '../' . ltrim($path, '/') : '', 'tersedia' => (bool)$r['tersedia']];
                    }, $m->fetchAll()),
                ];
            }
            api_out(['ok' => true, 'data' => $hasil]);
        }
        if ($id === 0) {
            $idSalon = (int)($_GET['id_salon'] ?? 0);
            $q = $pdo->prepare("SELECT id_layanan, id_salon, nama_layanan, harga, durasi_menit, deskripsi FROM layanan" . ($idSalon ? " WHERE id_salon = ?" : ""));
            $q->execute($idSalon ? [$idSalon] : []);
            api_out(['ok' => true, 'data' => $q->fetchAll()]);
        }
        $q = $pdo->prepare("SELECT id_layanan, id_salon, nama_layanan, harga, durasi_menit, deskripsi FROM layanan WHERE id_layanan = ?");
        $q->execute([$id]);
        $d = $q->fetch();
        if (!$d) api_err('Layanan tidak ditemukan.', 404);
        $w = $pdo->prepare("SELECT nama_warna, kode_hex, tersedia FROM warna_rambut WHERE id_layanan = ?");
        $w->execute([$id]);
        $m = $pdo->prepare("SELECT nama_model, gambar, tersedia FROM model_rambut WHERE id_layanan = ?");
        $m->execute([$id]);
        $d['warna'] = $w->fetchAll();
        $d['model'] = $m->fetchAll();
        api_out(['ok' => true, 'data' => $d]);
    }

    /* tulis: admin saja, hanya layanan salonnya sendiri */
    $akun = api_wajib('admin');
    $idSalon = api_salon_admin($pdo, $akun);

    if ($metode === 'POST' || $metode === 'PUT') {
        if ($metode === 'PUT' && $id === 0) api_err('Sertakan id layanan: PUT /api/layanan/{id}.', 422);
        $nama   = trim((string)($body['nama'] ?? ''));
        $harga  = (string)($body['harga'] ?? '');
        $durasi = (string)($body['durasi'] ?? '');
        $ket    = trim((string)($body['ket'] ?? ''));
        if ($nama === '' || mb_strlen($nama) > 100) api_err('Nama layanan wajib diisi (maks. 100 karakter).', 422);
        if (!ctype_digit($harga)) api_err('Harga harus berupa angka bulat.', 422);
        if (!ctype_digit($durasi) || (int)$durasi <= 0) api_err('Durasi harus lebih dari 0 menit.', 422);

        /* warna & model boleh berupa array (JSON) atau teks JSON (multipart) */
        $ambilDaftar = function ($v) {
            if (is_string($v)) $v = json_decode($v, true);
            return is_array($v) ? $v : null;
        };
        $warna = null;
        if (isset($body['warna'])) {
            $arr = $ambilDaftar($body['warna']);
            if ($arr === null) api_err('Data warna tidak valid.', 422);
            $warna = [];
            foreach ($arr as $w) {
                $n = trim((string)($w['nama'] ?? ''));
                $h = (string)($w['hex'] ?? '#999999');
                if ($n === '') continue;
                if (!preg_match('/^#[0-9a-fA-F]{6}$/', $h)) $h = '#999999';
                $warna[] = [mb_substr($n, 0, 50), strtoupper($h), !empty($w['tersedia']) ? 1 : 0];
            }
        }
        $model = null; $dipindah = [];
        if (isset($body['model'])) {
            $arr = $ambilDaftar($body['model']);
            if ($arr === null) api_err('Data model tidak valid.', 422);
            $model = [];
            $jenis = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png'];
            $folder = __DIR__ . '/../assets/images';
            foreach ($arr as $m) {
                $n = trim((string)($m['nama'] ?? ''));
                if ($n === '') continue;
                $path = (string)($m['path'] ?? '');
                $kf = $m['file'] ?? null;
                if ($kf) {
                    $f = $_FILES[$kf] ?? null;
                    if (!$f || $f['error'] !== UPLOAD_ERR_OK) api_err("Gambar model $n gagal diunggah.", 422);
                    if ($f['size'] > 2 * 1024 * 1024) api_err("Gambar model $n maksimal 2 MB.", 422);
                    $info = @getimagesize($f['tmp_name']);
                    if (!$info || !isset($jenis[$info[2]])) api_err("Gambar model $n harus JPG atau PNG.", 422);
                    if (!is_dir($folder) && !@mkdir($folder, 0775, true)) api_err('Folder assets/images tidak bisa dibuat.', 500);
                    $nf = 'model_s' . $idSalon . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $jenis[$info[2]];
                    if (!move_uploaded_file($f['tmp_name'], $folder . '/' . $nf)) api_err("Gambar model $n gagal disimpan.", 500);
                    $dipindah[] = $folder . '/' . $nf;
                    $path = 'assets/images/' . $nf;
                } elseif ($path !== '' && (strpos($path, '..') !== false || strpos($path, 'assets/images/') !== 0)) {
                    $path = '';
                }
                $model[] = [mb_substr($n, 0, 100), $path, !empty($m['tersedia']) ? 1 : 0];
            }
        }

        try {
            $pdo->beginTransaction();
            if ($metode === 'POST') {
                $pdo->prepare("INSERT INTO layanan (id_salon, nama_layanan, harga, durasi_menit, deskripsi) VALUES (?,?,?,?,?)")
                    ->execute([$idSalon, $nama, (int)$harga, (int)$durasi, $ket]);
                $id = (int)$pdo->lastInsertId();
            } else {
                $c = $pdo->prepare("SELECT COUNT(*) FROM layanan WHERE id_layanan=? AND id_salon=?");
                $c->execute([$id, $idSalon]);
                if (!(int)$c->fetchColumn()) { $pdo->rollBack(); api_err('Layanan tidak ditemukan.', 404); }
                $pdo->prepare("UPDATE layanan SET nama_layanan=?, harga=?, durasi_menit=?, deskripsi=? WHERE id_layanan=? AND id_salon=?")
                    ->execute([$nama, (int)$harga, (int)$durasi, $ket, $id, $idSalon]);
            }
            if ($warna !== null) {
                $pdo->prepare("DELETE FROM warna_rambut WHERE id_layanan=?")->execute([$id]);
                $ins = $pdo->prepare("INSERT INTO warna_rambut (id_layanan, nama_warna, kode_hex, tersedia) VALUES (?,?,?,?)");
                foreach ($warna as $w) $ins->execute([$id, $w[0], $w[1], $w[2]]);
            }
            if ($model !== null) {
                $pdo->prepare("DELETE FROM model_rambut WHERE id_layanan=?")->execute([$id]);
                $ins = $pdo->prepare("INSERT INTO model_rambut (id_layanan, nama_model, gambar, tersedia) VALUES (?,?,?,?)");
                foreach ($model as $m) $ins->execute([$id, $m[0], $m[1], $m[2]]);
            }
            $pdo->commit();
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($dipindah as $p) @unlink($p);
            api_err('Gagal menyimpan layanan.', 500);
        }
        api_out(['ok' => true, 'id' => $id], $metode === 'POST' ? 201 : 200);
    }

    if ($metode === 'DELETE') {
        if ($id === 0) api_err('Sertakan id layanan: DELETE /api/layanan/{id}.', 422);
        $c = $pdo->prepare("SELECT COUNT(*) FROM layanan WHERE id_layanan=? AND id_salon=?");
        $c->execute([$id, $idSalon]);
        if (!(int)$c->fetchColumn()) api_err('Layanan tidak ditemukan.', 404);
        $c = $pdo->prepare("SELECT COUNT(*) FROM detail_reservasi WHERE id_layanan=?");
        $c->execute([$id]);
        if ((int)$c->fetchColumn() > 0) api_err('Layanan sudah dipakai di reservasi, tidak bisa dihapus.', 409);
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM warna_rambut WHERE id_layanan=?")->execute([$id]);
        $pdo->prepare("DELETE FROM model_rambut WHERE id_layanan=?")->execute([$id]);
        $pdo->prepare("DELETE FROM layanan WHERE id_layanan=? AND id_salon=?")->execute([$id, $idSalon]);
        $pdo->commit();
        api_out(['ok' => true]);
    }
    api_err('Metode tidak diizinkan.', 405);

/* ============================= PEGAWAI ============================= */
case 'pegawai':
    if ($metode === 'POST' || $metode === 'PUT' || $metode === 'DELETE') {
        $akun = api_wajib('admin');
        $idSalon = api_salon_admin($pdo, $akun);
        $milik = function (int $i) use ($pdo, $idSalon): bool {
            $q = $pdo->prepare("SELECT COUNT(*) FROM pegawai WHERE id_pegawai=? AND id_salon=?");
            $q->execute([$i, $idSalon]);
            return (int)$q->fetchColumn() > 0;
        };
        if ($metode === 'PUT' && isset($body['status']) && !isset($body['nama'])) {   /* aktif / nonaktif saja */
            if ($id <= 0 || !$milik($id)) api_err('Pegawai tidak ditemukan.', 404);
            $st = $body['status'] === 'nonaktif' ? 'nonaktif' : ($body['status'] === 'aktif' ? 'aktif' : '');
            if ($st === '') api_err('Status harus aktif atau nonaktif.', 422);
            if (!kolom_ada($pdo, 'pegawai', 'status')) api_err('Kolom status belum ada di tabel pegawai.', 400);
            $pdo->prepare("UPDATE pegawai SET status = ? WHERE id_pegawai = ? AND id_salon = ?")->execute([$st, $id, $idSalon]);
            api_out(['ok' => true, 'status' => $st]);
        }
        if ($metode === 'DELETE') {
            if ($id <= 0 || !$milik($id)) api_err('Pegawai tidak ditemukan.', 404);
            $c = $pdo->prepare("SELECT COUNT(*) FROM detail_reservasi WHERE id_pegawai=?");
            $c->execute([$id]);
            if ((int)$c->fetchColumn() > 0) api_err('Pegawai ini sudah tercatat di reservasi, sehingga tidak bisa dihapus.', 409);
            $pdo->prepare("DELETE FROM presensi WHERE id_pegawai=?")->execute([$id]);
            $pdo->prepare("DELETE FROM pegawai WHERE id_pegawai=? AND id_salon=?")->execute([$id, $idSalon]);
            api_out(['ok' => true]);
        }
        if ($metode === 'PUT' && $id <= 0) api_err('Sertakan id pegawai: PUT /api/pegawai/{id}.', 422);
        $nama = trim((string)($body['nama'] ?? '')); $username = strtolower(trim((string)($body['username'] ?? '')));
        $password = (string)($body['password'] ?? ''); $nik = trim((string)($body['nik'] ?? ''));
        $ahli = trim((string)($body['keahlian'] ?? '')); $hp = trim((string)($body['hp'] ?? ''));
        $email = trim((string)($body['email'] ?? '')); $alamat = trim((string)($body['alamat'] ?? ''));
        if ($nama === '') api_err('Nama lengkap belum diisi.', 422);
        if (!preg_match('/^[a-z0-9._-]{4,50}$/', $username)) api_err('Username minimal 4 karakter (huruf, angka, titik, garis bawah, strip).', 422);
        if ($metode === 'POST' && $password === '') api_err('Password belum diisi.', 422);
        if ($password !== '' && mb_strlen($password) < 6) api_err('Password minimal 6 karakter.', 422);
        if (!preg_match('/^\d{16}$/', $nik)) api_err('NIK harus 16 digit angka.', 422);
        if ($ahli === '') api_err('Specialist belum diisi.', 422);
        if (!preg_match('/^\d{9,15}$/', $hp)) api_err('Nomor HP tidak valid.', 422);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) api_err('Format email tidak valid.', 422);
        if ($alamat === '') api_err('Alamat belum diisi.', 422);
        $c = $pdo->prepare("SELECT COUNT(*) FROM pegawai WHERE username=? AND id_pegawai<>?");
        $c->execute([$username, $metode === 'PUT' ? $id : 0]);
        if ((int)$c->fetchColumn() > 0) api_err('Username sudah dipakai. Pilih username lain.', 409);
        /* email dipakai untuk login: tidak boleh sama dengan pegawai lain maupun akun user */
        $ce = $pdo->prepare("SELECT (SELECT COUNT(*) FROM pegawai WHERE email=? AND id_pegawai<>?) + (SELECT COUNT(*) FROM user WHERE email=?)");
        $ce->execute([$email, $metode === 'PUT' ? $id : 0, $email]);
        if ((int)$ce->fetchColumn() > 0) api_err('Email sudah dipakai. Pakai email lain.', 409);
        if ($metode === 'PUT') {
            if (!$milik($id)) api_err('Pegawai tidak ditemukan.', 404);
            $set = "nama_pegawai=?, username=?, nik=?, specialist=?, no_hp=?, email=?, alamat=?";
            $val = [$nama, $username, $nik, $ahli, $hp, $email, $alamat];
            if ($password !== '') { $set .= ", password=?"; $val[] = $password; }   // masih polos (tahap belajar)
            $val[] = $id; $val[] = $idSalon;
            $pdo->prepare("UPDATE pegawai SET $set WHERE id_pegawai=? AND id_salon=?")->execute($val);
            api_out(['ok' => true, 'id' => $id]);
        }
        $pdo->prepare("INSERT INTO pegawai (id_salon, nama_pegawai, username, password, nik, specialist, no_hp, email, alamat) VALUES (?,?,?,?,?,?,?,?,?)")
            ->execute([$idSalon, $nama, $username, $password, $nik, $ahli, $hp, $email, $alamat]);
        api_out(['ok' => true, 'id' => (int)$pdo->lastInsertId()], 201);
    }
    if ($metode !== 'GET') api_err('Metode tidak diizinkan.', 405);
    if (isset($_GET['lengkap'])) {   /* admin: pegawai salonnya + jadwal + kehadiran hari ini (tanpa password) */
        $akun = api_wajib('admin');
        $idSalon = api_salon_admin($pdo, $akun);
        $sl = $pdo->prepare("SELECT jam_operasional FROM salon WHERE id_salon = ?");
        $sl->execute([$idSalon]);
        [$jMasuk, $jPulang] = api_pisah_jam($sl->fetchColumn());
        [$hadir, $statusHari] = api_presensi_map($pdo, $idSalon);
        $nmHari = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];
        $hariIni = (int)date('N');
        $q = $pdo->prepare("SELECT * FROM pegawai WHERE id_salon = ?" . (kolom_ada($pdo, 'pegawai', 'is_owner') ? " AND is_owner = 0" : "") . " ORDER BY id_pegawai");
        $q->execute([$idSalon]);
        $daftar = [];
        foreach ($q->fetchAll() as $r) {
            $masuk = $jMasuk; $pulang = $jPulang; $hari = [1, 2, 3, 4, 5, 6];
            if (!empty($r['jam_masuk']))  $masuk  = substr($r['jam_masuk'], 0, 5);
            if (!empty($r['jam_pulang'])) $pulang = substr($r['jam_pulang'], 0, 5);
            if (!empty($r['hari_kerja'])) $hari = array_values(array_filter(array_map('intval', explode(',', $r['hari_kerja'])), function ($h) { return $h >= 1 && $h <= 7; }));
            require_once __DIR__ . '/../tahanan.php';
            if (jadwal_bulanan_ada($pdo)) $hari = jadwal_hari_pekan($pdo, (int)$r['id_pegawai'], $r['hari_kerja'] ?? '');   /* jadwal pekan ini menurut kalender libur */
            $h = $hari; sort($h);
            if ($h === [1, 2, 3, 4, 5, 6, 7])      $ringkas = 'Setiap hari';
            elseif ($h === [1, 2, 3, 4, 5, 6])     $ringkas = 'Sen – Sab';
            elseif ($h === [1, 2, 3, 4, 5])        $ringkas = 'Sen – Jum';
            else $ringkas = implode(', ', array_map(function ($v) use ($nmHari) { return $nmHari[$v] ?? $v; }, $h));
            $pid = (int)$r['id_pegawai'];
            $daftar[] = ['id' => $pid, 'nama' => $r['nama_pegawai'], 'hp' => (string)($r['no_hp'] ?? ''), 'jabatan' => 'Pegawai',
                         'keahlian' => (string)($r['specialist'] ?? ''), 'username' => (string)($r['username'] ?? ''),
                         'nik' => (string)($r['nik'] ?? ''), 'email' => (string)($r['email'] ?? ''), 'alamat' => (string)($r['alamat'] ?? ''),
                         'hari' => $hari, 'ringkas_hari' => $ringkas, 'masuk' => $masuk, 'pulang' => $pulang,
                         'kerja_hari_ini' => in_array($hariIni, $hari, true),
                         'hadir' => isset($hadir[$pid]), 'waktu_hadir' => $hadir[$pid] ?? '',
                         'status' => $statusHari[$pid] ?? '',
                         'aktif' => (($r['status'] ?? 'aktif') !== 'nonaktif')];
        }
        api_out(['ok' => true, 'hari_ini' => $hariIni, 'pegawai' => $daftar]);
    }
    $idSalon = (int)($_GET['id_salon'] ?? 0);
    $q = $pdo->prepare("SELECT id_pegawai, id_salon, nama_pegawai, specialist FROM pegawai" . ($idSalon ? " WHERE id_salon = ?" : ""));
    $q->execute($idSalon ? [$idSalon] : []);
    api_out(['ok' => true, 'data' => $q->fetchAll()]);

/* ============================ RESERVASI ============================ */
case 'reservasi':
    if ($metode === 'GET') {
        $pp = (string)($_GET['peran'] ?? '');   // opsional: ?peran=admin|pegawai|customer bila tiga peran login bersamaan
        $akun = api_akun(isset(RSV_NAMA_SESI[$pp]) ? $pp : null);
        if (!$akun) api_err('Silakan login terlebih dahulu.', 401);
        $kolNo = kolom_ada($pdo, 'reservasi', 'no_urut') ? 'r.no_urut' : 'NULL AS no_urut';
        $kolBiaya = kolom_ada($pdo, 'detail_reservasi', 'biaya_tambahan') ? 'COALESCE(d.biaya_tambahan, 0)' : '0';   // biaya tambahan owner ikut harga
        $sql = "SELECT r.id_reservasi, $kolNo, r.status, r.id_user, d.id_detail, d.nama_pelanggan, d.id_pegawai, d.jadwal,
                       l.id_layanan, l.nama_layanan, l.harga + $kolBiaya AS harga, l.durasi_menit, l.id_salon, t.status_bayar,
                       r.tanggal_dibuat, s.nama_salon, s.kota, s.jam_operasional, p.nama_pegawai
                FROM detail_reservasi d
                JOIN reservasi r ON r.id_reservasi = d.id_reservasi
                JOIN layanan l ON l.id_layanan = d.id_layanan
                JOIN salon s ON s.id_salon = l.id_salon
                LEFT JOIN pegawai p ON p.id_pegawai = d.id_pegawai
                LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi";
        if ($akun['area'] === 'customer')     { $sql .= " WHERE r.id_user = ?";   $par = [(int)$akun['id']]; }
        elseif ($akun['area'] === 'pegawai')  { $sql .= " WHERE d.id_pegawai = ?"; $par = [(int)$akun['id_pegawai']]; }
        else                                  { $sql .= " WHERE l.id_salon = ?";  $par = [api_salon_admin($pdo, $akun)]; }
        if ($id) { $sql .= " AND r.id_reservasi = ?"; $par[] = $id; }
        $q = $pdo->prepare($sql . " ORDER BY d.jadwal DESC");
        $q->execute($par);
        $baris = $q->fetchAll();
        foreach ($baris as &$b) $b['kode'] = sprintf('RSV-%03d', (int)($b['no_urut'] ?? 0) ?: (int)$b['id_reservasi']);   // nomor urut per salon (cadangan: nomor global)
        unset($b);
        /* pegawai izin / sakit / alpa pada tanggal booking yang belum lewat (hanya untuk customer; dihitung langsung dari presensi) */
        foreach ($baris as &$b) $b['berhalangan'] = '';
        unset($b);
        if ($akun['area'] === 'customer' && kolom_ada($pdo, 'presensi', 'status_hadir')) {
            $cek = []; $sekarangTs = time();
            foreach ($baris as $b) {
                if (in_array($b['status'], ['batal', 'selesai'], true) || (int)$b['id_pegawai'] <= 0) continue;
                if (strtotime($b['jadwal']) > $sekarangTs) $cek[(int)$b['id_pegawai'] . '|' . substr($b['jadwal'], 0, 10)] = true;
            }
            if ($cek) {
                $qh = $pdo->prepare("SELECT status_hadir FROM presensi WHERE id_pegawai = ? AND tanggal = ? AND jam_masuk IS NULL AND status_hadir IN ('izin','sakit','alpa') LIMIT 1");
                $hal = [];
                foreach (array_keys($cek) as $kk) {
                    [$pidK, $tglK] = explode('|', $kk);
                    $qh->execute([(int)$pidK, $tglK]);
                    $v = $qh->fetchColumn();
                    if ($v) $hal[$kk] = (string)$v;
                }
                foreach ($baris as &$b) $b['berhalangan'] = $hal[(int)$b['id_pegawai'] . '|' . substr($b['jadwal'], 0, 10)] ?? '';
                unset($b);
            }
        }
        api_out(['ok' => true, 'sekarang' => time(), 'nama_akun' => (string)($akun['nama'] ?? ''), 'data' => $baris]);
    }

    /* buat booking & ganti jadwal memakai logika yang sudah ada (validasi kuota, jam buka, bentrok) */
    /* buka sesi customer lebih dulu, supaya file di bawah selalu melihat login yang benar
       (notice "session sudah aktif" dari file versi lama disembunyikan agar JSON tetap bersih) */
    if ($metode === 'POST' || $metode === 'PUT') {
        rsv_sesi('customer');
        error_reporting(E_ALL & ~E_NOTICE);
    }
    if ($metode === 'POST') {
        $_SERVER['REQUEST_METHOD'] = 'POST';
        require __DIR__ . '/../customer/simpan_booking.php';
        exit;
    }
    if ($metode === 'PUT') {
        if ($id === 0) api_err('Sertakan id_detail: PUT /api/reservasi/{id_detail}.', 422);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST['id_detail'] = $id;
        require __DIR__ . '/../customer/ganti_jadwal.php';
        exit;
    }
    if ($metode === 'PATCH') {
        $akun = api_wajib('admin');
        $idSalon = api_salon_admin($pdo, $akun);
        $status = (string)($body['status'] ?? '');
        if ($id === 0 || !in_array($status, ['dikonfirmasi', 'selesai', 'batal'], true)) api_err('Status harus dikonfirmasi, selesai, atau batal.', 422);
        $c = $pdo->prepare("SELECT COUNT(*) FROM detail_reservasi d JOIN layanan l ON l.id_layanan=d.id_layanan WHERE d.id_reservasi=? AND l.id_salon=?");
        $c->execute([$id, $idSalon]);
        if (!(int)$c->fetchColumn()) api_err('Reservasi tidak ditemukan.', 404);
        $pdo->prepare("UPDATE reservasi SET status=? WHERE id_reservasi=?")->execute([$status, $id]);
        api_out(['ok' => true]);
    }
    api_err('Metode tidak diizinkan.', 405);

/* ===================== JADWAL KERJA PEGAWAI ===================== */
case 'jadwal':
    if ($metode === 'GET' && (string)($_GET['peran'] ?? '') === 'pegawai') {   /* pegawai: jadwal kerjanya sendiri */
        api_muat_pegawai();
        $jd = pg_jadwal($PG);
        $presensi = pg_presensi_hari_ini($pdo, $ID_PEGAWAI);
        $stHari = '';
        if (!$presensi && kolom_ada($pdo, 'presensi', 'status_hadir')) {
            $qs = $pdo->prepare("SELECT status_hadir FROM presensi WHERE id_pegawai = ? AND tanggal = ? LIMIT 1");
            $qs->execute([$ID_PEGAWAI, date('Y-m-d')]);
            $v = (string)$qs->fetchColumn();
            if (in_array($v, ['izin', 'sakit', 'alpa'], true)) $stHari = $v;
        }
        $namaHr = [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $senin = strtotime('monday this week');
        $tgl = [];
        foreach ($namaHr as $no => $h) { $t = strtotime('+' . ($no - 1) . ' day', $senin); $tgl[$no] = date('j', $t) . ' ' . pg_bulan((int)date('n', $t)); }
        $mgg = strtotime('+6 day', $senin);
        $rentang = date('j', $senin) . ' ' . pg_bulan((int)date('n', $senin)) . ' – ' . date('j', $mgg) . ' ' . pg_bulan((int)date('n', $mgg)) . ' ' . date('Y', $mgg);
        $fmtJam = function ($menit) { return rtrim(rtrim(number_format($menit / 60, 1, ',', ''), '0'), ','); };
        $mMasuk = (int)substr($jd['masuk'], 0, 2) * 60 + (int)substr($jd['masuk'], 3, 2);
        $mPulang = (int)substr($jd['pulang'], 0, 2) * 60 + (int)substr($jd['pulang'], 3, 2);
        $menitIstirahat = max(0, min($mPulang, 13 * 60) - max($mMasuk, 12 * 60));   // jam istirahat 12.00 - 13.00 tidak dihitung kerja
        $menitSehari = max(0, ($mPulang - $mMasuk) - $menitIstirahat);
        $jml = count($jd['hari']);
        $libur = array_values(array_diff(array_keys($namaHr), $jd['hari']));
        api_out(['ok' => true, 'hari' => $jd['hari'], 'masuk' => $jd['masuk'], 'pulang' => $jd['pulang'],
                 'nama_hari' => array_values($namaHr), 'tgl' => $tgl, 'rentang' => $rentang, 'hari_ini' => (int)date('N'),
                 'jml_hari' => $jml, 'total_jam' => $fmtJam($jml * $menitSehari), 'jam_sehari' => $fmtJam($menitSehari),
                 'libur' => $libur ? implode(', ', array_map(function ($h) use ($namaHr) { return $namaHr[$h]; }, $libur)) : 'Tidak ada',
                 'presensi' => $presensi, 'status_hari_ini' => $stHari]);
    }
    require_once __DIR__ . '/../tahanan.php';
    if ($metode === 'GET' && isset($_GET['bulan'])) {   /* admin: kalender libur satu bulan (semua pegawai) */
        $akun = api_wajib('admin');
        $idSalon = api_salon_admin($pdo, $akun);
        $bulan = (string)$_GET['bulan'];
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) api_err('Format bulan harus YYYY-MM.', 422);
        $awal = $bulan . '-01';
        $akhir = date('Y-m-t', strtotime($awal));
        $q = $pdo->prepare("SELECT * FROM pegawai WHERE id_salon = ?" . (kolom_ada($pdo, 'pegawai', 'is_owner') ? " AND is_owner = 0" : "") . " ORDER BY id_pegawai");
        $q->execute([$idSalon]);
        $rows = $q->fetchAll();
        $ids = array_map(function ($r) { return (int)$r['id_pegawai']; }, $rows);
        $pilih = [date('Y-m'), date('Y-m', strtotime('first day of next month')), date('Y-m', strtotime('first day of next month +1 month'))];
        $peta = jadwal_bulanan_peta($pdo, $ids, array_unique(array_merge([$bulan], $pilih)));
        $libP = jadwal_libur_peta($pdo, $ids, $awal, $akhir);
        /* tanggal yang sudah punya booking (tidak bisa diliburkan) */
        $kunci = [];
        if ($ids) {
            $bq = $pdo->prepare(
                "SELECT d.id_pegawai, d.jadwal, d.id_reservasi, d.nama_pelanggan FROM detail_reservasi d
                 JOIN reservasi r ON r.id_reservasi = d.id_reservasi LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
                 WHERE d.id_pegawai IN (" . implode(',', $ids) . ") AND d.jadwal >= ? AND d.jadwal < ?
                   AND r.status <> 'batal' AND (t.status_bayar IS NULL OR t.status_bayar <> 'ditolak')");
            $bq->execute([max(date('Y-m-d'), $awal) . ' 00:00:00', date('Y-m-d', strtotime($akhir . ' +1 day')) . ' 00:00:00']);
            $sdh = [];
            foreach ($bq->fetchAll() as $r) {
                $k = (int)$r['id_pegawai'] . '|' . substr($r['jadwal'], 0, 10) . '|' . $r['id_reservasi'] . '|' . $r['nama_pelanggan'];
                if (isset($sdh[$k])) continue;
                $sdh[$k] = true;
                $kunci[(int)$r['id_pegawai']][substr($r['jadwal'], 0, 10)] = ($kunci[(int)$r['id_pegawai']][substr($r['jadwal'], 0, 10)] ?? 0) + 1;
            }
        }
        $daftar = [];
        foreach ($rows as $r) {
            $pid = (int)$r['id_pegawai'];
            $dasar = jadwal_hari_dasar($r['hari_kerja'] ?? '');
            $baris = $peta[$pid][$bulan] ?? null;
            $libur = [];
            for ($t = strtotime($awal); $t <= strtotime($akhir); $t += 86400) {
                $tg = date('Y-m-d', $t);
                $st = jadwal_status_tanggal($pdo, $dasar, $baris, $libP[$pid] ?? [], $tg);
                if ($st === 'libur') $libur[] = $tg;
            }
            $daftar[] = ['id' => $pid, 'nama' => $r['nama_pegawai'], 'keahlian' => (string)($r['specialist'] ?? ''),
                         'diatur' => $baris !== null, 'libur' => $libur, 'terkunci' => (object)($kunci[$pid] ?? [])];
        }
        $opsi = [];
        foreach ($pilih as $b) {
            $n = 0;
            foreach ($ids as $i) if (isset($peta[$i][$b])) $n++;
            $opsi[] = ['nilai' => $b, 'label' => jadwal_nama_bulan($b), 'lengkap' => ($b <= date('Y-m')) || ($ids && $n === count($ids)), 'terisi' => $n];
        }
        $sqlKurang = jadwal_sql_kurang($pdo);
        api_out(['ok' => true, 'tabel_ada' => $sqlKurang === '', 'sql' => $sqlKurang,
                 'bulan' => $bulan, 'label' => jadwal_nama_bulan($bulan), 'bulan_ini' => date('Y-m'), 'hari_ini' => date('Y-m-d'),
                 'awal_hari' => (int)date('N', strtotime($awal)), 'jml_hari' => (int)date('t', strtotime($awal)),
                 'pegawai' => $daftar, 'pilihan' => $opsi, 'pengingat' => jadwal_pengingat($pdo, $idSalon)]);
    }
    if ($metode === 'GET') {   /* admin: jadwal mingguan semua pegawai + presensi hari ini */
        $akun = api_wajib('admin');
        $idSalon = api_salon_admin($pdo, $akun);
        $sl = $pdo->prepare("SELECT jam_operasional FROM salon WHERE id_salon = ?");
        $sl->execute([$idSalon]);
        [$jMasuk, $jPulang] = api_pisah_jam($sl->fetchColumn());
        $kolomAda = kolom_ada($pdo, 'pegawai', 'hari_kerja') && kolom_ada($pdo, 'pegawai', 'jam_masuk') && kolom_ada($pdo, 'pegawai', 'jam_pulang');
        [$hadir, $statusHari] = api_presensi_map($pdo, $idSalon);
        $q = $pdo->prepare("SELECT * FROM pegawai WHERE id_salon = ?" . (kolom_ada($pdo, 'pegawai', 'is_owner') ? " AND is_owner = 0" : "") . " ORDER BY id_pegawai");
        $q->execute([$idSalon]);
        $rowsP = $q->fetchAll();
        $senin = strtotime('monday this week');
        $bulanPekan = [];
        for ($n = 1; $n <= 7; $n++) $bulanPekan[] = date('Y-m', strtotime('+' . ($n - 1) . ' day', $senin));
        $idsP = array_map(function ($r) { return (int)$r['id_pegawai']; }, $rowsP);
        $petaP = jadwal_bulanan_peta($pdo, $idsP, $bulanPekan);
        $libPk = jadwal_libur_peta($pdo, $idsP, date('Y-m-d', $senin), date('Y-m-d', strtotime('+6 day', $senin)));
        $daftar = [];
        foreach ($rowsP as $r) {
            $masuk = $jMasuk; $pulang = $jPulang;
            if (!empty($r['jam_masuk']))  $masuk  = substr($r['jam_masuk'], 0, 5);
            if (!empty($r['jam_pulang'])) $pulang = substr($r['jam_pulang'], 0, 5);
            $pid = (int)$r['id_pegawai'];
            $dasar = jadwal_hari_dasar($r['hari_kerja'] ?? '');
            $hari = [];   /* hari kerja pekan ini menurut jadwal bulan tiap tanggalnya */
            for ($n = 1; $n <= 7; $n++) {
                $bln = $bulanPekan[$n - 1];
                $tgN = date('Y-m-d', strtotime('+' . ($n - 1) . ' day', $senin));
                if (jadwal_status_tanggal($pdo, $dasar, $petaP[$pid][$bln] ?? null, $libPk[$pid] ?? [], $tgN) === '') $hari[] = $n;
            }
            $daftar[] = ['id' => $pid, 'nama' => $r['nama_pegawai'], 'keahlian' => (string)($r['specialist'] ?? ''),
                         'hari' => $hari, 'masuk' => $masuk, 'pulang' => $pulang,
                         'hadir' => isset($hadir[$pid]), 'waktu_hadir' => $hadir[$pid] ?? '',
                         'status' => $statusHari[$pid] ?? ''];
        }
        $nm = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $tgl = [];
        for ($n = 1; $n <= 7; $n++) { $t = strtotime('+' . ($n - 1) . ' day', $senin); $tgl[$n] = date('j', $t) . ' ' . $nm[(int)date('n', $t)]; }
        $mgg = strtotime('+6 day', $senin);
        $rentang = date('j', $senin) . ' ' . $nm[(int)date('n', $senin)] . ' – ' . date('j', $mgg) . ' ' . $nm[(int)date('n', $mgg)] . ' ' . date('Y', $mgg);
        api_out(['ok' => true, 'kolom_ada' => $kolomAda,
                 'sql' => "ALTER TABLE pegawai\n  ADD hari_kerja VARCHAR(20) NULL,\n  ADD jam_masuk TIME NULL,\n  ADD jam_pulang TIME NULL;",
                 'hari_ini' => (int)date('N'), 'tgl' => $tgl, 'rentang' => $rentang, 'pegawai' => $daftar,
                 'pengingat' => jadwal_pengingat($pdo, $idSalon)]);
    }
    if ($metode !== 'PUT') api_err('Gunakan GET /api/jadwal atau PUT /api/jadwal/{id_pegawai}.', 405);
    $akun = api_wajib('admin');
    $idSalon = api_salon_admin($pdo, $akun);
    if (isset($_GET['bulan'])) {   /* simpan tanggal libur satu pegawai pada satu bulan: PUT /api/jadwal/{id_pegawai}?bulan=YYYY-MM */
        $bulan = (string)$_GET['bulan'];
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) api_err('Format bulan harus YYYY-MM.', 422);
        if ($bulan < date('Y-m')) api_err('Jadwal bulan yang sudah lewat tidak bisa diubah.', 422);
        if ($id <= 0) api_err('Sertakan id pegawai.', 422);
        $sqlKurang = jadwal_sql_kurang($pdo);
        if ($sqlKurang !== '') api_err('Tabel jadwal belum lengkap di database. Jalankan SQL-nya di phpMyAdmin dulu.', 400);
        $pq = $pdo->prepare("SELECT id_pegawai, nama_pegawai FROM pegawai WHERE id_pegawai = ? AND id_salon = ?" . (kolom_ada($pdo, 'pegawai', 'is_owner') ? " AND is_owner = 0" : ""));
        $pq->execute([$id, $idSalon]);
        $pg = $pq->fetch();
        if (!$pg) api_err('Pegawai tidak ditemukan.', 404);
        $awal = $bulan . '-01';
        $akhir = date('Y-m-t', strtotime($awal));
        $mulai = max(date('Y-m-d'), $awal);   /* tanggal yang sudah lewat tidak diubah */
        $daftarLibur = is_array($body['libur'] ?? null) ? $body['libur'] : [];
        $bersih = [];
        foreach ($daftarLibur as $t) {
            $t = (string)$t;
            $d = DateTime::createFromFormat('Y-m-d', $t);
            if (!$d || $d->format('Y-m-d') !== $t) api_err('Format tanggal tidak valid.', 422);
            if ($t >= $mulai && $t <= $akhir) $bersih[$t] = true;
        }
        /* tanggal yang sudah punya booking tidak boleh diliburkan */
        $bq = $pdo->prepare(
            "SELECT d.jadwal, d.id_reservasi, d.nama_pelanggan FROM detail_reservasi d
             JOIN reservasi r ON r.id_reservasi = d.id_reservasi LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
             WHERE d.id_pegawai = ? AND d.jadwal >= ? AND d.jadwal < ?
               AND r.status <> 'batal' AND (t.status_bayar IS NULL OR t.status_bayar <> 'ditolak')");
        $bq->execute([$id, $mulai . ' 00:00:00', date('Y-m-d', strtotime($akhir . ' +1 day')) . ' 00:00:00']);
        $bentrok = [];
        foreach ($bq->fetchAll() as $r) {
            $t = substr($r['jadwal'], 0, 10);
            if (isset($bersih[$t])) $bentrok[$t] = date('j', strtotime($t));
        }
        if ($bentrok) {
            ksort($bentrok);
            api_err('Tanggal ' . implode(', ', $bentrok) . ' sudah ada booking untuk ' . $pg['nama_pegawai'] . ', jadi tidak bisa diliburkan.', 409);
        }
        $pdo->beginTransaction();
        try {
            /* tanggal libur yang sudah lewat di bulan ini tetap disimpan; sisanya diganti */
            $lama = $pdo->prepare("SELECT tgl_libur FROM jadwal_bulanan WHERE id_pegawai = ? AND bulan = ?");
            $lama->execute([$id, $bulan]);
            $baris = $lama->fetch();
            $gabung = [];
            if ($baris) foreach (jadwal_libur_daftar($baris['tgl_libur']) as $t => $_) if ($t < $mulai) $gabung[$t] = true;
            foreach ($bersih as $t => $_) $gabung[$t] = true;
            ksort($gabung);
            $teks = implode(',', array_keys($gabung));
            if ($baris) $pdo->prepare("UPDATE jadwal_bulanan SET hari_kerja = '1,2,3,4,5,6,7', tgl_libur = ? WHERE id_pegawai = ? AND bulan = ?")->execute([$teks, $id, $bulan]);
            else $pdo->prepare("INSERT INTO jadwal_bulanan (id_pegawai, bulan, hari_kerja, tgl_libur) VALUES (?, ?, '1,2,3,4,5,6,7', ?)")->execute([$id, $bulan, $teks]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            api_err('Gagal menyimpan jadwal.', 500);
        }
        api_out(['ok' => true, 'jumlah' => count($bersih)]);
    }
    if ($id <= 0) api_err('Sertakan id pegawai: PUT /api/jadwal/{id_pegawai}.', 422);
    if (!(kolom_ada($pdo, 'pegawai', 'hari_kerja') && kolom_ada($pdo, 'pegawai', 'jam_masuk') && kolom_ada($pdo, 'pegawai', 'jam_pulang'))) {
        api_err('Kolom jadwal belum ada di tabel pegawai (hari_kerja, jam_masuk, jam_pulang).', 400);
    }
    $hanyaJam = !array_key_exists('hari', $body);   /* Atur Jam Masuk: hanya jam, hari kerja tidak diubah */
    $hari = $body['hari'] ?? [];
    if (is_string($hari)) $hari = explode(',', $hari);
    $hari = array_values(array_unique(array_filter(array_map('intval', (array)$hari), function ($h) { return $h >= 1 && $h <= 7; })));
    $masuk = (string)($body['masuk'] ?? ''); $pulang = (string)($body['pulang'] ?? '');
    if (!$hanyaJam && !$hari) api_err('Pilih minimal satu hari kerja.', 422);
    if (!preg_match('/^\d{2}:\d{2}$/', $masuk) || !preg_match('/^\d{2}:\d{2}$/', $pulang) || $pulang <= $masuk) api_err('Jam pulang harus setelah jam masuk.', 422);
    sort($hari);
    $c = $pdo->prepare("SELECT COUNT(*) FROM pegawai WHERE id_pegawai=? AND id_salon=?");
    $c->execute([$id, $idSalon]);
    if (!(int)$c->fetchColumn()) api_err('Pegawai tidak ditemukan.', 404);
    if ($hanyaJam) {
        $pdo->prepare("UPDATE pegawai SET jam_masuk=?, jam_pulang=? WHERE id_pegawai=? AND id_salon=?")
            ->execute([$masuk . ':00', $pulang . ':00', $id, $idSalon]);
        api_out(['ok' => true]);
    }
    $pdo->prepare("UPDATE pegawai SET hari_kerja=?, jam_masuk=?, jam_pulang=? WHERE id_pegawai=? AND id_salon=?")
        ->execute([implode(',', $hari), $masuk . ':00', $pulang . ':00', $id, $idSalon]);
    /* hari di jendela Ubah berlaku untuk bulan ini: bila bulan ini sudah punya jadwal bulanan, ikut diperbarui */
    if (jadwal_bulanan_ada($pdo)) {
        $pdo->prepare("UPDATE jadwal_bulanan SET hari_kerja = ? WHERE id_pegawai = ? AND bulan = ?")->execute([implode(',', $hari), $id, date('Y-m')]);
    }
    api_out(['ok' => true]);

/* ======================== PROFIL ADMIN ======================== */
case 'profil':
    if ($metode === 'GET' && (string)($_GET['peran'] ?? '') === 'pegawai') {   /* pegawai: data diri sendiri */
        api_muat_pegawai();
        api_out(['ok' => true, 'data' => [
            'nama' => $PG['nama_pegawai'], 'telepon' => (string)($PG['no_hp'] ?? ''), 'email' => (string)($PG['email'] ?? ''),
            'alamat' => (string)($PG['alamat'] ?? ''), 'jabatan' => !empty($PG['specialist']) ? $PG['specialist'] : 'Pegawai',
            'salon' => $pegawai['salon'], 'peran' => $pegawai['peran'], 'inisial' => $pegawai['inisial'],
            'presensi' => (bool)pg_presensi_hari_ini($pdo, $ID_PEGAWAI),
            'aktif' => (($PG['status'] ?? 'aktif') !== 'nonaktif'),
            'kehadiran' => (function () use ($pdo, $ID_PEGAWAI) {
                $pm = pg_presensi_hari_ini($pdo, $ID_PEGAWAI);
                if ($pm) return 'Masuk pukul ' . $pm['jam'];
                if (kolom_ada($pdo, 'presensi', 'status_hadir')) {
                    $q = $pdo->prepare("SELECT status_hadir FROM presensi WHERE id_pegawai = ? AND tanggal = ? LIMIT 1");
                    $q->execute([$ID_PEGAWAI, date('Y-m-d')]);
                    $v = (string)$q->fetchColumn();
                    if (in_array($v, ['izin', 'sakit', 'alpa'], true)) return ucfirst($v);
                }
                return 'Belum presensi';
            })(),
        ]]);
    }
    if ($metode === 'GET') {   /* admin: data akun sendiri */
        $akun = api_wajib('admin');
        $q = $pdo->prepare("SELECT nama, no_hp, email FROM user WHERE id_user = ?");
        $q->execute([(int)$akun['id']]);
        $u = $q->fetch();
        if (!$u) api_err('Akun tidak ditemukan.', 404);
        api_out(['ok' => true, 'data' => ['nama' => $u['nama'], 'telepon' => (string)($u['no_hp'] ?? ''), 'email' => $u['email'], 'peran' => 'Pemilik / Admin Salon']]);
    }
    if ($metode !== 'PUT') api_err('Gunakan GET atau PUT /api/profil.', 405);
    if ((string)($_GET['peran'] ?? '') === 'pegawai' || (!api_akun('admin') && api_akun('pegawai'))) {   // profil pegawai (?peran=pegawai bila admin juga login)
        api_jalankan_pegawai('simpan_profil.php');
    }
    $akun = api_wajib('admin');
    $nama = trim((string)($body['namaPemilik'] ?? '')); $hp = trim((string)($body['telepon'] ?? '')); $email = trim((string)($body['email'] ?? ''));
    if ($nama === '') api_err('Nama pemilik wajib diisi.', 422);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) api_err('Format email tidak valid.', 422);
    $c = $pdo->prepare("SELECT COUNT(*) FROM user WHERE email=? AND id_user<>?");
    $c->execute([$email, (int)$akun['id']]);
    if ((int)$c->fetchColumn() > 0) api_err('Email sudah dipakai akun lain.', 409);
    $pdo->prepare("UPDATE user SET nama=?, no_hp=?, email=? WHERE id_user=?")->execute([$nama, $hp, $email, (int)$akun['id']]);
    rsv_sesi('admin');
    $_SESSION['user']['nama'] = $nama;
    session_write_close();
    api_out(['ok' => true]);

/* ===== PESANAN MASUK (pegawai menerima / menolak bukti bayar) ===== */
case 'pesanan':
    if ($metode === 'GET') {   /* pegawai: pesanan miliknya. ?tampil=reservasi = daftar reservasi + isi invoice */
        api_muat_pegawai();
        $semua = pg_ambil_pesanan($pdo, $ID_PEGAWAI);
        if ((string)($_GET['tampil'] ?? '') !== 'reservasi') {
            api_out(['ok' => true, 'pesanan' => pg_untuk_kartu($semua, $PG)]);
        }
        $daftarRes = [];
        foreach ($semua as $p) {
            if (!in_array($p['status_res'], ['dikonfirmasi', 'selesai'], true)) continue;
            $r = pg_ringkas($p);
            $items = [];
            foreach ($p['items'] as $it) {
                $items[] = ['nama' => $it['nama'], 'layanan' => $it['layanan'], 'pegawai' => $it['pegawai'],
                            'tanggal' => pg_tgl_hari($it['jadwal']), 'jam' => date('H.i', strtotime($it['jadwal'])), 'harga' => (int)$it['harga']];
            }
            $daftarRes[] = [
                'id' => $p['id'], 'kode' => $p['kode'], 'pelanggan' => $p['nama'], 'telepon' => $p['telepon'],
                'dibuat' => pg_tgl_hari($p['dibuat']) . ' · ' . date('H.i', strtotime($p['dibuat'])),
                'status' => $p['status_res'],
                'terbit' => $p['tgl_terbit'] ? pg_tgl_hari($p['tgl_terbit']) . ' · ' . date('H.i', strtotime($p['tgl_terbit'])) : '',
                'items' => $items, 'total' => (int)$p['total'],
                'jadwal' => $r['awal'], 'tanggal_iso' => date('Y-m-d', strtotime($r['awal'])),
                'tanggal' => pg_tgl($r['awal']), 'jam' => date('H:i', strtotime($r['awal'])),
            ];
        }
        usort($daftarRes, function ($a, $b) { return strcmp($a['jadwal'], $b['jadwal']); });
        api_out(['ok' => true, 'salon' => $pegawai['salon'], 'reservasi' => $daftarRes]);
    }
    if ($metode !== 'PATCH') api_err('Gunakan GET /api/pesanan atau PATCH /api/pesanan/{id_reservasi}: {"aksi":"terima|tolak","alasan":"..."}.', 405);
    if (!api_akun('pegawai')) api_err('Perlu login sebagai pegawai.', 401);
    if ($id <= 0) api_err('Sertakan id reservasi.', 422);
    $_POST['id'] = $id;
    $_POST['aksi'] = (string)($body['aksi'] ?? '');
    $_POST['alasan'] = (string)($body['alasan'] ?? '');
    api_jalankan_pegawai('proses_pesanan.php');

/* ====================== PRESENSI PEGAWAI ====================== */
case 'presensi':
    if ($metode === 'PUT') {   /* admin menandai izin / sakit / alpa untuk hari ini */
        $akun = api_wajib('admin');
        $idSalon = api_salon_admin($pdo, $akun);
        $pid = (int)$id;
        $st = strtolower(trim((string)($body['status'] ?? '')));
        if (!in_array($st, ['izin', 'sakit', 'alpa', 'hapus'], true)) api_err('Status harus izin, sakit, alpa, atau hapus.', 422);
        $c = $pdo->prepare("SELECT COUNT(*) FROM pegawai WHERE id_pegawai = ? AND id_salon = ?");
        $c->execute([$pid, $idSalon]);
        if (!(int)$c->fetchColumn()) api_err('Pegawai tidak ditemukan.', 404);
        if (!kolom_ada($pdo, 'presensi', 'status_hadir')) {
            api_out(['ok' => false, 'pesan' => 'Kolom status_hadir belum ada di tabel presensi.',
                     'sql' => "ALTER TABLE presensi\n  ADD status_hadir ENUM('hadir','izin','sakit','alpa') NOT NULL DEFAULT 'hadir';"], 400);
        }
        $tgl = date('Y-m-d');
        $a = $pdo->prepare("SELECT COUNT(*) FROM presensi WHERE id_pegawai = ? AND tanggal = ? AND jam_masuk IS NOT NULL");
        $a->execute([$pid, $tgl]);
        if ((int)$a->fetchColumn()) api_err('Pegawai ini sudah presensi masuk hari ini.', 409);
        $pdo->prepare("DELETE FROM presensi WHERE id_pegawai = ? AND tanggal = ? AND jam_masuk IS NULL")->execute([$pid, $tgl]);
        if ($st !== 'hapus') {
            $pdo->prepare("INSERT INTO presensi (id_pegawai, tanggal, jam_masuk, status_hadir) VALUES (?, ?, NULL, ?)")->execute([$pid, $tgl, $st]);
        }
        api_out(['ok' => true, 'status' => $st === 'hapus' ? '' : $st]);
    }
    if ($metode !== 'POST') api_err('Gunakan POST /api/presensi (foto, atau status=izin|sakit).', 405);
    if (!api_akun('pegawai')) api_err('Perlu login sebagai pegawai.', 401);
    $_POST['status'] = (string)($body['status'] ?? ($_POST['status'] ?? ''));
    api_jalankan_pegawai('kirim_presensi.php');

/* ======================== INVOICE ======================== */
case 'invoice':
    if ($metode !== 'POST') api_err('Gunakan POST /api/invoice/{id_reservasi}.', 405);
    if (!api_akun('pegawai')) api_err('Perlu login sebagai pegawai.', 401);
    if ($id <= 0) api_err('Sertakan id reservasi.', 422);
    $_POST['id'] = $id;
    api_jalankan_pegawai('cetak_invoice.php');

/* ================== DASHBOARD ADMIN ================== */
/* GET /api/dashboard  -> ringkasan harian salon milik admin yang login */
case 'dashboard':
    if ($metode !== 'GET') api_err('Metode tidak diizinkan.', 405);
    header('Cache-Control: no-store');

    /* ---- ?peran=pegawai : dashboard pegawai (memakai helper pegawai/_pegawai.php yang sudah ada) ---- */
    if ((string)($_GET['peran'] ?? '') === 'pegawai') {
        api_wajib('pegawai');
        define('PG_AJAX', true);                 // _pegawai.php menjawab JSON (bukan redirect) bila belum login
        rsv_sesi('pegawai');
        error_reporting(E_ALL & ~E_NOTICE);
        require api_pegawai_file('_pegawai.php'); // menyediakan $PG, $ID_PEGAWAI, $pegawai, pg_*()

        $semuaPesanan = pg_ambil_pesanan($pdo, $ID_PEGAWAI);
        $hitung = ['menunggu' => 0, 'dikonfirmasi' => 0, 'selesai' => 0];
        $bookingHariIni = [];
        $hariIniStr = date('Y-m-d');

        foreach ($semuaPesanan as $p) {
            if ($p['status'] === 'menunggu') {
                $hitung['menunggu']++;
            } elseif ($p['status'] === 'dikonfirmasi') {
                if ($p['status_res'] === 'selesai') $hitung['selesai']++;
                else                                $hitung['dikonfirmasi']++;
            }
            if ($p['status'] === 'ditolak') continue;

            $punyaku = array_values(array_filter($p['items'], function ($it) use ($hariIniStr) {
                return $it['saya'] && substr($it['jadwal'], 0, 10) === $hariIniStr;
            }));
            if (!$punyaku) continue;

            $label = $p['status'] === 'menunggu' ? 'Menunggu' : ($p['status_res'] === 'selesai' ? 'Selesai' : 'Dikonfirmasi');
            $perOrang = [];
            foreach ($punyaku as $it) { $perOrang[$it['nama']][] = $it; }
            foreach ($perOrang as $namaOrang => $its) {
                $bookingHariIni[] = [
                    'kode'      => $p['kode'],
                    'pelanggan' => $namaOrang . ($namaOrang !== $p['nama'] ? ' (dipesan ' . $p['nama'] . ')' : ''),
                    'layanan'   => implode(' + ', array_values(array_unique(array_column($its, 'layanan')))),
                    'jam'       => pg_jam(min(array_column($its, 'jadwal'))),
                    'status'    => $label,
                ];
            }
        }
        usort($bookingHariIni, function ($a, $b) { return strcmp($a['jam'], $b['jam']); });

        $jadwalKerja  = pg_jadwal($PG);
        $kerjaHariIni = in_array((int)date('N'), $jadwalKerja['hari'], true);
        $presensiHariIni = pg_presensi_hari_ini($pdo, $ID_PEGAWAI);

        $adaStatus = kolom_ada($pdo, 'presensi', 'status_hadir');
        $rq = $pdo->prepare("SELECT tanggal, jam_masuk" . ($adaStatus ? ", status_hadir" : "") . " FROM presensi WHERE id_pegawai = ? AND tanggal >= ?");
        $rq->execute([$ID_PEGAWAI, date('Y-m-d', strtotime('-7 day'))]);
        $hadir = [];
        $stRiw = []; $statusHariIni = '';
        foreach ($rq->fetchAll() as $row) {
            $hadir[$row['tanggal']] = $row['jam_masuk'] ? substr($row['jam_masuk'], 0, 5) : null;
            $stRiw[$row['tanggal']] = $row['jam_masuk'] ? 'hadir' : ($adaStatus && in_array($row['status_hadir'], ['izin', 'sakit', 'alpa'], true) ? $row['status_hadir'] : '');
        }
        $statusHariIni = $stRiw[date('Y-m-d')] ?? '';
        $riwayatPres = [];
        for ($mundur = 1; $mundur <= 7 && count($riwayatPres) < 4; $mundur++) {
            $t = strtotime("-$mundur day");
            if (!in_array((int)date('N', $t), $jadwalKerja['hari'], true)) continue;
            $riwayatPres[] = ['hari' => pg_hari((int)date('N', $t)) . ' ' . date('j', $t), 'jam' => $hadir[date('Y-m-d', $t)] ?? null, 'status' => $stRiw[date('Y-m-d', $t)] ?? ''];
        }

        api_out([
            'ok' => true, 'sekarang' => time(), 'tanggal_teks' => pg_tgl_hari(date('Y-m-d H:i:s')),
            'pegawai' => ['nama' => $pegawai['nama'], 'panggilan' => $pegawai['panggilan']],
            'salon' => $PG['nama_salon'],
            'stat' => ['total' => count($semuaPesanan), 'menunggu' => $hitung['menunggu'],
                       'dikonfirmasi' => $hitung['dikonfirmasi'], 'selesai' => $hitung['selesai']],
            'booking' => $bookingHariIni, 'maks_orang' => PG_MAKS_ORANG,
            'jadwal' => ['kerja' => $kerjaHariIni, 'masuk' => $jadwalKerja['masuk'], 'pulang' => $jadwalKerja['pulang'],
                         'masuk_ts' => strtotime(date('Y-m-d') . ' ' . $jadwalKerja['masuk']),
                         'pulang_ts' => strtotime(date('Y-m-d') . ' ' . $jadwalKerja['pulang'])],
            'menit_pengingat' => 30,
            'presensi' => $presensiHariIni,
            'status_hari_ini' => $statusHariIni,
            'riwayat' => $riwayatPres,
        ]);
    }

    /* ---- default: dashboard admin ---- */
    $akun = api_wajib('admin');
    $idSalon = api_salon_admin($pdo, $akun);

    $skalar = function (string $sql, array $p) use ($pdo) {
        $q = $pdo->prepare($sql); $q->execute($p); return $q->fetchColumn();
    };
    $SQL_SALON = "(SELECT d.id_reservasi FROM detail_reservasi d JOIN layanan l ON l.id_layanan = d.id_layanan WHERE l.id_salon = ?)";
    $fmt = 'Y-m-d 00:00:00';
    $hariIni = strtotime('today');
    $hariKe = function (int $mundur) use ($hariIni, $fmt) { return date($fmt, strtotime("-$mundur day", $hariIni)); };

    $rsvHari = function (string $a, string $b) use ($skalar, $idSalon): int {
        return (int)$skalar(
            "SELECT COUNT(DISTINCT r.id_reservasi) FROM reservasi r
             JOIN detail_reservasi d ON d.id_reservasi = r.id_reservasi
             JOIN layanan l ON l.id_layanan = d.id_layanan
             WHERE l.id_salon = ? AND r.status <> 'batal' AND d.jadwal >= ? AND d.jadwal < ?", [$idSalon, $a, $b]);
    };
    $incHari = function (string $a, string $b) use ($skalar, $idSalon): int {
        return (int)$skalar(
            "SELECT COALESCE(SUM(t.total_biaya), 0) FROM invoice i
             JOIN transaksi t ON t.id_transaksi = i.id_transaksi
             WHERE i.tanggal_terbit >= ? AND i.tanggal_terbit < ?
               AND t.id_reservasi IN (SELECT d.id_reservasi FROM detail_reservasi d JOIN layanan l ON l.id_layanan = d.id_layanan WHERE l.id_salon = ?)",
            [$a, $b, $idSalon]);
    };

    $mulaiIni = $hariKe(0); $mulaiBsk = date($fmt, strtotime('+1 day', $hariIni)); $mulaiKmrn = $hariKe(1);

    $stat = [
        'rsv_ini'        => $rsvHari($mulaiIni, $mulaiBsk),
        'rsv_kemarin'    => $rsvHari($mulaiKmrn, $mulaiIni),
        'income_ini'     => $incHari($mulaiIni, $mulaiBsk),
        'income_kemarin' => $incHari($mulaiKmrn, $mulaiIni),
        'pegawai'        => (int)$skalar("SELECT COUNT(*) FROM pegawai WHERE id_salon = ?", [$idSalon]),
        'pegawai_masuk'  => (int)$skalar(
            "SELECT COUNT(DISTINCT p.id_pegawai) FROM presensi p JOIN pegawai g ON g.id_pegawai = p.id_pegawai
             WHERE g.id_salon = ? AND p.tanggal = ? AND p.jam_masuk IS NOT NULL", [$idSalon, date('Y-m-d', $hariIni)]),
        'menunggu'       => (int)$skalar(
            "SELECT COUNT(*) FROM reservasi r JOIN transaksi t ON t.id_reservasi = r.id_reservasi
             WHERE r.status = 'menunggu' AND t.status_bayar = 'menunggu' AND r.id_reservasi IN $SQL_SALON", [$idSalon]),
    ];

    /* 5 reservasi terbaru */
    $q = $pdo->prepare(
        "SELECT r.id_reservasi, r.status, u.nama FROM reservasi r JOIN user u ON u.id_user = r.id_user
         WHERE r.id_reservasi IN $SQL_SALON ORDER BY r.tanggal_dibuat DESC, r.id_reservasi DESC LIMIT 5");
    $q->execute([$idSalon]);
    $terbaru = [];
    foreach ($q->fetchAll() as $r) {
        $d = $pdo->prepare(
            "SELECT l.nama_layanan, d.jadwal FROM detail_reservasi d JOIN layanan l ON l.id_layanan = d.id_layanan
             WHERE d.id_reservasi = ? AND l.id_salon = ? ORDER BY d.jadwal");
        $d->execute([$r['id_reservasi'], $idSalon]);
        $baris = $d->fetchAll();
        $terbaru[] = [
            'nama'    => $r['nama'],
            'layanan' => implode(' + ', array_values(array_unique(array_column($baris, 'nama_layanan')))),
            'jadwal'  => $baris ? $baris[0]['jadwal'] : null,
            'status'  => $r['status'],
        ];
    }

    /* pendapatan 7 hari terakhir */
    $pendapatan = [];
    for ($i = 6; $i >= 0; $i--) {
        $a = strtotime("-$i day", $hariIni);
        $pendapatan[] = [
            'tanggal' => date('Y-m-d', $a),
            'jumlah'  => $incHari(date($fmt, $a), date($fmt, strtotime('+1 day', $a))),
        ];
    }

    /* layanan terlaris */
    $q = $pdo->prepare(
        "SELECT l.nama_layanan, COUNT(*) AS n FROM detail_reservasi d
         JOIN layanan l ON l.id_layanan = d.id_layanan JOIN reservasi r ON r.id_reservasi = d.id_reservasi
         WHERE l.id_salon = ? AND r.status <> 'batal'
         GROUP BY l.id_layanan, l.nama_layanan ORDER BY n DESC LIMIT 4");
    $q->execute([$idSalon]);
    $terlaris = [];
    foreach ($q->fetchAll() as $l) $terlaris[] = ['nama' => $l['nama_layanan'], 'jumlah' => (int)$l['n']];

    api_out(['ok' => true, 'sekarang' => time(), 'hari_ini' => date('Y-m-d', $hariIni),
             'stat' => $stat, 'terbaru' => $terbaru, 'pendapatan' => $pendapatan, 'terlaris' => $terlaris]);

/* ================== LAPORAN ADMIN ================== */
/* GET /api/laporan?bulan=11&tahun=2026 -> data transaksi salon milik admin untuk satu bulan */
case 'laporan':
    if ($metode !== 'GET') api_err('Metode tidak diizinkan.', 405);
    header('Cache-Control: no-store');
    $akun = api_wajib('admin');
    $idSalon = api_salon_admin($pdo, $akun);

    $bulan = (int)($_GET['bulan'] ?? date('n'));
    $tahun = (int)($_GET['tahun'] ?? date('Y'));
    if ($bulan < 1 || $bulan > 12) $bulan = (int)date('n');
    if (!in_array($tahun, [2025, 2026, 2027], true)) $tahun = (int)date('Y');

    $q = $pdo->prepare("SELECT nama_salon, kota FROM salon WHERE id_salon = ?");
    $q->execute([$idSalon]);
    $s = $q->fetch() ?: [];
    $salonInfo = ['nama' => $s['nama_salon'] ?? '', 'kota' => $s['kota'] ?? ''];

    $q = $pdo->prepare("SELECT id_layanan, nama_layanan, harga FROM layanan WHERE id_salon = ? ORDER BY id_layanan");
    $q->execute([$idSalon]);
    $layananL = [];
    foreach ($q->fetchAll() as $r) $layananL[] = ['id' => (int)$r['id_layanan'], 'nama' => $r['nama_layanan'], 'harga' => (int)$r['harga']];

    $q = $pdo->prepare("SELECT id_pegawai, nama_pegawai, specialist FROM pegawai WHERE id_salon = ? ORDER BY id_pegawai");
    $q->execute([$idSalon]);
    $pegawaiL = [];
    foreach ($q->fetchAll() as $r) $pegawaiL[] = ['id' => (int)$r['id_pegawai'], 'nama' => $r['nama_pegawai'], 'keahlian' => ($r['specialist'] ?? '') !== '' ? $r['specialist'] : 'Pegawai'];

    $q = $pdo->prepare(
        "SELECT r.id_reservasi, " . (kolom_ada($pdo, 'reservasi', 'no_urut') ? 'r.no_urut' : 'NULL AS no_urut') . ", r.status AS st_rsv, r.tanggal_dibuat, u.nama AS pemesan,
                d.nama_pelanggan, d.jadwal, d.id_layanan, d.id_pegawai, l.harga + " . (kolom_ada($pdo, 'detail_reservasi', 'biaya_tambahan') ? 'COALESCE(d.biaya_tambahan, 0)' : '0') . " AS harga, t.status_bayar
         FROM detail_reservasi d
         JOIN layanan l   ON l.id_layanan = d.id_layanan
         JOIN reservasi r ON r.id_reservasi = d.id_reservasi
         LEFT JOIN user u ON u.id_user = r.id_user
         LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
         WHERE l.id_salon = ?
         ORDER BY r.id_reservasi, d.jadwal, d.id_detail");
    $q->execute([$idSalon]);

    $bk = [];
    foreach ($q->fetchAll() as $r) {
        $kode = sprintf('RSV-%03d', (int)($r['no_urut'] ?? 0) ?: (int)$r['id_reservasi']);
        if (!isset($bk[$kode])) {
            $bk[$kode] = [
                'kode' => $kode, 'pemesan' => $r['pemesan'] ?? '-', 'dibuat' => $r['tanggal_dibuat'],
                'bayar' => $r['status_bayar'] === 'lunas' ? 'lunas' : 'menunggu',
                'batal' => ($r['st_rsv'] === 'batal') || ($r['status_bayar'] === 'ditolak'),
                'selesai' => $r['st_rsv'] === 'selesai', 'orang' => [],
            ];
        }
        $bk[$kode]['orang'][] = [
            'nama' => $r['nama_pelanggan'], 'layanan' => (int)$r['id_layanan'], 'pegawai' => (int)$r['id_pegawai'],
            'jadwal' => $r['jadwal'], 'ts' => strtotime($r['jadwal']), 'harga' => (int)$r['harga'],
        ];
    }

    $items = []; $invoice = []; $bookingBulan = 0;
    foreach ($bk as $b) {
        $awal = $b['orang'][0]['ts'];
        if ((int)date('n', $awal) !== $bulan || (int)date('Y', $awal) !== $tahun) continue;
        $status = $b['batal'] ? 'dibatalkan' : ($b['selesai'] ? 'selesai' : 'akan');
        if (!$b['batal']) $bookingBulan++;
        $invoice[$b['kode']] = [
            'pemesan' => $b['pemesan'], 'dibuat' => $b['dibuat'], 'status' => $status,
            'bayar' => $b['batal'] ? 'batal' : $b['bayar'],
        ];
        foreach ($b['orang'] as $o) {
            $items[] = [
                'kode' => $b['kode'], 'pemesan' => $b['pemesan'], 'jadwal' => $o['jadwal'], 'nama' => $o['nama'],
                'id_layanan' => $o['layanan'], 'id_pegawai' => $o['pegawai'], 'harga' => $o['harga'],
                'bayar' => $b['bayar'], 'batal' => $b['batal'], 'status' => $status,
            ];
        }
    }
    usort($items, function ($a, $b) { return strtotime($a['jadwal']) <=> strtotime($b['jadwal']); });

    /* grafik 6 bulan terakhir (rupiah, hanya yang lunas & tidak batal) */
    $namaSingkat = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $grafik = [];
    for ($m = 5; $m >= 0; $m--) {
        $t = mktime(0, 0, 0, $bulan - $m, 1, $tahun);
        $bn = (int)date('n', $t); $th = (int)date('Y', $t); $sum = 0;
        foreach ($bk as $b) {
            if ($b['batal'] || $b['bayar'] !== 'lunas') continue;
            $aw = $b['orang'][0]['ts'];
            if ((int)date('n', $aw) !== $bn || (int)date('Y', $aw) !== $th) continue;
            foreach ($b['orang'] as $o) $sum += $o['harga'];
        }
        $grafik[] = ['label' => $namaSingkat[$bn], 'jumlah' => $sum];
    }

    api_out(['ok' => true, 'sekarang' => time(), 'hari_ini' => date('Y-m-d'), 'bulan' => $bulan, 'tahun' => $tahun,
             'salon' => $salonInfo, 'layanan' => $layananL, 'pegawai' => $pegawaiL,
             'items' => $items, 'invoice' => $invoice, 'booking_bulan' => $bookingBulan, 'grafik' => $grafik]);

/* ================== CHATBOT (Groq) ================== */
/* POST /api/chat  {"message":"..."}  -> {"ok":true,"reply":"..."}  (harus login; key dibaca dari rahasia.php) */
case 'chat':
    if ($metode !== 'POST') api_err('Gunakan POST /api/chat dengan isi {"message":"..."}.', 405);
    header('Cache-Control: no-store');
    if (!api_akun()) api_err('Silakan login terlebih dahulu.', 401);

    $pesanUser = trim((string)($body['message'] ?? ''));
    if ($pesanUser === '') api_out(['ok' => false, 'pesan' => 'Pesan kosong.', 'reply' => 'Pesan kosong.'], 422);
    if (mb_strlen($pesanUser) > 500) $pesanUser = mb_substr($pesanUser, 0, 500);

    /* key rahasia: file rahasia.php di folder utama (return ['GROQ_API_KEY' => '...']) atau variabel lingkungan */
    $rahasia = is_file(__DIR__ . '/../rahasia.php') ? (array)(require __DIR__ . '/../rahasia.php') : [];
    $apiKey  = trim((string)($rahasia['GROQ_API_KEY'] ?? getenv('GROQ_API_KEY') ?: ''));
    $model   = (string)($rahasia['GROQ_MODEL'] ?? 'openai/gpt-oss-20b');
    $urlAi   = (string)($rahasia['GROQ_URL'] ?? 'https://api.groq.com/openai/v1/chat/completions');

    if ($apiKey === '' || $apiKey === 'GANTI_DENGAN_KEY_GROQ') {
        api_out(['ok' => false, 'pesan' => 'API key chatbot belum diisi di rahasia.php.', 'reply' => 'API key chatbot belum diisi di rahasia.php.'], 503);
    }
    if (!function_exists('curl_init')) {
        api_out(['ok' => false, 'pesan' => 'Ekstensi cURL belum aktif di PHP.', 'reply' => 'Ekstensi cURL belum aktif di PHP (Laragon > PHP > Extensions > curl).'], 500);
    }

    /* ---- data asli dari database: salon, layanan, harga, jam buka, fasilitas, stylist ---- */
    $dataSistem = '';
    try {
        $adaKota = kolom_ada($pdo, 'salon', 'kota');
        $salonC = $pdo->query("SELECT id_salon, nama_salon, alamat, deskripsi, jam_operasional" . ($adaKota ? ", kota" : "") . " FROM salon ORDER BY id_salon")->fetchAll();
        $layC = []; foreach ($pdo->query("SELECT id_salon, nama_layanan, harga, durasi_menit FROM layanan ORDER BY id_salon, id_layanan") as $r) $layC[(int)$r['id_salon']][] = $r;
        $fasC = []; foreach ($pdo->query("SELECT id_salon, nama_fasilitas FROM fasilitas ORDER BY id_fasilitas") as $r) $fasC[(int)$r['id_salon']][] = $r['nama_fasilitas'];
        $adaSt = kolom_ada($pdo, 'pegawai', 'status');
        $pegC = []; foreach ($pdo->query("SELECT id_salon, nama_pegawai, specialist" . ($adaSt ? ", status" : "") . " FROM pegawai ORDER BY id_pegawai") as $r) {
            if ($adaSt && strtolower((string)($r['status'] ?? 'aktif')) === 'nonaktif') continue;
            $pegC[(int)$r['id_salon']][] = $r;
        }
        foreach ($salonC as $sc) {
            $i = (int)$sc['id_salon'];
            $dataSistem .= "\n- SALON: " . $sc['nama_salon'] . ($adaKota && !empty($sc['kota']) ? ' (kota ' . $sc['kota'] . ')' : '')
                . "; alamat: " . $sc['alamat'] . "; jam buka: " . ($sc['jam_operasional'] ?: '-')
                . "; deskripsi: " . trim((string)$sc['deskripsi']);
            if (!empty($fasC[$i])) $dataSistem .= "; fasilitas: " . implode(', ', $fasC[$i]);
            if (!empty($layC[$i])) {
                $t = [];
                foreach ($layC[$i] as $l) $t[] = $l['nama_layanan'] . ' Rp' . number_format((int)$l['harga'], 0, ',', '.') . ' (' . (int)($l['durasi_menit'] ?: 60) . ' menit)';
                $dataSistem .= "; layanan: " . implode(' | ', $t);
            }
            if (!empty($pegC[$i])) {
                $t = [];
                foreach ($pegC[$i] as $g) $t[] = $g['nama_pegawai'] . (!empty($g['specialist']) ? ' (' . $g['specialist'] . ')' : '');
                $dataSistem .= "; stylist: " . implode(', ', $t);
            }
        }
    } catch (Throwable $e) { $dataSistem = ''; }

    $systemPrompt = 'Kamu adalah asisten ramah untuk RESERVIN, aplikasi booking salon. '
        . 'Jawab dalam bahasa Indonesia, singkat dan jelas (maksimal 6 kalimat; untuk daftar boleh pakai baris per baris). '
        . 'Topik: salon yang terdaftar di RESERVIN, layanan, harga, jam buka, fasilitas, stylist, perawatan rambut, tren model rambut, warna rambut, creambath, dan kecantikan. '
        . 'Cara reservasi: menu Reservasi, pilih salon, layanan, stylist, tanggal dan jam. Jam 12.00-13.00 adalah istirahat pegawai sehingga tidak bisa dipilih. '
        . 'Ganti jadwal dan invoice ada di menu Riwayat. '
        . 'ATURAN PENTING: kalau ditanya soal salon, rekomendasi salon, layanan, harga, jam buka, alamat, fasilitas, atau stylist, jawab HANYA berdasarkan DATA SISTEM di bawah dan sebut nama salon persis seperti di data. '
        . 'Jangan menyebut salon, layanan, atau harga yang tidak ada di data. Untuk rekomendasi, pilih dari salon yang ada di data sesuai kebutuhan pengguna (layanan, harga, lokasi, fasilitas) dan jelaskan alasannya singkat. '
        . 'Kalau informasinya tidak ada di data, katakan belum tersedia dan sarankan menghubungi salon. '
        . 'Kalau pertanyaan di luar topik salon, tolak dengan sopan.'
        . "\n\nDATA SISTEM RESERVIN (sumber kebenaran):" . ($dataSistem !== '' ? $dataSistem : "\n(data salon belum tersedia)");

    $payload = [
        'model' => $model,
        'messages' => [
            ['role' => 'system', 'content' => $systemPrompt],
            ['role' => 'user',   'content' => $pesanUser],
        ],
        'temperature' => 0.3,
        'max_tokens'  => 800,
    ];

    /* verifikasi sertifikat SSL kecuali di komputer lokal (Laragon sering tanpa CA bundle) */
    $lokal = in_array($_SERVER['SERVER_NAME'] ?? '', ['localhost', '127.0.0.1', '::1'], true);

    $ch = curl_init($urlAi);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_SSL_VERIFYPEER => !$lokal,
        CURLOPT_TIMEOUT        => 30,
    ]);
    $respon  = curl_exec($ch);
    $errCurl = curl_error($ch);
    curl_close($ch);

    if ($respon === false) {
        api_out(['ok' => false, 'pesan' => 'Gagal menghubungi AI.', 'reply' => 'Gagal menghubungi AI: ' . $errCurl], 502);
    }
    $data = json_decode($respon, true);
    if (isset($data['error'])) {
        $m = 'Error dari AI: ' . ($data['error']['message'] ?? 'tidak diketahui');
        api_out(['ok' => false, 'pesan' => $m, 'reply' => $m], 502);
    }
    api_out(['ok' => true, 'reply' => $data['choices'][0]['message']['content'] ?? 'Maaf, AI tidak memberi jawaban.']);

/* ================== OWNER (menu Owner di admin) ================== */
/* GET  /api/owner             -> data owner + tanggal owner bisa melayani
   GET  /api/owner?pesanan=1   -> daftar booking yang memilih owner (untuk verifikasi & invoice)
   PUT  /api/owner             {nama, biaya, tanggal:[Y-m-d,...]} -> simpan owner, biaya per layanan, dan tanggal
   POST /api/owner/{id_reservasi} {aksi: terima|tolak, alasan}   -> verifikasi bukti transfer booking owner */
case 'owner':
    $akun = api_wajib('admin');
    $idSalon = api_salon_admin($pdo, $akun);
    require_once __DIR__ . '/../tahanan.php';
    if (!owner_siapkan($pdo)) api_err('Tabel owner belum ada di database. Jalankan SQL owner di phpMyAdmin dulu.', 500);
    $own = owner_ambil($pdo, $idSalon);

    if ($metode === 'GET' && empty($_GET['pesanan'])) {
        api_out(['ok' => true,
                 'owner' => ['ada' => (bool)$own, 'id' => $own ? (int)$own['id_pegawai'] : 0,
                             'nama' => $own ? $own['nama_pegawai'] : (string)($akun['nama'] ?? ''),
                             'biaya' => $own ? (int)$own['biaya_tambahan'] : 0],
                 'tanggal' => owner_tanggal($pdo, $idSalon), 'hari_ini' => date('Y-m-d')]);
    }

    if ($metode === 'PUT') {
        $nama  = trim((string)($body['nama'] ?? ''));
        $biaya = $body['biaya'] ?? 0;
        $tgl   = is_array($body['tanggal'] ?? null) ? $body['tanggal'] : [];
        if ($nama === '') api_err('Nama owner belum diisi.', 422);
        if (!is_numeric($biaya) || (int)$biaya < 0 || (int)$biaya > 100000000) api_err('Biaya tambahan harus berupa angka (Rp), minimal 0.', 422);
        $bersih = [];
        foreach ($tgl as $t) {
            $t = (string)$t;
            $d = DateTime::createFromFormat('Y-m-d', $t);
            if (!$d || $d->format('Y-m-d') !== $t) api_err('Format tanggal tidak valid.', 422);
            if ($t >= date('Y-m-d')) $bersih[$t] = true;
        }
        /* tanggal owner yang sudah ada bookingnya tidak boleh dihapus dari daftar */
        if ($own) {
            $bq = $pdo->prepare(
                "SELECT d.jadwal FROM detail_reservasi d JOIN reservasi r ON r.id_reservasi = d.id_reservasi
                 LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
                 WHERE d.id_pegawai = ? AND d.jadwal >= ? AND r.status <> 'batal' AND (t.status_bayar IS NULL OR t.status_bayar <> 'ditolak')");
            $bq->execute([(int)$own['id_pegawai'], date('Y-m-d') . ' 00:00:00']);
            $terkunciO = [];
            foreach ($bq->fetchAll() as $r) {
                $t = substr($r['jadwal'], 0, 10);
                if (!isset($bersih[$t])) $terkunciO[$t] = date('j M Y', strtotime($t));
            }
            if ($terkunciO) { ksort($terkunciO); api_err('Tanggal ' . implode(', ', $terkunciO) . ' sudah ada booking owner, jadi tidak bisa dihapus dari jadwal.', 409); }
        }
        $pdo->beginTransaction();
        try {
            $idOwner = owner_pastikan($pdo, $idSalon, $nama);
            $pdo->prepare("UPDATE pegawai SET nama_pegawai = ?, biaya_tambahan = ? WHERE id_pegawai = ?")->execute([$nama, (int)$biaya, $idOwner]);
            $pdo->prepare("DELETE FROM jadwal_owner WHERE id_salon = ? AND tanggal >= ?")->execute([$idSalon, date('Y-m-d')]);
            $ins = $pdo->prepare("INSERT INTO jadwal_owner (id_salon, tanggal) VALUES (?, ?)");
            foreach (array_keys($bersih) as $t) $ins->execute([$idSalon, $t]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            api_err('Gagal menyimpan data owner.', 500);
        }
        api_out(['ok' => true, 'tanggal' => owner_tanggal($pdo, $idSalon)]);
    }

    if ($metode === 'GET') {   // ?pesanan=1
        if (!$own) api_out(['ok' => true, 'data' => []]);
        $kolNo = kolom_ada($pdo, 'reservasi', 'no_urut') ? 'r.no_urut' : 'NULL AS no_urut';
        $q = $pdo->prepare(
            "SELECT r.id_reservasi, $kolNo, r.status AS st_rsv, r.tanggal_dibuat, u.nama AS pemesan,
                    t.total_biaya, t.bukti_transfer, t.status_bayar, " . (kolom_ada($pdo, 'transaksi', 'alasan_tolak') ? 't.alasan_tolak' : 'NULL AS alasan_tolak') . ",
                    d.id_detail, d.nama_pelanggan, d.jadwal, l.nama_layanan, l.harga, l.durasi_menit, d.biaya_tambahan
             FROM detail_reservasi d
             JOIN reservasi r ON r.id_reservasi = d.id_reservasi
             JOIN layanan l ON l.id_layanan = d.id_layanan
             LEFT JOIN user u ON u.id_user = r.id_user
             LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
             WHERE d.id_pegawai = ?
             ORDER BY r.id_reservasi DESC, d.id_detail");
        $q->execute([(int)$own['id_pegawai']]);
        $grup = [];
        foreach ($q->fetchAll() as $r) {
            $k = (int)$r['id_reservasi'];
            if (!isset($grup[$k])) {
                $bayar = (string)($r['status_bayar'] ?? '');
                $st = $r['st_rsv'] === 'batal' || $bayar === 'ditolak' ? 'ditolak'
                    : ($bayar === 'lunas' ? 'lunas' : ($r['bukti_transfer'] ? 'menunggu' : 'belum_bayar'));
                $grup[$k] = ['id' => $k, 'kode' => sprintf('RSV-%03d', (int)($r['no_urut'] ?? 0) ?: $k),
                             'pemesan' => (string)($r['pemesan'] ?? '-'), 'dibuat' => $r['tanggal_dibuat'],
                             'status' => $st, 'bukti' => $r['bukti_transfer'] ? '../' . ltrim($r['bukti_transfer'], '/') : '',
                             'alasan' => (string)($r['alasan_tolak'] ?? ''), 'total' => 0, 'items' => []];
            }
            $harga = (int)$r['harga'] + (int)($r['biaya_tambahan'] ?? 0);
            $grup[$k]['total'] += $harga;
            $grup[$k]['items'][] = ['nama' => $r['nama_pelanggan'], 'layanan' => $r['nama_layanan'], 'jadwal' => $r['jadwal'],
                                    'durasi' => (int)($r['durasi_menit'] ?: 60), 'harga' => (int)$r['harga'], 'biaya' => (int)($r['biaya_tambahan'] ?? 0)];
        }
        api_out(['ok' => true, 'data' => array_values($grup), 'owner' => $own['nama_pegawai']]);
    }

    if ($metode === 'POST') {
        $aksi = (string)($body['aksi'] ?? ''); $alasan = trim((string)($body['alasan'] ?? ''));
        if ($id <= 0 || !in_array($aksi, ['terima', 'tolak'], true)) api_err('Data tidak lengkap.', 422);
        if ($aksi === 'tolak' && $alasan === '') api_err('Alasan penolakan wajib diisi.', 422);
        if (!$own) api_err('Owner belum diatur.', 404);
        $pdo->beginTransaction();
        try {
            $q = $pdo->prepare("SELECT r.status AS st, t.id_transaksi, t.status_bayar, t.bukti_transfer FROM reservasi r
                                LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
                                WHERE r.id_reservasi = ? AND EXISTS (SELECT 1 FROM detail_reservasi d WHERE d.id_reservasi = r.id_reservasi AND d.id_pegawai = ?)");
            $q->execute([$id, (int)$own['id_pegawai']]);
            $row = $q->fetch();
            if (!$row) { $pdo->rollBack(); api_err('Booking owner tidak ditemukan.', 404); }
            if (!$row['id_transaksi'] || !$row['bukti_transfer'] || $row['st'] === 'batal' || $row['status_bayar'] !== 'menunggu') {
                $pdo->rollBack(); api_err('Booking ini sudah diproses atau belum memiliki bukti pembayaran.', 409);
            }
            if ($aksi === 'terima') {
                $pdo->prepare("UPDATE transaksi SET status_bayar = 'lunas', waktu_pembayaran = ? WHERE id_transaksi = ?")->execute([date('Y-m-d H:i:s'), $row['id_transaksi']]);
                $pdo->prepare("UPDATE reservasi SET status = 'dikonfirmasi' WHERE id_reservasi = ?")->execute([$id]);
            } else {
                if (kolom_ada($pdo, 'transaksi', 'alasan_tolak'))
                    $pdo->prepare("UPDATE transaksi SET status_bayar = 'ditolak', alasan_tolak = ? WHERE id_transaksi = ?")->execute([mb_substr($alasan, 0, 255), $row['id_transaksi']]);
                else
                    $pdo->prepare("UPDATE transaksi SET status_bayar = 'ditolak' WHERE id_transaksi = ?")->execute([$row['id_transaksi']]);
                $pdo->prepare("UPDATE reservasi SET status = 'batal' WHERE id_reservasi = ?")->execute([$id]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            api_err('Gagal menyimpan ke database.', 500);
        }
        api_out(['ok' => true, 'status' => $aksi === 'terima' ? 'lunas' : 'ditolak']);
    }
    api_err('Metode tidak diizinkan.', 405);

/* ================== TAHANAN JADWAL (batas waktu pembayaran) ================== */
/* POST   /api/tahanan  {id_salon, lanjut, items:[{pegawai, jadwal, layanan:[id,...]}]} -> tahan jam selama batas waktu bayar
   DELETE /api/tahanan  -> lepas semua tahanan milik customer yang login */
case 'tahanan':
    $akun = api_wajib('customer');
    $idUser = (int)$akun['id'];
    require_once __DIR__ . '/../tahanan.php';
    if ($metode === 'DELETE') { tahanan_lepas($pdo, $idUser); api_out(['ok' => true]); }
    if ($metode !== 'POST') api_err('Gunakan POST atau DELETE /api/tahanan.', 405);

    $idSalon = (int)($body['id_salon'] ?? 0);
    $items = $body['items'] ?? [];
    if ($idSalon <= 0 || !is_array($items) || !$items) api_err('Data jadwal tidak lengkap.', 422);
    $durasiSisa = TAHANAN_MENIT * 60;
    if (!tahanan_buat_tabel($pdo)) api_out(['ok' => true, 'tanpa_tahanan' => true, 'sisa' => $durasiSisa]);   // tabel tidak bisa dibuat: tetap jalan tanpa tahanan

    $dl = $pdo->prepare("SELECT id_layanan, durasi_menit FROM layanan WHERE id_salon = ?");
    $dl->execute([$idSalon]);
    $durL = [];
    foreach ($dl->fetchAll() as $r) $durL[(int)$r['id_layanan']] = (int)($r['durasi_menit'] ?: 60);
    $pg = $pdo->prepare("SELECT COUNT(*) FROM pegawai WHERE id_pegawai = ? AND id_salon = ?");

    $pdo->beginTransaction();   // kunci pegawai dipegang sampai commit
    try { tahanan_kunci($pdo, array_map(function ($i) { return (int)($i['pegawai'] ?? 0); }, $items)); } catch (Throwable $e) {}
    $baru = [];
    foreach ($items as $it) {
        $idPeg = (int)($it['pegawai'] ?? 0);
        $jadwal = (string)($it['jadwal'] ?? '');
        if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $jadwal) || strtotime($jadwal) <= time()) api_err('Jadwal tidak valid atau sudah lewat.', 422);
        $pg->execute([$idPeg, $idSalon]);
        if (!(int)$pg->fetchColumn()) api_err('Pegawai tidak valid untuk salon ini.', 422);
        require_once __DIR__ . '/../tahanan.php';
        $stHr = jadwal_status_hari($pdo, $idPeg, substr($jadwal, 0, 10));
        if ($stHr === 'belum') api_err('Jadwal pegawai pada bulan itu belum diatur admin. Pilih tanggal lain.', 409);
        if ($stHr !== '') api_err('Pegawai libur pada tanggal itu. Pilih tanggal lain.', 409);
        if (owner_info($pdo, $idPeg)['owner'] && !in_array(substr($jadwal, 0, 10), owner_tanggal($pdo, $idSalon), true))
            api_err('Owner tidak melayani pada tanggal itu. Pilih tanggal lain yang tersedia untuk owner.', 409);
        $dur = 0;
        foreach ((array)($it['layanan'] ?? []) as $lid) $dur += $durL[(int)$lid] ?? 60;
        if ($dur <= 0) $dur = 60;
        $m = (int)substr($jadwal, 11, 2) * 60 + (int)substr($jadwal, 14, 2);
        if ($m < 13 * 60 && $m + $dur > 12 * 60) api_err(sprintf('Layanan ini berdurasi %d menit. Jika dimulai pukul %02d.%02d, selesainya pukul %02d.%02d dan bertabrakan dengan jam istirahat pegawai (12.00 - 13.00). Pilih jam yang selesai sebelum 12.00, atau mulai pukul 13.00 ke atas.', $dur, intdiv($m, 60), $m % 60, intdiv($m + $dur, 60), ($m + $dur) % 60), 409);
        $mulai = $jadwal;
        $selesai = date('Y-m-d H:i:s', strtotime($jadwal) + $dur * 60);
        $b = tahanan_bentrok($pdo, $idPeg, $mulai, $selesai, $idUser);
        if ($b === 'booking') api_err('Jam itu sudah dipesan customer lain. Pilih jam yang berbeda.', 409);
        if ($b === 'tahan')   api_err('Jam itu sedang ditahan customer lain (menunggu pembayaran). Pilih jam yang berbeda atau coba lagi nanti.', 409);
        $baru[] = [$idPeg, $mulai, $selesai];
    }

    /* batas waktu: lanjutkan hitungan yang sudah berjalan, kecuali ini pemilihan pertama */
    $kad = time() + $durasiSisa;
    if (!empty($body['lanjut'])) {
        $kq = $pdo->prepare("SELECT MIN(kadaluarsa) FROM tahanan_jadwal WHERE id_user = ? AND kadaluarsa > ?");
        $kq->execute([$idUser, date('Y-m-d H:i:s')]);
        $v = $kq->fetchColumn();
        if ($v) $kad = strtotime($v);
    }
    try {
        tahanan_lepas($pdo, $idUser);
        $ins = $pdo->prepare("INSERT INTO tahanan_jadwal (id_user, id_salon, id_pegawai, mulai, selesai, kadaluarsa) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($baru as $x) $ins->execute([$idUser, $idSalon, $x[0], $x[1], $x[2], date('Y-m-d H:i:s', $kad)]);
        $pdo->commit();
    } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); api_err('Gagal menahan jadwal.', 500); }
    api_out(['ok' => true, 'sisa' => max(0, $kad - time())]);

/* ================== DATA FORM BOOKING ================== */
/* GET /api/booking/{id_salon} -> semua data yang dibutuhkan form reservasi (customer yang login) */
case 'booking':
    if ($metode !== 'GET') api_err('Metode tidak diizinkan.', 405);
    header('Cache-Control: no-store');
    $akunB = api_wajib('customer');
    if ($id <= 0) api_err('Sebutkan id salon: GET /api/booking/{id_salon}.', 422);

    $q = $pdo->prepare("SELECT * FROM salon WHERE id_salon = ?");
    $q->execute([$id]);
    $sl = $q->fetch();
    if (!$sl) api_err('Salon tidak ditemukan.', 404);

    /* jam buka/tutup dari kolom jam_operasional (contoh: "09.00 - 20.00") */
    $jamBuka = 9; $jamTutup = 20;
    if (preg_match('/(\d{1,2})[.:]\d{2}\s*[-–]\s*(\d{1,2})[.:]\d{2}/u', (string)($sl['jam_operasional'] ?? ''), $mj)) {
        $jamBuka = (int)$mj[1]; $jamTutup = (int)$mj[2];
    }

    $q = $pdo->prepare("SELECT nama_fasilitas FROM fasilitas WHERE id_salon = ? ORDER BY id_fasilitas");
    $q->execute([$id]);
    $fasilitasB = $q->fetchAll(PDO::FETCH_COLUMN);

    $q = $pdo->prepare("SELECT * FROM layanan WHERE id_salon = ? ORDER BY id_layanan");
    $q->execute([$id]);
    $layananB = []; $idLayB = [];
    foreach ($q->fetchAll() as $r) {
        $layananB[] = ['id' => (int)$r['id_layanan'], 'nama' => $r['nama_layanan'], 'harga' => (int)$r['harga'],
                       'durasi' => (int)($r['durasi_menit'] ?? 60)];
        $idLayB[$r['nama_layanan']] = (int)$r['id_layanan'];
    }

    /* nama layanan yang memunculkan panel warna dan panel model */
    $namaWarna = 'Hair Color'; $namaModel = 'Potong Rambut';

    $modelB = [];
    if (isset($idLayB[$namaModel])) {
        $q = $pdo->prepare("SELECT nama_model, gambar FROM model_rambut WHERE id_layanan = ? AND tersedia = 1 ORDER BY id_model");
        $q->execute([$idLayB[$namaModel]]);
        foreach ($q->fetchAll() as $r) $modelB[] = ['nama' => $r['nama_model'], 'gambar' => $r['gambar'] ?: ''];
    }
    $warnaB = [];
    if (isset($idLayB[$namaWarna])) {
        $q = $pdo->prepare("SELECT nama_warna, kode_hex FROM warna_rambut WHERE id_layanan = ? AND tersedia = 1 ORDER BY id_warna");
        $q->execute([$idLayB[$namaWarna]]);
        foreach ($q->fetchAll() as $r) $warnaB[] = ['nama' => $r['nama_warna'], 'hex' => $r['kode_hex']];
    }

    $filterAktif = kolom_ada($pdo, 'pegawai', 'status') ? " AND (status IS NULL OR status <> 'nonaktif')" : "";
    require_once __DIR__ . '/../tahanan.php';
    $ownerOkB = owner_siapkan($pdo);
    $q = $pdo->prepare("SELECT * FROM pegawai WHERE id_salon = ?$filterAktif ORDER BY " . ($ownerOkB ? "is_owner DESC, " : "") . "id_pegawai");
    $q->execute([$id]);
    $pegawaiB = []; $ownerIdB = 0;
    foreach ($q->fetchAll() as $r) {
        $isOwner = $ownerOkB && (int)($r['is_owner'] ?? 0) === 1;
        if ($isOwner) $ownerIdB = (int)$r['id_pegawai'];
        $pegawaiB[] = ['id' => (int)$r['id_pegawai'], 'nama' => $r['nama_pegawai'], 'specialist' => (string)($r['specialist'] ?? ''),
                       'owner' => $isOwner, 'biaya' => $isOwner ? (int)$r['biaya_tambahan'] : 0, 'hari_kerja' => (string)($r['hari_kerja'] ?? ''),
                       'label' => $isOwner ? 'Owner - ' . $r['nama_pegawai'] . ' (+Rp' . number_format((int)$r['biaya_tambahan'], 0, ',', '.') . ' per layanan)'
                                           : $r['nama_pegawai'] . (!empty($r['specialist']) ? ' - ' . $r['specialist'] : '')];
    }
    /* owner hanya bisa dipilih pada tanggal yang diisi admin: tanggal lain dihitung penuh */
    $tglOwnerB = [];

    /* kuota pegawai: jumlah orang per pegawai per tanggal (31 hari ke depan = jendela booking 1 bulan) */
    $kuotaB = []; $sudah = []; $tutupB = [];   // $tutupB[id_pegawai][tanggal] = libur|izin|sakit|alpa|owner
    $q = $pdo->prepare(
        "SELECT d.id_pegawai, d.id_reservasi, d.nama_pelanggan, d.jadwal
         FROM detail_reservasi d
         JOIN reservasi r ON r.id_reservasi = d.id_reservasi
         JOIN pegawai pg  ON pg.id_pegawai  = d.id_pegawai
         LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
         WHERE pg.id_salon = ? AND d.jadwal >= ? AND d.jadwal < ?
           AND r.status <> 'batal' AND (t.status_bayar IS NULL OR t.status_bayar <> 'ditolak')");
    $q->execute([$id, date('Y-m-d') . ' 00:00:00', date('Y-m-d', strtotime('+31 day')) . ' 00:00:00']);
    foreach ($q->fetchAll() as $r) {
        $tglKey = substr($r['jadwal'], 0, 10);
        $uniq = $r['id_pegawai'] . '|' . $tglKey . '|' . $r['id_reservasi'] . '|' . $r['nama_pelanggan'];
        if (isset($sudah[$uniq])) continue;
        $sudah[$uniq] = true;
        $kuotaB[(int)$r['id_pegawai']][$tglKey] = ($kuotaB[(int)$r['id_pegawai']][$tglKey] ?? 0) + 1;
    }

    /* pegawai izin / sakit / alpa pada suatu tanggal: tanggal itu ditutup (dihitung penuh) */
    if (kolom_ada($pdo, 'presensi', 'status_hadir')) {
        $q = $pdo->prepare(
            "SELECT p.id_pegawai, p.tanggal, p.status_hadir FROM presensi p JOIN pegawai pg ON pg.id_pegawai = p.id_pegawai
             WHERE pg.id_salon = ? AND p.tanggal >= ? AND p.tanggal < ? AND p.jam_masuk IS NULL
               AND p.status_hadir IN ('izin','sakit','alpa')");
        $q->execute([$id, date('Y-m-d'), date('Y-m-d', strtotime('+31 day'))]);
        foreach ($q->fetchAll() as $r) {
            $kuotaB[(int)$r['id_pegawai']][substr($r['tanggal'], 0, 10)] = 7;
            $tutupB[(int)$r['id_pegawai']][substr($r['tanggal'], 0, 10)] = (string)$r['status_hadir'];
        }
    }

    /* hari libur pegawai menurut jadwal bulanan: tanggal itu ditutup (dihitung penuh).
       Bulan depan yang jadwalnya belum diatur admin juga ditutup (alasan "belum") */
    $bulanKal = [];
    for ($n = 0; $n < 31; $n++) $bulanKal[] = date('Y-m', strtotime("+$n day"));
    $idsKal = array_map(function ($x) { return $x['id']; }, $pegawaiB);
    $petaKal = jadwal_bulanan_peta($pdo, $idsKal, $bulanKal);
    $libKal = jadwal_libur_peta($pdo, $idsKal, date('Y-m-d'), date('Y-m-d', strtotime('+31 day')));
    foreach ($pegawaiB as $pgB) {
        if ($pgB['owner']) continue;
        $dasarB = jadwal_hari_dasar($pgB['hari_kerja']);
        for ($n = 0; $n < 31; $n++) {
            $t = strtotime("+$n day");
            $tgK = date('Y-m-d', $t);
            $st = jadwal_status_tanggal($pdo, $dasarB, $petaKal[$pgB['id']][date('Y-m', $t)] ?? null, $libKal[$pgB['id']] ?? [], $tgK);
            if ($st !== '') { $kuotaB[$pgB['id']][$tgK] = 7; $tutupB[$pgB['id']][$tgK] = $st; }
        }
    }

    if ($ownerIdB) {
        $tglOwnerB = owner_tanggal($pdo, (int)$id);
        for ($n = 0; $n < 31; $n++) {
            $tgl = date('Y-m-d', strtotime("+$n day"));
            if (!in_array($tgl, $tglOwnerB, true)) { $kuotaB[$ownerIdB][$tgl] = 7; $tutupB[$ownerIdB][$tgl] = 'owner'; }
        }
    }

    api_out([
        'ok' => true,
        'salon' => ['id' => (int)$sl['id_salon'], 'nama' => $sl['nama_salon'], 'jam_operasional' => (string)($sl['jam_operasional'] ?? ''),
                    'buka' => $jamBuka, 'tutup' => $jamTutup,
                    'nama_bank' => (string)($sl['nama_bank'] ?? ''), 'nomor_rekening' => (string)($sl['nomor_rekening'] ?? ''),
                    'atas_nama' => (string)($sl['atas_nama'] ?? '')],
        'fasilitas' => $fasilitasB, 'layanan' => $layananB, 'model' => $modelB, 'warna' => $warnaB,
        'pegawai' => $pegawaiB, 'tanggal_owner' => $tglOwnerB, 'tutup' => (object)$tutupB, 'kuota' => (object)$kuotaB, 'maks_orang' => 7,
        'sibuk' => (object)(function () use ($pdo, $id, $akunB) { require_once __DIR__ . '/../tahanan.php'; return tahanan_sibuk($pdo, (int)$id, (int)$akunB['id']); })(),
        'layanan_warna' => $namaWarna, 'layanan_model' => $namaModel,
        'jenis_warna' => ['Full Color', 'Balayage', 'Highlight'],
    ]);

/* ================== VERSI DATA (pembaruan otomatis) ================== */
case 'versi':
    if ($metode !== 'GET') api_err('Metode tidak diizinkan.', 405);
    header('Cache-Control: no-store');
    /* ?peran=customer dipakai halaman customer: bila browser juga login sebagai admin/pegawai, tetap dilayani sebagai customer */
    $minta = (string)($_GET['peran'] ?? '');
    if ($minta !== 'customer' && api_akun('admin')) {
        require_once __DIR__ . '/../versi_data.php';
        api_out(['ok' => true, 'v' => rsv_sidik_salon($pdo, api_salon_admin($pdo, api_akun('admin')))]);
    }
    if ($minta !== 'customer' && api_akun('pegawai')) {
        api_jalankan_pegawai('versi.php', 'GET');
    }
    if ($cust = api_akun('customer')) {
        /* sidik untuk customer: 'salon' (daftar salon + fasilitas) dan 'reservasi' (booking milik sendiri) */
        $hasil = ['ok' => true];
        $ambil = function (string $sql, array $par = []) use ($pdo) {
            try { $q = $pdo->prepare($sql); $q->execute($par); return $q->fetchAll(); }
            catch (PDOException $ex) { return 'x'; }
        };
        $hasil['salon'] = md5(json_encode([
            $ambil("SELECT * FROM salon ORDER BY id_salon"),
            $ambil("SELECT id_salon, nama_fasilitas FROM fasilitas ORDER BY id_fasilitas"),
        ]));
        $hasil['reservasi'] = md5(json_encode([
            date('Y-m-d'),
            $ambil("SELECT d.id_detail, d.id_pegawai, d.jadwal, d.nama_pelanggan, r.status AS st, t.status_bayar
                      FROM reservasi r
                      JOIN detail_reservasi d ON d.id_reservasi = r.id_reservasi
                      LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
                     WHERE r.id_user = ? ORDER BY d.id_detail", [(int)$cust['id']]),
        ]));
        $hasil['v'] = md5($hasil['salon'] . $hasil['reservasi']);
        api_out($hasil);
    }
    api_err('Silakan login terlebih dahulu.', 401);

/* ============================== LOGIN ============================== */
case 'login':
    if ($metode !== 'POST') api_err('Gunakan POST /api/login: {"email":"...","password":"..."}.', 405);
    $email = trim((string)($body['email'] ?? '')); $password = (string)($body['password'] ?? '');
    if ($email === '' || $password === '') api_err('Email dan password wajib diisi.', 422);

    $q = $pdo->prepare("SELECT * FROM user WHERE email = ?");
    $q->execute([$email]);
    $user = $q->fetch();
    $userOk = $user && $user['password'] === $password;   // password masih polos (tahap belajar)

    /* pegawai punya login sendiri di tabel pegawai (email atau username + password) */
    $pgw = null;
    if (!$userOk) {
        try {
            /* pegawai boleh masuk dengan email ATAU username */
            $p = $pdo->prepare("SELECT * FROM pegawai WHERE (email = ? OR username = ?) AND password IS NOT NULL AND password = ? LIMIT 1");
            $p->execute([$email, $email, $password]);
            $pgw = $p->fetch();
        } catch (PDOException $ex) { $pgw = null; }
    }

    if ($pgw) {
        $area = 'pegawai';
        $data = ['user' => ['id' => (int)$pgw['id_pegawai'], 'nama' => $pgw['nama_pegawai'], 'peran' => 'pegawai'],
                 'id_pegawai' => (int)$pgw['id_pegawai'], 'id_salon' => (int)$pgw['id_salon']];
        $tujuan = 'Pegawai/dashboard.php';
    } elseif ($userOk) {
        $peran = $user['role'] === 'customer' ? 'pelanggan' : $user['role'];
        $data = ['user' => ['id' => (int)$user['id_user'], 'nama' => $user['nama'], 'peran' => $peran]];
        if ($peran === 'admin') {
            $area = 'admin'; $tujuan = 'admin/dashboard.php';
            $s = $pdo->prepare("SELECT id_salon FROM salon WHERE id_user = ?");
            $s->execute([$user['id_user']]);
            $data['id_salon'] = (int)$s->fetchColumn();
        } elseif ($peran === 'pegawai') {
            $area = 'pegawai'; $tujuan = 'Pegawai/dashboard.php';
            $s = $pdo->prepare("SELECT id_pegawai, id_salon FROM pegawai WHERE email = ? LIMIT 1");
            $s->execute([$user['email']]);
            if ($pg = $s->fetch()) { $data['id_pegawai'] = (int)$pg['id_pegawai']; $data['id_salon'] = (int)$pg['id_salon']; }
        } else {
            $area = 'customer'; $tujuan = 'customer/dashboard.php';
        }
    } else {
        api_err('Email atau password salah.', 401);
    }

    /* simpan login di sesi bawaan (PHPSESSID), PERSIS seperti login.php lama.
       Halaman admin / pegawai / customer lalu memindahkannya sendiri ke sesi perannya (sesi.php),
       atau membacanya langsung bila halaman itu masih versi lama. Jadi semua versi halaman tetap jalan. */
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    session_name('PHPSESSID');
    session_id(rsv_id_sesi_valid($_COOKIE['PHPSESSID'] ?? ''));
    session_start();
    session_regenerate_id(true);
    $_SESSION = $data;
    session_write_close();
    api_out(['ok' => true, 'peran' => $data['user']['peran'], 'redirect' => $tujuan]);

/* ============================== DAFTAR ============================== */
case 'daftar':
    if ($metode !== 'POST') api_err('Gunakan POST /api/daftar.', 405);
    $nama = trim((string)($body['nama'] ?? '')); $email = trim((string)($body['email'] ?? ''));
    $hp = trim((string)($body['hp'] ?? '')); $password = (string)($body['password'] ?? ''); $konfirm = (string)($body['konfirmasi'] ?? '');
    if ($nama === '' || $email === '' || $hp === '' || $password === '') api_err('Semua kolom wajib diisi.', 422);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) api_err('Format email tidak valid.', 422);
    if (mb_strlen($password) < 6) api_err('Password minimal 6 karakter.', 422);
    if ($password !== $konfirm) api_err('Konfirmasi password tidak sama.', 422);
    $c = $pdo->prepare("SELECT COUNT(*) FROM user WHERE email = ?");
    $c->execute([$email]);
    if ((int)$c->fetchColumn() > 0) api_err('Email sudah terdaftar. Silakan login.', 409);
    $pdo->prepare("INSERT INTO user (nama, email, password, no_hp, role) VALUES (?,?,?,?, 'customer')")
        ->execute([$nama, $email, $password, $hp]);   // password masih polos (tahap belajar)
    api_out(['ok' => true, 'redirect' => 'login.php?registered=1'], 201);

/* ======================== DAFTAR SALON (akun admin + salon) ======================== */
case 'daftar_salon':
    if ($metode !== 'POST') api_err('Gunakan POST /api/daftar_salon.', 405);
    $v = function ($k) use ($body) { return trim((string)($body[$k] ?? '')); };
    $namaSalon = $v('nama_salon'); $alamat = $v('alamat_salon'); $kota = $v('kota'); $jam = $v('jam_operasional');
    $namaBank = $v('nama_bank'); $noRek = $v('nomor_rekening'); $atasNama = $v('atas_nama');
    $namaAdmin = $v('nama_admin'); $email = $v('email');
    $password = (string)($body['password'] ?? ''); $konfirm = (string)($body['konfirmasi'] ?? '');
    if ($namaSalon === '' || $alamat === '' || $kota === '' || $jam === '' || $namaBank === '' || $noRek === ''
        || $atasNama === '' || $namaAdmin === '' || $email === '' || $password === '') api_err('Semua kolom wajib diisi.', 422);
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) api_err('Format email tidak valid.', 422);
    if ($password !== $konfirm) api_err('Konfirmasi password tidak sama.', 422);
    $c = $pdo->prepare("SELECT 1 FROM user WHERE email = ?");
    $c->execute([$email]);
    if ($c->fetch()) api_err('Email sudah terdaftar.', 409);
    try {
        /* dua INSERT harus berhasil bersama-sama, kalau salah satu gagal dibatalkan semua */
        $pdo->beginTransaction();
        $pdo->prepare("INSERT INTO user (nama, email, password, role) VALUES (?, ?, ?, 'admin')")
            ->execute([$namaAdmin, $email, $password]);   // password masih polos (tahap belajar)
        $idUser = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO salon (id_user, nama_salon, alamat, kota, jam_operasional, nama_bank, nomor_rekening, atas_nama)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
            ->execute([$idUser, $namaSalon, $alamat, $kota, $jam, $namaBank, $noRek, $atasNama]);
        $idSalon = (int)$pdo->lastInsertId();
        $pdo->commit();
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        api_err('Pendaftaran gagal, coba lagi.', 500);
    }
    api_out(['ok' => true, 'id_salon' => $idSalon, 'redirect' => 'login.php?salon=' . $idSalon], 201);

/* ======================== LOGOUT (hapus sesi) ======================== */
case 'sesi':
    if ($metode === 'GET') {   // diagnosa: login apa saja yang dikenali server pada browser ini
        $hasil = [];
        foreach (['admin', 'pegawai', 'customer'] as $ar) {
            $ak = api_akun($ar);
            $hasil[$ar] = $ak ? ['id' => (int)$ak['id'], 'nama' => $ak['nama'] ?? ''] : null;
        }
        api_out(['ok' => true, 'login' => $hasil]);
    }
    if ($metode !== 'DELETE') api_err('Gunakan DELETE /api/sesi (opsional ?peran=admin|pegawai|customer).', 405);
    $pilih = (string)($_GET['peran'] ?? '');
    $daftarSesi = isset(RSV_NAMA_SESI[$pilih]) ? [RSV_NAMA_SESI[$pilih]] : array_merge(array_values(RSV_NAMA_SESI), ['PHPSESSID']);
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    foreach ($daftarSesi as $nm) {
        $sid = rsv_id_sesi_valid($_COOKIE[$nm] ?? '');
        if ($sid === '') continue;
        session_name($nm); session_id($sid); session_start();
        $_SESSION = [];
        session_destroy();
        setcookie($nm, '', time() - 3600, '/');
    }
    api_out(['ok' => true]);

/* ============================== LAINNYA ============================== */
case '':
    api_out(['ok' => true, 'nama' => 'Reservin API', 'resource' => ['salon', 'layanan', 'pegawai', 'login', 'daftar', 'daftar_salon', 'sesi', 'jadwal', 'profil', 'pesanan', 'presensi', 'invoice', 'versi', 'reservasi', 'dashboard', 'laporan', 'chat', 'booking']]);
default:
    api_err('Resource tidak ditemukan.', 404);
}
} catch (PDOException $ex) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    api_err('Terjadi kesalahan pada server.', 500);
}