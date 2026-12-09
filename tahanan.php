<?php
/* =====================================================================
   RESERVIN — TAHANAN JADWAL (tahanan.php, di folder utama sejajar koneksi.php)
   Saat customer klik "Simpan Jadwal", jam itu "ditahan" di database selama
   batas waktu pembayaran. Customer lain tidak bisa memilih jam yang sama.
   Tahanan yang sudah lewat waktunya diabaikan otomatis (tidak perlu dibersihkan).
   Tabel tahanan_jadwal dibuat otomatis saat pertama dipakai.
   ===================================================================== */

const TAHANAN_MENIT = 15;   // batas waktu pembayaran (menit). Samakan dengan WAKTU_BAYAR_MENIT di booking.php

function tahanan_tabel_ada(PDO $pdo): bool {
    try { $pdo->query("SELECT 1 FROM tahanan_jadwal LIMIT 0"); return true; }
    catch (PDOException $e) { return false; }
}

function tahanan_buat_tabel(PDO $pdo): bool {
    if (tahanan_tabel_ada($pdo)) return true;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS tahanan_jadwal (
            id_tahanan INT AUTO_INCREMENT PRIMARY KEY,
            id_user    INT NOT NULL,
            id_salon   INT NOT NULL,
            id_pegawai INT NOT NULL,
            mulai      DATETIME NOT NULL,
            selesai    DATETIME NOT NULL,
            kadaluarsa DATETIME NOT NULL,
            KEY idx_pegawai (id_pegawai, mulai),
            KEY idx_user (id_user)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (PDOException $e) { return false; }
    return tahanan_tabel_ada($pdo);
}

/* hapus semua tahanan milik satu customer */
function tahanan_lepas(PDO $pdo, int $idUser): void {
    if (!tahanan_tabel_ada($pdo)) return;
    $pdo->prepare("DELETE FROM tahanan_jadwal WHERE id_user = ?")->execute([$idUser]);
}

/*
 * Apakah pegawai sudah terpakai pada rentang waktu itu?
 * Mengembalikan 'booking' (sudah dipesan), 'tahan' (ditahan customer lain), atau null (kosong).
 * Tahanan milik $idUser sendiri tidak dihitung.
 */
function tahanan_bentrok(PDO $pdo, int $idPegawai, string $mulai, string $selesai, int $idUser): ?string {
    $tm = strtotime($mulai); $ts = strtotime($selesai);
    $tgl = date('Y-m-d', $tm);

    $q = $pdo->prepare(
        "SELECT d.id_reservasi, d.nama_pelanggan, d.jadwal, l.durasi_menit
         FROM detail_reservasi d
         JOIN reservasi r ON r.id_reservasi = d.id_reservasi
         JOIN layanan l   ON l.id_layanan   = d.id_layanan
         LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
         WHERE d.id_pegawai = ? AND d.jadwal >= ? AND d.jadwal < ?
           AND r.status <> 'batal' AND (t.status_bayar IS NULL OR t.status_bayar <> 'ditolak')");
    $q->execute([$idPegawai, $tgl . ' 00:00:00', date('Y-m-d', strtotime($tgl . ' +1 day')) . ' 00:00:00']);
    $kunjungan = [];
    foreach ($q->fetchAll() as $r) {
        $k = $r['id_reservasi'] . '|' . $r['nama_pelanggan'] . '|' . $r['jadwal'];
        $kunjungan[$k]['mulai']  = strtotime($r['jadwal']);
        $kunjungan[$k]['durasi'] = ($kunjungan[$k]['durasi'] ?? 0) + (int)($r['durasi_menit'] ?: 60);
    }
    foreach ($kunjungan as $x) {
        if ($tm < $x['mulai'] + $x['durasi'] * 60 && $x['mulai'] < $ts) return 'booking';
    }

    if (tahanan_tabel_ada($pdo)) {
        $h = $pdo->prepare(
            "SELECT COUNT(*) FROM tahanan_jadwal
             WHERE id_pegawai = ? AND id_user <> ? AND kadaluarsa > ? AND mulai < ? AND selesai > ?");
        $h->execute([$idPegawai, $idUser, date('Y-m-d H:i:s'), date('Y-m-d H:i:s', $ts), date('Y-m-d H:i:s', $tm)]);
        if ((int)$h->fetchColumn() > 0) return 'tahan';
    }
    return null;
}

/*
 * Daftar jam yang sudah terpakai (untuk menandai jam abu-abu di halaman booking).
 * Hasil: [id_pegawai => [tanggal => [[menitMulai, menitSelesai, 'booking'|'tahan'], ...]]]
 */
function tahanan_sibuk(PDO $pdo, int $idSalon, int $idUser, int $hari = 15): array {
    $hasil = [];
    $dari = date('Y-m-d') . ' 00:00:00';
    $sampai = date('Y-m-d', strtotime('+' . $hari . ' day')) . ' 00:00:00';

    $q = $pdo->prepare(
        "SELECT d.id_pegawai, d.id_reservasi, d.nama_pelanggan, d.jadwal, l.durasi_menit
         FROM detail_reservasi d
         JOIN reservasi r ON r.id_reservasi = d.id_reservasi
         JOIN layanan l   ON l.id_layanan   = d.id_layanan
         JOIN pegawai pg  ON pg.id_pegawai  = d.id_pegawai
         LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
         WHERE pg.id_salon = ? AND d.jadwal >= ? AND d.jadwal < ?
           AND r.status <> 'batal' AND (t.status_bayar IS NULL OR t.status_bayar <> 'ditolak')");
    $q->execute([$idSalon, $dari, $sampai]);
    $kunjungan = [];
    foreach ($q->fetchAll() as $r) {
        $k = $r['id_pegawai'] . '|' . $r['id_reservasi'] . '|' . $r['nama_pelanggan'] . '|' . $r['jadwal'];
        $kunjungan[$k]['peg'] = (int)$r['id_pegawai'];
        $kunjungan[$k]['jadwal'] = $r['jadwal'];
        $kunjungan[$k]['durasi'] = ($kunjungan[$k]['durasi'] ?? 0) + (int)($r['durasi_menit'] ?: 60);
    }
    foreach ($kunjungan as $x) {
        $m = (int)substr($x['jadwal'], 11, 2) * 60 + (int)substr($x['jadwal'], 14, 2);
        $hasil[$x['peg']][substr($x['jadwal'], 0, 10)][] = [$m, $m + $x['durasi'], 'booking'];
    }

    if (tahanan_tabel_ada($pdo)) {
        $h = $pdo->prepare(
            "SELECT id_pegawai, mulai, selesai FROM tahanan_jadwal
             WHERE id_salon = ? AND id_user <> ? AND kadaluarsa > ?");
        $h->execute([$idSalon, $idUser, date('Y-m-d H:i:s')]);
        foreach ($h->fetchAll() as $r) {
            $m1 = (int)substr($r['mulai'], 11, 2) * 60 + (int)substr($r['mulai'], 14, 2);
            $m2 = (int)substr($r['selesai'], 11, 2) * 60 + (int)substr($r['selesai'], 14, 2);
            $hasil[(int)$r['id_pegawai']][substr($r['mulai'], 0, 10)][] = [$m1, $m2, 'tahan'];
        }
    }
    return $hasil;
}

/* Kunci singkat baris pegawai (harus dipanggil di dalam transaksi). Orang lain yang memesan
   pegawai yang sama menunggu sepersekian detik sampai transaksi ini selesai. Hanya MySQL. */
function tahanan_kunci(PDO $pdo, array $idPegawai): void {
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') return;
    $ids = array_values(array_unique(array_map('intval', $idPegawai)));
    if (!$ids) return;
    sort($ids);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $s = $pdo->prepare("SELECT id_pegawai FROM pegawai WHERE id_pegawai IN ($in) ORDER BY id_pegawai FOR UPDATE");
    $s->execute($ids);
    $s->fetchAll();
}


/* ===== OWNER: owner salon = satu baris pegawai (is_owner=1) + tanggal melayani di tabel jadwal_owner ===== */
function owner_kolom_ada(PDO $pdo, string $tabel, string $kolom): bool {
    try { $pdo->query("SELECT $kolom FROM $tabel LIMIT 0"); return true; }
    catch (PDOException $e) { return false; }
}

function owner_siapkan(PDO $pdo): bool {
    static $hasil = null;
    if ($hasil !== null) return $hasil;
    return $hasil = owner_kolom_ada($pdo, 'pegawai', 'is_owner')
                 && owner_kolom_ada($pdo, 'pegawai', 'biaya_tambahan')
                 && owner_kolom_ada($pdo, 'detail_reservasi', 'biaya_tambahan')
                 && owner_kolom_ada($pdo, 'jadwal_owner', 'tanggal');   // dibuat lewat SQL di phpMyAdmin
}

/* baris owner salon (atau null) */
function owner_ambil(PDO $pdo, int $idSalon): ?array {
    if (!owner_siapkan($pdo)) return null;
    $q = $pdo->prepare("SELECT * FROM pegawai WHERE id_salon = ? AND is_owner = 1 ORDER BY id_pegawai LIMIT 1");
    $q->execute([$idSalon]);
    $r = $q->fetch();
    return $r ?: null;
}

/* buat baris owner bila belum ada; kembalikan id_pegawai */
function owner_pastikan(PDO $pdo, int $idSalon, string $nama): int {
    $o = owner_ambil($pdo, $idSalon);
    if ($o) return (int)$o['id_pegawai'];
    $pdo->prepare("INSERT INTO pegawai (id_salon, nama_pegawai, username, password, nik, specialist, no_hp, email, alamat, is_owner, biaya_tambahan)
                   VALUES (?,?,?,?,?,?,?,?,?,1,0)")
        ->execute([$idSalon, $nama, 'owner_s' . $idSalon, bin2hex(random_bytes(12)), sprintf('%016d', $idSalon), 'Owner',
                   '', 'owner_s' . $idSalon . '@reservin.local', '-']);
    return (int)$pdo->lastInsertId();
}

/* tanggal (Y-m-d) mulai hari ini yang sudah diisi admin */
function owner_tanggal(PDO $pdo, int $idSalon): array {
    if (!owner_siapkan($pdo)) return [];
    $q = $pdo->prepare("SELECT tanggal FROM jadwal_owner WHERE id_salon = ? AND tanggal >= ? ORDER BY tanggal");
    $q->execute([$idSalon, date('Y-m-d')]);
    return array_map(function ($t) { return substr((string)$t, 0, 10); }, $q->fetchAll(PDO::FETCH_COLUMN));
}

/* info pegawai: ['owner'=>bool,'biaya'=>int,'id_salon'=>int] */
function owner_info(PDO $pdo, int $idPegawai): array {
    if (!owner_siapkan($pdo)) return ['owner' => false, 'biaya' => 0, 'id_salon' => 0];
    $q = $pdo->prepare("SELECT id_salon, is_owner, biaya_tambahan FROM pegawai WHERE id_pegawai = ?");
    $q->execute([$idPegawai]);
    $r = $q->fetch();
    if (!$r) return ['owner' => false, 'biaya' => 0, 'id_salon' => 0];
    return ['owner' => (int)$r['is_owner'] === 1, 'biaya' => (int)$r['biaya_tambahan'], 'id_salon' => (int)$r['id_salon']];
}

/* ===================== JADWAL LIBUR PER BULAN =====================
   Tabel jadwal_bulanan (id_pegawai, bulan 'Y-m', hari_kerja "1,2,3"; kosong = libur sebulan penuh).
   - Bulan ini dan bulan lalu: bila belum ada barisnya, dipakai jadwal mingguan di tabel pegawai (hari_kerja).
   - Bulan depan dan seterusnya: HARUS diatur admin dulu. Selama belum, tanggalnya tidak bisa dibooking.
   - Bila tabel jadwal_bulanan belum dibuat, semua memakai jadwal mingguan seperti sebelumnya. */

function jadwal_bulanan_ada(PDO $pdo): bool {
    static $h = null;
    if ($h !== null) return $h;
    try { $pdo->query("SELECT id_pegawai, bulan, hari_kerja FROM jadwal_bulanan LIMIT 0"); return $h = true; }
    catch (PDOException $e) { return $h = false; }
}

const JADWAL_SQL_BULANAN = "CREATE TABLE jadwal_bulanan (\n  id_jadwal INT AUTO_INCREMENT PRIMARY KEY,\n  id_pegawai INT NOT NULL,\n  bulan CHAR(7) NOT NULL,\n  hari_kerja VARCHAR(20) NOT NULL DEFAULT '',\n  tgl_libur TEXT NULL,\n  UNIQUE KEY uq_pegawai_bulan (id_pegawai, bulan)\n) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

const JADWAL_SQL_KOLOM = "ALTER TABLE jadwal_bulanan ADD COLUMN tgl_libur TEXT NULL;";

/* kolom tgl_libur (daftar tanggal libur, dipisah koma) di jadwal_bulanan sudah ada? */
function jadwal_libur_ada(PDO $pdo): bool {
    static $h = null;
    if ($h !== null) return $h;
    try { $pdo->query("SELECT tgl_libur FROM jadwal_bulanan LIMIT 0"); return $h = true; }
    catch (PDOException $e) { return $h = false; }
}

/* SQL yang masih perlu dijalankan di phpMyAdmin (kosong bila sudah lengkap) */
function jadwal_sql_kurang(PDO $pdo): string {
    if (!jadwal_bulanan_ada($pdo)) return JADWAL_SQL_BULANAN;
    if (!jadwal_libur_ada($pdo)) return JADWAL_SQL_KOLOM;
    return '';
}

/* "2027-01-05,2027-01-12" => ['2027-01-05' => true, ...] */
function jadwal_libur_daftar($teks): array {
    $o = [];
    foreach (explode(',', (string)$teks) as $t) { $t = trim($t); if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $t)) $o[$t] = true; }
    return $o;
}

/* tanggal libur: [id_pegawai][Y-m-d] => true, untuk rentang tanggal (inklusif) */
function jadwal_libur_peta(PDO $pdo, array $idPegawai, string $dari, string $sampai): array {
    $peta = [];
    $idPegawai = array_values(array_unique(array_map('intval', $idPegawai)));
    if (!$idPegawai || !jadwal_libur_ada($pdo)) return $peta;
    $q = $pdo->prepare("SELECT id_pegawai, tgl_libur FROM jadwal_bulanan WHERE id_pegawai IN (" . implode(',', $idPegawai) . ") AND bulan >= ? AND bulan <= ?");
    $q->execute([substr($dari, 0, 7), substr($sampai, 0, 7)]);
    foreach ($q->fetchAll() as $r)
        foreach (jadwal_libur_daftar($r['tgl_libur']) as $t => $_) if ($t >= $dari && $t <= $sampai) $peta[(int)$r['id_pegawai']][$t] = true;
    return $peta;
}

/* status satu tanggal: '' bertugas, 'libur', 'belum' (jadwal bulan itu belum diatur).
   $baris = hari_kerja bulan itu (null bila belum ada), $libur = [tanggal => true] untuk pegawai itu */
function jadwal_status_tanggal(PDO $pdo, array $dasar, ?array $baris, array $libur, string $tanggal): string {
    $hef = jadwal_hari_efektif($pdo, $dasar, $baris, substr($tanggal, 0, 7));
    if ($hef === null) return 'belum';
    if (!in_array((int)date('N', strtotime($tanggal)), $hef, true)) return 'libur';
    return !empty($libur[$tanggal]) ? 'libur' : '';
}

/* "1,2,3" -> [1,2,3]; kosong -> default Senin-Sabtu */
function jadwal_hari_dasar($hk): array {
    $hk = trim((string)$hk);
    if ($hk === '') return [1, 2, 3, 4, 5, 6];
    return array_values(array_filter(array_map('intval', explode(',', $hk)), function ($h) { return $h >= 1 && $h <= 7; }));
}

/* baris jadwal_bulanan: [id_pegawai][bulan] => [hari...] (boleh kosong = libur sebulan) */
function jadwal_bulanan_peta(PDO $pdo, array $idPegawai, array $bulan): array {
    $peta = [];
    $idPegawai = array_values(array_unique(array_map('intval', $idPegawai)));
    $bulan = array_values(array_unique($bulan));
    if (!$idPegawai || !$bulan || !jadwal_bulanan_ada($pdo)) return $peta;
    $q = $pdo->prepare("SELECT id_pegawai, bulan, hari_kerja FROM jadwal_bulanan WHERE id_pegawai IN (" . implode(',', $idPegawai) . ") AND bulan IN (" . implode(',', array_fill(0, count($bulan), '?')) . ")");
    $q->execute($bulan);
    foreach ($q->fetchAll() as $r) {
        $peta[(int)$r['id_pegawai']][$r['bulan']] = array_values(array_filter(array_map('intval', array_filter(explode(',', (string)$r['hari_kerja']), 'strlen')), function ($h) { return $h >= 1 && $h <= 7; }));
    }
    return $peta;
}

/* hari kerja efektif pada suatu bulan; null = jadwal bulan itu belum diatur admin */
function jadwal_hari_efektif(PDO $pdo, array $dasar, ?array $baris, string $bulan): ?array {
    if ($baris !== null) return $baris;
    if (!jadwal_bulanan_ada($pdo)) return $dasar;
    return $bulan <= date('Y-m') ? $dasar : null;
}

/* hari kerja satu pegawai pada bulan 'Y-m' (null = belum diatur) */
function jadwal_hari_untuk(PDO $pdo, int $idPegawai, $hariKerjaDasar, string $bulan): ?array {
    $peta = jadwal_bulanan_peta($pdo, [$idPegawai], [$bulan]);
    return jadwal_hari_efektif($pdo, jadwal_hari_dasar($hariKerjaDasar), $peta[$idPegawai][$bulan] ?? null, $bulan);
}

function jadwal_nama_bulan(string $bulan): string {
    $n = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    return ($n[(int)substr($bulan, 5, 2)] ?? $bulan) . ' ' . substr($bulan, 0, 4);
}

/* '' = pegawai bertugas, 'libur' = hari liburnya, 'belum' = jadwal bulan itu belum diatur admin */
function jadwal_status_hari(PDO $pdo, int $idPegawai, string $tanggal): string {
    try {
        $q = $pdo->prepare("SELECT hari_kerja, is_owner FROM pegawai WHERE id_pegawai = ?");
        $q->execute([$idPegawai]);
        $r = $q->fetch();
    } catch (PDOException $e) {
        try { $q = $pdo->prepare("SELECT hari_kerja FROM pegawai WHERE id_pegawai = ?"); $q->execute([$idPegawai]); $r = $q->fetch(); }
        catch (PDOException $e2) { return ''; }
    }
    if (!$r || !empty($r['is_owner'])) return '';
    $bulan = substr($tanggal, 0, 7);
    $peta = jadwal_bulanan_peta($pdo, [$idPegawai], [$bulan]);
    $lib = jadwal_libur_peta($pdo, [$idPegawai], $tanggal, $tanggal);
    return jadwal_status_tanggal($pdo, jadwal_hari_dasar($r['hari_kerja'] ?? ''), $peta[$idPegawai][$bulan] ?? null, $lib[$idPegawai] ?? [], $tanggal);
}

/* hari kerja (1=Sen..7=Min) pegawai pada PEKAN INI menurut jadwal bulanan + tanggal libur */
function jadwal_hari_pekan(PDO $pdo, int $idPegawai, $hariKerjaDasar = ''): array {
    $senin = strtotime('monday this week');
    $bulan = []; 
    for ($n = 0; $n < 7; $n++) $bulan[] = date('Y-m', strtotime("+$n day", $senin));
    $peta = jadwal_bulanan_peta($pdo, [$idPegawai], $bulan);
    $lib = jadwal_libur_peta($pdo, [$idPegawai], date('Y-m-d', $senin), date('Y-m-d', strtotime('+6 day', $senin)));
    $dasar = jadwal_hari_dasar($hariKerjaDasar);
    $hasil = [];
    for ($n = 1; $n <= 7; $n++) {
        $tg = date('Y-m-d', strtotime('+' . ($n - 1) . ' day', $senin));
        if (jadwal_status_tanggal($pdo, $dasar, $peta[$idPegawai][substr($tg, 0, 7)] ?? null, $lib[$idPegawai] ?? [], $tg) === '') $hasil[] = $n;
    }
    return $hasil;
}

/* true bila pegawai tidak bertugas pada tanggal itu (libur ATAU jadwal bulannya belum diatur) */
function pegawai_libur_pada(PDO $pdo, int $idPegawai, string $tanggal): bool {
    return jadwal_status_hari($pdo, $idPegawai, $tanggal) !== '';
}

/* pengingat untuk admin: sepanjang bulan berjalan (jendela booking 1 bulan), bila jadwal bulan depan belum lengkap
   mengembalikan ['bulan' => 'Y-m', 'label' => 'Januari 2027', 'sisa' => hari, 'belum' => jumlah pegawai] atau null */
function jadwal_pengingat(PDO $pdo, int $idSalon, ?string $hariIni = null): ?array {
    if (!jadwal_bulanan_ada($pdo)) return null;
    $hariIni = $hariIni ?: date('Y-m-d');
    $depan = date('Y-m', strtotime(substr($hariIni, 0, 7) . '-01 +1 month'));
    $sisa = (int)floor((strtotime($depan . '-01') - strtotime($hariIni)) / 86400);
    if ($sisa > 31) return null;   /* jendela booking 1 bulan: jadwal bulan depan harus sudah diatur selama bulan berjalan */
    try {
        $q = $pdo->prepare("SELECT id_pegawai FROM pegawai WHERE id_salon = ? AND COALESCE(is_owner, 0) = 0 AND (status IS NULL OR status <> 'nonaktif')");
        $q->execute([$idSalon]);
    } catch (PDOException $e) {
        try { $q = $pdo->prepare("SELECT id_pegawai FROM pegawai WHERE id_salon = ?"); $q->execute([$idSalon]); }
        catch (PDOException $e2) { return null; }
    }
    $ids = array_map('intval', array_column($q->fetchAll(), 'id_pegawai'));
    if (!$ids) return null;
    $peta = jadwal_bulanan_peta($pdo, $ids, [$depan]);
    $belum = 0;
    foreach ($ids as $i) if (!isset($peta[$i][$depan])) $belum++;
    if ($belum === 0) return null;
    return ['bulan' => $depan, 'label' => jadwal_nama_bulan($depan), 'sisa' => $sisa, 'belum' => $belum];
}