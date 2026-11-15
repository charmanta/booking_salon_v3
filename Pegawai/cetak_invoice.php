<?php
/* =====================================================================
   RESERVIN — CETAK INVOICE (pegawai/cetak_invoice.php)
   Dipanggil saat pegawai menekan "Cetak / Simpan PDF" (POST: id = id_reservasi).
   - hanya untuk reservasi yang pembayarannya sudah lunas
   - baris INVOICE dibuat SEKALI (tanggal_terbit = waktu cetak pertama)
   - reservasi.status menjadi 'selesai'
   ===================================================================== */
define('PG_AJAX', true);
require_once __DIR__ . '/_pegawai.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    pg_json(['ok' => false, 'pesan' => 'Metode tidak diizinkan.'], 405);
}

$id = (int)($_POST['id'] ?? 0);
if ($id <= 0) {
    pg_json(['ok' => false, 'pesan' => 'Data tidak lengkap.'], 422);
}

try {
    $pdo->beginTransaction();

    $q = $pdo->prepare(
        "SELECT r.status AS status_res, t.id_transaksi, t.status_bayar
         FROM reservasi r
         JOIN transaksi t ON t.id_reservasi = r.id_reservasi
         WHERE r.id_reservasi = ?
           AND EXISTS (SELECT 1 FROM detail_reservasi d
                       WHERE d.id_reservasi = r.id_reservasi AND d.id_pegawai = ?)"
    );
    $q->execute([$id, $ID_PEGAWAI]);
    $row = $q->fetch();

    if (!$row) {
        $pdo->rollBack();
        pg_json(['ok' => false, 'pesan' => 'Reservasi tidak ditemukan.'], 404);
    }
    if ($row['status_bayar'] !== 'lunas' || !in_array($row['status_res'], ['dikonfirmasi', 'selesai'], true)) {
        $pdo->rollBack();
        pg_json(['ok' => false, 'pesan' => 'Invoice hanya bisa dicetak untuk pembayaran yang sudah dikonfirmasi.'], 409);
    }

    $idTrx = (int)$row['id_transaksi'];

    /* sudah pernah terbit? pakai tanggal yang lama */
    $c = $pdo->prepare("SELECT tanggal_terbit FROM invoice WHERE id_transaksi = ?");
    $c->execute([$idTrx]);
    $terbit = $c->fetchColumn();

    if (!$terbit) {
        $terbit = date('Y-m-d H:i:s');
        $pdo->prepare("INSERT INTO invoice (id_transaksi, tanggal_terbit) VALUES (?, ?)")
            ->execute([$idTrx, $terbit]);
    }

    $pdo->prepare("UPDATE reservasi SET status = 'selesai' WHERE id_reservasi = ?")->execute([$id]);
    $pdo->commit();

    pg_json([
        'ok'             => true,
        'tanggal_terbit' => pg_tgl_hari($terbit) . ' · ' . date('H.i', strtotime($terbit)),
    ]);

} catch (PDOException $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    pg_json(['ok' => false, 'pesan' => 'Gagal menerbitkan invoice.'], 500);
}