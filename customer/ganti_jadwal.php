<?php
/* =====================================================================
   RESERVIN — GANTI JADWAL (customer/ganti_jadwal.php)
   POST: id_detail, tanggal (YYYY-MM-DD), jam (HH:MM)
   Mengubah detail_reservasi.jadwal untuk satu orang (semua layanan orang itu
   yang jadwalnya sama). Karena pegawai membaca jadwal dari tabel yang sama,
   perubahan langsung terlihat di akun pegawai.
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') gagal('Metode tidak valid.', 405);

$idUser = (int)($_SESSION['user']['id'] ?? 0);
if ($idUser <= 0 || ($_SESSION['user']['peran'] ?? '') !== 'pelanggan') {
    gagal('Silakan login sebagai customer terlebih dahulu.', 401);
}

$idDetail = (int)($_POST['id_detail'] ?? 0);
$tanggal  = (string)($_POST['tanggal'] ?? '');
$jam      = (string)($_POST['jam'] ?? '');
$idPegBaru = (int)($_POST['id_pegawai'] ?? 0);   /* opsional: ganti pegawai (hanya pegawai biasa) */

if ($idDetail <= 0 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal) || !preg_match('/^\d{2}:\d{2}$/', $jam)) {
    gagal('Data jadwal tidak lengkap.');
}
$baru = $tanggal . ' ' . $jam . ':00';
$tsBaru = strtotime($baru);
if ($tsBaru === false || date('Y-m-d H:i:s', $tsBaru) !== $baru) gagal('Tanggal atau jam tidak valid.');
if ($tsBaru <= time()) gagal('Jadwal baru sudah lewat. Pilih waktu yang akan datang.');

