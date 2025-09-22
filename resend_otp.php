<?php
// Memulai session
session_start();
header('Content-Type: application/json');
date_default_timezone_set('Asia/Jakarta');
include 'config.php';

// Cek apakah NPK ada pada permintaan POST
if (isset($_POST['npk']) && !empty($_POST['npk'])) {
    $npk = $_POST['npk'];

    // Gunakan OTP tetap 123456
    $otp = "123456"; // OTP berurut 1-6
    $expiry_date = date('Y-m-d H:i:s', strtotime('+5 minutes')); // Menentukan masa berlaku OTP

    // Query untuk memperbarui data berdasarkan NPK
    $updateQuery = "UPDATE otp_authentic SET otp = ?, expiry_date = ? WHERE npk = ?";

    // Persiapkan dan bind parameter untuk query
    if ($stmt = $connwarehouse->prepare($updateQuery)) {
        $stmt->bind_param("sss", $otp, $expiry_date, $npk);  // 's' untuk string (OTP dan expiry_date)

        // Eksekusi query
        if ($stmt->execute()) {
            // Respon JSON untuk keberhasilan pengiriman OTP
            echo json_encode([
                'success' => true,
                'message' => 'OTP berhasil dikirim dan data diperbarui.',
                'otp' => $otp // hanya untuk debugging, jangan tampilkan OTP di production
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Gagal memperbarui data.'
            ]);
        }

        // Tutup statement
        $stmt->close();
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Gagal menyiapkan query.'
        ]);
    }

    // Tutup koneksi
    $connwarehouse->close();
} else {
    // Respon JSON jika NPK tidak ditemukan atau kosong
    echo json_encode([
        'success' => false,
        'message' => 'NPK tidak ditemukan atau tidak valid.'
    ]);
}
?>