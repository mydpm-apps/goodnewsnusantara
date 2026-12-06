<?php
header('Content-Type: application/json; charset=UTF-8');
require_once __DIR__ . '/config.php';

try {
    $db = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'];

    // Start session to get current user
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 86400 * 30,
            'path' => '/',
            'domain' => '',
            'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
        session_start();
    }

    $currentUser = $_SESSION['gnn_user'] ?? null;

    // Check remember cookie if not in session
    if (!$currentUser && !empty($_COOKIE['GNN_REMEMBER_COOKIE'])) {
        try {
            $token = $_COOKIE['GNN_REMEMBER_COOKIE'];
            $stRem = $db->prepare("SELECT u.* FROM users u JOIN user_tokens ut ON u.id = ut.user_id WHERE ut.token = ? AND ut.expires_at > CURRENT_TIMESTAMP LIMIT 1");
            $stRem->execute([$token]);
            $uRow = $stRem->fetch(PDO::FETCH_ASSOC);
            if ($uRow) {
                $_SESSION['gnn_user'] = $uRow;
                $currentUser = $uRow;
            }
        } catch (Exception $e) {}
    }

    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'status';

        if ($action === 'list_all') {
            // Admin only view list of verifications
            if (($currentUser['role'] ?? '') !== 'admin') {
                http_response_code(403);
                echo json_encode(["success" => false, "message" => "Hanya Admin yang dapat melihat daftar pengajuan."]);
                exit();
            }
            $stList = $db->query("SELECT * FROM verifications ORDER BY created_at DESC");
            echo json_encode(["success" => true, "data" => $stList->fetchAll(PDO::FETCH_ASSOC)]);
            exit();
        }

        if (!$currentUser) {
            http_response_code(401);
            echo json_encode(["success" => false, "need_login" => true, "message" => "Silakan masuk ke akun Anda."]);
            exit();
        }

        // Hitung total views artikel milik user ini
        $stViews = $db->prepare("SELECT SUM(views) as total_views FROM articles WHERE (LOWER(author_email) = LOWER(?) OR LOWER(author) = LOWER(?))");
        $stViews->execute([$currentUser['email'] ?? '', $currentUser['name'] ?? '']);
        $totalViews = (int)($stViews->fetch()['total_views'] ?? 0);

        // Cek pengajuan yang sudah ada
        $stReq = $db->prepare("SELECT * FROM verifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
        $stReq->execute([$currentUser['id']]);
        $existingReq = $stReq->fetch(PDO::FETCH_ASSOC);

        // Ambil data user terkini
        $stUser = $db->prepare("SELECT verified_badge FROM users WHERE id = ? LIMIT 1");
        $stUser->execute([$currentUser['id']]);
        $uInfo = $stUser->fetch(PDO::FETCH_ASSOC);

        echo json_encode([
            "success" => true,
            "user_id" => $currentUser['id'],
            "username" => $currentUser['username'],
            "name" => $currentUser['name'],
            "current_badge" => $uInfo['verified_badge'] ?? 'none',
            "total_views" => $totalViews,
            "can_apply" => ($totalViews >= 10000),
            "views_needed" => max(0, 10000 - $totalViews),
            "existing_request" => $existingReq
        ]);
        exit();
    }

    if ($method === 'POST') {
        if (!$currentUser) {
            http_response_code(401);
            echo json_encode(["success" => false, "need_login" => true, "message" => "Silakan masuk ke akun Anda."]);
            exit();
        }

        $input = getJsonInput();
        $action = $input['action'] ?? $_POST['action'] ?? 'apply';

        // 1. Action: Admin Review (approve / reject)
        if ($action === 'review') {
            if (($currentUser['role'] ?? '') !== 'admin') {
                http_response_code(403);
                echo json_encode(["success" => false, "message" => "Hanya Administrator yang berhak meninjau verifikasi."]);
                exit();
            }

            $requestId = trim($input['request_id'] ?? $_POST['request_id'] ?? '');
            $status = trim($input['status'] ?? $_POST['status'] ?? 'approved'); // approved / rejected
            $notes = trim($input['notes'] ?? $_POST['notes'] ?? '');

            $stGet = $db->prepare("SELECT * FROM verifications WHERE id = ? LIMIT 1");
            $stGet->execute([$requestId]);
            $req = $stGet->fetch(PDO::FETCH_ASSOC);

            if (!$req) {
                http_response_code(404);
                echo json_encode(["success" => false, "message" => "Pengajuan tidak ditemukan."]);
                exit();
            }

            $stUpd = $db->prepare("UPDATE verifications SET status = ?, notes = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP WHERE id = ?");
            $stUpd->execute([$status, $notes, $currentUser['username'] ?? 'admin', $requestId]);

            if ($status === 'approved') {
                $db->prepare("UPDATE users SET verified_badge = ? WHERE id = ?")->execute([$req['tier_requested'], $req['user_id']]);
            }

            echo json_encode(["success" => true, "message" => "Pengajuan verifikasi berhasil diperbarui menjadi " . strtoupper($status)]);
            exit();
        }

        // 2. Action: User Pengajuan Verifikasi Akun Baru
        // Syarat 1: minimal 10rb tayangan
        $stViews = $db->prepare("SELECT SUM(views) as total_views FROM articles WHERE (LOWER(author_email) = LOWER(?) OR LOWER(author) = LOWER(?))");
        $stViews->execute([$currentUser['email'] ?? '', $currentUser['name'] ?? '']);
        $totalViews = (int)($stViews->fetch()['total_views'] ?? 0);

        if ($totalViews < 10000) {
            http_response_code(400);
            echo json_encode([
                "success" => false,
                "message" => "Syarat tayangan belum terpenuhi. Akun Anda saat ini memiliki " . number_format($totalViews) . " tayangan (Minimal 10.000 tayangan)."
            ]);
            exit();
        }

        // Syarat 2: Foto asli profil / unggahan
        $realPhotoUrl = trim($input['real_photo'] ?? $_POST['real_photo'] ?? '');
        // Syarat 3: Dokumen identitas (KTP/SIM/Paspor)
        $idDocUrl = trim($input['id_document'] ?? $_POST['id_document'] ?? '');
        $idDocType = trim($input['id_document_type'] ?? $_POST['id_document_type'] ?? 'KTP');

        if (empty($realPhotoUrl) || empty($idDocUrl)) {
            http_response_code(400);
            echo json_encode([
                "success" => false,
                "message" => "Foto wajah asli dan dokumen identitas (unggah) wajib disertakan."
            ]);
            exit();
        }

        // Tentukan tier yang berhak diajukan berdasarkan tayangan:
        // - platinum_red: min 250.000 tayangan
        // - premium_blue: min 100.000 tayangan
        // - gold: min 50.000 tayangan
        // - silver: min 10.000 tayangan
        $tier = 'silver';
        if ($totalViews >= 250000) {
            $tier = 'platinum_red';
        } elseif ($totalViews >= 100000) {
            $tier = 'premium_blue';
        } elseif ($totalViews >= 50000) {
            $tier = 'gold';
        }

        // Izinkan pilihan tier spesifik jika pengguna memilih tier di bawah batas maksimalnya
        $requestedTier = trim($input['tier'] ?? $_POST['tier'] ?? $tier);
        $allowedTiers = ['silver'];
        if ($totalViews >= 50000) $allowedTiers[] = 'gold';
        if ($totalViews >= 100000) $allowedTiers[] = 'premium_blue';
        if ($totalViews >= 250000) $allowedTiers[] = 'platinum_red';

        if (!in_array($requestedTier, $allowedTiers)) {
            $requestedTier = $tier;
        }

        // Simpan foto dokumen / wajah jika berupa base64
        $uploadDir = __DIR__ . '/../uploads/verifications';
        if (!is_dir($uploadDir)) {
            @mkdir($uploadDir, 0755, true);
        }

        if (str_starts_with($realPhotoUrl, 'data:image/')) {
            $pId = 'face_' . time() . '_' . rand(100, 999);
            if (preg_match('#^data:image/(png|jpeg|jpg|webp);base64,(.+)$#is', $realPhotoUrl, $match)) {
                $bin = base64_decode($match[2]);
                if (!empty($bin)) {
                    @file_put_contents($uploadDir . '/' . $pId . '.jpg', $bin);
                    $realPhotoUrl = '/uploads/verifications/' . $pId . '.jpg';
                }
            }
        }

        if (str_starts_with($idDocUrl, 'data:image/')) {
            $dId = 'idcard_' . time() . '_' . rand(100, 999);
            if (preg_match('#^data:image/(png|jpeg|jpg|webp);base64,(.+)$#is', $idDocUrl, $match)) {
                $bin = base64_decode($match[2]);
                if (!empty($bin)) {
                    @file_put_contents($uploadDir . '/' . $dId . '.jpg', $bin);
                    $idDocUrl = '/uploads/verifications/' . $dId . '.jpg';
                }
            }
        }

        $reqId = 'verif-' . time() . '-' . rand(100, 999);
        $stIns = $db->prepare("INSERT INTO verifications (id, user_id, username, name, email, tier_requested, total_views, real_photo_url, id_document_url, id_document_type, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', CURRENT_TIMESTAMP)");
        $stIns->execute([
            $reqId,
            $currentUser['id'],
            $currentUser['username'] ?? 'user',
            $currentUser['name'] ?? 'User',
            $currentUser['email'] ?? '',
            $requestedTier,
            $totalViews,
            $realPhotoUrl,
            $idDocUrl,
            $idDocType
        ]);

        echo json_encode([
            "success" => true,
            "message" => "Pengajuan verifikasi lencana " . strtoupper(str_replace('_', ' ', $requestedTier)) . " berhasil dikirim! Tim kurasi akan meninjau dokumen identitas Anda.",
            "request_id" => $reqId,
            "tier" => $requestedTier
        ]);
        exit();
    }

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "error" => $e->getMessage()
    ]);
}
