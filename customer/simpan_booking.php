<?php
/* =====================================================================
   RESERVIN — SIMPAN BOOKING (customer/simpan_booking.php)
   Menerima data dari booking.php (fetch), lalu menyimpan ke:
   reservasi -> detail_reservasi -> transaksi, dan mengunggah bukti transfer.
   ===================================================================== */
require_once __DIR__ . '/../sesi.php';
rsv_sesi('customer');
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

require_once __DIR__ . '/../tahanan.php';
$ownerOk = owner_siapkan($pdo);   // kolom & tabel owner (jangan di dalam transaksi)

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

    /* owner: hanya tanggal yang diisi admin, dan ada biaya tambahan per layanan (dari database) */
    $biayaOwner = 0;
    $oi = $ownerOk ? owner_info($pdo, $idPegawai) : ['owner' => false, 'biaya' => 0];
    if ($oi['owner']) {
        if (!in_array(substr($jadwal, 0, 10), owner_tanggal($pdo, $idSalon), true)) {
            gagal('Owner tidak melayani pada tanggal ' . date('d-m-Y', strtotime($jadwal)) . '. Pilih tanggal lain yang tersedia untuk owner.', 409);
        }
        $biayaOwner = (int)$oi['biaya'];
    }

    if (empty($o['item']) || !is_array($o['item'])) {
        gagal('Pilih minimal satu layanan untuk ' . $nama . '.');
    }

    foreach ($o['item'] as $it) {
        $idLayanan = (int)($it['layanan'] ?? 0);
        if (!isset($hargaLayanan[$idLayanan])) {
            gagal('Layanan tidak valid untuk salon ini.');
        }
        $total += $hargaLayanan[$idLayanan] + $biayaOwner;

        $baris[] = [
            'layanan' => $idLayanan,
            'pegawai' => $idPegawai,
            'nama'    => $nama,
            'jadwal'  => $jadwal,
            'biaya'   => $biayaOwner,
            'warna'   => ($it['warna'] ?? '') !== '' ? mb_substr($it['warna'], 0, 100) : null,
            'model'   => ($it['model'] ?? '') !== '' ? mb_substr($it['model'], 0, 100) : null,
        ];
    }
}

// ---- pegawai nonaktif / izin / sakit / alpa tidak bisa dibooking ----
foreach ($baris as $b) {
    $tglB = substr($b['jadwal'], 0, 10);
    try {
        $cek = $pdo->prepare("SELECT nama_pegawai, status FROM pegawai WHERE id_pegawai = ?");
        $cek->execute([$b['pegawai']]);
        $pg = $cek->fetch();
    } catch (PDOException $ex) { $pg = null; }
    if ($pg && ($pg['status'] ?? 'aktif') === 'nonaktif') {
        gagal($pg['nama_pegawai'] . ' sedang tidak aktif. Pilih pegawai lain.', 409);
    }
    if ($pg) {
        $stHr = jadwal_status_hari($pdo, (int)$b['pegawai'], $tglB);
        if ($stHr === 'belum') gagal('Jadwal ' . $pg['nama_pegawai'] . ' pada bulan ' . jadwal_nama_bulan(substr($tglB, 0, 7)) . ' belum diatur. Pilih tanggal lain.', 409);
        if ($stHr !== '') gagal($pg['nama_pegawai'] . ' libur pada tanggal ' . date('d-m-Y', strtotime($tglB)) . '. Pilih tanggal lain.', 409);
    }
    try {
        $cek = $pdo->prepare("SELECT status_hadir FROM presensi WHERE id_pegawai = ? AND tanggal = ? AND jam_masuk IS NULL LIMIT 1");
        $cek->execute([$b['pegawai'], $tglB]);
        $sh = (string)$cek->fetchColumn();
    } catch (PDOException $ex) { $sh = ''; }   // kolom status_hadir belum ada
    if (in_array($sh, ['izin', 'sakit', 'alpa'], true)) {
        gagal(($pg['nama_pegawai'] ?? 'Pegawai ini') . ' tidak bertugas pada ' . date('d-m-Y', strtotime($tglB)) . '. Pilih tanggal atau pegawai lain.', 409);
    }
}

// ---- jam istirahat pegawai 12.00 - 13.00: layanan tidak boleh menyentuh jam itu ----
$durKunjungan = [];   // nama + jadwal => total durasi (semua layanan satu orang)
foreach ($baris as $b) {
    $dq = $pdo->prepare("SELECT durasi_menit FROM layanan WHERE id_layanan = ?");
    $dq->execute([$b['layanan']]);
    $k = $b['nama'] . '|' . $b['pegawai'] . '|' . $b['jadwal'];
    $durKunjungan[$k]['jadwal'] = $b['jadwal'];
    $durKunjungan[$k]['durasi'] = ($durKunjungan[$k]['durasi'] ?? 0) + (int)($dq->fetchColumn() ?: 60);
}
foreach ($durKunjungan as $x) {
    $mulaiM = (int)substr($x['jadwal'], 11, 2) * 60 + (int)substr($x['jadwal'], 14, 2);
    if ($mulaiM < 13 * 60 && $mulaiM + $x['durasi'] > 12 * 60) {
        gagal(sprintf('Layanan ini berdurasi %d menit. Jika dimulai pukul %02d.%02d, selesainya pukul %02d.%02d dan bertabrakan dengan jam istirahat pegawai (12.00 - 13.00). Pilih jam yang selesai sebelum 12.00, atau mulai pukul 13.00 ke atas.', $x['durasi'], intdiv($mulaiM, 60), $mulaiM % 60, intdiv($mulaiM + $x['durasi'], 60), ($mulaiM + $x['durasi']) % 60), 409);
    }
}

