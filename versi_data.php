<?php
/* =====================================================================
   RESERVIN — SIDIK DATA SALON (versi_data.php, di folder utama)
   Menghasilkan "sidik" (hash) dari data salon yang tampil di panel admin
   dan pegawai. Sidik berubah bila ada booking, status bayar, jadwal,
   pegawai, layanan, presensi, atau info salon yang berubah. Dipakai oleh
   admin/proses/versi.php dan pegawai/versi.php agar halaman memuat ulang
   sendiri tanpa menekan F5.
   ===================================================================== */

function rsv_sidik_salon(PDO $pdo, int $idSalon): string {
    $kumpul = [date('Y-m-d')];   // ganti hari ikut menyegarkan halaman

    $kueri = [
        // booking + status (jadwal, pegawai, status reservasi, status bayar)
        "SELECT d.id_detail, d.id_pegawai, d.id_layanan, d.nama_pelanggan, d.jadwal, r.status AS st, t.status_bayar
           FROM detail_reservasi d
           JOIN layanan l   ON l.id_layanan = d.id_layanan
           JOIN reservasi r ON r.id_reservasi = d.id_reservasi
           LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
          WHERE l.id_salon = ? ORDER BY d.id_detail",
        "SELECT * FROM layanan WHERE id_salon = ? ORDER BY id_layanan",
        "SELECT w.* FROM warna_rambut w JOIN layanan l ON l.id_layanan = w.id_layanan WHERE l.id_salon = ? ORDER BY w.id_warna",
        "SELECT m.* FROM model_rambut m JOIN layanan l ON l.id_layanan = m.id_layanan WHERE l.id_salon = ? ORDER BY m.id_model",
        "SELECT * FROM pegawai WHERE id_salon = ? ORDER BY id_pegawai",
        "SELECT * FROM salon WHERE id_salon = ?",
        "SELECT * FROM fasilitas WHERE id_salon = ? ORDER BY id_fasilitas",
    ];
    foreach ($kueri as $sql) {
        try {
            $q = $pdo->prepare($sql);
            $q->execute([$idSalon]);
            $kumpul[] = $q->fetchAll();
        } catch (PDOException $ex) {
            $kumpul[] = 'x';     // tabel/kolom opsional yang belum ada
        }
    }

    // presensi hari ini (pegawai mengirim presensi -> admin langsung melihat)
    try {
        $q = $pdo->prepare("SELECT p.id_pegawai, p.jam_masuk FROM presensi p
                              JOIN pegawai g ON g.id_pegawai = p.id_pegawai
                             WHERE g.id_salon = ? AND p.tanggal = ? ORDER BY p.id_pegawai");
        $q->execute([$idSalon, date('Y-m-d')]);
        $kumpul[] = $q->fetchAll();
    } catch (PDOException $ex) {
        $kumpul[] = 'x';
    }

    return md5(json_encode($kumpul));
}