try {
    /* detail milik akun ini */
    $q = $pdo->prepare(
        "SELECT d.id_detail, d.id_reservasi, d.id_pegawai, d.nama_pelanggan, d.jadwal,
                r.status AS status_res, l.id_salon, s.jam_operasional
         FROM detail_reservasi d
         JOIN reservasi r ON r.id_reservasi = d.id_reservasi
         JOIN layanan l   ON l.id_layanan   = d.id_layanan
         JOIN salon s     ON s.id_salon     = l.id_salon
         WHERE d.id_detail = ? AND r.id_user = ?");
    $q->execute([$idDetail, $idUser]);
    $d = $q->fetch();
    if (!$d) gagal('Booking tidak ditemukan.', 404);

    if (in_array($d['status_res'], ['batal', 'selesai'], true)) gagal('Booking ini sudah ' . $d['status_res'] . ', jadwalnya tidak bisa diubah.', 409);

    $tsLama = strtotime($d['jadwal']);
    if ($tsLama - time() <= 1800) gagal('Jadwal hanya bisa diubah paling lambat 30 menit sebelum jam booking.', 409);

    /* semua layanan orang yang sama (jadwal & pegawai sama) ikut pindah */
    $g = $pdo->prepare(
        "SELECT d.id_detail, l.durasi_menit
         FROM detail_reservasi d JOIN layanan l ON l.id_layanan = d.id_layanan
         WHERE d.id_reservasi = ? AND d.nama_pelanggan = ? AND d.id_pegawai = ? AND d.jadwal = ?");
    $g->execute([$d['id_reservasi'], $d['nama_pelanggan'], $d['id_pegawai'], $d['jadwal']]);
    $grup = $g->fetchAll();
    $ids = array_map(function ($r) { return (int)$r['id_detail']; }, $grup);
    $durasi = 0;
    foreach ($grup as $r) $durasi += (int)($r['durasi_menit'] ?: 60);

    /* jam operasional salon, contoh "09.00 - 20.00" */
    $buka = 9; $tutup = 20;
    if (preg_match('/(\d{1,2})[.:]\d{2}\s*[-–]\s*(\d{1,2})[.:]\d{2}/u', (string)$d['jam_operasional'], $m)) {
        $buka = (int)$m[1]; $tutup = (int)$m[2];
    }
    $mulai   = (int)substr($jam, 0, 2) * 60 + (int)substr($jam, 3, 2);
    $selesai = $mulai + $durasi;
    if ($mulai < $buka * 60 || $selesai > $tutup * 60) {
        gagal(sprintf('Di luar jam operasional salon (%02d.00 - %02d.00), dan layanan harus selesai sebelum tutup.', $buka, $tutup));
    }

    /* jam istirahat pegawai 12.00 - 13.00 */
    if ($mulai < 13 * 60 && $selesai > 12 * 60) {
        gagal(sprintf('Layanan ini berdurasi %d menit. Jika dimulai pukul %02d.%02d, selesainya pukul %02d.%02d dan bertabrakan dengan jam istirahat pegawai (12.00 - 13.00). Pilih jam yang selesai sebelum 12.00, atau mulai pukul 13.00 ke atas.', $durasi, intdiv($mulai, 60), $mulai % 60, intdiv($selesai, 60), $selesai % 60), 409);
    }

    require_once __DIR__ . '/../tahanan.php';
    /* ganti pegawai: hanya booking pegawai biasa -> pegawai biasa lain di salon yang sama */
    $idPeg = (int)$d['id_pegawai'];
    $gantiPeg = ($idPegBaru > 0 && $idPegBaru !== $idPeg);
    if ($gantiPeg) {
        $kolOwner = owner_kolom_ada($pdo, 'pegawai', 'is_owner');
        $cek = $pdo->prepare("SELECT id_pegawai" . ($kolOwner ? ", is_owner" : "") . " FROM pegawai WHERE id_pegawai IN (?, ?) AND id_salon = ?");
        $cek->execute([$idPeg, $idPegBaru, (int)$d['id_salon']]);
        $ada = [];
        foreach ($cek->fetchAll() as $r) $ada[(int)$r['id_pegawai']] = $kolOwner ? (int)$r['is_owner'] : 0;
        if (!isset($ada[$idPegBaru]) || !isset($ada[$idPeg])) gagal('Pegawai pengganti tidak ditemukan di salon ini.', 404);
        if ($ada[$idPeg] === 1) gagal('Booking dengan Owner tidak bisa ganti pegawai, hanya bisa ganti jadwal.', 409);
        if ($ada[$idPegBaru] === 1) gagal('Pegawai pengganti tidak boleh Owner.', 409);
        $idPeg = $idPegBaru;
    }

    $stHr = jadwal_status_hari($pdo, $idPeg, $tanggal);
    if ($stHr === 'belum') gagal('Jadwal pegawai pada bulan itu belum diatur. Pilih tanggal lain.', 409);
    if ($stHr !== '') gagal('Pegawai libur pada tanggal itu. Pilih tanggal lain.', 409);

    /* owner hanya melayani pada tanggal yang diisi admin */
    require_once __DIR__ . '/../tahanan.php';
    if (owner_siapkan($pdo)) {
        $oi = owner_info($pdo, (int)$d['id_pegawai']);
        if ($oi['owner'] && !in_array($tanggal, owner_tanggal($pdo, $oi['id_salon']), true)) {
            gagal('Owner tidak melayani pada tanggal itu. Pilih tanggal lain yang tersedia untuk owner.', 409);
        }
    }

    /* kuota: satu pegawai maksimal 7 orang per hari (hanya dicek kalau pindah ke hari lain) */
    if ($gantiPeg || substr($d['jadwal'], 0, 10) !== $tanggal) {
        $k = $pdo->prepare(
            "SELECT d.id_reservasi, d.nama_pelanggan
             FROM detail_reservasi d
             JOIN reservasi r ON r.id_reservasi = d.id_reservasi
             LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
             WHERE d.id_pegawai = ? AND d.jadwal >= ? AND d.jadwal < ?
               AND r.status <> 'batal' AND (t.status_bayar IS NULL OR t.status_bayar <> 'ditolak')");
        $k->execute([$idPeg, $tanggal . ' 00:00:00', date('Y-m-d', strtotime($tanggal . ' +1 day')) . ' 00:00:00']);
        $orangHariItu = [];
        foreach ($k->fetchAll() as $r) { $orangHariItu[$r['id_reservasi'] . '|' . $r['nama_pelanggan']] = true; }
        if (count($orangHariItu) >= 7) {
            gagal('Pegawai sudah penuh pada tanggal itu (maksimal 7 orang per hari). Pilih tanggal lain.', 409);
        }
    }

    /* bentrok dengan booking lain milik pegawai yang sama pada hari itu */
    $b = $pdo->prepare(
        "SELECT d.id_reservasi, d.nama_pelanggan, d.jadwal, l.durasi_menit
         FROM detail_reservasi d
         JOIN reservasi r ON r.id_reservasi = d.id_reservasi
         JOIN layanan l   ON l.id_layanan   = d.id_layanan
         WHERE d.id_pegawai = ? AND r.status <> 'batal' AND d.jadwal >= ? AND d.jadwal < ?");
    $b->execute([$idPeg, $tanggal . ' 00:00:00', date('Y-m-d', strtotime($tanggal . ' +1 day')) . ' 00:00:00']);

    $lain = [];   // satu "kunjungan" = reservasi + nama + jadwal
    foreach ($b->fetchAll() as $r) {
        $k = $r['id_reservasi'] . '|' . $r['nama_pelanggan'] . '|' . $r['jadwal'];
        $lain[$k]['jadwal'] = $r['jadwal'];
        $lain[$k]['durasi'] = ($lain[$k]['durasi'] ?? 0) + (int)($r['durasi_menit'] ?: 60);
        $lain[$k]['res']    = (int)$r['id_reservasi'];
        $lain[$k]['nama']   = $r['nama_pelanggan'];
    }
    foreach ($lain as $x) {
        /* kunjungan yang sedang dipindah sendiri tidak dihitung */
        if ($x['res'] === (int)$d['id_reservasi'] && $x['nama'] === $d['nama_pelanggan'] && $x['jadwal'] === $d['jadwal']) continue;
        $m2 = (int)substr($x['jadwal'], 11, 2) * 60 + (int)substr($x['jadwal'], 14, 2);
        if ($mulai < $m2 + $x['durasi'] && $m2 < $selesai) {
            gagal('Pegawai sudah punya booking lain di jam itu. Pilih jam yang berbeda.', 409);
        }
    }

    $in = implode(',', array_fill(0, count($ids), '?'));
    $u  = $pdo->prepare("UPDATE detail_reservasi SET jadwal = ?, id_pegawai = ? WHERE id_detail IN ($in)");
    $u->execute(array_merge([$baru, $idPeg], $ids));

    echo json_encode(['ok' => true, 'jadwal' => $baru]);

} catch (Throwable $ex) {
    gagal('Gagal mengubah jadwal.', 500);
}