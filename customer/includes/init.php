<?php
/* =====================================================================
   RESERVIN — INISIALISASI CUSTOMER (customer/includes/init.php)
   File konfigurasi utama customer:
   - Pengaturan timezone
   - Sesi khusus customer (terpisah dari admin/pegawai, lihat sesi.php)
   - Pemanggilan file helper fungsi.php
   - Inisialisasi data profil user customer
   - Konfigurasi daftar menu sidebar customer terpusat
   ===================================================================== */

date_default_timezone_set('Asia/Jakarta');

// Sesi login: dimulai PALING AWAL, sebelum file lain dimuat, supaya tidak gagal
// akibat output tak sengaja (spasi/BOM) dari file include.
// Sesi khusus customer: login customer tidak tertimpa saat admin/pegawai login
// di tab lain pada browser yang sama (lihat sesi.php di folder utama).
require_once __DIR__ . '/../../sesi.php';
rsv_sesi('customer');

require_once __DIR__ . '/fungsi.php';

// Hanya customer yang sudah login boleh membuka halaman customer
if (empty($_SESSION['user']) || ($_SESSION['user']['peran'] ?? '') !== 'pelanggan') {
    header('Location: ../login.php');
    exit;
}

// Data pengguna yang sedang login, diambil dari sesi (diisi login.php)
$cmNama = trim((string)($_SESSION['user']['nama'] ?? ''));
if ($cmNama === '') {
    $cmNama = 'Pelanggan';
}

$cmUser = [
    // sapaan memakai nama depan: "Sari Utami" -> "Sari"
    'nama'    => explode(' ', $cmNama)[0],
    'nama_lengkap' => $cmNama,
    'peran'   => 'Reservin Member',
    'inisial' => mb_strtoupper(mb_substr($cmNama, 0, 1)),
];

/**
 * DAFTAR MENU SIDEBAR CUSTOMER
 * Key: URL tujuan
 * Value: [
 *   'judul'   => Label teks menu,
 *   'ikon'    => Nama ikon di fungsi.php,
 *   'blank'   => Buka di tab baru (true/false),
 *   'aliases' => Nama-nama file halaman yang menandai menu ini aktif
 * ]
 */
$cmMenu = [
    'dashboard.php'   => [
        'judul'   => 'Beranda',
        'ikon'    => 'home',
        'blank'   => false,
        'aliases' => ['dashboard.php'],
    ],
    'pilih_salon.php' => [
        'judul'   => 'Reservasi',
        'ikon'    => 'kalender',
        'blank'   => false,
        'aliases' => ['pilih_salon.php', 'booking.php'],
    ],
    'riwayat.php'     => [
        'judul'   => 'Riwayat',
        'ikon'    => 'riwayat',
        'blank'   => false,
        'aliases' => ['riwayat.php'],
    ],
    '#chatbot'=> [
        'judul'   => 'Tanya AI',
        'ikon'    => 'chat',
        'blank'   => true,
        'aliases' => [],
    ],
];