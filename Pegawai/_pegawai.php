<?php
/* =====================================================================
   RESERVIN — HELPER PEGAWAI (pegawai/_pegawai.php)
   Di-include di baris paling atas setiap halaman pegawai:
       require_once __DIR__ . '/_pegawai.php';
   Tugasnya:
   1) memuat koneksi database ($pdo)
   2) memastikan yang login adalah pegawai
   3) mencari data pegawai yang login (tabel pegawai.id_user -> user.id_user)
   4) menyediakan $PG (baris pegawai + salon) dan $pegawai (untuk sidebar)
   5) fungsi bersama: ambil pesanan milik pegawai ini, format tanggal, dll.
   ===================================================================== */
date_default_timezone_set('Asia/Jakarta');

// sesi khusus pegawai (terpisah dari customer/admin, lihat sesi.php di folder utama)
require_once __DIR__ . '/../sesi.php';
rsv_sesi('pegawai');

/* koneksi: dukung koneksi.php di folder utama maupun di includes/ */
$__koneksi = is_file(__DIR__ . '/../koneksi.php')
    ? __DIR__ . '/../koneksi.php'
    : __DIR__ . '/../includes/koneksi.php';
require_once $__koneksi;


/* ---------- keluaran JSON & halaman berhenti ---------- */

/* batas orang yang dilayani satu pegawai per hari (sama dengan customer/kuota di simpan_booking.php) */
const PG_MAKS_ORANG = 7;

