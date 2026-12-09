<?php
/* =====================================================================
   RESERVIN — SESI TERPISAH PER PERAN (sesi.php, di folder utama)
   Masalah: browser hanya menyimpan satu sesi login per alamat localhost,
   sehingga login sebagai customer di satu tab membuat tab admin/pegawai
   "logout" (refresh -> kembali ke login).
   Solusi: admin, pegawai, dan customer memakai sesi (cookie) masing-masing,
   jadi bisa login bersamaan di satu browser.

   login.php TIDAK perlu diubah: login tetap tersimpan di sesi bawaan
   (PHPSESSID). Saat halaman admin/pegawai/customer pertama dibuka, loginnya
   otomatis dipindah ke sesi khusus perannya, lalu sesi bawaan dikosongkan.
   ===================================================================== */

if (!defined('RSV_SESI_DIMUAT')) {
    define('RSV_SESI_DIMUAT', true);

    define('RSV_NAMA_SESI', ['admin' => 'RSV_ADMIN', 'pegawai' => 'RSV_PEGAWAI', 'customer' => 'RSV_CUSTOMER']);
    define('RSV_PERAN',     ['admin' => 'admin',     'pegawai' => 'pegawai',     'customer' => 'pelanggan']);

    function rsv_id_sesi_valid($id): string {
        return (is_string($id) && preg_match('/^[A-Za-z0-9,-]{16,128}$/', $id)) ? $id : '';
    }

    /* mulai sesi khusus $area ('admin' | 'pegawai' | 'customer') */
    function rsv_sesi(string $area): void {
        $nama = RSV_NAMA_SESI[$area];

        if (session_status() === PHP_SESSION_ACTIVE) {
            if (session_name() === $nama) return;
            session_write_close();
        }

        /* 1) login baru dari login.php ada di sesi bawaan: ambil bila perannya cocok */
        $ambil = null;
        $idBawaan = rsv_id_sesi_valid($_COOKIE['PHPSESSID'] ?? '');
        if ($idBawaan !== '') {
            session_name('PHPSESSID');
            session_id($idBawaan);
            session_start();
            if (!empty($_SESSION['user']) && ($_SESSION['user']['peran'] ?? '') === RSV_PERAN[$area]) {
                $ambil = $_SESSION;
                unset($_SESSION['user'], $_SESSION['id_pegawai'], $_SESSION['id_salon']);
            }
            session_write_close();
        }

        /* 2) sesi khusus peran ini */
        session_name($nama);
        session_id(rsv_id_sesi_valid($_COOKIE[$nama] ?? ''));
        session_start();

        if ($ambil !== null) {
            foreach (['user', 'id_pegawai', 'id_salon'] as $k) {
                if (isset($ambil[$k])) $_SESSION[$k] = $ambil[$k];
            }
        }
    }

    /* peran yang sedang login di browser ini (untuk halaman depan): 'pelanggan' | 'pegawai' | 'admin' | '' */
    function rsv_peran_aktif(): string {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();

        $cari = [];
        foreach (['customer', 'pegawai', 'admin'] as $a) $cari[] = [RSV_NAMA_SESI[$a], RSV_PERAN[$a]];
        $cari[] = ['PHPSESSID', null];   // login yang baru masuk dan belum dipindah

        foreach ($cari as $c) {
            $id = rsv_id_sesi_valid($_COOKIE[$c[0]] ?? '');
            if ($id === '') continue;
            session_name($c[0]);
            session_id($id);
            session_start();
            $peran = $_SESSION['user']['peran'] ?? '';
            session_write_close();
            if ($peran !== '' && ($c[1] === null || $peran === $c[1])) return $peran;
        }
        return '';
    }
}