// ---- jam yang sama tidak boleh dipakai dua booking / ditahan customer lain ----
require_once __DIR__ . '/../tahanan.php';
$pdo->beginTransaction();   // kunci pegawai dipegang sampai commit (cegah dua customer menyimpan jam yang sama)
tahanan_kunci($pdo, array_column($baris, 'pegawai'));
foreach ($durKunjungan as $kunciK => $x) {
    list($namaK, $pegK) = explode('|', $kunciK, 3);
    $selesaiK = date('Y-m-d H:i:s', strtotime($x['jadwal']) + $x['durasi'] * 60);
    $bt = tahanan_bentrok($pdo, (int)$pegK, $x['jadwal'], $selesaiK, $idUser);
    if ($bt === 'booking') gagal('Jam ' . substr($x['jadwal'], 11, 5) . ' sudah dipesan customer lain. Pilih jam yang berbeda.', 409);
    if ($bt === 'tahan')   gagal('Jam ' . substr($x['jadwal'], 11, 5) . ' sedang ditahan customer lain. Pilih jam yang berbeda.', 409);
}

// ---- kuota: satu pegawai maksimal 7 orang per hari ----
const MAKS_ORANG_PER_HARI = 7;

$baru = [];   // pegawai => tanggal => [nama orang yang dibooking sekarang]
foreach ($baris as $b) {
    $baru[$b['pegawai']][substr($b['jadwal'], 0, 10)][$b['nama']] = true;
}
foreach ($baru as $idPeg => $perTanggal) {
    foreach ($perTanggal as $tgl => $namaBaru) {
        $q = $pdo->prepare(
            "SELECT d.id_reservasi, d.nama_pelanggan
             FROM detail_reservasi d
             JOIN reservasi r ON r.id_reservasi = d.id_reservasi
             LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
             WHERE d.id_pegawai = ? AND d.jadwal >= ? AND d.jadwal < ?
               AND r.status <> 'batal' AND (t.status_bayar IS NULL OR t.status_bayar <> 'ditolak')");
        $q->execute([$idPeg, $tgl . ' 00:00:00', date('Y-m-d', strtotime($tgl . ' +1 day')) . ' 00:00:00']);
        $ada = [];
        foreach ($q->fetchAll() as $r) { $ada[$r['id_reservasi'] . '|' . $r['nama_pelanggan']] = true; }

        if (count($ada) + count($namaBaru) > MAKS_ORANG_PER_HARI) {
            $np = $pdo->prepare("SELECT nama_pegawai FROM pegawai WHERE id_pegawai = ?");
            $np->execute([$idPeg]);
            gagal(($np->fetchColumn() ?: 'Pegawai ini') . ' sudah penuh pada ' . date('d-m-Y', strtotime($tgl))
                . ' (maksimal ' . MAKS_ORANG_PER_HARI . ' orang per hari). Pilih tanggal atau pegawai lain.', 409);
        }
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
$boleh = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
if (!isset($boleh[$mime])) {
    gagal('Bukti transfer harus berupa foto berformat JPG atau PNG.');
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
    $pdo->prepare("INSERT INTO reservasi (id_user, tanggal_dibuat, status) VALUES (?, NOW(), 'menunggu')")
        ->execute([$idUser]);
    $idReservasi = (int)$pdo->lastInsertId();

    /* nomor reservasi per salon: salon baru mulai dari 1 (hanya bila kolom id_salon & no_urut sudah ada) */
    $noUrut = $idReservasi;
    try {
        $pdo->query("SELECT id_salon, no_urut FROM reservasi LIMIT 0");
        $nq = $pdo->prepare("SELECT COALESCE(MAX(no_urut), 0) + 1 FROM reservasi WHERE id_salon = ?");
        $nq->execute([$idSalon]);
        $noUrut = (int)$nq->fetchColumn();
        $pdo->prepare("UPDATE reservasi SET id_salon = ?, no_urut = ? WHERE id_reservasi = ?")
            ->execute([$idSalon, $noUrut, $idReservasi]);
    } catch (PDOException $ex) { /* kolom belum ditambahkan: pakai nomor global */ }

    $ins = $pdo->prepare(
        "INSERT INTO detail_reservasi
            (id_reservasi, id_layanan, id_pegawai, nama_pelanggan, jadwal, nama_warna, nama_model" . ($ownerOk ? ", biaya_tambahan" : "") . ")
         VALUES (?, ?, ?, ?, ?, ?, ?" . ($ownerOk ? ", ?" : "") . ")"
    );
    foreach ($baris as $b) {
        $par = [$idReservasi, $b['layanan'], $b['pegawai'], $b['nama'], $b['jadwal'], $b['warna'], $b['model']];
        if ($ownerOk) $par[] = $b['biaya'];
        $ins->execute($par);
    }

    $pdo->prepare(
        "INSERT INTO transaksi (id_reservasi, total_biaya, bukti_transfer, status_bayar, waktu_pembayaran)
         VALUES (?, ?, ?, 'menunggu', NULL)"
    )->execute([$idReservasi, $total, $pathBukti]);

    $pdo->commit();
    try { tahanan_lepas($pdo, $idUser); } catch (Throwable $e) { /* tahanan akan kedaluwarsa sendiri */ }   // tahanan jadwal sudah berubah jadi booking

    echo json_encode([
        'ok'    => true,
        'kode'  => sprintf('RSV-%03d', $noUrut),
        'total' => $total,
    ]);
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    @unlink($folder . '/' . $namaFile);   // batalkan file yang sudah terunggah
    gagal('Reservasi gagal disimpan: ' . $ex->getMessage(), 500);
}