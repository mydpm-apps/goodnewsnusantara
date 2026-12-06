<?php
/**
 * gentsPay API - Dompet & Saldo Gents (terhubung Gentsight)
 * Menggunakan database keuangan terpisah (finance_config.php -> SQLite)
 */

$gnnSessionLifetime = 7 * 86400;
ini_set('session.gc_maxlifetime', (string)$gnnSessionLifetime);
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => $gnnSessionLifetime,
        'path' => '/',
        'domain' => $_SERVER['HTTP_HOST'] ?? '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/finance_config.php';

header('Content-Type: application/json; charset=UTF-8');

try {
    $currentUser = $_SESSION['gnn_user'] ?? null;
    $currentUserId = $currentUser['id'] ?? null;
    $currentUsername = $currentUser['username'] ?? '';

    if (!$currentUserId) {
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Silakan login terlebih dahulu."]);
        exit();
    }
    if (strtolower(trim($currentUser['role'] ?? '')) !== 'admin') {
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "Akses gentsPay saat ini khusus untuk administrator."]);
        exit();
    }

    $fdb = getFinanceDBConnection();
    $wallet = ensureFinanceWallet($fdb, $currentUserId);
    $action = $_GET['action'] ?? 'balance';

    // ---------------------------------------------------------
    // ACTION: balance (Cek Saldo, Status PIN, QR, & Riwayat)
    // ---------------------------------------------------------
    if ($action === 'balance') {
        $txSt = $fdb->prepare("
            SELECT id, sender_id, receiver_id, type, amount, note, status, created_at
            FROM gentspay_transactions
            WHERE sender_id = ? OR receiver_id = ?
            ORDER BY created_at DESC
            LIMIT 25
        ");
        $txSt->execute([$currentUserId, $currentUserId]);
        $txs = $txSt->fetchAll();

        echo json_encode([
            "success" => true,
            "balance" => (int)$wallet['balance'],
            "has_pin" => !empty($wallet['pin_hash']),
            "bank_name" => $wallet['bank_name'] ?? '',
            "account_number" => $wallet['account_number'] ?? '',
            "account_name" => $currentUser['name'] ?: $currentUsername,
            "qr_payload" => "gentspay:" . $currentUsername,
            "username" => $currentUsername,
            "transactions" => $txs
        ]);
        exit();
    }

    // Semua aksi di bawah wajib POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(["success" => false, "message" => "Metode tidak diizinkan."]);
        exit();
    }

    $payload = json_decode(file_get_contents('php://input'), true) ?: $_POST;

    // Helper verifikasi PIN dengan batas 3x salah -> blokir permanen sampai hubungi CS
    $verifyPinOrFail = function(string $pin) use ($fdb, $wallet, $currentUserId): void {
        if (!empty($wallet['is_blocked'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "blocked" => true, "message" => "Akun gentsPay Anda terblokir karena 3x salah PIN. Silakan hubungi CS."]);
            exit();
        }
        if (empty($wallet['pin_hash'])) {
            // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Anda belum mengatur PIN gentsPay 6 digit."]);
            exit();
        }
        if (!password_verify($pin, $wallet['pin_hash'])) {
            $attempts = (int)($wallet['failed_pin_attempts'] ?? 0) + 1;
            $isBlocked = ($attempts >= 3) ? 1 : 0;
            $upd = $fdb->prepare("UPDATE gentspay_wallets SET failed_pin_attempts = ?, is_blocked = ?, updated_at = ? WHERE user_id = ?");
            $upd->execute([$attempts, $isBlocked, date('Y-m-d H:i:s'), $currentUserId]);
            if ($isBlocked) {
                logFinanceAudit($fdb, $currentUserId, 'pin_blocked', '3x salah PIN');
                http_response_code(403);
                echo json_encode(["success" => false, "blocked" => true, "message" => "PIN salah 3 kali. Akun gentsPay terblokir, silakan hubungi CS."]);
            } else {
                $sisa = 3 - $attempts;
                http_response_code(403);
                echo json_encode(["success" => false, "message" => "PIN gentsPay salah. Sisa percobaan: {$sisa}x."]);
            }
            exit();
        }
        if ((int)($wallet['failed_pin_attempts'] ?? 0) > 0) {
            $fdb->prepare("UPDATE gentspay_wallets SET failed_pin_attempts = 0, updated_at = ? WHERE user_id = ?")
                ->execute([date('Y-m-d H:i:s'), $currentUserId]);
        }
    };

    // ---------------------------------------------------------
    // ACTION: toggle_enable (Aktifkan / Nonaktifkan gentsPay per user)
    // ---------------------------------------------------------
    if ($action === 'toggle_enable') {
        $enable = !empty($payload['enabled']) ? 1 : 0;
        $fdb->prepare("UPDATE gentspay_wallets SET is_enabled = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$enable, date('Y-m-d H:i:s'), $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, $enable ? 'enable_gentspay' : 'disable_gentspay');
        echo json_encode([
            "success" => true,
            "is_enabled" => (bool)$enable,
            "message" => $enable ? "gentsPay berhasil diaktifkan." : "gentsPay dinonaktifkan."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: set_pin (Atur PIN 6 digit gentsPay)
    // ---------------------------------------------------------
    if ($action === 'set_pin') {
        $pin = trim($payload['pin'] ?? '');
        if (!preg_match('/^\d{6}$/', $pin)) {
            // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "PIN harus terdiri dari 6 digit angka."]);
            exit();
        }
        $pinHash = password_hash($pin, PASSWORD_BCRYPT);
        $up = $fdb->prepare("UPDATE gentspay_wallets SET pin_hash = ?, updated_at = ? WHERE user_id = ?");
        $up->execute([$pinHash, date('Y-m-d H:i:s'), $currentUserId]);

        echo json_encode(["success" => true, "message" => "PIN gentsPay berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_bank (Simpan Rekening / E-Wallet Terdaftar)
    // ---------------------------------------------------------
    if ($action === 'save_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        if (!$bankName || !$accNum) {
            // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Bank/E-Wallet dan No. Rekening/HP wajib diisi."]);
            exit();
        }
        $up = $fdb->prepare("UPDATE gentspay_wallets SET bank_name = ?, account_number = ?, updated_at = ? WHERE user_id = ?");
        $up->execute([$bankName, $accNum, date('Y-m-d H:i:s'), $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening tujuan berhasil didaftarkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: transfer (Kirim Saldo via Username atau QR + PIN)
    // ---------------------------------------------------------
    if ($action === 'transfer') {
        $targetRaw = trim($payload['receiver_username'] ?? ($payload['qr_code'] ?? ''));
        if (str_starts_with(strtolower($targetRaw), 'gentspay:')) {
            $targetRaw = substr($targetRaw, 9);
        }
        $targetRaw = ltrim(trim($targetRaw), '@');
        $amount = (int)($payload['amount'] ?? 0);
        $note = trim($payload['note'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (empty($wallet['pin_hash'])) {
            // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "need_pin_setup" => true, "message" => "Anda belum mengatur PIN gentsPay. Silakan atur PIN 6 digit terlebih dahulu."]);
            exit();
        }
        if (!password_verify($pin, $wallet['pin_hash'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "PIN gentsPay salah."]);
            exit();
        }
        if ($amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal transfer adalah Rp 1.000."]);
            exit();
        }
        if (!$targetRaw) {
            // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid."]);
            exit();
        }

        // Cari penerima di database utama Gents
        $mainDb = getDBConnection();
        $uSt = $mainDb->prepare("SELECT id, name, username FROM users WHERE LOWER(username) = LOWER(?) OR id = ? LIMIT 1");
        $uSt->execute([$targetRaw, $targetRaw]);
        $targetUser = $uSt->fetch();
        if (!$targetUser) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Pengguna tujuan tidak ditemukan."]);
            exit();
        }
        $receiverId = $targetUser['id'];
        if ($receiverId === $currentUserId) {
            // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Tidak dapat transfer ke akun sendiri."]);
            exit();
        }

        ensureFinanceWallet($fdb, $receiverId);
        $now = date('Y-m-d H:i:s');
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        $fdb->beginTransaction();
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->rollBack();
                // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }

            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'transfer', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, $note, $now]);

            $fdb->commit();
        } catch (Exception $eTx) {
            if ($fdb->inTransaction()) $fdb->rollBack();
            throw $eTx;
        }

        echo json_encode([
            "success" => true,
            "message" => "Transfer Rp " . number_format($amount, 0, ',', '.') . " ke @" . $targetUser['username'] . " berhasil!",
            "new_balance" => $curBal - $amount,
            "tx_id" => $txId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: withdraw (Tarik Saldo + Verifikasi PIN)
    // ---------------------------------------------------------
    if ($action === 'withdraw') {
        $amount = (int)($payload['amount'] ?? 0);
        $bankName = trim($payload['bank_name'] ?? '') ?: ($wallet['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '') ?: ($wallet['account_number'] ?? '');
        $accName = $currentUser['name'] ?: $currentUsername;
        $pin = trim($payload['pin'] ?? '');

        if (empty($wallet['pin_hash'])) {
            // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "need_pin_setup" => true, "message" => "Anda belum mengatur PIN gentsPay. Silakan atur PIN 6 digit terlebih dahulu."]);
            exit();
        }
        if (!password_verify($pin, $wallet['pin_hash'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "PIN gentsPay salah."]);
            exit();
        }
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal penarikan saldo adalah Rp 10.000."]);
            exit();
        }
        if (!$bankName || !$accNum) {
            // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Lengkapi data bank/e-wallet dan nomor rekening."]);
            exit();
        }

        $now = date('Y-m-d H:i:s');
        $wdId = 'wd_' . time() . '_' . bin2hex(random_bytes(5));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        $fdb->beginTransaction();
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->rollBack();
                // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }

            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("INSERT INTO gentspay_withdrawals (id, user_id, amount, bank_name, account_number, account_name, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)")
                ->execute([$wdId, $currentUserId, $amount, $bankName, $accNum, $accName, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, 'SYSTEM_WITHDRAW', 'withdraw', ?, ?, 'pending', ?)")
                ->execute([$txId, $currentUserId, $amount, "Tarik ke {$bankName} ({$accNum})", $now]);

            $fdb->commit();
        } catch (Exception $eWd) {
            if ($fdb->inTransaction()) $fdb->rollBack();
            throw $eWd;
        }

        echo json_encode([
            "success" => true,
            "message" => "Pengajuan tarik saldo Rp " . number_format($amount, 0, ',', '.') . " berhasil dikirim.",
            "new_balance" => $curBal - $amount,
            "wd_id" => $wdId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: topup_request (Ajukan Top Up Transfer Manual)
    // ---------------------------------------------------------
    if ($action === 'topup_request') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $amount = (int)($payload['amount'] ?? 0);
        $proofNote = trim($payload['proof_note'] ?? '');
        if ($amount < 10000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Minimal top up adalah Rp 10.000."]);
            exit();
        }
        $uniqueCode = random_int(100, 999);
        $totalAmount = $amount + $uniqueCode;
        $topupId = 'gp_top_' . time() . '_' . bin2hex(random_bytes(4));
        $now = date('Y-m-d H:i:s');
        $fdb->prepare("INSERT INTO gentspay_topups (id, user_id, amount, method, proof_note, status, created_at) VALUES (?, ?, ?, 'transfer_manual', ?, 'pending', ?)")
            ->execute([$topupId, $currentUserId, $totalAmount, $proofNote . " (Kode Unik: {$uniqueCode})", $now]);
        logFinanceAudit($fdb, $currentUserId, 'topup_request', "Rp {$totalAmount} (kode unik {$uniqueCode})");
        echo json_encode([
            "success" => true,
            "topup_id" => $topupId,
            "unique_code" => $uniqueCode,
            "total_amount" => $totalAmount,
            "message" => "Permintaan top up Rp " . number_format($totalAmount, 0, ',', '.') . " (termasuk kode unik {$uniqueCode}) berhasil dibuat."
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: gift (Kirim Gift ke Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'gift') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $receiverId = trim($payload['receiver_id'] ?? '');
        $targetType = trim($payload['target_type'] ?? 'profile');
        $targetId = trim($payload['target_id'] ?? '');
        $amount = (int)($payload['amount'] ?? 0);
        $message = trim($payload['message'] ?? '');
        $pin = trim($payload['pin'] ?? '');

        if (!$receiverId || $receiverId === $currentUserId || $amount < 1000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Penerima tidak valid atau minimal gift Rp 1.000."]);
            exit();
        }
        $verifyPinOrFail($pin);

        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $giftId = 'gp_gift_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $receiverId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $receiverId]);
            $fdb->prepare("INSERT INTO gentspay_gifts (id, sender_id, receiver_id, target_type, target_id, amount, platform_fee, net_amount, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$giftId, $currentUserId, $receiverId, $targetType, $targetId, $amount, $fee, $netAmount, $message, $now]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'gift', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $receiverId, $amount, "Gift ({$targetType}) - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eGift) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eGift;
        }
        echo json_encode([
            "success" => true,
            "message" => "Gift Rp " . number_format($amount, 0, ',', '.') . " terkirim (Fee 5%: Rp " . number_format($fee, 0, ',', '.') . ").",
            "new_balance" => $curBal - $amount,
            "gift_id" => $giftId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_plan (Buat Paket Langganan Akun/Konten/Artikel)
    // ---------------------------------------------------------
    if ($action === 'save_plan') {
        $title = trim($payload['title'] ?? 'Langganan Eksklusif');
        $price = (int)($payload['price'] ?? 0);
        $targetType = trim($payload['target_type'] ?? 'creator');
        $targetId = trim($payload['target_id'] ?? '');
        $durationDays = max(1, (int)($payload['duration_days'] ?? 30));

        if ($price < 5000) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Harga paket minimal Rp 5.000."]);
            exit();
        }
        $planId = 'gp_plan_' . time() . '_' . bin2hex(random_bytes(4));
        $fdb->prepare("INSERT INTO gentspay_plans (id, creator_id, target_type, target_id, title, price, duration_days, is_active, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)")
            ->execute([$planId, $currentUserId, $targetType, $targetId, $title, $price, $durationDays, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "plan_id" => $planId, "message" => "Paket langganan berhasil disimpan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: subscribe (Berlangganan Akun/Konten/Artikel, Fee 5%)
    // ---------------------------------------------------------
    if ($action === 'subscribe') {
        if (empty($wallet['is_enabled'])) {
            http_response_code(403);
            echo json_encode(["success" => false, "message" => "Aktifkan gentsPay terlebih dahulu."]);
            exit();
        }
        $planId = trim($payload['plan_id'] ?? '');
        $pin = trim($payload['pin'] ?? '');
        $verifyPinOrFail($pin);

        $pSt = $fdb->prepare("SELECT * FROM gentspay_plans WHERE id = ? AND is_active = 1 LIMIT 1");
        $pSt->execute([$planId]);
        $plan = $pSt->fetch();
        if (!$plan) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Paket langganan tidak ditemukan."]);
            exit();
        }
        $creatorId = $plan['creator_id'];
        $amount = (int)$plan['price'];
        $fee = (int)floor($amount * 0.05);
        $netAmount = $amount - $fee;
        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int)$plan['duration_days'] . ' days'));
        $subId = 'gp_sub_' . time() . '_' . bin2hex(random_bytes(4));
        $txId = 'gp_' . time() . '_' . bin2hex(random_bytes(5));

        ensureFinanceWallet($fdb, $creatorId);
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $balSt = $fdb->prepare("SELECT balance FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
            $balSt->execute([$currentUserId]);
            $curBal = (int)($balSt->fetchColumn() ?? 0);
            if ($curBal < $amount) {
                $fdb->exec('ROLLBACK;');
                // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
                echo json_encode(["success" => false, "message" => "Saldo gentsPay Anda tidak mencukupi."]);
                exit();
            }
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance - ?, updated_at = ? WHERE user_id = ?")
                ->execute([$amount, $now, $currentUserId]);
            $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                ->execute([$netAmount, $now, $creatorId]);
            $fdb->prepare("INSERT INTO gentspay_subscriptions (id, subscriber_id, creator_id, plan_id, target_type, target_id, amount_paid, platform_fee, status, started_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, ?)")
                ->execute([$subId, $currentUserId, $creatorId, $planId, $plan['target_type'], $plan['target_id'], $amount, $fee, $now, $expiresAt]);
            $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, ?, ?, 'subscribe', ?, ?, 'success', ?)")
                ->execute([$txId, $currentUserId, $creatorId, $amount, "Langganan {$plan['title']} - Fee 5%: Rp {$fee}", $now]);
            $fdb->exec('COMMIT;');
        } catch (Exception $eSub) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eSub;
        }
        echo json_encode([
            "success" => true,
            "message" => "Berhasil berlangganan '{$plan['title']}' hingga {$expiresAt}.",
            "new_balance" => $curBal - $amount,
            "sub_id" => $subId
        ]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: cancel_subscription (Batalkan Langganan)
    // ---------------------------------------------------------
    if ($action === 'cancel_subscription') {
        $subId = trim($payload['sub_id'] ?? '');
        if (!$subId) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "ID langganan wajib diisi."]);
            exit();
        }
        $fdb->prepare("UPDATE gentspay_subscriptions SET status = 'cancelled' WHERE id = ? AND subscriber_id = ?")
            ->execute([$subId, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'cancel_subscription', $subId);
        echo json_encode(["success" => true, "message" => "Langganan berhasil dibatalkan."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_topup (ACC / Tolak Top Up 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_topup') {
        $topupId = trim($payload['topup_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$topupId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_topups WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$topupId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan top up tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            if ($decision === 'approve') {
                ensureFinanceWallet($fdb, $row['user_id']);
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_topups SET status = 'approved', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                $fdb->prepare("INSERT INTO gentspay_transactions (id, sender_id, receiver_id, type, amount, note, status, created_at) VALUES (?, 'SYSTEM_TOPUP', ?, 'topup', ?, ?, 'success', ?)")
                    ->execute(['gp_' . time() . '_' . bin2hex(random_bytes(4)), $row['user_id'], (int)$row['amount'], "Top Up Berhasil ({$topupId})", $now]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_approve', "Topup {$topupId} Rp {$row['amount']}");
                $msg = "Top Up Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_topups SET status = 'rejected', verified_at = ? WHERE id = ?")
                    ->execute([$now, $topupId]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_topup_reject', "Topup {$topupId} ditolak");
                $msg = "Top Up ditolak (status Gagal, tidak dicatat di riwayat transaksi).";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmTop) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmTop;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: admin_verify_withdraw (ACC / Tolak Tarik Tunai 1x24 jam)
    // ---------------------------------------------------------
    if ($action === 'admin_verify_withdraw') {
        $wdId = trim($payload['wd_id'] ?? '');
        $decision = trim($payload['decision'] ?? '');
        if (!$wdId || !in_array($decision, ['approve', 'reject'], true)) {
            // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
            echo json_encode(["success" => false, "message" => "Parameter tidak valid."]);
            exit();
        }
        $fdb->exec('BEGIN IMMEDIATE;');
        try {
            $st = $fdb->prepare("SELECT * FROM gentspay_withdrawals WHERE id = ? AND status = 'pending' LIMIT 1");
            $st->execute([$wdId]);
            $row = $st->fetch();
            if (!$row) {
                $fdb->exec('ROLLBACK;');
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tarik tunai tidak ditemukan atau sudah diproses."]);
                exit();
            }
            $now = date('Y-m-d H:i:s');
            $noteMatch = "Tarik ke {$row['bank_name']} ({$row['account_number']})";
            if ($decision === 'approve') {
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'success' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_approve', "WD {$wdId} Rp {$row['amount']}");
                $msg = "Tarik tunai Rp " . number_format((int)$row['amount'], 0, ',', '.') . " berhasil di-ACC.";
            } else {
                $fdb->prepare("UPDATE gentspay_wallets SET balance = balance + ?, updated_at = ? WHERE user_id = ?")
                    ->execute([(int)$row['amount'], $now, $row['user_id']]);
                $fdb->prepare("UPDATE gentspay_withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                $fdb->prepare("UPDATE gentspay_transactions SET status = 'failed' WHERE sender_id = ? AND type = 'withdraw' AND note = ? AND status = 'pending'")
                    ->execute([$row['user_id'], $noteMatch]);
                logFinanceAudit($fdb, $row['user_id'], 'admin_wd_reject', "WD {$wdId} ditolak, saldo dikembalikan");
                $msg = "Tarik tunai ditolak & saldo Rp " . number_format((int)$row['amount'], 0, ',', '.') . " telah dikembalikan.";
            }
            $fdb->exec('COMMIT;');
            echo json_encode(["success" => true, "message" => $msg]);
        } catch (Exception $eAdmWd) {
            if ($fdb->inTransaction()) $fdb->exec('ROLLBACK;');
            throw $eAdmWd;
        }
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: save_customer_bank & delete_customer_bank (Settings -> Keuangan)
    // ---------------------------------------------------------
    if ($action === 'save_customer_bank') {
        $bankName = trim($payload['bank_name'] ?? '');
        $accNum = trim($payload['account_number'] ?? '');
        $accName = trim($payload['account_name'] ?? '');
        if (!$bankName || !$accNum || !$accName) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Data rekening wajib lengkap."]);
            exit();
        }
        $id = 'cb_' . time() . '_' . bin2hex(random_bytes(3));
        $label = "{$bankName} - {$accNum} ({$accName})";
        $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, ?, 'customer', ?, ?, ?, ?, 1, ?)")
            ->execute([$id, $currentUserId, $label, $bankName, $accNum, $accName, date('Y-m-d H:i:s')]);
        echo json_encode(["success" => true, "id" => $id, "message" => "Rekening pencairan berhasil disimpan."]);
        exit();
    }

    if ($action === 'delete_customer_bank') {
        $id = trim($payload['id'] ?? '');
        $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = 0 WHERE id = ? AND user_id = ? AND account_role = 'customer'")
            ->execute([$id, $currentUserId]);
        echo json_encode(["success" => true, "message" => "Rekening pencairan dihapus."]);
        exit();
    }

    // ---------------------------------------------------------
    // ACTION: update_pay_number (Ubah Nomor gentsPay 10 Digit, 1x / 30 hari)
    // ---------------------------------------------------------
    if ($action === 'update_pay_number') {
        $newNum = trim($payload['pay_number'] ?? '');
        if (!preg_match('/^\d{10}$/', $newNum)) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay wajib 10 digit angka."]);
            exit();
        }
        $lastUpd = $wallet['pay_number_updated_at'] ?? '';
        if ($lastUpd && (strtotime($lastUpd) + 30 * 86400) > time()) {
            $nextDate = date('d M Y', strtotime($lastUpd) + 30 * 86400);
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay hanya bisa diubah 1 bulan sekali (tersedia lagi: {$nextDate})."]);
            exit();
        }
        $chk = $fdb->prepare("SELECT user_id FROM gentspay_wallets WHERE pay_number = ? AND user_id != ? LIMIT 1");
        $chk->execute([$newNum, $currentUserId]);
        if ($chk->fetchColumn()) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Nomor gentsPay {$newNum} sudah digunakan akun lain."]);
            exit();
        }
        $now = date('Y-m-d H:i:s');
        $oldNum = $wallet['pay_number'] ?? '';
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ?, pay_number_updated_at = ?, updated_at = ? WHERE user_id = ?")
            ->execute([$newNum, $now, $now, $currentUserId]);
        logFinanceAudit($fdb, $currentUserId, 'update_pay_number', "Ubah dari {$oldNum} ke {$newNum}");
        echo json_encode(["success" => true, "pay_number" => $newNum, "message" => "Nomor gentsPay berhasil diubah ke {$newNum}."]);
        exit();
    }

    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Aksi gentsPay tidak dikenali."]);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Kesalahan server gentsPay: " . $e->getMessage()]);
}
