<?php
/**
 * Gents Circle API
 * Endpoints: list, detail, create, toggle_join, add_schedule
 */
session_start();
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . '/config.php';
$db = getDBConnection();

define('GNN_REMEMBER_COOKIE', 'gnn_studio_auth');
define('GNN_REMEMBER_SECRET', 'gnn_secret_salt_2026_nusantara_key');

$currentUser = $_SESSION['gnn_user'] ?? null;

// Fallback SSO cookie login jika session PHP terputus/kosong
if (!$currentUser && !empty($_COOKIE[GNN_REMEMBER_COOKIE])) {
    $raw = base64_decode($_COOKIE[GNN_REMEMBER_COOKIE]);
    $parts = explode('|', $raw);
    if (count($parts) === 3) {
        list($cUserId, $cExpires, $cSig) = $parts;
        if (intval($cExpires) >= time()) {
            $expectedSig = hash_hmac('sha256', $cUserId . '|' . $cExpires, GNN_REMEMBER_SECRET);
            if (hash_equals($expectedSig, $cSig)) {
                try {
                    $stmtAuto = $db->prepare("SELECT * FROM users WHERE id = ?");
                    $stmtAuto->execute([$cUserId]);
                    $autoUser = $stmtAuto->fetch();
                    if ($autoUser) {
                        $isAdminEmail = (strtolower($autoUser['email']) === 'fadhilalanshor511@gmail.com' || strtolower($autoUser['email']) === 'admin@gnn.my.id' || strtolower($autoUser['username']) === 'admin');
                        $autoRole = $isAdminEmail ? 'admin' : ($autoUser['role'] ?? 'sahabat');
                        $_SESSION['gnn_user'] = [
                            'id' => $autoUser['id'],
                            'name' => $autoUser['name'],
                            'username' => $autoUser['username'],
                            'email' => $autoUser['email'],
                            'role' => $autoRole,
                            'avatar' => $autoUser['avatar'] ?? ''
                        ];
                        $currentUser = $_SESSION['gnn_user'];
                    }
                } catch (Exception $e) {}
            }
        }
    }
}

$action = $_REQUEST['action'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawInput = file_get_contents('php://input');
    $jsonInput = json_decode($rawInput, true);
    if (is_array($jsonInput)) {
        $_POST = array_merge($_POST, $jsonInput);
        $action = $_POST['action'] ?? $action;
    }
}

