<?php
/* =====================================================================
   RESERVIN — PROSES PESANAN (pegawai/proses_pesanan.php)
   Dipanggil dari halaman Pesanan Masuk lewat fetch (POST):
     id    = id_reservasi
     aksi  = terima | tolak
     alasan= alasan penolakan (wajib bila tolak)
   terima -> transaksi.status_bayar = 'lunas', waktu_pembayaran = sekarang,
             reservasi.status = 'dikonfirmasi'
   tolak  -> transaksi.status_bayar = 'ditolak', reservasi.status = 'batal'
   ===================================================================== */
define('PG_AJAX', true);
require_once __DIR__ . '/_pegawai.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    pg_json(['ok' => false, 'pesan' => 'Metode tidak diizinkan.'], 405);
}

$id     = (int)($_POST['id'] ?? 0);
$aksi   = $_POST['aksi'] ?? '';
$alasan = trim((string)($_POST['alasan'] ?? ''));

if ($id <= 0 || !in_array($aksi, ['terima', 'tolak'], true)) {
    pg_json(['ok' => false, 'pesan' => 'Data tidak lengkap.'], 422);
}
if ($aksi === 'tolak' && $alasan === '') {
    pg_json(['ok' => false, 'pesan' => 'Alasan penolakan wajib diisi.'], 422);
}

try {
    $pdo->beginTransaction();

    /* pastikan reservasi ini memang melibatkan pegawai yang login */
    $q = $pdo->prepare(
        "SELECT r.status AS status_res, t.id_transaksi, t.status_bayar
         FROM reservasi r
         LEFT JOIN transaksi t ON t.id_reservasi = r.id_reservasi
         WHERE r.id_reservasi = ?
           AND EXISTS (SELECT 1 FROM detail_reservasi d
                       WHERE d.id_reservasi = r.id_reservasi AND d.id_pegawai = ?)"
    );
    $q->execute([$id, $ID_PEGAWAI]);
    $row = $q->fetch();

    if (!$row) {
        $pdo->rollBack();
        pg_json(['ok' => false, 'pesan' => 'Pesanan tidak ditemukan.'], 404);
    }
    if (pg_status($row['status_res'], $row['status_bayar']) !== 'menunggu' || !$row['id_transaksi']) {
        $pdo->rollBack();
        pg_json(['ok' => false, 'pesan' => 'Pesanan ini sudah diproses atau belum memiliki bukti pembayaran.'], 409);
    }

    $idTrx = (int)$row['id_transaksi'];

    if ($aksi === 'terima') {
        $pdo->prepare("UPDATE transaksi SET status_bayar = 'lunas', waktu_pembayaran = ? WHERE id_transaksi = ?")
            ->execute([date('Y-m-d H:i:s'), $idTrx]);
        $pdo->prepare("UPDATE reservasi SET status = 'dikonfirmasi' WHERE id_reservasi = ?")
            ->execute([$id]);
    } else {
        if (pg_punya_kolom($pdo, 'transaksi', 'alasan_tolak')) {
            $pdo->prepare("UPDATE transaksi SET status_bayar = 'ditolak', alasan_tolak = ? WHERE id_transaksi = ?")
                ->execute([mb_substr($alasan, 0, 255), $idTrx]);
        } else {
            $pdo->prepare("UPDATE transaksi SET status_bayar = 'ditolak' WHERE id_transaksi = ?")
                ->execute([$idTrx]);
        }
        $pdo->prepare("UPDATE reservasi SET status = 'batal' WHERE id_reservasi = ?")
            ->execute([$id]);
    }

    $pdo->commit();
    pg_json(['ok' => true, 'status' => $aksi === 'terima' ? 'dikonfirmasi' : 'ditolak']);

} catch (PDOException $ex) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    pg_json(['ok' => false, 'pesan' => 'Gagal menyimpan ke database.'], 500);
}