function pg_json(array $data, int $kode = 200): void {
    http_response_code($kode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function pg_berhenti(string $judul, string $pesan, string $sql = '', int $kode = 400): void {
    if (defined('PG_AJAX')) {
        pg_json(['ok' => false, 'pesan' => $judul . '. ' . $pesan], $kode);
    }
    http_response_code($kode);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>' . htmlspecialchars($judul) . '</title></head>'
       . '<body style="font-family:system-ui,sans-serif;max-width:680px;margin:60px auto;padding:0 20px;color:#2b1e19">'
       . '<h2>' . htmlspecialchars($judul) . '</h2><p>' . htmlspecialchars($pesan) . '</p>';
    if ($sql !== '') {
        echo '<pre style="background:#f5efe6;padding:14px 16px;border-radius:10px;white-space:pre-wrap">'
           . htmlspecialchars($sql) . '</pre>';
    }
    echo '<p><a href="../login.php">Kembali ke halaman login</a></p></body></html>';
    exit;
}


/* ---------- penjaga: hanya pegawai yang sudah login ---------- */

$__u = $_SESSION['user'] ?? null;
if (!$__u || ($__u['peran'] ?? '') !== 'pegawai' || empty($__u['id'])) {
    if (defined('PG_AJAX')) {
        pg_json(['ok' => false, 'pesan' => 'Silakan login sebagai pegawai terlebih dahulu.'], 401);
    }
    header('Location: ../login.php');
    exit;
}
$ID_USER = (int)$__u['id'];


/* ---------- data pegawai yang login ---------- */
/*
 * Pegawai punya login sendiri di tabel pegawai (email/username + password).
 * Urutan pencarian:
 *   1) $_SESSION['id_pegawai']  (diisi login.php saat login lewat tabel pegawai)
 *   2) pegawai.id_user = id akun user  (kalau kolom id_user dipakai)
 *   3) pegawai.email  = email akun user
 */
$PG = false;
$LEWAT_PEGAWAI = false;       /* true = akun login ada di tabel pegawai, bukan tabel user */

try {
    $__dasar = "SELECT s.*, p.* FROM pegawai p JOIN salon s ON s.id_salon = p.id_salon ";

    if (!empty($_SESSION['id_pegawai'])) {
        $__q = $pdo->prepare($__dasar . "WHERE p.id_pegawai = ? LIMIT 1");
        $__q->execute([(int)$_SESSION['id_pegawai']]);
        $PG = $__q->fetch();
        $LEWAT_PEGAWAI = (bool)$PG;
    }

    if (!$PG && pg_punya_kolom($pdo, 'pegawai', 'id_user')) {
        $__q = $pdo->prepare($__dasar . "WHERE p.id_user = ? LIMIT 1");
        $__q->execute([$ID_USER]);
        $PG = $__q->fetch();
    }

    if (!$PG) {
        $__e = $pdo->prepare("SELECT email FROM user WHERE id_user = ?");
        $__e->execute([$ID_USER]);
        $__email = $__e->fetchColumn();
        if ($__email) {
            $__q = $pdo->prepare($__dasar . "WHERE p.email = ? LIMIT 1");
            $__q->execute([$__email]);
            $PG = $__q->fetch();
        }
    }
} catch (PDOException $ex) {
    pg_berhenti('Gagal membaca data pegawai', 'Periksa koneksi database dan struktur tabel pegawai. (' . $ex->getMessage() . ')', '', 500);
}

if (!$PG) {
    pg_berhenti(
        'Akun ini belum terhubung ke data pegawai',
        'Login ulang memakai email/username dan password yang ada di tabel pegawai (lewat halaman login terbaru), atau pastikan email akun sama dengan pegawai.email.'
    );
}

$ID_PEGAWAI = (int)$PG['id_pegawai'];
$ID_USER_AKUN = $LEWAT_PEGAWAI ? 0 : $ID_USER;   /* id di tabel user, 0 bila login lewat tabel pegawai */
$ID_SALON   = (int)$PG['id_salon'];

/* dipakai sidebar & header di setiap halaman */
$__kata  = preg_split('/\s+/', trim($PG['nama_pegawai']));
$pegawai = [
    'nama'      => $PG['nama_pegawai'],
    'panggilan' => $__kata[0] ?? $PG['nama_pegawai'],
    'peran'     => 'Pegawai',
    'inisial'   => strtoupper(mb_substr($__kata[0] ?? '', 0, 1) . (isset($__kata[1]) ? mb_substr($__kata[1], 0, 1) : '')),
    'salon'     => $PG['nama_salon'] . (!empty($PG['kota']) ? ' · ' . $PG['kota'] : ''),
];


/* ---------- format tanggal Indonesia ---------- */

function pg_bulan(int $n): string {
    static $b = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $b[$n];
}
function pg_hari(int $n): string {           // 1 = Senin ... 7 = Minggu
    static $h = [1 => 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
    return $h[$n];
}
/* "17 Nov 2026" */
function pg_tgl(string $dt): string {
    $t = strtotime($dt);
    return date('j', $t) . ' ' . pg_bulan((int)date('n', $t)) . ' ' . date('Y', $t);
}
/* "Sel, 17 Nov 2026" */
function pg_tgl_hari(string $dt): string {
    $t = strtotime($dt);
    return pg_hari((int)date('N', $t)) . ', ' . pg_tgl($dt);
}
/* "16:00" */
function pg_jam(string $dt): string {
    return date('H:i', strtotime($dt));
}
/* "3 menit lalu" */
function pg_waktu_lalu(string $dt): string {
    $t = strtotime($dt);
    $s = time() - $t;
    if ($s < 60)    return 'Baru saja';
    if ($s < 3600)  return floor($s / 60) . ' menit lalu';
    if ($s < 86400) return floor($s / 3600) . ' jam lalu';
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) return 'Kemarin';
    return pg_tgl($dt);
}
function pg_rupiah($n): string {
    return 'Rp' . number_format((int)$n, 0, ',', '.');
}

/* jam kerja dari jam operasional salon: "09.00 - 20.00" -> ['09:00','20:00'] */
function pg_jam_kerja(?string $teks): array {
    if ($teks && preg_match('/(\d{1,2})[.:](\d{2})\s*[-–]\s*(\d{1,2})[.:](\d{2})/u', $teks, $m)) {
        return [sprintf('%02d:%s', $m[1], $m[2]), sprintf('%02d:%s', $m[3], $m[4])];
    }
    return ['09:00', '17:00'];
}

/* apakah kolom ada di tabel (untuk kolom opsional) */
function pg_punya_kolom(PDO $pdo, string $tabel, string $kolom): bool {
    static $cache = [];
    $kunci = $tabel . '.' . $kolom;
    if (!isset($cache[$kunci])) {
        try {
            $pdo->query("SELECT `$kolom` FROM `$tabel` LIMIT 0");
            $cache[$kunci] = true;
        } catch (PDOException $ex) {
            $cache[$kunci] = false;
        }
    }
    return $cache[$kunci];
}


/* ---------- pesanan milik pegawai ini ---------- */

/* menunggu | dikonfirmasi | ditolak */
function pg_status(string $statusReservasi, ?string $statusBayar): string {
    if ($statusReservasi === 'batal' || $statusBayar === 'ditolak') return 'ditolak';
    if ($statusBayar === 'lunas' || in_array($statusReservasi, ['dikonfirmasi', 'selesai'], true)) return 'dikonfirmasi';
    return 'menunggu';
}

/*
 * Semua reservasi yang di dalamnya ada layanan yang dikerjakan pegawai ini.
 * Satu elemen = satu reservasi, berisi semua orang/layanan di reservasi itu.
 */
function pg_ambil_pesanan(PDO $pdo, int $idPegawai): array {
    $q = $pdo->prepare(
        "SELECT r.id_reservasi, " . (pg_punya_kolom($pdo, 'reservasi', 'no_urut') ? 'r.no_urut' : 'NULL AS no_urut') . ", r.tanggal_dibuat, r.status AS status_res,
                u.nama AS nama_akun, u.no_hp,
                t.*,
                i.tanggal_terbit AS tgl_terbit,
                d.id_detail, d.nama_pelanggan, d.jadwal, d.nama_warna, d.nama_model,
                d.id_pegawai AS id_pegawai_detail,
                l.nama_layanan, l.harga,
                pg.nama_pegawai
         FROM reservasi r
         JOIN user u              ON u.id_user = r.id_user
         LEFT JOIN transaksi t    ON t.id_reservasi = r.id_reservasi
         LEFT JOIN invoice i      ON i.id_transaksi = t.id_transaksi
         JOIN detail_reservasi d  ON d.id_reservasi = r.id_reservasi
         JOIN layanan l           ON l.id_layanan = d.id_layanan
         JOIN pegawai pg          ON pg.id_pegawai = d.id_pegawai
         WHERE r.id_reservasi IN (SELECT id_reservasi FROM detail_reservasi WHERE id_pegawai = ?)
         ORDER BY r.id_reservasi DESC, d.jadwal, d.id_detail"
    );
    $q->execute([$idPegawai]);

    $hasil = [];
    foreach ($q->fetchAll() as $r) {
        $id = (int)$r['id_reservasi'];

        if (!isset($hasil[$id])) {
            $hasil[$id] = [
                'id'          => $id,
                'kode'        => sprintf('RSV-%03d', (int)($r['no_urut'] ?? 0) ?: $id),
                'dibuat'      => $r['tanggal_dibuat'],
                'status_res'  => $r['status_res'],
                'status_bayar'=> $r['status_bayar'] ?? 'menunggu',
                'status'      => pg_status($r['status_res'], $r['status_bayar'] ?? null),
                'nama'        => $r['nama_akun'],
                'telepon'     => $r['no_hp'] ?: '-',
                'id_transaksi'=> isset($r['id_transaksi']) ? (int)$r['id_transaksi'] : 0,
                'total'       => isset($r['total_biaya']) ? (int)$r['total_biaya'] : null,
                'bukti'       => $r['bukti_transfer'] ?? '',
                'alasan'      => $r['alasan_tolak'] ?? '',
                'tgl_terbit'  => $r['tgl_terbit'],
                'items'       => [],
            ];
        }

        $hasil[$id]['items'][] = [
            'id'      => (int)$r['id_detail'],
            'nama'    => $r['nama_pelanggan'],
            'layanan' => $r['nama_layanan'],
            'pegawai' => $r['nama_pegawai'],
            'saya'    => ((int)$r['id_pegawai_detail'] === $idPegawai),
            'jadwal'  => $r['jadwal'],
            'warna'   => $r['nama_warna'],
            'model'   => $r['nama_model'],
            'harga'   => (int)$r['harga'],
        ];
    }

    foreach ($hasil as &$h) {
        if ($h['total'] === null) {
            $h['total'] = array_sum(array_column($h['items'], 'harga'));
        }
    }
    unset($h);

    return array_values($hasil);
}

/* ringkasan yang dipakai beberapa halaman */
function pg_ringkas(array $p): array {
    $saya    = array_values(array_filter($p['items'], function ($it) { return $it['saya']; }));
    $sumber  = $saya ?: $p['items'];
    $awal    = $sumber[0]['jadwal'];
    foreach ($sumber as $it) { if ($it['jadwal'] < $awal) $awal = $it['jadwal']; }

    return [
        'layanan' => implode(' + ', array_unique(array_column($sumber, 'layanan'))),
        'awal'    => $awal,
        'orang'   => count(array_unique(array_column($p['items'], 'nama'))),
    ];
}

/* bentuk siap-JSON untuk halaman Pesanan Masuk */
function pg_untuk_kartu(array $daftar, array $PG): array {
    $keluar = [];
    foreach ($daftar as $p) {
        $r = pg_ringkas($p);

        $items = [];
        foreach ($p['items'] as $it) {
            $items[] = [
                'nama'    => $it['nama'],
                'layanan' => $it['layanan'],
                'pegawai' => $it['pegawai'],
                'saya'    => $it['saya'],
                'tanggal' => pg_tgl($it['jadwal']),
                'jam'     => pg_jam($it['jadwal']),
                'warna'   => $it['warna'] ?: '',
                'model'   => $it['model'] ?: '',
                'harga'   => $it['harga'],
            ];
        }

        $bukti = trim((string)$p['bukti']);

        $keluar[] = [
            'id'      => $p['id'],
            'kode'    => $p['kode'],
            'nama'    => $p['nama'],
            'telepon' => $p['telepon'],
            'salon'   => $PG['nama_salon'],
            'layanan' => $r['layanan'],
            'jml_saya'  => count(array_filter($items, function ($x) { return $x['saya']; })),
            'bagian'    => array_sum(array_map(function ($x) { return $x['saya'] ? $x['harga'] : 0; }, $items)),
            'pelanggan_saya' => implode(', ', array_unique(array_map(function ($x) { return $x['nama']; }, array_filter($items, function ($x) { return $x['saya']; })))),
            'tanggal' => pg_tgl($r['awal']),
            'jam'     => pg_jam($r['awal']),
            'pegawai' => $PG['nama_pegawai'],
            'total'   => $p['total'],
            'bank'    => $PG['nama_bank'],
            'bukti'   => $bukti !== '' ? '../' . ltrim($bukti, '/') : '',
            'status'  => $p['status'],
            'baru'    => $p['status'] === 'menunggu' && (time() - strtotime($p['dibuat'])) < 3600,
            'waktu'   => pg_waktu_lalu($p['dibuat']),
            'alasan'  => $p['status'] === 'ditolak'
                ? ($p['alasan'] !== '' ? $p['alasan'] : ($p['status_res'] === 'batal' && $p['status_bayar'] !== 'ditolak' ? 'Booking dibatalkan.' : ''))
                : '',
            'items'   => $items,
        ];
    }
    return $keluar;
}


/* ---------- jadwal kerja & presensi ---------- */

/*
 * Jadwal kerja pegawai. Bila tabel pegawai punya kolom hari_kerja ("1,2,3,4,5,6"),
 * jam_masuk dan jam_pulang, itu yang dipakai. Jika tidak, dipakai jam operasional
 * salon dan hari kerja Senin–Sabtu.
 */
function pg_jadwal(array $PG): array {
    [$masuk, $pulang] = pg_jam_kerja($PG['jam_operasional'] ?? null);
    if (!empty($PG['jam_masuk']))  $masuk  = substr($PG['jam_masuk'], 0, 5);
    if (!empty($PG['jam_pulang'])) $pulang = substr($PG['jam_pulang'], 0, 5);

    $hari = [1, 2, 3, 4, 5, 6];
    if (!empty($PG['hari_kerja'])) {
        $hari = array_values(array_filter(array_map('intval', explode(',', $PG['hari_kerja'])), function ($h) { return $h >= 1 && $h <= 7; }));
    }
    /* jadwal libur per bulan (menu Jadwal admin): bulan ini memakai jadwal bulanannya bila sudah diatur */
    if (!empty($PG['id_pegawai']) && isset($GLOBALS['pdo']) && $GLOBALS['pdo'] instanceof PDO && is_file(__DIR__ . '/../tahanan.php')) {
        require_once __DIR__ . '/../tahanan.php';
        if (jadwal_bulanan_ada($GLOBALS['pdo'])) $hari = jadwal_hari_pekan($GLOBALS['pdo'], (int)$PG['id_pegawai'], $PG['hari_kerja'] ?? '');
    }
    return ['hari' => $hari, 'masuk' => $masuk, 'pulang' => $pulang];
}

/* presensi hari ini: null atau ['jam' => 'H:i'] */
function pg_presensi_hari_ini(PDO $pdo, int $idPegawai): ?array {
    $q = $pdo->prepare("SELECT jam_masuk FROM presensi WHERE id_pegawai = ? AND tanggal = ? AND jam_masuk IS NOT NULL LIMIT 1");
    $q->execute([$idPegawai, date('Y-m-d')]);
    $j = $q->fetchColumn();
    return $j ? ['jam' => substr($j, 0, 5)] : null;
}