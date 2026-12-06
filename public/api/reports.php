<?php
/**
 * Good News Nusantara & Gents - Reports API
 * Menangani pelaporan 6 jenis entitas:
 * - account (Akun / Profil)
 * - article (Artikel Berita)
 * - post (Postingan Gent Utama)
 * - reply (Balasan Gent)
 * - message (Pesan DM)
 * - loker (Lowongan Kerja)
 */

$gnnSessionLifetime = 7 * 86400;
ini_set('session.gc_maxlifetime', (string)$gnnSessionLifetime);
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => $gnnSessionLifetime,
        'path' => '/',
        'domain' => '',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

require_once __DIR__ . '/config.php';
header('Content-Type: application/json; charset=UTF-8');

$db = getDBConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Database connection error."]);
    exit();
}

$currentUser = $_SESSION['gnn_user'] ?? null;
$method = $_SERVER['REQUEST_METHOD'];

// Handle POST: Submit Report
if ($method === 'POST') {
    $input = getJsonInput();

    $targetType = strtolower(trim($input['target_type'] ?? $_POST['target_type'] ?? ''));
    $targetId = trim($input['target_id'] ?? $_POST['target_id'] ?? '');
    $targetTitle = trim($input['target_title'] ?? $_POST['target_title'] ?? '');
    $targetUrl = trim($input['target_url'] ?? $_POST['target_url'] ?? '');
    $reason = trim($input['reason'] ?? $_POST['reason'] ?? '');
    $notes = trim($input['notes'] ?? $_POST['notes'] ?? '');

    $allowedTypes = ['account', 'article', 'post', 'reply', 'message', 'loker'];
    if (!in_array($targetType, $allowedTypes)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Jenis entitas laporan tidak valid."]);
        exit();
    }

    if (empty($targetId) || empty($reason)) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Target ID dan alasan pelaporan wajib diisi."]);
        exit();
    }

    // IP Address Reporter
    $reporterIp = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (strpos($reporterIp, ',') !== false) {
        $reporterIp = trim(explode(',', $reporterIp)[0]);
    }

    // Anti-spam rate limiting: Maksimal 5 laporan per 10 menit dari IP atau User yang sama
    try {
        $stRate = $db->prepare("SELECT COUNT(*) as cnt FROM reports WHERE (reporter_ip = ? OR (reporter_id = ? AND reporter_id IS NOT NULL)) AND created_at > DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
        $stRate->execute([$reporterIp, $currentUser['id'] ?? '']);
        $rateCnt = (int)($stRate->fetch()['cnt'] ?? 0);
        if ($rateCnt >= 5) {
            http_response_code(429);
            echo json_encode(["success" => false, "message" => "Terlalu banyak laporan dikirim. Silakan tunggu 10 menit sebelum melapor kembali."]);
            exit();
        }
    } catch (Exception $e) {}

    // Cek apakah user sudah pernah melaporkan target yang sama dalam 24 jam terakhir
    try {
        $stDup = $db->prepare("SELECT id FROM reports WHERE target_type = ? AND target_id = ? AND (reporter_ip = ? OR (reporter_id = ? AND reporter_id IS NOT NULL)) AND created_at > DATE_SUB(NOW(), INTERVAL 24 HOUR) LIMIT 1");
        $stDup->execute([$targetType, $targetId, $reporterIp, $currentUser['id'] ?? '']);
        if ($stDup->fetch()) {
            echo json_encode([
                "success" => true,
                "message" => "Laporan Anda mengenai konten ini sudah kami terima sebelumnya dan sedang dalam peninjauan tim redaksi/moderator."
            ]);
            exit();
        }
    } catch (Exception $e) {}

    $reportId = 'rep-' . time() . '-' . rand(100, 999);
    $reporterId = $currentUser['id'] ?? null;
    $reporterUsername = $currentUser['username'] ?? null;

    try {
        $stIns = $db->prepare("INSERT INTO reports (id, target_type, target_id, target_title, target_url, reporter_id, reporter_username, reporter_ip, reason, notes, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())");
        $stIns->execute([
            $reportId,
            $targetType,
            $targetId,
            $targetTitle,
            $targetUrl,
            $reporterId,
            $reporterUsername,
            $reporterIp,
            $reason,
            $notes
        ]);

        echo json_encode([
            "success" => true,
            "message" => "Terima kasih. Laporan Anda berhasil dikirim dan akan segera ditinjau oleh tim moderator.",
            "report_id" => $reportId
        ]);
        exit();
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => "Gagal menyimpan laporan: " . $e->getMessage()]);
        exit();
    }
}

// Handle GET: List Reports (Hanya untuk Admin / Reviewer)
if ($method === 'GET') {
    $uRole = strtolower($currentUser['role'] ?? '');
    if (!$currentUser || ($uRole !== 'admin' && $uRole !== 'reviewer')) {
        http_response_code(403);
        echo json_encode(["success" => false, "message" => "Akses ditolak. Fitur ini hanya untuk moderator/admin."]);
        exit();
    }

    $statusFilter = trim($_GET['status'] ?? '');
    $typeFilter = trim($_GET['type'] ?? '');
    $limit = min(100, max(1, intval($_GET['limit'] ?? 50)));

    $where = ["1=1"];
    $params = [];

    if (!empty($statusFilter)) {
        $where[] = "status = ?";
        $params[] = $statusFilter;
    }
    if (!empty($typeFilter)) {
        $where[] = "target_type = ?";
        $params[] = $typeFilter;
    }

    $sql = "SELECT * FROM reports WHERE " . implode(' AND ', $where) . " ORDER BY created_at DESC LIMIT " . $limit;
    try {
        $st = $db->prepare($sql);
        $st->execute($params);
        $reports = $st->fetchAll();
        echo json_encode(["success" => true, "reports" => $reports]);
        exit();
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(["success" => false, "message" => $e->getMessage()]);
        exit();
    }
}

http_response_code(405);
echo json_encode(["success" => false, "message" => "Metode tidak diizinkan."]);