// 1. LIST CIRCLES (Joined & Recommended)
if ($action === 'list') {
    $joined = [];
    $recommended = [];
    $userId = $currentUser['id'] ?? '';

    try {
        if ($userId) {
            $stJ = $db->prepare("SELECT c.*, cm.role as member_role FROM circles c JOIN circle_members cm ON c.id = cm.circle_id WHERE cm.user_id = ? ORDER BY c.member_count DESC");
            $stJ->execute([$userId]);
            $joined = $stJ->fetchAll();

            $stR = $db->prepare("SELECT c.* FROM circles c WHERE c.id NOT IN (SELECT circle_id FROM circle_members WHERE user_id = ?) ORDER BY c.member_count DESC LIMIT 10");
            $stR->execute([$userId]);
            $recommended = $stR->fetchAll();
        } else {
            $recommended = $db->query("SELECT * FROM circles ORDER BY member_count DESC LIMIT 10")->fetchAll();
        }
        echo json_encode(['success' => true, 'joined' => $joined, 'recommended' => $recommended]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 2. DETAIL CIRCLE
if ($action === 'detail') {
    $username = strtolower(trim($_GET['username'] ?? ''));
    if (empty($username)) {
        echo json_encode(['success' => false, 'error' => 'Username circle wajib diisi']);
        exit;
    }
    try {
        $st = $db->prepare("SELECT * FROM circles WHERE LOWER(username) = ? LIMIT 1");
        $st->execute([$username]);
        $circle = $st->fetch();
        if (!$circle) {
            echo json_encode(['success' => false, 'error' => 'Circle tidak ditemukan']);
            exit;
        }
        $isJoined = false;
        $memberRole = '';
        if ($currentUser) {
            $stM = $db->prepare("SELECT role FROM circle_members WHERE circle_id = ? AND user_id = ? LIMIT 1");
            $stM->execute([$circle['id'], $currentUser['id']]);
            $mRow = $stM->fetch();
            if ($mRow) {
                $isJoined = true;
                $memberRole = $mRow['role'];
            }
        }
        echo json_encode([
            'success' => true,
            'circle' => $circle,
            'is_joined' => $isJoined,
            'member_role' => $memberRole
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Memerlukan Login untuk aksi tulis (create, toggle_join, add_schedule)
if (!$currentUser) {
    http_response_code(401);
    echo json_encode(['success' => false, 'need_login' => true, 'error' => 'Silakan masuk terlebih dahulu.']);
    exit;
}

// 3. CREATE CIRCLE
if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $username = strtolower(preg_replace('/[^a-zA-Z0-9_.-]/', '', trim($_POST['username'] ?? '')));
    $category = trim($_POST['category'] ?? 'Umum');
    $description = trim($_POST['description'] ?? '');
    $avatar = trim($_POST['avatar'] ?? '');
    $banner = trim($_POST['banner'] ?? '');

    if (empty($name) || empty($username)) {
        echo json_encode(['success' => false, 'error' => 'Nama Circle dan Username Circle wajib diisi.']);
        exit;
    }

    try {
        $stChk = $db->prepare("SELECT id FROM circles WHERE LOWER(username) = ? LIMIT 1");
        $stChk->execute([$username]);
        if ($stChk->fetch()) {
            echo json_encode(['success' => false, 'error' => 'Username circle @' . $username . ' sudah digunakan.']);
            exit;
        }

        $circleId = 'crc-' . time() . '-' . rand(100, 999);
        $stIns = $db->prepare("INSERT INTO circles (id, username, name, category, description, avatar, banner, creator_id, member_count) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)");
        $stIns->execute([$circleId, $username, $name, $category, $description, $avatar, $banner, $currentUser['id']]);

        // Otomatis jadikan pembuat sebagai admin di circle_members
        $stMem = $db->prepare("INSERT INTO circle_members (circle_id, user_id, role) VALUES (?, ?, 'admin')");
        $stMem->execute([$circleId, $currentUser['id']]);

        echo json_encode([
            'success' => true,
            'message' => 'Circle berhasil dibuat!',
            'circle' => [
                'id' => $circleId,
                'username' => $username,
                'name' => $name
            ],
            'redirect' => '/gents/circle/' . urlencode($username)
        ]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => 'Gagal membuat circle: ' . $e->getMessage()]);
    }
    exit;
}

// 4. TOGGLE JOIN / LEAVE CIRCLE
if ($action === 'toggle_join' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $circleId = trim($_POST['circle_id'] ?? '');
    if (empty($circleId)) {
        echo json_encode(['success' => false, 'error' => 'circle_id wajib diisi']);
        exit;
    }

    try {
        $stChk = $db->prepare("SELECT role FROM circle_members WHERE circle_id = ? AND user_id = ? LIMIT 1");
        $stChk->execute([$circleId, $currentUser['id']]);
        $existing = $stChk->fetch();

        if ($existing) {
            $db->prepare("DELETE FROM circle_members WHERE circle_id = ? AND user_id = ?")->execute([$circleId, $currentUser['id']]);
            $db->prepare("UPDATE circles SET member_count = GREATEST(0, member_count - 1) WHERE id = ?")->execute([$circleId]);
            $isJoined = false;
        } else {
            $db->prepare("INSERT IGNORE INTO circle_members (circle_id, user_id, role) VALUES (?, ?, 'member')")->execute([$circleId, $currentUser['id']]);
            $db->prepare("UPDATE circles SET member_count = member_count + 1 WHERE id = ?")->execute([$circleId]);
            $isJoined = true;
        }

        $stCnt = $db->prepare("SELECT member_count FROM circles WHERE id = ? LIMIT 1");
        $stCnt->execute([$circleId]);
        $cnt = $stCnt->fetchColumn();

        echo json_encode(['success' => true, 'is_joined' => $isJoined, 'member_count' => intval($cnt)]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 5. ADD SCHEDULE
if ($action === 'add_schedule' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $circleId = trim($_POST['circle_id'] ?? '');
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $eventDate = trim($_POST['event_date'] ?? '');
    $location = trim($_POST['location'] ?? 'Online / Gents');

    if (empty($circleId) || empty($title) || empty($eventDate)) {
        echo json_encode(['success' => false, 'error' => 'Judul dan tanggal acara wajib diisi.']);
        exit;
    }

    try {
        $schedId = 'sch-' . time() . '-' . rand(100, 999);
        $st = $db->prepare("INSERT INTO circle_schedules (id, circle_id, title, description, event_date, location, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $st->execute([$schedId, $circleId, $title, $description, str_replace('T', ' ', $eventDate), $location, $currentUser['id']]);

        echo json_encode(['success' => true, 'message' => 'Jadwal berhasil ditambahkan!', 'schedule_id' => $schedId]);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// 6. UPLOAD GAMBAR CIRCLE (Avatar / Banner) LANGSUNG
if ($action === 'upload_image' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $fileObj = $_FILES['image'] ?? ($_FILES['file'] ?? null);
    if (!$fileObj || $fileObj['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['success' => false, 'error' => 'File gambar tidak valid atau gagal diunggah.']);
        exit;
    }

    $allowed = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    $ext = strtolower(pathinfo($fileObj['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed)) {
        echo json_encode(['success' => false, 'error' => 'Format gambar harus JPG, PNG, WEBP, atau GIF.']);
        exit;
    }

    if ($fileObj['size'] > 5 * 1024 * 1024) {
        echo json_encode(['success' => false, 'error' => 'Ukuran gambar maksimal 5MB.']);
        exit;
    }

    $uploadDir = __DIR__ . '/../uploads/circles/';
    if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
    }

    $newName = 'circle_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
    $destPath = $uploadDir . $newName;
    if (move_uploaded_file($fileObj['tmp_name'], $destPath)) {
        echo json_encode(['success' => true, 'url' => '/uploads/circles/' . $newName]);
    } else {
        echo json_encode(['success' => false, 'error' => 'Gagal menyimpan gambar ke direktori server.']);
    }
    exit;
}

// 7. UPDATE CIRCLE (Khusus Admin / Creator Circle)
if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $circleId = trim($_POST['circle_id'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $category = trim($_POST['category'] ?? 'Umum');
    $description = trim($_POST['description'] ?? '');
    $avatar = trim($_POST['avatar'] ?? '');
    $banner = trim($_POST['banner'] ?? '');

    if (empty($circleId) || empty($name)) {
        echo json_encode(['success' => false, 'error' => 'circle_id dan Nama Circle wajib diisi.']);
        exit;
    }

    try {
        // Cek otorisasi: Admin site atau creator/admin circle
        $stC = $db->prepare("SELECT creator_id FROM circles WHERE id = ? LIMIT 1");
        $stC->execute([$circleId]);
        $circleRow = $stC->fetch();
        if (!$circleRow) {
            echo json_encode(['success' => false, 'error' => 'Circle tidak ditemukan.']);
            exit;
        }

        $isSiteAdmin = (($currentUser['role'] ?? '') === 'admin');
        $isCreator = ($circleRow['creator_id'] === $currentUser['id']);
        $stM = $db->prepare("SELECT role FROM circle_members WHERE circle_id = ? AND user_id = ? LIMIT 1");
        $stM->execute([$circleId, $currentUser['id']]);
        $mRole = $stM->fetchColumn();
        $isCircleAdmin = ($mRole === 'admin');

        if (!$isSiteAdmin && !$isCreator && !$isCircleAdmin) {
            http_response_code(403);
            echo json_encode(['success' => false, 'error' => 'Anda tidak memiliki izin mengedit Circle ini.']);
            exit;
        }

        $stUpd = $db->prepare("UPDATE circles SET name = ?, category = ?, description = ?, avatar = ?, banner = ? WHERE id = ?");
        $stUpd->execute([$name, $category, $description, $avatar, $banner, $circleId]);

        echo json_encode(['success' => true, 'message' => 'Profil Circle berhasil diperbarui!']);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'error' => 'Action tidak dikenali']);
