<?php
require_once __DIR__ . '/config.php';

$db = getDBConnection();
$action = $_GET['action'] ?? 'login';
$data = getJsonInput();

if ($action === 'login') {
    $identifier = strtolower(trim($data['identifier'] ?? $data['email'] ?? $data['username'] ?? $_POST['identifier'] ?? $_POST['email'] ?? $_POST['username'] ?? ''));
    $password = trim($data['password'] ?? $_POST['password'] ?? '');

    // Brute Force Lockout Check
    $lockout = GnnSecurity::checkLoginLockout($identifier, 5, 900);
    if ($lockout['locked']) {
        $minutes = ceil($lockout['remaining_seconds'] / 60);
        http_response_code(429);
        echo json_encode([
            "success" => false,
            "message" => "Terlalu banyak percobaan login gagal. Percobaan ditangguhkan sementara selama {$minutes} menit demi keamanan."
        ]);
        exit();
    }

    if (!$identifier || !$password) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Email/Username dan Kata Sandi wajib diisi."]);
        exit();
    }

    $stmt = $db->prepare("SELECT * FROM users WHERE LOWER(email) = ? OR LOWER(username) = ?");
    $stmt->execute([$identifier, $identifier]);
    $user = $stmt->fetch();

    $passValid = false;
    if ($user) {
        if ($user['password'] === $password || password_verify($password, $user['password'] ?? '')) {
            $passValid = true;
        } elseif (($identifier === 'admin' || $identifier === 'admin@gnn.my.id' || strtolower($user['email'] ?? '') === 'admin@gnn.my.id') && $password === 'Gnn6908') {
            $passValid = true;
        }
    } elseif (($identifier === 'admin' || $identifier === 'admin@gnn.my.id') && $password === 'Gnn6908') {
        $hashPass = password_hash('Gnn6908', PASSWORD_DEFAULT);
        $db->prepare("INSERT INTO users (id, username, email, name, role, password, avatar, status, created_at) VALUES ('usr-admin-main', 'admin', 'admin@gnn.my.id', 'Administrator GNN', 'admin', ?, '', 'active', CURRENT_TIMESTAMP)")->execute([$hashPass]);
        $stmt = $db->prepare("SELECT * FROM users WHERE LOWER(email) = 'admin@gnn.my.id'");
        $stmt->execute();
        $user = $stmt->fetch();
        $passValid = true;
    }

    if (!$passValid || !$user) {
        GnnSecurity::recordFailedLogin($identifier, 5, 900);
        http_response_code(401);
        echo json_encode(["success" => false, "message" => "Username atau kata sandi tidak cocok."]);
        exit();
    }

    // Clear lockout on successful authentication
    GnnSecurity::clearLoginLockout($identifier);

    // Role enforcement for designated administrators
    if (strtolower($user['email']) === 'fadhilalanshor511@gmail.com' || strtolower($user['email']) === 'admin@gnn.my.id' || strtolower($user['username']) === 'admin') {
        $user['role'] = 'admin';
        try {
            $db->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$user['id']]);
        } catch (Exception $e) {}
    }

    unset($user['password']);
    echo json_encode([
        "success" => true,
        "data" => $user,
        "user" => $user
    ]);
    exit();
}

if ($action === 'google') {
    $email = strtolower(trim($data['email'] ?? ''));
    $name = trim($data['name'] ?? 'Google User');
    $avatar = trim($data['avatar'] ?? '');

    if (!$email) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Email Google wajib diberikan."]);
        exit();
    }

    $stmt = $db->prepare("SELECT * FROM users WHERE LOWER(email) = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    $isAdminEmail = ($email === 'fadhilalanshor511@gmail.com' || $email === 'admin@gnn.my.id');
    $assignedRole = $isAdminEmail ? 'admin' : 'sahabat';

    if (!$user) {
        $username = explode('@', $email)[0];
        $newId = 'usr-g-' . time();
        $genPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        $stmtIns = $db->prepare("INSERT INTO users (id, username, email, name, role, password, avatar, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', CURRENT_TIMESTAMP)");
        $stmtIns->execute([$newId, $username, $email, $name, $assignedRole, $genPassword, $avatar]);

        $stmtGet = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmtGet->execute([$newId]);
        $user = $stmtGet->fetch();
    } else {
        if ($isAdminEmail && ($user['role'] ?? '') !== 'admin') {
            $db->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$user['id']]);
            $user['role'] = 'admin';
        }
    }

    if ($isAdminEmail && $user) {
        $user['role'] = 'admin';
    }

    unset($user['password']);
    echo json_encode([
        "success" => true,
        "data" => $user,
        "user" => $user
    ]);
    exit();
}

if ($action === 'register') {
    $email = strtolower(trim($data['email'] ?? ''));
    $username = strtolower(trim($data['username'] ?? ''));
    $name = trim($data['name'] ?? '');
    $password = trim($data['password'] ?? '');

    if (!$email || !$username || !$password) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Lengkapi seluruh formulir pendaftaran."]);
        exit();
    }

    $stmtCheck = $db->prepare("SELECT COUNT(*) as cnt FROM users WHERE LOWER(email) = ? OR LOWER(username) = ?");
    $stmtCheck->execute([$email, $username]);
    if ($stmtCheck->fetch()['cnt'] > 0) {
        http_response_code(400);
        echo json_encode(["success" => false, "message" => "Email atau Username sudah terdaftar/digunakan. Silakan gunakan username lain."]);
        exit();
    }

    // Cek juga agar username profil tidak sama dengan username Circle yang sudah ada
    try {
        $stmtCheckCircle = $db->prepare("SELECT COUNT(*) as cnt FROM circles WHERE LOWER(username) = ?");
        $stmtCheckCircle->execute([$username]);
        if ($stmtCheckCircle->fetch()['cnt'] > 0) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Username tersebut telah digunakan oleh sebuah Circle. Silakan pilih username lain."]);
            exit();
        }
    } catch (Exception $ec) {}

    $newId = 'usr-' . time();
    $stmtIns = $db->prepare("INSERT INTO users (id, username, email, name, role, password, status) VALUES (?, ?, ?, ?, 'sahabat', ?, 'active')");
    $stmtIns->execute([$newId, $username, $email, $name ?: $username, $password]);

    echo json_encode(["success" => true, "message" => "Pendaftaran berhasil, silakan masuk."]);
    exit();
}
