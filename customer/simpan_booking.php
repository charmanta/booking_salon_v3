<?php
/* =====================================================================
   RESERVIN — SIMPAN BOOKING (customer/simpan_booking.php)
   Menerima data dari booking.php (fetch), lalu menyimpan ke:
   reservasi -> detail_reservasi -> transaksi, dan mengunggah bukti transfer.
   ===================================================================== */
session_start();
require_once __DIR__ . '/../koneksi.php';

header('Content-Type: application/json; charset=utf-8');

function gagal(string $pesan, int $kode = 400): void {
    http_response_code($kode);
    echo json_encode(['ok' => false, 'pesan' => $pesan]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    gagal('Metode tidak valid.', 405);
}

// ---- harus login sebagai customer ----
$idUser   = (int)($_SESSION['user']['id'] ?? 0);
$peran    = $_SESSION['user']['peran'] ?? '';
$namaAkun = $_SESSION['user']['nama'] ?? '';
if ($idUser <= 0 || $peran !== 'pelanggan') {
    gagal('Silakan login sebagai customer terlebih dahulu.', 401);
}

// ---- data kiriman ----
$idSalon = (int)($_POST['id_salon'] ?? 0);
$orang   = json_decode($_POST['orang'] ?? '[]', true);

if ($idSalon <= 0 || !is_array($orang) || count($orang) === 0) {
    gagal('Data reservasi tidak lengkap.');
}

// ---- layanan & pegawai milik salon ini (harga diambil dari database, bukan dari browser) ----
$q = $pdo->prepare("SELECT id_layanan, harga FROM layanan WHERE id_salon = ?");
$q->execute([$idSalon]);
$hargaLayanan = [];
foreach ($q->fetchAll() as $r) {
    $hargaLayanan[(int)$r['id_layanan']] = (int)$r['harga'];
}

$q = $pdo->prepare("SELECT id_pegawai FROM pegawai WHERE id_salon = ?");
$q->execute([$idSalon]);
$pegawaiSalon = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));

if (!$hargaLayanan) {
    gagal('Salon tidak ditemukan.');
}

// ---- validasi tiap orang & hitung total ----
$baris = [];   // satu baris = satu layanan satu orang
$total = 0;

foreach ($orang as $o) {
    $nama = trim($o['nama'] ?? '');
    if ($nama === 'Saya') {
        $nama = $namaAkun;       // pemilik akun disimpan dengan nama aslinya
    }
    if ($nama === '') {
        gagal('Nama pelanggan tidak boleh kosong.');
    }

    $idPegawai = (int)($o['pegawai'] ?? 0);
    if (!in_array($idPegawai, $pegawaiSalon, true)) {
        gagal('Pegawai tidak valid untuk salon ini.');
    }

    $jadwal = $o['jadwal'] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $jadwal) || strtotime($jadwal) <= time()) {
        gagal('Jadwal tidak valid atau sudah lewat.');
    }

    if (empty($o['item']) || !is_array($o['item'])) {
        gagal('Pilih minimal satu layanan untuk ' . $nama . '.');
    }

    foreach ($o['item'] as $it) {
        $idLayanan = (int)($it['layanan'] ?? 0);
        if (!isset($hargaLayanan[$idLayanan])) {
            gagal('Layanan tidak valid untuk salon ini.');
        }
        $total += $hargaLayanan[$idLayanan];

        $baris[] = [
            'layanan' => $idLayanan,
            'pegawai' => $idPegawai,
            'nama'    => $nama,
            'jadwal'  => $jadwal,
            'warna'   => ($it['warna'] ?? '') !== '' ? mb_substr($it['warna'], 0, 100) : null,
            'model'   => ($it['model'] ?? '') !== '' ? mb_substr($it['model'], 0, 100) : null,
        ];
    }
}

// ---- bukti transfer ----
if (!isset($_FILES['bukti']) || $_FILES['bukti']['error'] !== UPLOAD_ERR_OK) {
    gagal('Upload bukti transfer terlebih dahulu.');
}
$file = $_FILES['bukti'];

if ($file['size'] > 2 * 1024 * 1024) {
    gagal('Ukuran bukti transfer maksimal 2 MB.');
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
$boleh = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];
if (!isset($boleh[$mime])) {
    gagal('Bukti transfer harus berformat JPG, PNG, atau PDF.');
}

$folder = __DIR__ . '/../uploads/bukti';
if (!is_dir($folder) && !mkdir($folder, 0777, true)) {
    gagal('Folder upload tidak bisa dibuat.', 500);
}

$namaFile = 'bukti_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $boleh[$mime];
if (!move_uploaded_file($file['tmp_name'], $folder . '/' . $namaFile)) {
    gagal('Bukti transfer gagal diunggah.', 500);
}
$pathBukti = 'uploads/bukti/' . $namaFile;   // disimpan relatif dari folder utama

// ---- simpan: ketiga tabel harus berhasil bersama-sama ----
try {
    $pdo->beginTransaction();

    $pdo->prepare("INSERT INTO reservasi (id_user, tanggal_dibuat, status) VALUES (?, NOW(), 'menunggu')")
        ->execute([$idUser]);
    $idReservasi = (int)$pdo->lastInsertId();

    $ins = $pdo->prepare(
        "INSERT INTO detail_reservasi
            (id_reservasi, id_layanan, id_pegawai, nama_pelanggan, jadwal, nama_warna, nama_model)
         VALUES (?, ?, ?, ?, ?, ?, ?)"
    );
    foreach ($baris as $b) {
        $ins->execute([$idReservasi, $b['layanan'], $b['pegawai'], $b['nama'], $b['jadwal'], $b['warna'], $b['model']]);
    }

    $pdo->prepare(
        "INSERT INTO transaksi (id_reservasi, total_biaya, bukti_transfer, status_bayar, waktu_pembayaran)
         VALUES (?, ?, ?, 'menunggu', NULL)"
    )->execute([$idReservasi, $total, $pathBukti]);

    $pdo->commit();

    echo json_encode([
        'ok'    => true,
        'kode'  => sprintf('RSV-%03d', $idReservasi),
        'total' => $total,
    ]);
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    @unlink($folder . '/' . $namaFile);   // batalkan file yang sudah terunggah
    gagal('Reservasi gagal disimpan: ' . $ex->getMessage(), 500);
}