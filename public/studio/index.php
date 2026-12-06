<?php
/**
 * Good News Nusantara - Studio Redaksi (Full PHP Native)
 * 100% PHP Native & MySQL
 */

// 7 Days Session Lifetime (604,800 seconds)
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
require_once __DIR__ . '/../api/ddos-guard.php';
// Layer 2 DDoS & Brute Force Guard for Studio (40 req/min)
GnnDDoSGuard::protect(40, 60, 90);

require_once __DIR__ . '/../api/security.php';
require_once __DIR__ . '/../api/config.php';
require_once __DIR__ . '/../api/google-indexer.php';
require_once __DIR__ . '/../api/badge_helper.php';

header("Content-Type: text/html; charset=UTF-8");

$db = getDBConnection();

// === GENTS CS REALTIME INBOX HANDLER (?tab=cs) ===
if (($_GET['tab'] ?? '') === 'cs' && !empty($_SESSION['gnn_user']) && in_array(strtolower($_SESSION['gnn_user']['role'] ?? ''), ['admin', 'redaksi', 'editor'])) {
    $csAccountId = 'user-gentscs-official';
    try {
        $stCsId = $db->query("SELECT id FROM users WHERE LOWER(username) = 'gentscs' LIMIT 1");
        $foundCsId = $stCsId->fetchColumn();
        if ($foundCsId) $csAccountId = $foundCsId;
    } catch (Exception $e) {}

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cs_reply_to'], $_POST['cs_reply_msg'])) {
        header('Content-Type: application/json; charset=UTF-8');
        $toId = trim($_POST['cs_reply_to']);
        $msg = trim($_POST['cs_reply_msg']);
        if ($toId !== '' && $msg !== '') {
            try {
                $db->prepare("INSERT INTO messages (sender_id, receiver_id, content, created_at) VALUES (?, ?, ?, NOW())")->execute([$csAccountId, $toId, $msg]);
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
        } else {
            echo json_encode(['success' => false]);
        }
        exit();
    }

    if (isset($_GET['ajax_cs'])) {
        header('Content-Type: application/json; charset=UTF-8');
        $activeUid = trim($_GET['uid'] ?? '');
        $threads = [];
        try {
            $stTh = $db->prepare("
                SELECT u.id, u.name, u.username, u.avatar,
                       MAX(m.created_at) AS last_at,
                       (SELECT content FROM messages m2 WHERE (m2.sender_id = u.id AND m2.receiver_id = ?) OR (m2.sender_id = ? AND m2.receiver_id = u.id) ORDER BY m2.created_at DESC LIMIT 1) AS last_msg
                FROM messages m
                JOIN users u ON u.id = IF(m.sender_id = ?, m.receiver_id, m.sender_id)
                WHERE (m.sender_id = ? OR m.receiver_id = ?) AND u.id != ?
                GROUP BY u.id, u.name, u.username, u.avatar
                ORDER BY last_at DESC LIMIT 50
            ");
            $stTh->execute([$csAccountId, $csAccountId, $csAccountId, $csAccountId, $csAccountId, $csAccountId]);
            $threads = $stTh->fetchAll() ?: [];
        } catch (Exception $e) {}

        $msgs = [];
        if ($activeUid !== '') {
            try {
                $stM = $db->prepare("SELECT sender_id, receiver_id, content, created_at FROM messages WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?) ORDER BY created_at ASC LIMIT 200");
                $stM->execute([$csAccountId, $activeUid, $activeUid, $csAccountId]);
                $msgs = $stM->fetchAll() ?: [];
            } catch (Exception $e) {}
        }
        echo json_encode(['threads' => $threads, 'messages' => $msgs, 'cs_id' => $csAccountId]);
        exit();
    }
}

if (!function_exists('slugify')) {
    function slugify($text) {
        $text = preg_replace('~[^\pL\d]+~u', '-', $text ?? '');
        $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text);
        $text = preg_replace('~[^-\w]+~', '', $text);
        $text = trim($text, '-');
        $text = preg_replace('~-+~', '-', $text);
        $text = strtolower($text);
        return empty($text) ? 'artikel' : $text;
    }
}

// Ensure settings table exists
try {
    $db->exec("CREATE TABLE IF NOT EXISTS `settings` (
        `key_name` VARCHAR(100) PRIMARY KEY,
        `value` LONGTEXT DEFAULT NULL,
        `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
} catch (Exception $e) {}

function getSetting($db, $key, $default = '') {
    try {
        $stmt = $db->prepare("SELECT value FROM settings WHERE key_name = ?");
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        return ($row && isset($row['value'])) ? $row['value'] : $default;
    } catch (Exception $e) {
        return $default;
    }
}


// Auto convert existing article covers to JPG for WhatsApp & social crawlers
try {
    $covDir = __DIR__ . '/../uploads/covers';
    if (!is_dir($covDir)) @mkdir($covDir, 0755, true);
    $artsToCheck = $db->query("SELECT id, image FROM articles WHERE image LIKE 'data:image/%' LIMIT 30")->fetchAll();
    foreach ($artsToCheck as $aItem) {
        $safeAId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $aItem['id']);
        $targetJpg = $covDir . '/' . $safeAId . '.jpg';
        if (!file_exists($targetJpg) && preg_match('#^data:image/(png|jpeg|jpg|webp);base64,(.+)$#is', $aItem['image'], $mConv)) {
            $bData = base64_decode($mConv[2]);
            if (!empty($bData)) {
                if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
                    $imC = @imagecreatefromstring($bData);
                    if ($imC) {
                        @imagejpeg($imC, $targetJpg, 88);
                        imagedestroy($imC);
                    } else {
                        @file_put_contents($targetJpg, $bData);
                    }
                } else {
                    @file_put_contents($targetJpg, $bData);
                }
            }
        }
    }
} catch (Exception $e) {}

// Auto cleanup broken avatar string '[object Object]' or invalid avatar
try {
    $db->exec("UPDATE users SET avatar = '' WHERE avatar = '[object Object]' OR avatar = 'null' OR avatar = 'undefined'");
} catch (Exception $e) {}

function setSetting($db, $key, $value) {
    try {
        $stmt = $db->prepare("INSERT INTO settings (key_name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = ?");
        $stmt->execute([$key, $value, $value]);
    } catch (Exception $e) {}
}

$reqHost = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'gents.my.id'));
if (str_contains($reqHost, 'goodnewsnusantara.my.id')) {
    $googleClientId = '898618797755-50lm3nni6pst91vjhv9vrvv2olo602j1.apps.googleusercontent.com';
} else {
    $googleClientId = getSetting($db, 'google_client_id', '898618797755-g2n7t6bm7kvuulrpu6q4i1raat6aiskb.apps.googleusercontent.com');
}

$msg = '';
$err = '';

// Helper: Persistent 7-Day Remember Token
define('GNN_REMEMBER_COOKIE', 'gnn_studio_auth');
define('GNN_REMEMBER_SECRET', 'gnn_secret_salt_2026_nusantara_key');

function setGnnRememberCookie($userId) {
    $expires = time() + (7 * 86400); // 7 days from now
    $sig = hash_hmac('sha256', $userId . '|' . $expires, GNN_REMEMBER_SECRET);
    $payload = base64_encode($userId . '|' . $expires . '|' . $sig);
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie(GNN_REMEMBER_COOKIE, $payload, [
        'expires' => $expires,
        'path' => '/',
        'domain' => '',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
}

function clearGnnRememberCookie() {
    $isSecure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    setcookie(GNN_REMEMBER_COOKIE, '', [
        'expires' => time() - 3600,
        'path' => '/',
        'domain' => '',
        'secure' => $isSecure,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    unset($_COOKIE[GNN_REMEMBER_COOKIE]);
}

// Check auto-login via persistent cookie if session is not active
if (!isset($_SESSION['gnn_user']) && !empty($_COOKIE[GNN_REMEMBER_COOKIE])) {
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
                    if ($autoUser && strtolower($autoUser['status'] ?? 'active') === 'active') {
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
                        // Refresh rolling 7-day cookie timer on every active visit
                        setGnnRememberCookie($autoUser['id']);
                    } else {
                        clearGnnRememberCookie();
                    }
                } catch (Exception $e) {
                    clearGnnRememberCookie();
                }
            } else {
                clearGnnRememberCookie();
            }
        } else {
            clearGnnRememberCookie();
        }
    }
}

// Handle Logout
if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    clearGnnRememberCookie();
    $_SESSION = [];
    session_destroy();
    header("Location: /studio/");
    exit();
}

// Handle Traditional Login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    // 1. Anti-Bot Honeypot check (hidden field)
    $honeyPot = trim($_POST['user_fax_check'] ?? '');
    if (!empty($honeyPot)) {
        // Honeypot filled by automated bot; silently fail with generic message
        sleep(1);
        $err = "Username atau kata sandi tidak cocok.";
    } else {
        $identifier = strtolower(trim($_POST['identifier'] ?? ''));
        $password = trim($_POST['password'] ?? '');

        // 2. Anti-Brute Force Lockout check
        $lockout = GnnSecurity::checkLoginLockout($identifier, 5, 900);
        if ($lockout['locked']) {
            $minutesLeft = ceil($lockout['remaining_seconds'] / 60);
            $err = "Terlalu banyak percobaan login yang gagal. Akun/IP Anda dibatasi sementara demi keamanan. Silakan coba lagi dalam {$minutesLeft} menit.";
        } elseif ($identifier && $password) {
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

            if ($passValid && $user) {
                // Clear any lockout history on success
                GnnSecurity::clearLoginLockout($identifier);

                $userStatus = strtolower($user['status'] ?? 'active');
                if ($userStatus === 'blocked') {
                    $err = "Akses akun Anda telah diblokir. Silakan hubungi Administrator.";
                } elseif ($userStatus === 'inactive') {
                    $err = "Akun Anda sedang dinonaktifkan. Silakan hubungi Administrator.";
                } else {
                    $userRole = $user['role'] ?? 'sahabat';
                    if (strtolower($user['email']) === 'fadhilalanshor511@gmail.com' || strtolower($user['email']) === 'admin@gnn.my.id' || strtolower($user['username']) === 'admin') {
                        $userRole = 'admin';
                        try {
                            $db->prepare("UPDATE users SET role = 'admin', status = 'active' WHERE id = ?")->execute([$user['id']]);
                        } catch (Exception $e) {}
                    }

                    // Anti-Session Fixation
                    if (session_status() === PHP_SESSION_ACTIVE) {
                        session_regenerate_id(true);
                    }

                    $_SESSION['gnn_user'] = [
                        'id' => $user['id'],
                        'name' => $user['name'],
                        'username' => $user['username'],
                        'email' => $user['email'],
                        'role' => $userRole,
                        'avatar' => $user['avatar'] ?? ''
                    ];
                    // Save persistent 7-day authentication cookie
                    setGnnRememberCookie($user['id']);
                    $postLoginTarget = (stripos($_SERVER['HTTP_HOST'] ?? '', 'gents') !== false) ? '/gents' : '/studio/';
                    header("Location: " . $postLoginTarget);
                    exit();
                }
            } else {
                // Record failed login attempt (Anti-Brute Force counter)
                GnnSecurity::recordFailedLogin($identifier, 5, 900);
                $err = "Username atau kata sandi tidak cocok.";
            }
        } else {
            $err = "Lengkapi form login.";
        }
    }
}

// Handle Pendaftaran Sahabat Penulis Pers
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'register_sahabat') {
    // Anti-Bot Honeypot
    $botTrap = trim($_POST['member_fax_code'] ?? '');
    if (!empty($botTrap)) {
        sleep(1);
        $err = "Registrasi tidak valid.";
    } else {
        $name = GnnSecurity::cleanString(trim($_POST['name'] ?? ''));
        $username = strtolower(preg_replace('/[^a-zA-Z0-9_\.]/', '', trim($_POST['username'] ?? '')));
        $password = trim($_POST['password'] ?? '');
        $confirmPassword = trim($_POST['confirm_password'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $whatsapp = preg_replace('/[^0-9\+]/', '', trim($_POST['whatsapp'] ?? ''));
        $gender = trim($_POST['gender'] ?? 'Laki-laki');
        $birthDate = trim($_POST['birth_date'] ?? '');
        $country = GnnSecurity::cleanString(trim($_POST['country'] ?? 'Indonesia'));
        $province = GnnSecurity::cleanString(trim($_POST['province'] ?? ''));
        $city = GnnSecurity::cleanString(trim($_POST['city'] ?? ''));
        $address = GnnSecurity::cleanString(trim($_POST['address'] ?? ''));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = "Format alamat email tidak valid.";
        } elseif (!$name || !$username || !$password || !$email || !$whatsapp) {
            $err = "Semua bidang bertanda bintang (*) wajib diisi.";
        } elseif ($password !== $confirmPassword) {
            $err = "Password dan Konfirmasi Password tidak cocok.";
        } elseif (strlen($password) < 6) {
            $err = "Password minimal 6 karakter.";
        } else {
        try {
            $stmtChk = $db->prepare("SELECT COUNT(*) FROM users WHERE LOWER(email) = ? OR LOWER(username) = ?");
            $stmtChk->execute([$email, $username]);
            if ($stmtChk->fetchColumn() > 0) {
                $err = "Email atau Username sudah terdaftar di sistem.";
            } else {
                $newId = 'usr-s-' . time();
                $hashPass = password_hash($password, PASSWORD_DEFAULT);
                $stmtReg = $db->prepare("INSERT INTO users (id, username, email, name, role, password, avatar, status, whatsapp, gender, birth_date, country, province, city, address, created_at) VALUES (?, ?, ?, ?, 'sahabat', ?, '', 'active', ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
                $stmtReg->execute([$newId, $username, $email, $name, $hashPass, $whatsapp, $gender, $birthDate, $country, $province, $city, $address]);

                $_SESSION['gnn_user'] = [
                    'id' => $newId,
                    'name' => $name,
                    'username' => $username,
                    'email' => $email,
                    'role' => 'sahabat',
                    'avatar' => ''
                ];
                setGnnRememberCookie($newId);
                header("Location: /studio/?msg=" . urlencode("Selamat datang, " . $name . "! Pendaftaran Sahabat Penulis Pers berhasil."));
                exit();
            }
        } catch (Exception $e) {
            error_log("Registration error: " . $e->getMessage());
            $err = "Pendaftaran gagal diproses. Silakan coba beberapa saat lagi.";
        }
    }
}
}

// Handle Google Login (GIS JWT or direct Google email)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'google_login') {
    $credential = trim($_POST['credential'] ?? '');
    $email = '';
    $name = '';
    $avatar = '';

    if ($credential) {
        $parts = explode('.', $credential);
        if (count($parts) >= 2) {
            $payload = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);
            if ($payload && !empty($payload['email'])) {
                $email = strtolower(trim($payload['email']));
                $name = trim($payload['name'] ?? explode('@', $email)[0]);
                $avatar = trim($payload['picture'] ?? '');
            }
        }
    }

    // Direct Google authentication fallback
    if (!$email && !empty($_POST['google_email'])) {
        $email = strtolower(trim($_POST['google_email']));
        $name = trim($_POST['google_name'] ?? explode('@', $email)[0]);
        $avatar = trim($_POST['google_avatar'] ?? '');
    }

    if ($email) {
        try {
            $stmt = $db->prepare("SELECT * FROM users WHERE LOWER(email) = ?");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            $isAdminEmail = (strtolower($email) === 'fadhilalanshor511@gmail.com' || strtolower($email) === 'admin@gnn.my.id');
            $assignedRole = $isAdminEmail ? 'admin' : 'sahabat';

            if (!$user) {
                $username = explode('@', $email)[0];
                $baseUser = preg_replace('/[^a-zA-Z0-9_]/', '', $username) ?: 'redaksi';
                $uniqueUser = $baseUser;
                $chk = $db->prepare("SELECT id FROM users WHERE username = ?");
                $chk->execute([$uniqueUser]);
                if ($chk->fetch()) {
                    $uniqueUser = $baseUser . '_' . rand(10, 99);
                }

                $newId = 'usr-g-' . time();
                $genPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
                $stmtIns = $db->prepare("INSERT INTO users (id, username, email, name, role, password, avatar, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'active', CURRENT_TIMESTAMP)");
                $stmtIns->execute([$newId, $uniqueUser, $email, $name, $assignedRole, $genPassword, $avatar]);

                $stmtGet = $db->prepare("SELECT * FROM users WHERE id = ?");
                $stmtGet->execute([$newId]);
                $user = $stmtGet->fetch();
            } else {
                if ($isAdminEmail && ($user['role'] ?? '') !== 'admin') {
                    $db->prepare("UPDATE users SET role = 'admin' WHERE id = ?")->execute([$user['id']]);
                    $user['role'] = 'admin';
                }
            }

            if ($user) {
                $userStatus = strtolower($user['status'] ?? 'active');
                if ($userStatus === 'blocked') {
                    $err = "Akses akun Anda telah diblokir. Silakan hubungi Administrator.";
                } elseif ($userStatus === 'inactive') {
                    $err = "Akun Anda sedang dinonaktifkan. Silakan hubungi Administrator.";
                } else {
                    $finalRole = $isAdminEmail ? 'admin' : ($user['role'] ?? 'sahabat');
                    $_SESSION['gnn_user'] = [
                        'id' => $user['id'],
                        'name' => $user['name'],
                        'username' => $user['username'],
                        'email' => $user['email'],
                        'role' => $finalRole,
                        'avatar' => $user['avatar'] ?? $avatar
                    ];
                    // Save persistent 7-day authentication cookie
                    setGnnRememberCookie($user['id']);
                    $postLoginTarget = (stripos($_SERVER['HTTP_HOST'] ?? '', 'gents') !== false) ? '/gents' : '/studio/';
                    header("Location: " . $postLoginTarget);
                    exit();
                }
            } else {
                $err = "Gagal memproses data pengguna.";
            }
        } catch (Exception $e) {
            $err = "Gagal login Google: " . $e->getMessage();
        }
    } else {
        $err = "Gagal memproses autentikasi Google. Email tidak ditemukan.";
    }
}

$currentUser = $_SESSION['gnn_user'] ?? null;
$userRecord = null;
$isProfileIncomplete = false;

if ($currentUser) {
    if (strtolower($currentUser['email'] ?? '') === 'fadhilalanshor511@gmail.com' || strtolower($currentUser['email'] ?? '') === 'admin@gnn.my.id') {
        $currentUser['role'] = 'admin';
        $_SESSION['gnn_user']['role'] = 'admin';
    }

    try {
        $stmtCurrUsr = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmtCurrUsr->execute([$currentUser['id']]);
        $userRecord = $stmtCurrUsr->fetch();
        if ($userRecord) {
            $currentUserRole = strtolower($userRecord['role'] ?? 'sahabat');
            $currentUser['role'] = $currentUserRole;
            $_SESSION['gnn_user']['role'] = $currentUserRole;

            // Rolling 7-day session renewal: refresh cookie while user is actively using studio
            if (!empty($_COOKIE[GNN_REMEMBER_COOKIE])) {
                setGnnRememberCookie($currentUser['id']);
            }
            
            // Cek apakah akun belum melengkapi data pendaftaran (khususnya akun Google / non-admin)
            if ($currentUserRole !== 'admin') {
                if (empty($userRecord['whatsapp']) || empty($userRecord['address']) || empty($userRecord['city'])) {
                    $isProfileIncomplete = true;
                }
            }
        }
    } catch (Exception $e) {}
}

$currentUserRole = strtolower($currentUser['role'] ?? 'sahabat');

// Tab Routing & Hak Akses Tab
$tab = $_GET['tab'] ?? 'articles';
$usersSubTab = $_GET['sub'] ?? 'list'; // Sub-tab Pengguna: 'list' atau 'verifications'

// Parameter Pencarian, Filter & Pagination untuk Pengguna (tab=users)
$userSearch = trim($_GET['uq'] ?? '');
$userLimit = in_array($_GET['ulimit'] ?? '', ['10', '25', '50', '100']) ? (int)$_GET['ulimit'] : 10;
$userPage = max(1, (int)($_GET['up'] ?? 1));
$userFilterVerif = $_GET['uverif'] ?? 'all'; // all, verified, unverified
$userFilterRole = $_GET['urole'] ?? 'all';   // all, admin, reviewer, sahabat
$userFilterStatus = $_GET['ustatus'] ?? 'all'; // all, active, inactive, blocked
$userSort = $_GET['usort'] ?? 'newest';      // newest, oldest, name_asc, name_desc
$totalUsersFiltered = 0;
$userTotalPages = 1;
$settingSection = $_GET['section'] ?? 'analytics'; // Sub-menu Pengaturan: 'analytics' atau 'database'
$filterStatus = $_GET['status'] ?? 'all';
$filterCategory = trim($_GET['category'] ?? 'all');
$searchQuery = trim($_GET['q'] ?? '');
$artPage = max(1, intval($_GET['p'] ?? 1));
$artPerPage = 10;
$artTotalFiltered = 0;
$artTotalPages = 1;

// Hitung jumlah pengajuan verifikasi, topup, tarik tunai, laporan, & pesan CS yang masih pending
$pendingVerifCount = 0;
$pendingTopupCount = 0;
$pendingWithdrawCount = 0;
$pendingReportsCount = 0;
$pendingCsCount = 0;
try { $pendingVerifCount = (int)$db->query("SELECT COUNT(*) FROM verifications WHERE status = 'pending'")->fetchColumn(); } catch (Exception $e) {}
try { $pendingTopupCount = (int)$db->query("SELECT COUNT(*) FROM transactions WHERE type = 'topup' AND status = 'pending'")->fetchColumn(); } catch (Exception $e) {}
try { $pendingWithdrawCount = (int)$db->query("SELECT COUNT(*) FROM withdrawals WHERE status = 'pending'")->fetchColumn(); } catch (Exception $e) {}
try { $pendingReportsCount = (int)$db->query("SELECT COUNT(*) FROM reports WHERE status = 'pending'")->fetchColumn(); } catch (Exception $e) {}
try { $pendingCsCount = (int)$db->query("SELECT COUNT(*) FROM direct_messages WHERE receiver_id = 'cs_gents' AND is_read = 0")->fetchColumn(); } catch (Exception $e) {}

// Helper: Hapus seluruh cache halaman saat ada posting/edit berita baru
function purgeGnnPageCache() {
    $dir = dirname(__DIR__) . '/uploads/cache/pages';
    if (is_dir($dir)) {
        $files = glob($dir . '/*.html');
        if ($files) {
            foreach ($files as $f) {
                @unlink($f);
            }
        }
    }
}

// Batasi akses tab sesuai peran:
// - Sahabat: boleh 'articles', 'write', 'series', 'affiliate', 'profile'
// - Reviewer: boleh 'articles', 'write', 'series', 'affiliate', 'profile'
// - Admin: full akses ke semua tab
$allowedTabs = ['articles', 'write', 'series', 'affiliate', 'profile'];
if ($currentUserRole === 'admin') {
    $allowedTabs = ['articles', 'write', 'series', 'gallery', 'videos', 'broadcast', 'affiliate', 'kol', 'finance', 'users', 'reports', 'cs', 'settings', 'profile'];
}
if (!in_array($tab, $allowedTabs)) {
    $tab = 'articles';
}

// Actions requiring login
if ($currentUser) {
    // 1. Lengkapi Data Pendaftaran Akun Google / Penulis
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_app_icon') {
        $allowedIcons = ['default', 'event', 'ramadan', 'merdeka'];
        $chosenIcon = in_array($_POST['active_icon'] ?? '', $allowedIcons, true) ? $_POST['active_icon'] : 'default';
        $appConfigPath = __DIR__ . '/../app_config.json';
        $appConfigData = file_exists($appConfigPath) ? (json_decode(file_get_contents($appConfigPath), true) ?: []) : [];
        $appConfigData['active_icon'] = $chosenIcon;
        $appConfigData['updated_at'] = date('c');
        file_put_contents($appConfigPath, json_encode($appConfigData, JSON_PRETTY_PRINT));
        header("Location: /studio/?tab=settings&msg=" . urlencode("Ikon aplikasi Android berhasil diatur ke: " . strtoupper($chosenIcon)));
        exit();
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'complete_google_profile') {
        $name = trim($_POST['name'] ?? ($currentUser['name'] ?? ''));
        $whatsapp = trim($_POST['whatsapp'] ?? '');
        $gender = trim($_POST['gender'] ?? 'Laki-laki');
        $birthDate = trim($_POST['birth_date'] ?? '');
        $province = trim($_POST['province'] ?? '');
        $city = trim($_POST['city'] ?? '');
        $address = trim($_POST['address'] ?? '');

        if (!$name || !$whatsapp || !$address || !$city) {
            $err = "Mohon lengkapi Nama, Nomor WhatsApp, Kota/Kabupaten, dan Alamat Domisili Anda.";
        } else {
            try {
                $stmtUpdProf = $db->prepare("UPDATE users SET name = ?, whatsapp = ?, gender = ?, birth_date = ?, province = ?, city = ?, address = ? WHERE id = ?");
                $stmtUpdProf->execute([$name, $whatsapp, $gender, $birthDate, $province, $city, $address, $currentUser['id']]);
                $_SESSION['gnn_user']['name'] = $name;
                $isProfileIncomplete = false;
                header("Location: /studio/?msg=" . urlencode("Data pendaftaran berhasil dilengkapi! Selamat berkarya di Good News Nusantara."));
                exit();
            } catch (Exception $e) {
                $err = "Gagal menyimpan data profil: " . $e->getMessage();
            }
        }
    }

    // 1.b Update Profil Penulis & Sosial Media Lengkap
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_author_profile') {
        $pName = trim($_POST['name'] ?? ($currentUser['name'] ?? ''));
        $pUsername = strtolower(trim($_POST['username'] ?? ($currentUser['username'] ?? '')));
        // Bersihkan username agar ramah URL (hanya huruf, angka, dash, underscore)
        $pUsername = preg_replace('/[^a-z0-9_-]/', '', $pUsername);
        $pEmail = trim($_POST['email'] ?? ($currentUser['email'] ?? ''));
        $pWhatsapp = trim($_POST['whatsapp'] ?? '');
        $pGender = trim($_POST['gender'] ?? 'Laki-laki');
        $pBirthDate = trim($_POST['birth_date'] ?? '');
        $pCountry = trim($_POST['country'] ?? 'Indonesia');
        $pProvince = trim($_POST['province'] ?? '');
        $pCity = trim($_POST['city'] ?? '');
        $pAddress = trim($_POST['address'] ?? '');
        $pBio = trim($_POST['bio'] ?? '');
        $pAbout = trim($_POST['about'] ?? '');
        $pInstagram = trim($_POST['instagram'] ?? '');
        $pTwitter = trim($_POST['twitter'] ?? '');
        $pLinkedin = trim($_POST['linkedin'] ?? '');
        $pWebsite = trim($_POST['website'] ?? '');
        $pAvatar = trim($_POST['avatar'] ?? ($currentUser['avatar'] ?? ''));
        if ($pAvatar === '[object Object]' || $pAvatar === 'null' || $pAvatar === 'undefined') {
            $pAvatar = '';
        }
        $pCover = trim($_POST['cover_image'] ?? '');

        if (empty($pUsername)) {
            $err = "Username tidak boleh kosong.";
        } else {
            try {
                // Cek apakah username dipakai orang lain
                $chkU = $db->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
                $chkU->execute([$pUsername, $currentUser['id']]);
                if ($chkU->fetch()) {
                    $err = "Username '@{$pUsername}' sudah digunakan oleh pengguna lain. Silakan pilih username lain.";
                } else {
                    $updSql = "UPDATE users SET name = ?, username = ?, email = ?, whatsapp = ?, gender = ?, birth_date = ?, country = ?, province = ?, city = ?, address = ?, bio = ?, about = ?, instagram = ?, twitter = ?, linkedin = ?, website = ?, avatar = ?, cover_image = ? WHERE id = ?";
                    $db->prepare($updSql)->execute([$pName, $pUsername, $pEmail, $pWhatsapp, $pGender, $pBirthDate, $pCountry, $pProvince, $pCity, $pAddress, $pBio, $pAbout, $pInstagram, $pTwitter, $pLinkedin, $pWebsite, $pAvatar, $pCover, $currentUser['id']]);
                    $_SESSION['gnn_user']['name'] = $pName;
                    $_SESSION['gnn_user']['username'] = $pUsername;
                    $_SESSION['gnn_user']['email'] = $pEmail;
                    $_SESSION['gnn_user']['avatar'] = $pAvatar;
                    purgeGnnPageCache();
                    header("Location: /studio/?tab=profile&msg=" . urlencode("Profil penulis berhasil diperbarui!"));
                    exit();
                }
            } catch (Exception $e) {
                $err = "Gagal memperbarui profil: " . $e->getMessage();
            }
        }
    }

    // 1b. Save Creator Settings & Approve/Reject Follow Requests
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_creator_settings' && $currentUserId) {
        $accPriv = trim($_POST['account_privacy'] ?? 'public');
        if (!in_array($accPriv, ['public', 'private', 'subscription'], true)) $accPriv = 'public';
        $subPrice = max(0, intval($_POST['subscription_price'] ?? 0));
        $subBenefits = trim($_POST['subscription_benefits'] ?? '');
        try {
            $db->prepare("UPDATE users SET account_privacy = ?, subscription_price = ?, subscription_benefits = ? WHERE id = ?")
               ->execute([$accPriv, $subPrice, $subBenefits, $currentUserId]);
            $_SESSION['gnn_user']['account_privacy'] = $accPriv;
            $_SESSION['gnn_user']['subscription_price'] = $subPrice;
            $_SESSION['gnn_user']['subscription_benefits'] = $subBenefits;
        } catch (Exception $e) {}
        header("Location: /studio/?tab=creator&msg=" . urlencode("Pengaturan Kreator & Langganan berhasil disimpan."));
        exit();
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['accept_follow_req', 'reject_follow_req'], true) && $currentUserId) {
        $fId = trim($_POST['follower_id'] ?? '');
        if ($fId !== '') {
            try {
                if ($_POST['action'] === 'accept_follow_req') {
                    $db->prepare("UPDATE follows SET status = 'accepted' WHERE follower_id = ? AND following_id = ?")->execute([$fId, $currentUserId]);
                } else {
                    $db->prepare("DELETE FROM follows WHERE follower_id = ? AND following_id = ? AND status = 'pending'")->execute([$fId, $currentUserId]);
                }
            } catch (Exception $e) {}
        }
        header("Location: /studio/?tab=creator&msg=" . urlencode("Permintaan mengikuti diperbarui."));
        exit();
    }

    // 2. Delete Article
    if (isset($_GET['delete_art'])) {
        $delId = $_GET['delete_art'];
        if ($currentUserRole === 'admin') {
            purgeGnnPageCache();
            $db->prepare("DELETE FROM articles WHERE id = ?")->execute([$delId]);
            header("Location: /studio/?tab=articles&msg=" . urlencode("Artikel berhasil dihapus."));
            exit();
        } elseif ($currentUserRole === 'sahabat') {
            // Sahabat hanya dapat menghapus draf karya sendiri
            $stmtChkDel = $db->prepare("SELECT id FROM articles WHERE id = ? AND (LOWER(author_email) = ? OR author = ?)");
            $stmtChkDel->execute([$delId, strtolower($currentUser['email']), $currentUser['name']]);
            if ($stmtChkDel->fetch()) {
                purgeGnnPageCache();
                $db->prepare("DELETE FROM articles WHERE id = ?")->execute([$delId]);
                header("Location: /studio/?tab=articles&msg=" . urlencode("Artikel berhasil dihapus."));
                exit();
            } else {
                $err = "Anda hanya berhak menghapus artikel karya Anda sendiri.";
            }
        } elseif ($currentUserRole === 'reviewer') {
            // Reviewer dapat menghapus artikel karyanya atau karya sahabat
            $stmtChkDel = $db->prepare("SELECT id FROM articles WHERE id = ? AND (LOWER(author_email) = ? OR author = ? OR author_email IN (SELECT email FROM users WHERE role = 'sahabat') OR author_email IS NULL OR author_email = '')");
            $stmtChkDel->execute([$delId, strtolower($currentUser['email']), $currentUser['name']]);
            if ($stmtChkDel->fetch()) {
                purgeGnnPageCache();
                $db->prepare("DELETE FROM articles WHERE id = ?")->execute([$delId]);
                header("Location: /studio/?tab=articles&msg=" . urlencode("Artikel berhasil dihapus."));
                exit();
            } else {
                $err = "Anda tidak berhak menghapus artikel ini.";
            }
        }
    }

    // Delete Video
    if (isset($_GET['delete_vid'])) {
        if ($currentUserRole === 'admin') {
            $delId = $_GET['delete_vid'];
            $db->prepare("DELETE FROM videos WHERE id = ?")->execute([$delId]);
            header("Location: /studio/?tab=videos&msg=" . urlencode("Video berhasil dihapus."));
            exit();
        } else {
            $err = "Akses ditolak.";
        }
    }

    // Delete Gallery
    if (isset($_GET['delete_gal'])) {
        if ($currentUserRole === 'admin') {
            $delId = $_GET['delete_gal'];
            $db->prepare("DELETE FROM gallery WHERE id = ?")->execute([$delId]);
            header("Location: /studio/?tab=gallery&msg=" . urlencode("Foto galeri berhasil dihapus."));
            exit();
        } else {
            $err = "Akses ditolak.";
        }
    }

    // Delete Affiliate
    if (isset($_GET['delete_aff'])) {
        if ($currentUserRole === 'admin' || $currentUserRole === 'reviewer') {
            $delId = $_GET['delete_aff'];
            $db->prepare("DELETE FROM affiliates WHERE id = ?")->execute([$delId]);
            header("Location: /studio/?tab=affiliate&msg=" . urlencode("Link affiliate berhasil dihapus."));
            exit();
        } else {
            $err = "Akses ditolak.";
        }
    }

    // Save Article (Create or Edit)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_article') {
        $artId = trim($_POST['id'] ?? '');
        $title = GnnSecurity::cleanString(trim($_POST['title'] ?? ''));
        $category = strtoupper(trim($_POST['category'] ?? 'EKONOMI'));
        $subCategory = GnnSecurity::cleanString(trim($_POST['sub_category'] ?? ''));
        $location = GnnSecurity::cleanString(trim($_POST['location'] ?? 'Jakarta'));
        $image = trim($_POST['image'] ?? '');
        $caption = GnnSecurity::cleanString(trim($_POST['caption'] ?? ''));
        $imageCredit = GnnSecurity::cleanString(trim($_POST['image_credit'] ?? ''));
        $content = GnnSecurity::sanitizeHtml(trim($_POST['content'] ?? ''));
        $keywords = GnnSecurity::cleanString(trim($_POST['keywords'] ?? ''));
        $bulletsText = GnnSecurity::cleanString(trim($_POST['bullets'] ?? ''));
        $status = $_POST['status'] ?? 'publish';
        $seriesId = !empty($_POST['series_id']) ? trim($_POST['series_id']) : null;
        $seriesOrder = max(1, intval($_POST['series_order'] ?? 1));
        $affiliateId = !empty($_POST['affiliate_id']) ? trim($_POST['affiliate_id']) : null;

        // Penegakan Aturan Hak Akses Berdasarkan Peran (Role):
        // 1. Sahabat: Bisa menulis & mempublikasikan artikelnya sendiri secara langsung
        if ($currentUserRole === 'sahabat') {
            $author = $currentUser['name'];
            $authorEmail = $currentUser['email'];
        } elseif ($currentUserRole === 'reviewer') {
            // 2. Reviewer: Bisa mempublikasi karyanya sendiri & mempublikasikan karya sahabat
            $author = trim($_POST['author'] ?? $currentUser['name']);
            $authorEmail = $currentUser['email'];
            if ($artId) {
                $stmtOrig = $db->prepare("SELECT author, author_email FROM articles WHERE id = ?");
                $stmtOrig->execute([$artId]);
                $origArt = $stmtOrig->fetch();
                if ($origArt) {
                    $author = $origArt['author'];
                    $authorEmail = $origArt['author_email'];
                }
            }
        } else {
            // 3. Admin: Full akses
            $author = trim($_POST['author'] ?? $currentUser['name']);
            $authorEmail = $currentUser['email'];
            if ($artId) {
                $stmtOrig = $db->prepare("SELECT author, author_email FROM articles WHERE id = ?");
                $stmtOrig->execute([$artId]);
                $origArt = $stmtOrig->fetch();
                if ($origArt && !empty($origArt['author_email'])) {
                    $authorEmail = $origArt['author_email'];
                }
            }
        }

        $coverPosition = trim($_POST['cover_position'] ?? '50% 50%');
        $coverZoom = floatval($_POST['cover_zoom'] ?? 1);
        $coverOffsetX = floatval($_POST['cover_offset_x'] ?? 0);
        $coverOffsetY = floatval($_POST['cover_offset_y'] ?? 0);
        $bulletsArr = array_filter(array_map('trim', explode("\n", $bulletsText)));
        $bulletsJson = json_encode(array_values($bulletsArr));

        if ($title && $content) {
            // Auto-cache base64 cover image directly to /uploads/covers/ as standard JPG/PNG for WhatsApp/Social Share
            if (!empty($image) && str_starts_with($image, 'data:image/')) {
                try {
                    $coverUploadsDir = __DIR__ . '/../uploads/covers';
                    if (!is_dir($coverUploadsDir)) {
                        @mkdir($coverUploadsDir, 0755, true);
                    }
                    $targetIdForImg = $artId ?: ('gnn-' . time());
                    $safeImgId = preg_replace('/[^a-zA-Z0-9_-]/', '_', $targetIdForImg);
                    if (preg_match('#^data:image/(png|jpeg|jpg|webp);base64,(.+)$#is', $image, $imgMatch)) {
                        $rawBin = base64_decode($imgMatch[2]);
                        if (!empty($rawBin)) {
                            // Convert to true JPEG for social previews
                            if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
                                $im = @imagecreatefromstring($rawBin);
                                if ($im) {
                                    @imagejpeg($im, $coverUploadsDir . '/' . $safeImgId . '.jpg', 88);
                                    imagedestroy($im);
                                } else {
                                    @file_put_contents($coverUploadsDir . '/' . $safeImgId . '.jpg', $rawBin);
                                }
                            } else {
                                @file_put_contents($coverUploadsDir . '/' . $safeImgId . '.jpg', $rawBin);
                            }
                        }
                    }
                } catch (Exception $e) {}
            }
            // Otomatis masukkan foto cover ke Galeri Foto jika ada foto dan belum ada di galeri
            if (!empty($image)) {
                try {
                    $chkGal = $db->prepare("SELECT id FROM gallery WHERE image_url = ?");
                    $chkGal->execute([$image]);
                    if (!$chkGal->fetch()) {
                        $autoGalId = 'gal-' . time() . '-' . rand(10, 99);
                        $galTitle = $caption ?: $title;
                        $db->prepare("INSERT INTO gallery (id, title, image_url, caption, author, author_email, date) VALUES (?, ?, ?, ?, ?, ?, ?)")
                           ->execute([$autoGalId, $galTitle, $image, $caption, $author, $authorEmail, date('d M Y')]);
                    }
                } catch (Exception $e) {}
            }

            if ($artId) {
                // Verifikasi izin mengedit artikel
                $canUpdate = false;
                if ($currentUserRole === 'admin') {
                    $canUpdate = true;
                } elseif ($currentUserRole === 'sahabat') {
                    $stmtChkOwn = $db->prepare("SELECT id FROM articles WHERE id = ? AND (LOWER(author_email) = ? OR author = ?)");
                    $stmtChkOwn->execute([$artId, strtolower($currentUser['email']), $currentUser['name']]);
                    if ($stmtChkOwn->fetch()) $canUpdate = true;
                } elseif ($currentUserRole === 'reviewer') {
                    // Reviewer dapat mengedit karya sendiri atau karya sahabat
                    $stmtChkRev = $db->prepare("SELECT id FROM articles WHERE id = ? AND (LOWER(author_email) = ? OR author = ? OR author_email IN (SELECT email FROM users WHERE role = 'sahabat') OR author_email IS NULL OR author_email = '')");
                    $stmtChkRev->execute([$artId, strtolower($currentUser['email']), $currentUser['name']]);
                    if ($stmtChkRev->fetch()) $canUpdate = true;
                }

                if ($canUpdate) {
                    $editorName = ($currentUserRole === 'reviewer' || $currentUserRole === 'admin') ? $currentUser['name'] : 'Tim Redaksi GNN';
                    $stmt = $db->prepare("UPDATE articles SET title=?, category=?, sub_category=?, location=?, image=?, caption=?, image_credit=?, cover_position=?, cover_zoom=?, cover_offset_x=?, cover_offset_y=?, content=?, keywords=?, bullets=?, author=?, editor=?, status=?, series_id=?, series_order=?, affiliate_id=?, updated_at=CURRENT_TIMESTAMP WHERE id=?");
                    $stmt->execute([$title, $category, $subCategory, $location, $image, $caption, $imageCredit, $coverPosition, $coverZoom, $coverOffsetX, $coverOffsetY, $content, $keywords, $bulletsJson, $author, $editorName, $status, $seriesId, $seriesOrder, $affiliateId, $artId]);
                    $msg = ($status === 'draft') ? "Artikel berhasil disimpan sebagai Draft!" : "Artikel berhasil diperbarui dan dipublikasikan!";
                } else {
                    $err = "Anda tidak berhak mengedit artikel ini.";
                }
            } else {
                // Insert artikel baru
                $newId = 'gnn-' . time();
                $editorName = ($currentUserRole === 'reviewer' || $currentUserRole === 'admin') ? $currentUser['name'] : 'Menunggu Reviewer';
                $stmt = $db->prepare("INSERT INTO articles (id, title, category, sub_category, location, image, caption, image_credit, cover_position, cover_zoom, cover_offset_x, cover_offset_y, content, keywords, bullets, author, author_email, editor, likes, views, status, date, series_id, series_order, affiliate_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?)");
                $stmt->execute([$newId, $title, $category, $subCategory, $location, $image, $caption, $imageCredit, $coverPosition, $coverZoom, $coverOffsetX, $coverOffsetY, $content, $keywords, $bulletsJson, $author, $authorEmail, $editorName, $status, date('d M Y'), $seriesId, $seriesOrder, $affiliateId]);
                $msg = ($status === 'draft') ? "Artikel berhasil disimpan sebagai Draft untuk ditinjau oleh Reviewer!" : "Artikel baru berhasil diterbitkan!";
            }

            // Sinkronisasi otomatis ke Feeds Gents jika artikel berstatus publish
            $finalArtId = !empty($artId) ? $artId : ($newId ?? '');
            if (strtolower($status) === 'publish' && empty($err) && !empty($finalArtId)) {
                try {
                    syncArticleToFeeds($finalArtId, $db);
                } catch (Exception $eSync) {}
            }

            // Real-time Instant Indexing to Google jika diterbitkan
            if (strtolower($status) === 'publish' && empty($err)) {
                try {
                    $liveArticleUrl = 'https://gnn.web.id/' . slugify($title);
                    $indexRes = GoogleIndexer::notify($liveArticleUrl, 'URL_UPDATED');
                    if (!empty($indexRes['success'])) {
                        $msg .= " (Sinyal Google Indexing API berhasil dikirim!)";
                    }
                } catch (Exception $e) {}
            }

            if (empty($err)) {
                purgeGnnPageCache();
                $savedSlug = slugify($title);
                $isPub = (strtolower($status) === 'publish');
                header("Location: /studio/?tab=articles&msg=" . urlencode($msg) . "&success_modal=1&saved_slug=" . urlencode($savedSlug) . "&is_pub=" . ($isPub ? '1' : '0'));
                exit();
            }
        } else {
            $err = "Judul dan isi artikel wajib diisi.";
        }
    }

    // Save Affiliate Product (Create / Edit)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_affiliate') {
        $affId = trim($_POST['id'] ?? '');
        $productUrl = trim($_POST['product_url'] ?? '');
        $title = GnnSecurity::cleanString(trim($_POST['title'] ?? ''));
        
        // Auto-detect platform from URL
        $lowerUrl = strtolower($productUrl);
        $platform = 'shopee';
        if (strpos($lowerUrl, 'tiktok.com') !== false || strpos($lowerUrl, 'tiktokshop') !== false) {
            $platform = 'tiktok';
        } elseif (strpos($lowerUrl, 'shopee') !== false || strpos($lowerUrl, 'shp.ee') !== false) {
            $platform = 'shopee';
        }
        
        $price = GnnSecurity::cleanString(trim($_POST['price'] ?? ''));
        $imageUrl = trim($_POST['image_url'] ?? '');
        $category = strtoupper(trim($_POST['category'] ?? 'UMUM'));

        // If title or image empty, attempt server-side auto-resolution
        if (empty($title) || empty($imageUrl)) {
            $ch = curl_init();
            curl_setopt_array($ch, [
                CURLOPT_URL => $productUrl,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 5,
                CURLOPT_TIMEOUT => 6,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
                CURLOPT_HTTPHEADER => [
                    'User-Agent: WhatsApp/2.21.12.21 A',
                    'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'
                ]
            ]);
            $html = curl_exec($ch);
            curl_close($ch);

            if ($html) {
                if (empty($title)) {
                    if (preg_match('/<meta\s+property=["\']og:title["\']\s+content=["\'](.*?)["\']/i', $html, $m)) {
                        $title = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    } elseif (preg_match('/<title>(.*?)<\/title>/i', $html, $m)) {
                        $title = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    }
                    if ($title) {
                        $title = preg_replace('/\s*\|\s*Shopee.*$/i', '', $title);
                        $title = preg_replace('/\s*\|\s*TikTok.*$/i', '', $title);
                        $title = preg_replace('/^Jual\s+/i', '', $title);
                        $title = trim($title);
                    }
                }
                if (empty($imageUrl) && preg_match('/<meta\s+property=["\']og:image["\']\s+content=["\'](.*?)["\']/i', $html, $m)) {
                    $imageUrl = html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                }
            }
        }

        if (empty($title)) {
            $title = ($platform === 'shopee') ? 'Produk Pilihan Shopee' : 'Produk Pilihan TikTok Shop';
        }

        if ($productUrl) {
            if ($affId) {
                $stmtAff = $db->prepare("UPDATE affiliates SET title=?, product_url=?, platform=?, price=?, image_url=?, category=?, updated_at=CURRENT_TIMESTAMP WHERE id=?");
                $stmtAff->execute([$title, $productUrl, $platform, $price, $imageUrl, $category, $affId]);
                $msgAff = "Link affiliate berhasil diperbarui!";
            } else {
                $newAffId = 'aff-' . time() . '-' . rand(10, 99);
                $stmtAff = $db->prepare("INSERT INTO affiliates (id, title, product_url, platform, price, image_url, category, author, author_email) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmtAff->execute([$newAffId, $title, $productUrl, $platform, $price, $imageUrl, $category, $currentUser['name'], $currentUser['email']]);
                $msgAff = "Link affiliate baru berhasil ditambahkan!";
            }
            purgeGnnPageCache();
            header("Location: /studio/?tab=affiliate&msg=" . urlencode($msgAff));
            exit();
        } else {
            $err = "URL Link Affiliate wajib diisi.";
        }
    }

    // Save Video
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_video') {
        $title = trim($_POST['title'] ?? '');
        $youtubeUrl = trim($_POST['youtube_url'] ?? '');
        $category = strtoupper(trim($_POST['category'] ?? 'PARIWISATA'));
        $description = trim($_POST['description'] ?? '');

        if ($title && $youtubeUrl) {
            $youtubeId = $youtubeUrl;
            if (preg_match('/(?:youtu\.be\/|youtube\.com\/(?:embed\/|v\/|watch\?v=|watch\?.+&v=))([\w-]{11})/', $youtubeUrl, $matches)) {
                $youtubeId = $matches[1];
            }
            $newVidId = 'vid-' . time();
            $db->prepare("INSERT INTO videos (id, title, youtube_url, youtube_id, description, category, author, author_email, date, duration) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, '04:15')")
               ->execute([$newVidId, $title, $youtubeUrl, $youtubeId, $description, $category, $currentUser['name'], $currentUser['email'], date('d M Y')]);
            header("Location: /studio/?tab=videos&msg=" . urlencode("Video berhasil ditambahkan!"));
            exit();
        } else {
            $err = "Judul dan URL YouTube harus diisi.";
        }
    }

    // Save Gallery
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_gallery') {
        $title = trim($_POST['title'] ?? '');
        $imageUrl = trim($_POST['image_url'] ?? '');
        $caption = trim($_POST['caption'] ?? '');

        if ($title && $imageUrl) {
            $newGalId = 'gal-' . time();
            try {
                $db->prepare("INSERT INTO gallery (id, title, image_url, caption, author, author_email, date) VALUES (?, ?, ?, ?, ?, ?, ?)")
                   ->execute([$newGalId, $title, $imageUrl, $caption, $currentUser['name'], $currentUser['email'], date('d M Y')]);
            } catch (Exception $e) {
                $db->prepare("INSERT INTO gallery (id, title, image_url, author, author_email, date) VALUES (?, ?, ?, ?, ?, ?)")
                   ->execute([$newGalId, $title, $imageUrl, $currentUser['name'], $currentUser['email'], date('d M Y')]);
            }
            header("Location: /studio/?tab=gallery&msg=" . urlencode("Foto galeri berhasil ditambahkan!"));
            exit();
        } else {
            $err = "Judul dan URL Gambar harus diisi.";
        }
    }

    // Save Series (Create / Edit)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_series') {
        $seriesId = trim($_POST['series_id'] ?? '');
        $title = GnnSecurity::cleanString(trim($_POST['title'] ?? ''));
        $description = GnnSecurity::cleanString(trim($_POST['description'] ?? ''));
        $category = strtoupper(trim($_POST['category'] ?? 'KABAR BAIK'));
        $coverImage = trim($_POST['cover_image'] ?? '');
        $status = $_POST['status'] ?? 'publish';

        if ($title) {
            $slug = slugify($title);
            if ($seriesId) {
                // Update
                $stmt = $db->prepare("UPDATE series SET title=?, slug=?, description=?, category=?, cover_image=?, status=?, updated_at=CURRENT_TIMESTAMP WHERE id=?");
                $stmt->execute([$title, $slug, $description, $category, $coverImage, $status, $seriesId]);
                header("Location: /studio/?tab=series&msg=" . urlencode("Series '{$title}' berhasil diperbarui!"));
                exit();
            } else {
                // Create New Series
                $newId = 'ser-' . time();
                $stmt = $db->prepare("INSERT INTO series (id, slug, title, description, cover_image, category, author, author_email, status, views) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0)");
                $stmt->execute([$newId, $slug, $title, $description, $coverImage, $category, $currentUser['name'], $currentUser['email'], $status]);
                header("Location: /studio/?tab=series&msg=" . urlencode("Series '{$title}' berhasil dibuat!"));
                exit();
            }
        } else {
            $err = "Judul Series wajib diisi.";
        }
    }

    // Delete Series
    if (isset($_GET['delete_series'])) {
        $delId = $_GET['delete_series'];
        if ($currentUserRole === 'admin' || $currentUserRole === 'reviewer') {
            // Lepas relasi series dari artikel
            $db->prepare("UPDATE articles SET series_id = NULL WHERE series_id = ?")->execute([$delId]);
            $db->prepare("DELETE FROM series WHERE id = ?")->execute([$delId]);
            header("Location: /studio/?tab=series&msg=" . urlencode("Series berhasil dihapus (artikel tetap tersimpan)."));
            exit();
        } else {
            $err = "Akses ditolak.";
        }
    }

    // Backup Data Download (JSON Export)
    if (isset($_GET['action']) && $_GET['action'] === 'download_backup') {
        if (($currentUser['role'] ?? '') === 'admin') {
            try {
                @ini_set('memory_limit', '512M');
                @set_time_limit(300);
                $backupData = [
                    'site' => 'Good News Nusantara & Gents Studio',
                    'exported_at' => date('Y-m-d H:i:s'),
                    'version' => '2.1'
                ];

                $allTables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                foreach ($allTables as $tbl) {
                    try {
                        if ($tbl === 'visits') {
                            $backupData[$tbl] = $db->query("SELECT * FROM `visits` ORDER BY created_at DESC LIMIT 50000")->fetchAll(PDO::FETCH_ASSOC);
                        } else {
                            $backupData[$tbl] = $db->query("SELECT * FROM `$tbl`")->fetchAll(PDO::FETCH_ASSOC);
                        }
                    } catch (Exception $eTbl) {
                        $backupData[$tbl] = [];
                    }
                }

                // Sertakan seluruh tabel database keuangan terpisah (gentsPay) secara dinamis
                try {
                    require_once __DIR__ . '/../api/finance_config.php';
                    $fdb = getFinanceDBConnection();
                    $fTables = $fdb->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                    $backupData['gentspay'] = [];
                    foreach ($fTables as $ftbl) {
                        try {
                            $backupData['gentspay'][$ftbl] = $fdb->query("SELECT * FROM `$ftbl`")->fetchAll(PDO::FETCH_ASSOC);
                        } catch (Exception $eFt) {
                            $backupData['gentspay'][$ftbl] = [];
                        }
                    }
                } catch (Exception $eGp) {}

                $filename = 'gnn-backup-' . date('Ymd-His') . '.json';
                $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
                if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
                $jsonOut = json_encode($backupData, $flags);

                header('Content-Type: application/json; charset=UTF-8');
                header('Content-Disposition: attachment; filename="' . $filename . '"');
                header('Pragma: no-cache');
                header('Expires: 0');
                echo $jsonOut;
                exit();
            } catch (Exception $e) {
                $err = "Gagal membuat berkas cadangan: " . $e->getMessage();
            }
        } else {
            $err = "Hanya Administrator yang berhak mengunduh cadangan data.";
        }
    }

    // Restore Data Upload (JSON Import)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'restore_data') {
        if (($currentUser['role'] ?? '') === 'admin') {
            if (isset($_FILES['backup_file']) && $_FILES['backup_file']['error'] === UPLOAD_ERR_OK) {
                $uploadedContent = file_get_contents($_FILES['backup_file']['tmp_name']);
                $backup = json_decode($uploadedContent, true);

                if ($backup && is_array($backup) && (isset($backup['articles']) || isset($backup['site']))) {
                    try {
                        $mode = $_POST['restore_mode'] ?? 'merge'; // 'merge' or 'replace'
                        $importedCounts = [];

                        // 1. Articles
                        if (!empty($backup['articles']) && is_array($backup['articles'])) {
                            if ($mode === 'replace') {
                                $db->exec("DELETE FROM articles");
                            }
                            $stmtArt = $db->prepare("REPLACE INTO articles (id, category, sub_category, title, content, image, caption, breaking, featured, popular_rank, bullets, date, time_ago, author, author_email, editor, location, likes, views, keywords, image_credit, is_photo_gallery, photo_count, video_duration, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                            $count = 0;
                            foreach ($backup['articles'] as $row) {
                                if (empty($row['id']) || empty($row['title'])) continue;
                                $stmtArt->execute([
                                    $row['id'], $row['category'] ?? 'EKONOMI', $row['sub_category'] ?? '', $row['title'], $row['content'] ?? '',
                                    $row['image'] ?? '', $row['caption'] ?? '', $row['breaking'] ?? 0, $row['featured'] ?? 0, $row['popular_rank'] ?? 0,
                                    $row['bullets'] ?? '[]', $row['date'] ?? date('d M Y'), $row['time_ago'] ?? 'Baru saja', $row['author'] ?? 'Redaksi GNN',
                                    $row['author_email'] ?? '', $row['editor'] ?? 'Tim Redaksi GNN', $row['location'] ?? 'Good News Nusantara',
                                    $row['likes'] ?? 0, $row['views'] ?? 0, $row['keywords'] ?? '', $row['image_credit'] ?? '',
                                    $row['is_photo_gallery'] ?? 0, $row['photo_count'] ?? 0, $row['video_duration'] ?? '',
                                    $row['status'] ?? 'publish', $row['created_at'] ?? date('Y-m-d H:i:s'), $row['updated_at'] ?? date('Y-m-d H:i:s')
                                ]);
                                $count++;
                            }
                            $importedCounts[] = "$count artikel";
                        }

                        // 2. Videos
                        if (!empty($backup['videos']) && is_array($backup['videos'])) {
                            if ($mode === 'replace') {
                                $db->exec("DELETE FROM videos");
                            }
                            $stmtVid = $db->prepare("REPLACE INTO videos (id, title, youtube_url, youtube_id, description, category, sub_category, author, author_email, date, duration, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                            $count = 0;
                            foreach ($backup['videos'] as $row) {
                                if (empty($row['id']) || empty($row['title'])) continue;
                                $stmtVid->execute([
                                    $row['id'], $row['title'], $row['youtube_url'] ?? '', $row['youtube_id'] ?? '',
                                    $row['description'] ?? '', $row['category'] ?? 'EKONOMI', $row['sub_category'] ?? 'Ekonomi',
                                    $row['author'] ?? 'Tim Studio GNN', $row['author_email'] ?? '', $row['date'] ?? date('d M Y'),
                                    $row['duration'] ?? '03:45', $row['created_at'] ?? date('Y-m-d H:i:s')
                                ]);
                                $count++;
                            }
                            $importedCounts[] = "$count video";
                        }

                        // 3. Gallery
                        if (!empty($backup['gallery']) && is_array($backup['gallery'])) {
                            if ($mode === 'replace') {
                                $db->exec("DELETE FROM gallery");
                            }
                            $stmtGal = $db->prepare("REPLACE INTO gallery (id, title, image_url, file_size_kb, caption, author, author_email, date, used_count, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                            $count = 0;
                            foreach ($backup['gallery'] as $row) {
                                if (empty($row['id']) || empty($row['image_url'])) continue;
                                $stmtGal->execute([
                                    $row['id'], $row['title'] ?? 'Dokumentasi', $row['image_url'],
                                    $row['file_size_kb'] ?? 0, $row['caption'] ?? '', $row['author'] ?? 'Redaksi',
                                    $row['author_email'] ?? '', $row['date'] ?? date('d M Y'),
                                    $row['used_count'] ?? 0, $row['created_at'] ?? date('Y-m-d H:i:s')
                                ]);
                                $count++;
                            }
                            $importedCounts[] = "$count foto galeri";
                        }

                        // 4. Users
                        if (!empty($backup['users']) && is_array($backup['users'])) {
                            $stmtUsr = $db->prepare("INSERT INTO users (id, username, email, name, role, password, avatar, bio, about, whatsapp, gender, birth_date, country, province, city, address, instagram, twitter, linkedin, website, cover_image, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE name=VALUES(name), role=VALUES(role), whatsapp=VALUES(whatsapp), bio=VALUES(bio), avatar=VALUES(avatar), cover_image=VALUES(cover_image)");
                            $count = 0;
                            foreach ($backup['users'] as $row) {
                                if (empty($row['id']) || empty($row['email'])) continue;
                                $stmtUsr->execute([
                                    $row['id'], $row['username'] ?? explode('@', $row['email'])[0],
                                    $row['email'], $row['name'] ?? 'Penulis GNN', $row['role'] ?? 'sahabat',
                                    $row['password'] ?? null, $row['avatar'] ?? '', $row['bio'] ?? '',
                                    $row['about'] ?? '', $row['whatsapp'] ?? '', $row['gender'] ?? 'Laki-laki',
                                    $row['birth_date'] ?? '', $row['country'] ?? 'Indonesia', $row['province'] ?? '',
                                    $row['city'] ?? '', $row['address'] ?? '', $row['instagram'] ?? '',
                                    $row['twitter'] ?? '', $row['linkedin'] ?? '', $row['website'] ?? '',
                                    $row['cover_image'] ?? '', $row['status'] ?? 'active', $row['created_at'] ?? date('Y-m-d H:i:s')
                                ]);
                                $count++;
                            }
                            $importedCounts[] = "$count pengguna";

                        // 5. Analytics Visits Restore
                        if (!empty($backup['visits']) && is_array($backup['visits'])) {
                            if ($mode === 'replace') {
                                $db->exec("DELETE FROM visits");
                            }
                            $stmtVis = $db->prepare("INSERT INTO visits (ip_address, country_code, country_name, page_path, article_id, article_title, device, user_agent, referrer, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                            $countVis = 0;
                            foreach ($backup['visits'] as $vRow) {
                                if (empty($vRow['ip_address'])) continue;
                                $stmtVis->execute([
                                    $vRow['ip_address'], $vRow['country_code'] ?? 'ID', $vRow['country_name'] ?? 'Indonesia',
                                    $vRow['page_path'] ?? '/', $vRow['article_id'] ?? null, $vRow['article_title'] ?? null,
                                    $vRow['device'] ?? 'desktop', $vRow['user_agent'] ?? '', $vRow['referrer'] ?? '',
                                    $vRow['created_at'] ?? date('Y-m-d H:i:s')
                                ]);
                                $countVis++;
                            }
                            $importedCounts[] = "$countVis catatan analitik kunjungan";
                        }
                        }

                        $msg = "Pemulihan data (Restore) berhasil! Data diproses: " . implode(', ', $importedCounts) . ".";
                    } catch (Exception $e) {
                        $err = "Gagal memulihkan database: " . $e->getMessage();
                    }
                } else {
                    $err = "Berkas cadangan tidak valid atau format JSON salah.";
                }
            } else {
                $err = "Silakan pilih berkas cadangan (.json) yang ingin dipulihkan.";
            }
        } else {
            $err = "Hanya Administrator yang berhak memulihkan data.";
        }
    }

    // Save Settings
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_settings') {
        $newClientId = trim($_POST['google_client_id'] ?? '');
        setSetting($db, 'google_client_id', $newClientId);
        $googleClientId = $newClientId;
        $msg = "Pengaturan Google Client ID berhasil disimpan!";
    }

    // Update User Role (Admin only)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_user_role') {
        if (($currentUser['role'] ?? '') === 'admin') {
            $targetUserId = trim($_POST['user_id'] ?? '');
            $newRole = trim($_POST['new_role'] ?? 'sahabat');
            if (in_array($newRole, ['admin', 'reviewer', 'sahabat']) && $targetUserId) {
                $stmtRole = $db->prepare("UPDATE users SET role = ? WHERE id = ?");
                $stmtRole->execute([$newRole, $targetUserId]);
                $msg = "Peran pengguna berhasil diubah menjadi " . strtoupper($newRole) . "!";
            }
        }
    }

    // Update User Verified Badge (Admin only)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_user_badge') {
        if (($currentUser['role'] ?? '') === 'admin') {
            $targetUserId = trim($_POST['user_id'] ?? '');
            $newBadge = strtolower(trim($_POST['new_badge'] ?? 'none'));
            if (in_array($newBadge, ['none', 'silver', 'gold', 'premium_blue', 'platinum_red']) && $targetUserId) {
                $stmtBadge = $db->prepare("UPDATE users SET verified_badge = ? WHERE id = ?");
                $stmtBadge->execute([$newBadge, $targetUserId]);
                $msg = "Lencana verifikasi pengguna berhasil diubah menjadi " . strtoupper(str_replace('_', ' ', $newBadge)) . "!";
            }
        }
    }

    // Update User Status: Aktif / Nonaktifkan / Blokir Akses (Admin only)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_user_status') {
        if (($currentUser['role'] ?? '') === 'admin') {
            $targetUserId = trim($_POST['user_id'] ?? '');
            $newStatus = strtolower(trim($_POST['new_status'] ?? 'active'));
            if (in_array($newStatus, ['active', 'inactive', 'blocked']) && $targetUserId) {
                $stmtCheck = $db->prepare("SELECT email FROM users WHERE id = ?");
                $stmtCheck->execute([$targetUserId]);
                $targetUser = $stmtCheck->fetch();
                $targetEmail = strtolower($targetUser['email'] ?? '');

                if ($targetUserId === ($currentUser['id'] ?? '')) {
                    $err = "Anda tidak dapat mengubah status akun Anda sendiri.";
                } elseif ($targetEmail === 'fadhilalanshor511@gmail.com' || $targetEmail === 'admin@gnn.my.id') {
                    $err = "Akun Administrator Utama tidak dapat dinonaktifkan atau diblokir.";
                } else {
                    $stmtStatus = $db->prepare("UPDATE users SET status = ? WHERE id = ?");
                    $stmtStatus->execute([$newStatus, $targetUserId]);
                    $labelStatus = [
                        'active' => 'diaktifkan kembali',
                        'inactive' => 'dinonaktifkan',
                        'blocked' => 'diblokir aksesnya'
                    ][$newStatus] ?? 'diperbarui';
                    $msg = "Status pengguna berhasil " . $labelStatus . "!";
                }
            }
        } else {
            $err = "Akses ditolak. Hanya Administrator yang dapat mengubah status pengguna.";
        }
    }

    // Reset User Password (Admin only)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'reset_user_password') {
        if (($currentUser['role'] ?? '') === 'admin') {
            $targetUserId = trim($_POST['user_id'] ?? '');
            $newPassword = trim($_POST['new_password'] ?? '');

            if (!$targetUserId || strlen($newPassword) < 6) {
                $err = "Kata sandi baru minimal harus 6 karakter.";
            } else {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmtReset = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                $stmtReset->execute([$hash, $targetUserId]);
                $msg = "Kata sandi pengguna berhasil direset!";
            }
        } else {
            $err = "Akses ditolak. Hanya Administrator yang dapat mereset kata sandi pengguna.";
        }
    }

    // Admin Update User Data (Admin only)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'admin_update_user') {
        if (($currentUser['role'] ?? '') === 'admin') {
            $targetUserId = trim($_POST['user_id'] ?? '');
            $name = trim($_POST['name'] ?? '');
            $username = strtolower(trim($_POST['username'] ?? ''));
            $email = strtolower(trim($_POST['email'] ?? ''));
            $role = trim($_POST['role'] ?? 'sahabat');
            $status = strtolower(trim($_POST['status'] ?? 'active'));
            $whatsapp = trim($_POST['whatsapp'] ?? '');

            if (!$targetUserId || !$name || !$username || !$email) {
                $err = "Nama, Username, dan Email wajib diisi.";
            } else {
                $stmtDup = $db->prepare("SELECT id FROM users WHERE (LOWER(email) = ? OR LOWER(username) = ?) AND id != ?");
                $stmtDup->execute([$email, $username, $targetUserId]);
                if ($stmtDup->fetch()) {
                    $err = "Email atau Username sudah digunakan pengguna lain.";
                } else {
                    if (($email === 'fadhilalanshor511@gmail.com' || $email === 'admin@gnn.my.id') && $role !== 'admin') {
                        $role = 'admin';
                    }
                    if (($email === 'fadhilalanshor511@gmail.com' || $email === 'admin@gnn.my.id') && $status !== 'active') {
                        $status = 'active';
                    }
                    $stmtUpd = $db->prepare("UPDATE users SET name = ?, username = ?, email = ?, role = ?, status = ?, whatsapp = ? WHERE id = ?");
                    $stmtUpd->execute([$name, $username, $email, $role, $status, $whatsapp, $targetUserId]);
                    $msg = "Data pengguna berhasil diperbarui!";
                }
            }
        } else {
            $err = "Akses ditolak. Hanya Administrator yang dapat mengubah data pengguna.";
        }
    }

    // Delete User (Administrator only)
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_user') {
        if ($currentUserRole === 'admin') {
            $targetUserId = trim($_POST['user_id'] ?? '');
            if (!$targetUserId) {
                $err = "ID Pengguna tidak valid.";
            } else {
                $stmtCheck = $db->prepare("SELECT email, username FROM users WHERE id = ?");
                $stmtCheck->execute([$targetUserId]);
                $targetUser = $stmtCheck->fetch();
                $targetEmail = strtolower($targetUser['email'] ?? '');
                $targetUsername = strtolower($targetUser['username'] ?? '');

                if ($targetUserId === ($currentUser['id'] ?? '')) {
                    $err = "Anda tidak dapat menghapus akun Anda sendiri.";
                } elseif ($targetEmail === 'fadhilalanshor511@gmail.com' || $targetEmail === 'admin@gnn.my.id' || $targetUsername === 'admin') {
                    $err = "Akun Administrator Utama tidak dapat dihapus.";
                } else {
                    $stmtDel = $db->prepare("DELETE FROM users WHERE id = ?");
                    $stmtDel->execute([$targetUserId]);
                    $msg = "Pengguna @" . htmlspecialchars($targetUser['username'] ?? '') . " berhasil dihapus secara permanen dari sistem.";
                }
            }
        } else {
            $err = "Akses ditolak. Hanya Administrator yang dapat menghapus pengguna.";
        }
    }
}

// Data Queries
$articles = [];
$videos = [];
$gallery = [];
$users = [];
$editArticle = null;
$totalArticlesCount = 0;

if ($currentUser) {
    // 1. Hitung total artikel & filter daftar sesuai Peran (Role)
    $artSql = "SELECT * FROM articles WHERE 1=1";
    $artParams = [];

    if ($currentUserRole === 'sahabat') {
        // Sahabat: hanya melihat artikel karyanya sendiri
        $artSql .= " AND (LOWER(author_email) = ? OR author = ?)";
        $artParams[] = strtolower($currentUser['email']);
        $artParams[] = $currentUser['name'];

        $stmtCnt = $db->prepare("SELECT COUNT(*) FROM articles WHERE LOWER(author_email) = ? OR author = ?");
        $stmtCnt->execute([strtolower($currentUser['email']), $currentUser['name']]);
        $totalArticlesCount = (int)$stmtCnt->fetchColumn();
    } elseif ($currentUserRole === 'reviewer') {
        // Reviewer: melihat artikel karyanya sendiri + artikel dari para Sahabat penulis
        $artSql .= " AND (LOWER(author_email) = ? OR author = ? OR author_email IN (SELECT email FROM users WHERE role = 'sahabat') OR author_email IS NULL OR author_email = '')";
        $artParams[] = strtolower($currentUser['email']);
        $artParams[] = $currentUser['name'];

        $stmtCnt = $db->prepare("SELECT COUNT(*) FROM articles WHERE LOWER(author_email) = ? OR author = ? OR author_email IN (SELECT email FROM users WHERE role = 'sahabat') OR author_email IS NULL OR author_email = ''");
        $stmtCnt->execute([strtolower($currentUser['email']), $currentUser['name']]);
        $totalArticlesCount = (int)$stmtCnt->fetchColumn();
    } else {
        // Administrator: Full akses melihat seluruh artikel
        $totalArticlesCount = (int)$db->query("SELECT COUNT(*) FROM articles")->fetchColumn();
    }

    if ($filterStatus && $filterStatus !== 'all') {
        $artSql .= " AND status = ?";
        $artParams[] = $filterStatus;
    }

    if ($filterCategory && $filterCategory !== 'all') {
        $artSql .= " AND LOWER(category) = LOWER(?)";
        $artParams[] = $filterCategory;
    }

    if ($searchQuery) {
        $artSql .= " AND (title LIKE ? OR content LIKE ? OR author LIKE ? OR category LIKE ?)";
        $like = "%$searchQuery%";
        $artParams[] = $like;
        $artParams[] = $like;
        $artParams[] = $like;
        $artParams[] = $like;
    }

    // Hitung total hasil filter untuk pagination (10 artikel/halaman)
    $stmtCountFiltered = $db->prepare("SELECT COUNT(*) FROM articles WHERE 1=1" . substr($artSql, strlen("SELECT * FROM articles WHERE 1=1")));
    $stmtCountFiltered->execute($artParams);
    $artTotalFiltered = (int)$stmtCountFiltered->fetchColumn();

    $artTotalPages = max(1, (int)ceil($artTotalFiltered / $artPerPage));
    if ($artPage > $artTotalPages) {
        $artPage = $artTotalPages;
    }
    $artOffset = ($artPage - 1) * $artPerPage;

    $artSql .= " ORDER BY created_at DESC LIMIT $artPerPage OFFSET $artOffset";
    $stmtArt = $db->prepare($artSql);
    $stmtArt->execute($artParams);
    $articles = $stmtArt->fetchAll();

    if ($currentUserRole === 'admin') {
        if ($tab === 'videos' && $searchQuery) {
            $stmtVid = $db->prepare("SELECT * FROM videos WHERE title LIKE ? OR description LIKE ? OR category LIKE ? ORDER BY created_at DESC");
            $stmtVid->execute(["%$searchQuery%", "%$searchQuery%", "%$searchQuery%"]);
            $videos = $stmtVid->fetchAll();
        } else {
            $videos = $db->query("SELECT * FROM videos ORDER BY created_at DESC")->fetchAll();
        }

        if ($tab === 'gallery' && $searchQuery) {
            $stmtGal = $db->prepare("SELECT * FROM gallery WHERE title LIKE ? OR caption LIKE ? OR author LIKE ? ORDER BY created_at DESC");
            $stmtGal->execute(["%$searchQuery%", "%$searchQuery%", "%$searchQuery%"]);
            $gallery = $stmtGal->fetchAll();
        } else {
            $gallery = $db->query("SELECT * FROM gallery ORDER BY created_at DESC")->fetchAll();
        }

        // Query Dinamis Pengguna dengan Fitur Search, Filter Status/Role/Verif, Sorting, & Pagination
        $uWhere = ["1=1"];
        $uParams = [];

        if ($userSearch !== '') {
            $uWhere[] = "(name LIKE ? OR username LIKE ? OR email LIKE ? OR whatsapp LIKE ? OR city LIKE ? OR province LIKE ?)";
            $uLike = "%$userSearch%";
            $uParams = array_merge($uParams, [$uLike, $uLike, $uLike, $uLike, $uLike, $uLike]);
        }

        if ($userFilterVerif === 'verified') {
            $uWhere[] = "(verified_badge IS NOT NULL AND verified_badge != '')";
        } elseif ($userFilterVerif === 'unverified') {
            $uWhere[] = "(verified_badge IS NULL OR verified_badge = '')";
        }

        if ($userFilterRole !== 'all' && in_array($userFilterRole, ['admin', 'reviewer', 'sahabat'])) {
            $uWhere[] = "role = ?";
            $uParams[] = $userFilterRole;
        }

        if ($userFilterStatus !== 'all' && in_array($userFilterStatus, ['active', 'inactive', 'blocked'])) {
            $uWhere[] = "status = ?";
            $uParams[] = $userFilterStatus;
        }

        $uOrderBy = "created_at DESC";
        if ($userSort === 'oldest') {
            $uOrderBy = "created_at ASC";
        } elseif ($userSort === 'name_asc') {
            $uOrderBy = "name ASC";
        } elseif ($userSort === 'name_desc') {
            $uOrderBy = "name DESC";
        }

        $uWhereSql = implode(" AND ", $uWhere);
        
        // Hitung total data terfilter
        $stUCount = $db->prepare("SELECT COUNT(*) FROM users WHERE $uWhereSql");
        $stUCount->execute($uParams);
        $totalUsersFiltered = (int)$stUCount->fetchColumn();

        // Hitung total halaman & offset pagination
        $userTotalPages = max(1, (int)ceil($totalUsersFiltered / $userLimit));
        if ($userPage > $userTotalPages) {
            $userPage = $userTotalPages;
        }
        $userOffset = ($userPage - 1) * $userLimit;

        // Ambil data halaman saat ini
        $stUData = $db->prepare("SELECT * FROM users WHERE $uWhereSql ORDER BY $uOrderBy LIMIT $userLimit OFFSET $userOffset");
        $stUData->execute($uParams);
        $users = $stUData->fetchAll();
    } else {
        // Untuk penulis (Sahabat / Reviewer), ambil galeri foto agar bisa memilih foto cover saat menulis artikel
        try {
            $gallery = $db->query("SELECT * FROM gallery ORDER BY created_at DESC")->fetchAll();
        } catch (Exception $e) {
            $gallery = [];
        }
    }

    // Fetch Affiliates List
    $affiliates = [];
    try {
        if ($tab === 'affiliate' && $searchQuery) {
            $stmtAffQ = $db->prepare("SELECT * FROM affiliates WHERE title LIKE ? OR product_url LIKE ? OR category LIKE ? ORDER BY created_at DESC");
            $stmtAffQ->execute(["%$searchQuery%", "%$searchQuery%", "%$searchQuery%"]);
            $affiliates = $stmtAffQ->fetchAll();
        } else {
            $affiliates = $db->query("SELECT * FROM affiliates ORDER BY created_at DESC")->fetchAll();
        }
    } catch (Exception $e) {
        $affiliates = [];
    }

    if (isset($_GET['edit_art'])) {
        $stmtEdit = $db->prepare("SELECT * FROM articles WHERE id = ?");
        $stmtEdit->execute([$_GET['edit_art']]);
        $editArticle = $stmtEdit->fetch();
        if ($editArticle) {
            $canEdit = true;
            if ($currentUserRole === 'sahabat') {
                if (strtolower($editArticle['author_email']) !== strtolower($currentUser['email']) && $editArticle['author'] !== $currentUser['name']) {
                    $canEdit = false;
                }
            } elseif ($currentUserRole === 'reviewer') {
                $artAuthorEmail = strtolower($editArticle['author_email'] ?? '');
                $isOwn = ($artAuthorEmail === strtolower($currentUser['email']) || $editArticle['author'] === $currentUser['name']);
                if (!$isOwn) {
                    $stmtRoleChk = $db->prepare("SELECT role FROM users WHERE LOWER(email) = ?");
                    $stmtRoleChk->execute([$artAuthorEmail]);
                    $authorRole = $stmtRoleChk->fetchColumn();
                    if ($authorRole && $authorRole !== 'sahabat') {
                        $canEdit = false;
                    }
                }
            }

            if ($canEdit) {
                $tab = 'write';
                $editBullets = json_decode($editArticle['bullets'] ?: '[]', true);
                $editArticle['bullets_text'] = is_array($editBullets) ? implode("\n", $editBullets) : '';
                if (strcasecmp($editArticle['category'] ?? '', 'SEJARAH') === 0) {
                    $editArticle['category'] = 'Sosial';
                    if (empty($editArticle['sub_category'])) {
                        $editArticle['sub_category'] = 'Sejarah';
                    }
                }
                if (strcasecmp($editArticle['category'] ?? '', 'HUKUM') === 0 || strcasecmp($editArticle['category'] ?? '', 'POLITIK') === 0) {
                    $editArticle['category'] = 'Berita';
                    if (empty($editArticle['sub_category']) || !in_array($editArticle['sub_category'], ['Internasional', 'Nasional', 'Daerah'])) {
                        $editArticle['sub_category'] = 'Nasional';
                    }
                }
            } else {
                $editArticle = null;
                $err = "Anda tidak memiliki hak untuk mengedit artikel ini.";
                $tab = 'articles';
            }
        }
    }
}

// Kategori Resmi dari Navibar Header
$navbarCategories = [
    'Berita' => ['Internasional', 'Nasional', 'Daerah', 'Politik'],
    'Hukum' => ['Peradilan', 'Kebijakan', 'Aktivis', 'Kriminal', 'Investigasi'],
    'Ekobis' => ['Industri, Bisnis & UMKM', 'Keuangan', 'Perekonomian', 'Investasi', 'Ketenagakerjaan'],
    'Saintek' => ['Pendidikan', 'Teknologi', 'Riset & Sains', 'Inovasi', 'Antariksa'],
    'Lingkungan' => ['Konservasi', 'Iklim', 'Energi & EBT', 'Maritim', 'Kehutanan', 'Satwa & Biodiversitas', 'Bencana'],
    'Sosial' => ['Inspirasi', 'Kemanusiaan', 'Budaya & Tradisi', 'Sejarah', 'Seni & Sastra'],
    'Lifestyle' => ['Religi', 'Pariwisata', 'Olahraga', 'Kuliner', 'Film', 'Musik', 'Fiksi', 'Kesehatan', 'Entertainment']
];

$categoriesList = array_keys($navbarCategories);
?>
<!doctype html>
<html lang="id">
<?php
$studioHost = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? 'gents.my.id'));
$studioIsGnn = str_contains($studioHost, 'goodnewsnusantara.my.id');
$studioBrandName = $studioIsGnn ? 'Good News Nusantara' : 'gents';
$studioLogoLight = $studioIsGnn ? '/icon/Logow-removebg-preview.png' : '/logo_gents/logogents_bw.jpg';
$studioLogoDark  = $studioIsGnn ? '/icon/LogoH-removebg-preview.png' : '/logo_gents/logogents_bh.jpg';
?>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Studio Redaksi - <?= htmlspecialchars($studioBrandName) ?></title>
  <link rel="icon" type="image/jpeg" href="<?= htmlspecialchars(!$studioIsGnn ? '/logo_gents/logogents_bw.jpg' : '/icon/iconlogo.jpg') ?>" />
  <script>
    // Filter non-critical CDN notice
    (function(){
      var origWarn = console.warn;
      console.warn = function(...args) {
        if (args[0] && typeof args[0] === 'string' && args[0].indexOf('cdn.tailwindcss.com') !== -1) return;
        origWarn.apply(console, args);
      };
    })();

    // Global Utility: Kompres gambar ke format WebP/JPEG di bawah 60 KB dengan Canvas agar tetap jernih & tajam
    // Tersedia secara global untuk seluruh tab studio (Tulis Artikel, Kelola Series, dll)
    function compressImageToUnder60KB(fileOrDataUrl, maxKb = 60) {
      return new Promise((resolve, reject) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';

        img.onload = () => {
          let width = img.naturalWidth || img.width;
          let height = img.naturalHeight || img.height;

          // Batas resolusi maksimal lanskap artikel agar tetap proporsional
          const MAX_DIM = 1200;
          if (width > MAX_DIM || height > MAX_DIM) {
            if (width > height) {
              height = Math.round((height * MAX_DIM) / width);
              width = MAX_DIM;
            } else {
              width = Math.round((width * MAX_DIM) / height);
              height = MAX_DIM;
            }
          }

          const canvas = document.createElement('canvas');
          const ctx = canvas.getContext('2d');
          if (!ctx) {
            resolve({ dataUrl: typeof fileOrDataUrl === 'string' ? fileOrDataUrl : '', sizeKb: 60 });
            return;
          }

          ctx.imageSmoothingEnabled = true;
          ctx.imageSmoothingQuality = 'high';

          let currentWidth = width;
          let currentHeight = height;
          let quality = 0.88;
          let resultDataUrl = '';
          let currentSizeKb = Infinity;
          let attempts = 0;

          while (currentSizeKb > maxKb && attempts < 15) {
            attempts++;
            canvas.width = currentWidth;
            canvas.height = currentHeight;
            ctx.clearRect(0, 0, currentWidth, currentHeight);
            ctx.drawImage(img, 0, 0, currentWidth, currentHeight);

            // WebP didukung hampir seluruh browser modern dan menghasilkan kompresi sangat jernih
            resultDataUrl = canvas.toDataURL('image/jpeg', quality);
            if (!resultDataUrl.startsWith('data:image/jpeg')) {
              resultDataUrl = canvas.toDataURL('image/jpeg', quality);
            }

            currentSizeKb = Math.round((resultDataUrl.length * 0.75) / 1024);
            if (currentSizeKb <= maxKb) break;

            if (quality > 0.45) {
              quality -= 0.08;
            } else {
              currentWidth = Math.round(currentWidth * 0.88);
              currentHeight = Math.round(currentHeight * 0.88);
            }
          }

          resolve({
            dataUrl: resultDataUrl,
            sizeKb: currentSizeKb,
            width: currentWidth,
            height: currentHeight
          });
        };

        img.onerror = (err) => reject(err);

        if (fileOrDataUrl instanceof File) {
          const reader = new FileReader();
          reader.onload = (e) => { img.src = e.target.result; };
          reader.onerror = (err) => reject(err);
          reader.readAsDataURL(fileOrDataUrl);
        } else {
          img.src = fileOrDataUrl;
        }
      });
    }
  </script>
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,400;1,600;1,700;1,800&display=swap" rel="stylesheet">
  <?php if ($tab === 'settings' && $settingSection === 'analytics'): ?>
    <!-- jsVectorMap CSS & JS for Interactive World Map Analytics -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/jsvectormap@1.5.3/dist/css/jsvectormap.min.css" />
    <script src="https://cdn.jsdelivr.net/npm/jsvectormap@1.5.3/dist/js/jsvectormap.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/jsvectormap@1.5.3/dist/maps/world.js"></script>
  <?php endif; ?>
  <?php if (!empty($googleClientId)): ?>
    <script src="https://accounts.google.com/gsi/client" async defer></script>
  <?php endif; ?>
  <style>
    * { font-family: 'Plus Jakarta Sans', sans-serif !important; }
    body { font-family: 'Plus Jakarta Sans', sans-serif !important; }
    .font-serif { font-family: 'Plus Jakarta Sans', sans-serif !important; }
    .scrollbar-none::-webkit-scrollbar { display: none; }
    .scrollbar-none { -ms-overflow-style: none; scrollbar-width: none; }
    #editorContent a, .prose a {
      color: #CC0000 !important;
      text-decoration: underline !important;
      font-weight: 700 !important;
      cursor: pointer !important;
    }
    /* GNN Slider in Studio Editor */
    .gnn-article-slider {
      position: relative !important;
      max-width: 100% !important;
      margin: 1.5rem auto !important;
      user-select: none !important;
    }
    .gnn-article-slider,
    .gnn-article-slider * {
      box-sizing: border-box !important;
    }
    .gnn-article-slider > div {
      position: relative !important;
      width: 100% !important;
      overflow: hidden !important;
      border-radius: 1rem !important;
    }
    .gnn-slider-track {
      display: flex !important;
      flex-direction: row !important;
      flex-wrap: nowrap !important;
      width: 100% !important;
      transition: transform 0.35s cubic-bezier(0.25, 1, 0.5, 1) !important;
      margin: 0 !important;
      padding: 0 !important;
    }
    .gnn-slider-track.no-transition {
      transition: none !important;
    }
    .gnn-slide-item {
      flex: 0 0 100% !important;
      width: 100% !important;
      min-width: 100% !important;
      max-width: 100% !important;
      display: block !important;
      box-sizing: border-box !important;
      margin: 0 !important;
      padding: 0 !important;
      overflow: hidden !important;
    }
    .gnn-slide-item img {
      width: 100% !important;
      height: 100% !important;
      object-fit: cover !important;
      display: block !important;
      margin: 0 auto !important;
      pointer-events: none !important;
    }
    .prose .gnn-article-slider,
    .prose .gnn-slider-track,
    .prose .gnn-slide-item,
    .prose .gnn-slide-item img {
      margin-top: 0 !important;
      margin-bottom: 0 !important;
    }
    .gnn-article-slider button {
      z-index: 30 !important;
      cursor: pointer !important;
    }
    /* jsVectorMap Styling Customization */
    .jvm-tooltip {
      background-color: #18181b !important;
      color: #ffffff !important;
      font-family: 'Plus Jakarta Sans', sans-serif !important;
      font-size: 11px !important;
      font-weight: 700 !important;
      padding: 6px 10px !important;
      border-radius: 8px !important;
      border: 1px solid rgba(255,255,255,0.1) !important;
      box-shadow: 0 10px 25px -5px rgba(0,0,0,0.3) !important;
      z-index: 9999 !important;
    }
    .jvm-zoom-btn {
      background-color: #ffffff !important;
      color: #18181b !important;
      border: 1px solid #e4e4e7 !important;
      border-radius: 8px !important;
      box-shadow: 0 2px 5px rgba(0,0,0,0.05) !important;
    }
  </style>
</head>
<body class="bg-[#F8F9FA] text-zinc-900 antialiased min-h-screen">
  <!-- Loading Splash Screen dengan Ikon Gents -->
  <div id="gents-splash-screen" style="position:fixed;inset:0;z-index:99999;display:flex;flex-direction:column;align-items:center;justify-content:center;background:#ffffff;transition:opacity 0.35s ease;">
    <img src="/logo_gents/iconaplikasi%20dan%20favicon.png" alt="Gents" style="width:72px;height:72px;border-radius:18px;object-fit:cover;box-shadow:0 8px 24px rgba(0,0,0,0.08);margin-bottom:16px;" />
    <div style="width:110px;height:4px;background:#f4f4f5;border-radius:999px;overflow:hidden;">
      <div style="width:45%;height:100%;background:#CC0000;border-radius:999px;animation:gentsSplashBar 1s ease-in-out infinite;"></div>
    </div>
    <style>
      html.dark #gents-splash-screen { background: #09090b !important; }
      @keyframes gentsSplashBar { 0%{transform:translateX(-100%);} 100%{transform:translateX(260%);} }
    </style>
    <script>
      (function(){
        function hideSplash(){
          var el = document.getElementById('gents-splash-screen');
          if(!el) return;
          el.style.opacity = '0';
          el.style.pointerEvents = 'none';
          setTimeout(function(){ if(el && el.parentNode) el.parentNode.removeChild(el); }, 360);
        }
        if(document.readyState === 'complete') setTimeout(hideSplash, 150);
        else {
          window.addEventListener('DOMContentLoaded', function(){ setTimeout(hideSplash, 200); });
          window.addEventListener('load', hideSplash);
        }
        setTimeout(hideSplash, 2500);
      })();
    </script>
  </div>

  <?php if (!$currentUser): ?>
    <!-- STUDIO MODERN FULLSCREEN LOGIN VIEW -->
    <div class="fixed inset-0 w-full h-full min-h-[100dvh] overflow-y-auto lg:overflow-hidden flex flex-col lg:flex-row bg-[#FAFAFA] dark:bg-zinc-950 font-sans select-none">
      
      <!-- ============================================================== -->
      <!-- SISI KIRI: BRANDING & SILUET NUSANTARA (DESKTOP ONLY lg:flex)  -->
      <!-- Di HP/Mobile panel ini disembunyikan agar login langsung muncul-->
      <!-- ============================================================== -->
      <div class="hidden lg:flex relative lg:w-[46%] xl:w-[44%] shrink-0 bg-gradient-to-br from-[#A50000] via-[#CC0000] to-[#780000] text-white flex-col justify-between overflow-hidden p-10 xl:p-12 shadow-2xl z-10">
        
        <!-- Ambient Decorative Glows -->
        <?php if (!$studioIsGnn): ?>
          <!-- Desain Minimalis & Modern untuk gents.my.id -->
          <div class="absolute inset-0 bg-[#FFF5F5] pointer-events-none"></div>
          <div class="absolute -bottom-16 -left-16 w-72 h-72 bg-[#CC0000]/10 rounded-full blur-2xl pointer-events-none"></div>
          <div class="absolute -top-16 -right-16 w-64 h-64 bg-[#CC0000]/5 rounded-full blur-2xl pointer-events-none"></div>

          <div class="relative z-10 flex items-center justify-between gap-3">
            <a href="/" class="inline-block transform hover:scale-105 active:scale-95 transition duration-300" title="Kembali ke gents">
              <img src="/logo_gents/logogents_bw.jpg" alt="gents" class="h-9 w-auto object-contain">
            </a>
          </div>

          <div class="relative z-10 my-auto py-6">
            <h1 class="text-3xl xl:text-4xl font-black tracking-tight leading-[1.15] text-zinc-900">
              Lebih dekat dengan informasi,<br>
              <span class="text-[#CC0000]">lebih terhubung dengan komunitas.</span>
            </h1>
            <p class="text-sm text-zinc-600 leading-relaxed font-medium mt-4 max-w-md">
              Baca berita, diskusi, dan bergabung dalam komunitas favoritmu di Gents.
            </p>
          </div>
        <?php else: ?>
        <div class="absolute -top-24 -left-24 w-80 h-80 bg-white/15 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-24 -right-24 w-96 h-96 bg-black/35 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute inset-0 bg-[radial-gradient(rgba(255,255,255,0.08)_1px,transparent_1px)] [background-size:20px_20px] pointer-events-none"></div>

        <!-- Siluet Peta Indonesia (Vector Overlay) -->
        <div class="absolute inset-0 flex items-center justify-center pointer-events-none opacity-[0.18] transform scale-110 xl:scale-125 select-none">
          <svg viewBox="0 0 1000 420" class="w-full h-auto fill-white">
            <path d="M557.8,396.8 L548.8,397.3 L520.6,380.4 L540.4,375.6 L551.6,383.0 L559.1,390.3 L557.8,396.8 Z M636.9,394.4 L618.7,399.7 L616.2,396.8 L618.1,388.6 L627.2,373.9 L648.3,364.3 L650.4,369.1 L650.8,376.4 L636.9,394.4 Z M497.9,345.1 L505.5,351.5 L518.7,349.5 L524.0,359.8 L499.4,364.6 L484.6,367.9 L473.2,367.7 L480.5,353.8 L492.2,353.6 L497.9,345.1 Z M604.3,345.0 L601.2,358.4 L569.2,365.3 L540.9,362.3 L540.9,353.5 L557.8,348.5 L571.1,355.7 L585.3,353.9 L604.3,345.0 Z M300.5,313.3 L341.3,315.7 L345.9,305.7 L385.4,317.3 L393.2,333.0 L425.1,337.4 L451.2,351.7 L426.9,360.9 L403.5,351.2 L384.2,351.8 L362.2,350.1 L342.3,345.7 L317.6,336.5 L302.0,334.1 L293.1,337.1 L254.3,327.2 L250.7,316.8 L231.2,315.0 L245.8,292.0 L271.6,293.4 L288.8,302.8 L297.6,304.7 L300.5,313.3 Z M855.8,299.7 L844.9,316.1 L842.8,297.9 L846.6,289.2 L851.1,281.1 L855.9,288.1 L855.8,299.7 Z M696.8,233.1 L688.8,241.2 L674.1,236.7 L670.0,226.3 L691.5,225.2 L696.8,233.1 Z M765.3,224.3 L773.1,242.8 L755.1,232.8 L737.3,230.8 L725.3,232.4 L710.6,231.6 L715.7,218.3 L741.9,217.3 L765.3,224.3 Z M843.5,177.5 L849.4,216.5 L871.4,230.9 L889.2,205.3 L913.6,190.8 L932.5,190.8 L950.7,199.2 L966.5,207.8 L989.4,212.4 L989.7,291.1 L990.1,369.7 L971.1,349.9 L949.5,345.1 L944.3,352.0 L917.3,352.7 L926.4,333.1 L939.8,326.4 L934.2,300.1 L924.0,279.8 L882.7,259.4 L865.2,257.4 L833.3,235.1 L827.0,246.8 L818.8,248.9 L814.0,240.1 L813.9,229.6 L797.7,217.7 L820.6,209.0 L835.7,209.5 L834.0,203.1 L802.8,203.1 L794.4,188.7 L775.4,184.2 L766.4,172.3 L795.1,166.4 L806.0,158.6 L840.1,168.5 L843.5,177.5 Z M654.1,115.4 L637.0,139.3 L621.0,144.0 L600.5,139.2 L565.0,140.5 L546.4,143.9 L543.4,162.2 L562.5,183.7 L574.0,172.7 L613.6,164.5 L611.9,175.6 L602.6,172.1 L593.4,186.3 L574.6,195.6 L594.8,226.6 L590.9,234.9 L610.0,262.7 L609.8,278.6 L598.5,285.7 L590.1,277.2 L600.4,257.4 L579.5,266.8 L574.2,260.1 L577.0,250.8 L561.7,236.6 L563.2,213.1 L549.1,220.4 L550.9,248.6 L551.7,283.1 L538.2,286.6 L529.1,279.5 L535.2,257.3 L531.9,234.0 L522.9,233.8 L516.3,217.3 L525.1,201.5 L528.2,182.3 L538.9,145.9 L543.3,136.0 L561.4,118.1 L578.0,125.2 L604.8,128.5 L629.3,127.5 L650.3,110.0 L654.1,115.4 Z M727.4,122.3 L726.3,143.4 L715.3,141.1 L712.1,155.7 L720.9,168.5 L714.9,171.4 L706.3,156.1 L700.0,125.2 L704.3,105.9 L711.3,97.2 L712.9,110.3 L725.4,112.5 L727.4,122.3 Z M497.4,105.5 L521.2,127.9 L496.0,130.7 L488.9,147.2 L489.8,169.1 L469.4,185.6 L468.8,209.6 L460.6,246.5 L457.5,237.9 L433.3,248.8 L424.9,234.0 L409.7,232.7 L399.1,224.9 L373.8,233.6 L366.0,221.9 L352.1,223.3 L334.5,220.5 L331.3,188.1 L320.7,181.4 L310.5,160.7 L307.5,139.6 L310.0,117.3 L322.6,101.2 L326.2,117.4 L340.7,131.0 L354.4,126.1 L368.0,127.8 L380.4,115.6 L390.6,113.5 L410.8,120.3 L428.1,115.1 L439.0,81.6 L447.2,73.2 L454.6,45.7 L479.0,45.7 L497.5,49.8 L485.4,71.6 L501.0,94.4 L497.4,105.5 Z M240.8,290.9 L217.2,291.4 L199.3,271.2 L172.0,251.5 L162.9,236.9 L146.8,217.2 L136.2,199.1 L120.0,165.4 L101.4,145.2 L95.1,124.5 L87.3,105.6 L68.1,90.4 L57.0,69.8 L40.9,56.3 L18.7,29.7 L16.9,17.4 L30.6,18.4 L63.5,23.0 L82.3,46.6 L98.8,63.0 L110.5,73.0 L130.7,99.0 L152.3,99.4 L170.2,115.9 L182.5,136.1 L198.7,147.1 L190.2,166.8 L202.4,175.2 L210.0,175.8 L213.6,192.7 L221.0,206.1 L236.6,208.3 L247.0,223.6 L241.6,253.6 L240.8,290.9 Z" />
          </svg>
        </div>

        <!-- Top Header: Logo Brand & Status Badge -->
        <div class="relative z-10 flex items-center justify-between gap-3">
          <a href="/" class="inline-block transform hover:scale-105 active:scale-95 transition duration-300" title="Kembali ke Beranda <?= htmlspecialchars($studioBrandName) ?>">
            <div class="px-4 py-2 bg-white/95 backdrop-blur-md rounded-2xl shadow-lg shadow-black/15 border border-white/60 inline-flex items-center">
              <img src="<?= htmlspecialchars($studioLogoLight) ?>" alt="<?= htmlspecialchars($studioBrandName) ?>" class="h-8 w-auto" onerror="this.onerror=null; this.src='/Logow-removebg-preview.png';">
            </div>
          </a>
          <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-black/25 backdrop-blur-md border border-white/20 text-white shadow-xs">
            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
            Studio v2.4
          </span>
        </div>

        <!-- Content Area: Hero Title & Slogan -->
        <div class="relative z-10 my-auto py-4">
          <div class="inline-flex items-center gap-2 px-3 py-1 rounded-xl bg-white/15 backdrop-blur-xs text-[11px] font-black uppercase tracking-[0.2em] text-red-100 mb-3">
            <svg class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
            Ruang Kerja Redaksi
          </div>
          <h1 class="text-3xl xl:text-4xl font-black tracking-tight leading-tight text-white drop-shadow-xs">
            Kabar Baik Dari Seluruh Nusantara.
          </h1>
          <p class="text-xs sm:text-sm text-white/90 leading-relaxed font-medium mt-3 max-w-lg">
            Platform kurasi, penulisan berita, dan manajemen multimedia untuk menyuarakan optimisme dan inovasi Indonesia.
          </p>

          <!-- Interactive Stat Card Overlay -->
          <div class="mt-6 p-4 rounded-2xl bg-black/25 backdrop-blur-md border border-white/20 shadow-inner max-w-md">
            <div class="flex items-center gap-3">
              <div class="w-10 h-10 rounded-xl bg-white/20 flex items-center justify-center shrink-0 shadow-xs">
                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
              </div>
              <div class="min-w-0">
                <div class="text-xs font-black uppercase tracking-wider text-white flex items-center gap-1.5">
                  <span>38 Provinsi</span>
                  <span class="text-red-300">•</span>
                  <span>500+ Kontributor</span>
                </div>
                <div class="text-[11px] text-white/80 truncate mt-0.5 font-medium">Sabang sampai Merauke, Miangas hingga Rote</div>
              </div>
            </div>
          </div>
        </div>
        <?php endif; ?>

        <!-- Bottom Footer (Desktop) -->
        <div class="relative z-10 pt-4 border-t border-white/20 flex items-center justify-between text-xs text-white/85 font-semibold">
          <span>© <?= date('Y') ?> <?= htmlspecialchars($studioBrandName) ?></span>
          <a href="/" class="hover:text-white transition inline-flex items-center gap-1.5 hover:underline group">
            <span>Kunjungi Portal Utama</span>
            <svg class="w-3.5 h-3.5 transform group-hover:translate-x-0.5 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
          </a>
        </div>
      </div>

      <!-- ============================================================== -->
      <!-- SISI KANAN / MOBILE FULL: FORM LOGIN BERSIH & MODERN          -->
      <!-- Di HP: Dilengkapi ornamen merah Nusantara, glowing ambient & kartu login modern -->
      <!-- ============================================================== -->
      <div class="w-full lg:w-[54%] xl:w-[56%] flex-1 flex flex-col justify-between px-4 py-5 sm:px-8 sm:py-8 lg:px-12 xl:px-16 bg-gradient-to-b from-red-50/70 via-[#FAFAFA] to-rose-50/50 dark:from-zinc-950 dark:via-zinc-950 dark:to-red-950/20 overflow-y-auto min-h-[100dvh] relative">
        
        <!-- Ornamen Visual Merah untuk HP & Tablet (Ambient Background Glow & Siluet Aksen) -->
        <div class="absolute top-0 right-0 w-64 h-64 bg-red-600/10 dark:bg-red-600/15 rounded-full blur-3xl pointer-events-none lg:hidden"></div>
        <div class="absolute bottom-10 -left-16 w-56 h-56 bg-rose-500/10 dark:bg-rose-500/15 rounded-full blur-2xl pointer-events-none lg:hidden"></div>
        <!-- Subtle Pattern Accent -->
        <div class="absolute inset-0 bg-[radial-gradient(#CC0000_0.75px,transparent_0.75px)] [background-size:24px_24px] opacity-[0.035] dark:opacity-[0.06] pointer-events-none lg:hidden"></div>

        <!-- Mobile Top Header (Tampil di Layar HP/Tablet Saja) -->
        <div class="relative z-10 lg:hidden flex items-center justify-between pb-3.5 mb-2 border-b border-red-100/80 dark:border-zinc-800">
          <a href="/" class="inline-flex items-center gap-2" title="Kembali ke Beranda">
            <div class="px-2.5 py-1 bg-white/90 dark:bg-zinc-900/90 backdrop-blur-md rounded-xl shadow-xs border border-red-100 dark:border-zinc-800 flex items-center">
              <img src="<?= htmlspecialchars($studioLogoLight) ?>" alt="<?= htmlspecialchars($studioBrandName) ?>" class="h-6 w-auto dark:hidden" onerror="this.onerror=null; this.src='/Logow-removebg-preview.png';">
              <img src="<?= htmlspecialchars($studioLogoDark) ?>" alt="<?= htmlspecialchars($studioBrandName) ?>" class="h-6 w-auto hidden dark:block" onerror="this.onerror=null; this.src='/LogoH-removebg-preview.png';">
            </div>
          </a>
          <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[9px] font-black uppercase tracking-wider bg-red-100 text-[#CC0000] dark:bg-red-950/80 dark:text-red-400 border border-red-200/80 dark:border-red-900/60 shadow-2xs">
              <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
              Studio v2.4
            </span>
            <a href="/" class="p-2 rounded-xl bg-white/80 dark:bg-zinc-900/80 border border-zinc-200/60 dark:border-zinc-800 text-zinc-600 dark:text-zinc-300 hover:text-[#CC0000] transition shadow-2xs" title="Beranda">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
            </a>
          </div>
        </div>

        <div class="relative z-10 w-full max-w-sm mx-auto my-auto py-2 sm:py-4">
          <?php $isGentsHost = (strpos(strtolower($_SERVER['HTTP_HOST'] ?? ''), 'gents.my.id') !== false); ?>
          
          <!-- Ornamen Mini Card (Khusus HP/Tablet) -->
          <div class="lg:hidden mb-4 p-3.5 rounded-2xl bg-gradient-to-r from-[#CC0000] to-[#990000] text-white shadow-md shadow-red-950/20 relative overflow-hidden">
            <!-- Subtle wave inside mini card -->
            <div class="absolute -right-4 -bottom-6 w-24 h-24 bg-white/10 rounded-full blur-xl pointer-events-none"></div>
            <div class="relative z-10 flex items-center justify-between">
              <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-white/20 backdrop-blur-xs flex items-center justify-center shrink-0">
                  <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z"/></svg>
                </div>
                <div>
                  <p class="text-[10px] font-black uppercase tracking-wider text-red-200"><?= $isGentsHost ? 'gents. Studio' : 'Ruang Redaksi GNN' ?></p>
                  <p class="text-xs font-bold text-white"><?= $isGentsHost ? 'gents adalah social-news platform' : 'Kabar Baik Dari Seluruh Nusantara' ?></p>
                </div>
              </div>
              <span class="text-[10px] font-bold text-red-100 bg-black/20 px-2 py-0.5 rounded-full border border-white/15"><?= $isGentsHost ? 'ID' : '38 Prov' ?></span>
            </div>
          </div>

          <?php if (!$isGentsHost): ?>
          <!-- Header Greeting Section -->
          <div class="mb-4 sm:mb-5">
            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-red-100/90 text-[#CC0000] dark:bg-red-950/70 dark:text-red-400 border border-red-200/80 dark:border-red-900/50 mb-1.5">
              <span class="w-1.5 h-1.5 rounded-full bg-[#CC0000] dark:bg-red-400"></span>
              Autentikasi Redaksi
            </div>
            <h2 class="text-2xl sm:text-3xl font-black text-zinc-900 dark:text-white tracking-tight">
              Masuk ke Studio
            </h2>
            <p class="text-xs sm:text-[13px] text-zinc-500 dark:text-zinc-400 mt-1 leading-snug">
              Kelola berita, rubrik opini, dan multimedia Good News Nusantara.
            </p>
          </div>
          <?php endif; ?>

          <?php if ($err): ?>
            <div class="bg-red-50 dark:bg-red-950/50 text-red-700 dark:text-red-300 p-3 rounded-2xl text-xs font-semibold mb-4 border border-red-200 dark:border-red-900 flex items-center gap-2.5 shadow-xs animate-shake">
              <svg class="w-4 h-4 text-red-600 dark:text-red-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
              <span class="leading-tight"><?= htmlspecialchars($err) ?></span>
            </div>
          <?php endif; ?>

          <!-- Traditional Credentials Form -->
          <form method="POST" action="" class="space-y-3.5 mb-4">
            <input type="hidden" name="action" value="login">
            <!-- Honeypot trap against automated brute-force bots -->
            <div style="display:none !important; position:absolute; left:-9999px;">
              <input type="text" name="user_fax_check" tabindex="-1" autocomplete="off">
            </div>

            <div>
              <label class="block text-[11px] font-extrabold text-zinc-700 dark:text-zinc-300 uppercase tracking-wider mb-1.5">
                Username atau Email
              </label>
              <div class="relative flex items-center">
                <span class="absolute left-3.5 text-zinc-400 dark:text-zinc-500 pointer-events-none">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.207"/></svg>
                </span>
                <input type="text" name="identifier" required placeholder="admin atau nama@email.com" class="w-full pl-10 pr-4 py-2.5 sm:py-3 text-xs sm:text-sm bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl focus:border-[#CC0000] dark:focus:border-red-500 focus:ring-4 focus:ring-red-500/10 outline-none transition font-medium text-zinc-900 dark:text-white shadow-2xs">
              </div>
            </div>

            <div>
              <div class="flex items-center justify-between mb-1.5">
                <label class="block text-[11px] font-extrabold text-zinc-700 dark:text-zinc-300 uppercase tracking-wider">
                  Kata Sandi
                </label>
              </div>
              <div class="relative flex items-center">
                <span class="absolute left-3.5 text-zinc-400 dark:text-zinc-500 pointer-events-none">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                </span>
                <input type="password" name="password" id="loginPasswordInput" required placeholder="••••••••" class="w-full pl-10 pr-11 py-2.5 sm:py-3 text-xs sm:text-sm bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl focus:border-[#CC0000] dark:focus:border-red-500 focus:ring-4 focus:ring-red-500/10 outline-none transition font-medium text-zinc-900 dark:text-white shadow-2xs">
                <button type="button" onclick="togglePasswordVisibility('loginPasswordInput', this)" class="absolute right-3 text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200 transition p-1 cursor-pointer">
                  <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                </button>
              </div>
            </div>

            <button type="submit" class="w-full py-3 bg-[#CC0000] hover:bg-red-700 active:scale-[0.99] text-white font-extrabold text-xs sm:text-sm rounded-2xl transition shadow-lg shadow-red-600/25 uppercase tracking-wider flex items-center justify-center gap-2 cursor-pointer mt-2">
              <span>Masuk ke Studio</span>
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </button>
          </form>

          <!-- Divider -->
          <div class="relative flex py-2 items-center mb-3">
            <div class="grow border-t border-zinc-200 dark:border-zinc-800"></div>
            <span class="shrink mx-3 text-[11px] font-bold text-zinc-400 dark:text-zinc-500 uppercase tracking-wider">atau opsi lain</span>
            <div class="grow border-t border-zinc-200 dark:border-zinc-800"></div>
          </div>

          <?php if (!empty($googleClientId)): ?>
            <!-- Google One-Tap Setup (In-App Popup & APK WebView Support) -->
            <div id="g_id_onload"
                 data-client_id="<?= htmlspecialchars($googleClientId) ?>"
                 data-callback="handleGoogleLogin"
                 data-ux_mode="popup"
                 data-itp_support="true"
                 data-auto_prompt="true">
            </div>
            <script>
              // Bridge untuk APK / Android WebView agar bisa login Google langsung tanpa keluar ke Chrome
              window.handleGoogleNativeToken = function(idToken) {
                if (idToken && typeof handleGoogleLogin === 'function') {
                  handleGoogleLogin({ credential: idToken });
                }
              };
              document.addEventListener('DOMContentLoaded', function() {
                if (window.AndroidGoogleAuth) {
                  var officialBtn = document.getElementById('googleOfficialBtn');
                  if (officialBtn) officialBtn.style.display = 'none';
                  var origTrigger = window.triggerGoogleSignIn;
                  window.triggerGoogleSignIn = function() {
                    if (window.AndroidGoogleAuth && typeof window.AndroidGoogleAuth.signIn === 'function') {
                      window.AndroidGoogleAuth.signIn();
                      return;
                    }
                    if (typeof origTrigger === 'function') origTrigger();
                  };
                }
              });
            </script>
          <?php endif; ?>

          <!-- Google Sign-In Container -->
          <div class="space-y-2">
            <div id="googleOfficialBtn" class="flex justify-center w-full min-h-[40px]"></div>

            <button type="button" id="googleSignInBtn" onclick="triggerGoogleSignIn()" class="w-full py-2.5 px-4 bg-white dark:bg-zinc-900 hover:bg-zinc-50 dark:hover:bg-zinc-850 text-zinc-700 dark:text-zinc-200 font-bold text-xs sm:text-sm rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-xs hover:border-zinc-300 dark:hover:border-zinc-700 transition flex items-center justify-center gap-3 cursor-pointer group active:scale-[0.99]">
              <svg class="w-4 h-4 shrink-0 transition group-hover:scale-110" viewBox="0 0 24 24">
                <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
              </svg>
              <span>Lanjutkan dengan Akun Google</span>
            </button>
          </div>

          <!-- Hidden Form for Google Token Submit -->
          <form id="googleForm" method="POST" action="" style="display:none;">
            <input type="hidden" name="action" value="google_login">
            <input type="hidden" name="credential" id="googleCredential">
            <input type="hidden" name="google_email" id="googleEmail">
            <input type="hidden" name="google_name" id="googleName">
            <input type="hidden" name="google_avatar" id="googleAvatar">
          </form>

          <!-- Opsi Mendaftar Sebagai Sahabat Penulis Pers -->
          <div class="mt-5 pt-4 border-t border-zinc-200/80 dark:border-zinc-800 text-center">
            <p class="text-[11px] text-zinc-500 dark:text-zinc-400 mb-2 font-medium"><?= $isGentsHost ? 'Belum punya akun gents?' : 'Belum memiliki akun kontributor?' ?></p>
            <button type="button" onclick="openSahabatRegisterModal()" class="w-full py-2.5 px-4 bg-red-50/80 dark:bg-red-950/40 hover:bg-red-100 dark:hover:bg-red-900/40 text-[#CC0000] dark:text-red-400 font-bold text-xs rounded-2xl border border-red-200/80 dark:border-red-900/60 transition flex items-center justify-center gap-2 cursor-pointer shadow-xs hover:shadow-sm active:scale-[0.99]">
              <svg class="w-4 h-4 text-[#CC0000] dark:text-red-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
              <span><?= $isGentsHost ? 'Daftar sekarang' : 'Daftar sebagai Sahabat Penulis Pers' ?></span>
            </button>
          </div>

          <!-- Bottom Mobile Link to Main Portal -->
          <div class="mt-5 lg:hidden text-center">
            <a href="/" class="text-xs text-zinc-500 hover:text-zinc-800 dark:hover:text-zinc-300 font-medium inline-flex items-center gap-1.5 transition">
              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
              <span>Kembali ke Halaman Beranda Utama</span>
            </a>
          </div>

        </div>

      </div>

    </div>

    <script>
      function togglePasswordVisibility(inputId, btn) {
        const input = document.getElementById(inputId);
        if (!input) return;
        if (input.type === 'password') {
          input.type = 'text';
          btn.innerHTML = '<svg class="w-4 h-4 text-zinc-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18"/></svg>';
        } else {
          input.type = 'password';
          btn.innerHTML = '<svg class="w-4 h-4 text-zinc-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>';
        }
      }
    </script>
    
    <!-- MODAL PENDAFTARAN SAHABAT PENULIS PERS (MULTI-STEP) -->
    <div id="sahabatRegisterModal" class="fixed inset-0 bg-black/70 z-50 flex items-center justify-center p-4 backdrop-blur-xs hidden">
      <div class="bg-white text-zinc-900 rounded-3xl max-w-xl w-full border border-zinc-200 shadow-2xl relative flex flex-col my-auto max-h-[92vh] overflow-hidden">
        
        <!-- Modal Header -->
        <div class="flex items-center justify-between px-6 py-4 border-b border-zinc-100 bg-zinc-50/70">
          <div>
            <h3 class="text-base font-extrabold uppercase tracking-tight text-zinc-900">
              Daftar Penulis Pers
            </h3>
            <p class="text-[11px] text-zinc-500 mt-0.5">Bergabunglah bersama Gnext Indonesia dan suarakan tulisanmu ke seluruh jaringan.</p>
          </div>
          <button type="button" onclick="closeSahabatRegisterModal()" class="w-8 h-8 rounded-full bg-zinc-200/80 hover:bg-zinc-300 text-zinc-600 flex items-center justify-center text-lg font-bold transition cursor-pointer">&times;</button>
        </div>

        <!-- Stepper Indicators -->
        <div class="grid grid-cols-3 gap-2 px-6 py-3 bg-zinc-50/50 border-b border-zinc-100 text-xs">
          <div id="stepPill1" class="py-2 px-2 text-center bg-[#CC0000] text-white font-bold rounded-xl transition text-[11px]">
            1. Informasi Akun
          </div>
          <div id="stepPill2" class="py-2 px-2 text-center bg-zinc-100 text-zinc-400 font-semibold rounded-xl transition text-[11px]">
            2. Data Pribadi & Kontak
          </div>
          <div id="stepPill3" class="py-2 px-2 text-center bg-zinc-100 text-zinc-400 font-semibold rounded-xl transition text-[11px]">
            3. Domisili
          </div>
        </div>

        <!-- Form Multi-Step -->
        <form method="POST" action="" id="sahabatRegForm" class="p-6 overflow-y-auto space-y-4 max-h-[calc(92vh-160px)]">
          <input type="hidden" name="action" value="register_sahabat">
          <!-- Honeypot trap against spambots -->
          <div style="display:none !important; position:absolute; left:-9999px;">
            <input type="text" name="member_fax_code" tabindex="-1" autocomplete="off">
          </div>

          <!-- LANGKAH 1: INFORMASI AKUN -->
          <div id="regStep1" class="space-y-4">
            <div class="flex items-center gap-2 pb-2 border-b border-zinc-100">
              <span class="w-6 h-6 rounded-full bg-red-100 text-[#CC0000] font-black text-xs flex items-center justify-center">1</span>
              <h4 class="font-bold text-xs uppercase tracking-wider text-zinc-800">Informasi Akun</h4>
            </div>
            <div>
              <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Nama Lengkap *</label>
              <input type="text" name="name" id="regName" required placeholder="Masukkan nama lengkap" class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none">
            </div>
            <div>
              <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Username *</label>
              <input type="text" name="username" id="regUsername" required placeholder="Pilih username unik" class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none">
            </div>
            <div>
              <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Password *</label>
              <input type="password" name="password" id="regPassword" required placeholder="Buat password" class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none">
            </div>
            <div>
              <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Konfirmasi Password *</label>
              <input type="password" name="confirm_password" id="regConfirmPassword" required placeholder="Ketik ulang password" class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none">
            </div>
            <div class="pt-3 flex justify-end">
              <button type="button" onclick="validateAndNext(1)" class="px-5 py-2.5 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer">
                <span>Lanjut ke Langkah 2</span>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
              </button>
            </div>
          </div>

          <!-- LANGKAH 2: DATA PRIBADI & KONTAK -->
          <div id="regStep2" class="space-y-4 hidden">
            <div class="flex items-center gap-2 pb-2 border-b border-zinc-100">
              <span class="w-6 h-6 rounded-full bg-red-100 text-[#CC0000] font-black text-xs flex items-center justify-center">2</span>
              <h4 class="font-bold text-xs uppercase tracking-wider text-zinc-800">Data Pribadi & Kontak</h4>
            </div>
            <div>
              <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Email *</label>
              <input type="email" name="email" id="regEmail" required placeholder="nama@email.com" class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none">
            </div>
            <div>
              <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Nomor WhatsApp *</label>
              <input type="tel" name="whatsapp" id="regWhatsapp" required placeholder="0812xxxxxx" class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Jenis Kelamin *</label>
                <select name="gender" id="regGender" class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none font-semibold">
                  <option value="Laki-laki">Laki-laki</option>
                  <option value="Perempuan">Perempuan</option>
                </select>
              </div>
              <div>
                <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Tanggal Lahir *</label>
                <input type="date" name="birth_date" id="regBirthDate" required class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none font-semibold">
              </div>
            </div>
            <div class="pt-3 flex items-center justify-between">
              <button type="button" onclick="goToStep(1)" class="px-4 py-2 text-xs font-bold text-zinc-500 hover:text-zinc-800 transition cursor-pointer">&larr; Kembali</button>
              <button type="button" onclick="validateAndNext(2)" class="px-5 py-2.5 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer">
                <span>Lanjut ke Langkah 3</span>
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
              </button>
            </div>
          </div>

          <!-- LANGKAH 3: DOMISILI (TEMPAT TINGGAL) -->
          <div id="regStep3" class="space-y-4 hidden">
            <div class="flex items-center gap-2 pb-2 border-b border-zinc-100">
              <span class="w-6 h-6 rounded-full bg-red-100 text-[#CC0000] font-black text-xs flex items-center justify-center">3</span>
              <h4 class="font-bold text-xs uppercase tracking-wider text-zinc-800">Domisili (Tempat Tinggal)</h4>
            </div>
            <div>
              <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Negara *</label>
              <select name="country" class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none font-semibold">
                <option value="Indonesia">Indonesia</option>
                <option value="Malaysia">Malaysia</option>
                <option value="Singapura">Singapura</option>
                <option value="Lainnya">Lainnya</option>
              </select>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Provinsi *</label>
                <select name="province" id="regProvince" required class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none font-semibold">
                  <option value="">Pilih Provinsi</option>
                  <?php
                    $allProvinces = [
                      'DKI Jakarta', 'Jawa Barat', 'Jawa Tengah', 'DI Yogyakarta', 'Jawa Timur', 'Banten',
                      'Bali', 'Nusa Tenggara Barat', 'Nusa Tenggara Timur', 'Aceh', 'Sumatera Utara',
                      'Sumatera Barat', 'Riau', 'Kepulauan Riau', 'Jambi', 'Sumatera Selatan',
                      'Kepulauan Bangka Belitung', 'Bengkulu', 'Lampung', 'Kalimantan Barat',
                      'Kalimantan Tengah', 'Kalimantan Selatan', 'Kalimantan Timur', 'Kalimantan Utara',
                      'Sulawesi Utara', 'Gorontalo', 'Sulawesi Tengah', 'Sulawesi Barat',
                      'Sulawesi Selatan', 'Sulawesi Tenggara', 'Maluku', 'Maluku Utara',
                      'Papua', 'Papua Barat', 'Papua Tengah', 'Papua Pegunungan', 'Papua Selatan', 'Papua Barat Daya'
                    ];
                    foreach ($allProvinces as $p) {
                      echo '<option value="' . htmlspecialchars($p) . '">' . htmlspecialchars($p) . '</option>';
                    }
                  ?>
                </select>
              </div>
              <div>
                <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Kabupaten/Kota *</label>
                <input type="text" name="city" id="regCity" required placeholder="Pilih atau ketik Kab/Kota" class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none">
              </div>
            </div>
            <div>
              <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Detail Alamat Lengkap *</label>
              <textarea name="address" id="regAddress" rows="3" required placeholder="Nama Jalan, Gedung, RT/RW, Nomor Rumah" class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-red-600 outline-none leading-relaxed"></textarea>
            </div>
            <div class="pt-3 flex items-center justify-between">
              <button type="button" onclick="goToStep(2)" class="px-4 py-2 text-xs font-bold text-zinc-500 hover:text-zinc-800 transition cursor-pointer">&larr; Kembali</button>
              <button type="submit" class="px-6 py-2.5 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-xs transition uppercase tracking-wider cursor-pointer">
                Daftar Sekarang
              </button>
            </div>
          </div>
        </form>
      </div>
    </div>

    <script>
      function openSahabatRegisterModal() {
        document.getElementById('sahabatRegisterModal').classList.remove('hidden');
        goToStep(1);
      }

      function closeSahabatRegisterModal() {
        document.getElementById('sahabatRegisterModal').classList.add('hidden');
      }

      function goToStep(step) {
        document.getElementById('regStep1').classList.toggle('hidden', step !== 1);
        document.getElementById('regStep2').classList.toggle('hidden', step !== 2);
        document.getElementById('regStep3').classList.toggle('hidden', step !== 3);

        for (var i = 1; i <= 3; i++) {
          var pill = document.getElementById('stepPill' + i);
          if (pill) {
            if (i === step) {
              pill.className = 'py-2 px-2 text-center bg-[#CC0000] text-white font-bold rounded-xl transition text-[11px]';
            } else if (i < step) {
              pill.className = 'py-2 px-2 text-center bg-red-50 text-[#CC0000] font-bold rounded-xl transition text-[11px]';
            } else {
              pill.className = 'py-2 px-2 text-center bg-zinc-100 text-zinc-400 font-semibold rounded-xl transition text-[11px]';
            }
          }
        }
      }

      function validateAndNext(currentStep) {
        if (currentStep === 1) {
          var name = document.getElementById('regName').value.trim();
          var user = document.getElementById('regUsername').value.trim();
          var pass = document.getElementById('regPassword').value;
          var cpass = document.getElementById('regConfirmPassword').value;
          if (!name || !user || !pass || !cpass) {
            alert('Semua bidang pada Informasi Akun wajib diisi.');
            return;
          }
          if (pass !== cpass) {
            alert('Password dan Konfirmasi Password tidak cocok.');
            return;
          }
          if (pass.length < 6) {
            alert('Password minimal 6 karakter.');
            return;
          }
          goToStep(2);
        } else if (currentStep === 2) {
          var email = document.getElementById('regEmail').value.trim();
          var wa = document.getElementById('regWhatsapp').value.trim();
          var bdate = document.getElementById('regBirthDate').value;
          if (!email || !wa || !bdate) {
            alert('Semua bidang pada Data Pribadi & Kontak wajib diisi.');
            return;
          }
          if (email.indexOf('@') === -1) {
            alert('Format email tidak valid.');
            return;
          }
          goToStep(3);
        }
      }

      function handleGoogleLogin(response) {
        if (response && response.credential) {
          document.getElementById('googleCredential').value = response.credential;
          document.getElementById('googleForm').submit();
        }
      }

      window.addEventListener('load', function() {
        var clientId = '<?= htmlspecialchars($googleClientId) ?>';
        if (clientId && typeof google !== 'undefined' && google.accounts && google.accounts.id) {
          try {
            google.accounts.id.initialize({
              client_id: clientId,
              callback: handleGoogleLogin
            });
            google.accounts.id.renderButton(
              document.getElementById('googleOfficialBtn'),
              { theme: 'outline', size: 'large', width: '380', text: 'signin_with', shape: 'pill', logo_alignment: 'left' }
            );
            setTimeout(function() {
              var el = document.getElementById('googleOfficialBtn');
              if (el && el.children.length > 0) {
                var fallback = document.getElementById('googleSignInBtn');
                if (fallback) fallback.style.display = 'none';
              }
            }, 600);
          } catch(e) {}
        }
      });

      function triggerGoogleSignIn() {
        var clientId = '<?= htmlspecialchars($googleClientId) ?>';
        var btn = document.getElementById('googleSignInBtn');
        var origContent = btn ? btn.innerHTML : '';

        if (clientId && typeof google !== 'undefined' && google.accounts && google.accounts.oauth2) {
          try {
            if (btn) {
              btn.innerHTML = '<span class="inline-block animate-spin mr-2">&#9696;</span><span>Membuka Google Login...</span>';
              btn.disabled = true;
            }

            var tokenClient = google.accounts.oauth2.initTokenClient({
              client_id: clientId,
              scope: 'email profile openid',
              callback: async function(tokenResponse) {
                if (tokenResponse.error) {
                  if (btn) { btn.innerHTML = origContent; btn.disabled = false; }
                  return;
                }
                try {
                  var userInfo = await fetch('https://www.googleapis.com/oauth2/v3/userinfo', {
                    headers: { Authorization: 'Bearer ' + tokenResponse.access_token }
                  }).then(function(r) { return r.json(); });

                  if (userInfo && userInfo.email) {
                    document.getElementById('googleEmail').value = userInfo.email;
                    document.getElementById('googleName').value = userInfo.name || userInfo.email.split('@')[0];
                    document.getElementById('googleAvatar').value = userInfo.picture || '';
                    document.getElementById('googleForm').submit();
                  } else {
                    throw new Error('Gagal mendapatkan profil dari Google');
                  }
                } catch (err) {
                  if (btn) { btn.innerHTML = origContent; btn.disabled = false; }
                  alert('Gagal mengambil data akun Google: ' + err.message);
                }
              }
            });

            tokenClient.requestAccessToken({ prompt: 'select_account' });
            return;
          } catch(e) {
            console.error('Google OAuth init error:', e);
            if (btn) { btn.innerHTML = origContent; btn.disabled = false; }
          }
        } else {
          alert('Layanan Google Sign-In sedang dimuat, silakan klik lagi.');
        }
      }
    </script>

  <?php else: ?>
    <!-- STUDIO REDAKSI MAIN LAYOUT (MATCHING SCREENSHOT) -->
    <div class="min-h-screen flex">

    <!-- MOBILE SIDEBAR BACKDROP OVERLAY -->
    <div id="mobileSidebarBackdrop" onclick="closeMobileSidebar()" class="fixed inset-0 bg-black/60 z-40 lg:hidden hidden backdrop-blur-xs transition-opacity duration-300"></div>

    <!-- LEFT SIDEBAR FRAME: Drawer on mobile, pinned sticky on lg screens -->
    <aside id="sidebar" class="fixed lg:sticky top-0 inset-y-0 left-0 -translate-x-full lg:translate-x-0 w-64 bg-white border-r border-zinc-200 h-screen flex flex-col justify-between shrink-0 transition-transform lg:transition-all duration-300 z-50 lg:z-40 overflow-hidden select-none shadow-2xl lg:shadow-none">
      <!-- Top Scrollable Container: Logo & Menus -->
      <div class="flex-1 overflow-y-auto overflow-x-hidden flex flex-col min-h-0">
        
        <!-- Sidebar Header: GNN Logo + Close / Collapse Button -->
        <div class="h-[64px] sm:h-[72px] px-3 sm:px-4 pt-0 pb-0 border-b border-zinc-100 flex items-center justify-between shrink-0">
          <a href="/" class="h-full flex items-center overflow-hidden group pt-0 pb-0 my-0">
            <img src="<?= htmlspecialchars($studioLogoLight) ?>" alt="<?= htmlspecialchars($studioBrandName) ?>" class="h-full w-auto max-h-[64px] sm:max-h-[72px] object-contain object-left sidebar-text block pt-0 pb-0 mt-0" style="height: 100%; max-height: 72px; margin-top: 0; padding-top: 0;" onerror="this.onerror=null; this.src='<?= htmlspecialchars($studioIsGnn ? '/Logow-removebg-preview.png' : '/logo_gents/logogents_bw.jpg') ?>';">
            <div class="w-9 h-9 rounded-xl <?= $studioIsGnn ? 'bg-[#CC0000]' : 'bg-zinc-900' ?> flex items-center justify-center shrink-0 shadow-xs hidden" id="sidebarMiniLogo">
              <span class="text-white font-black text-sm tracking-tighter"><?= $studioIsGnn ? 'GNN' : 'g.' ?></span>
            </div>
          </a>
          <!-- Close button on mobile / Collapse button on desktop -->
          <button onclick="closeMobileSidebar()" class="lg:hidden w-8 h-8 flex items-center justify-center rounded-xl bg-zinc-100 text-zinc-600 hover:text-zinc-900 transition shrink-0 self-center">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
          </button>
          <button onclick="toggleSidebar()" title="Kecilkan / Perbesar Menu" class="hidden lg:flex sidebar-text w-7 h-7 items-center justify-center rounded-lg text-zinc-400 hover:text-zinc-700 hover:bg-zinc-100 transition shrink-0 self-center">
            <svg id="sidebarToggleIcon" class="w-4 h-4 transition-transform duration-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
          </button>
        </div>

          <!-- Navigation Menu Items (Terkategori) -->
          <nav class="px-3 space-y-4 py-3 flex-1">

            <!-- KATEGORI: KONTEN -->
            <div>
              <div class="sidebar-text px-2.5 pb-1.5">
                <span class="text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">Konten</span>
              </div>
              <div class="space-y-0.5">
                <!-- Artikel -->
                <?php $isActive = ($tab === 'articles' || $tab === 'write'); ?>
                <a href="?tab=articles" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    <span class="sidebar-text">Artikel</span>
                  </div>
                </a>

                <!-- Series -->
                <?php $isActive = ($tab === 'series'); ?>
                <a href="?tab=series" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                    </svg>
                    <span class="sidebar-text">Series</span>
                  </div>
                </a>

                <!-- Dasbor Kreator -->
                <?php $isActive = ($tab === 'creator'); ?>
                <a href="?tab=creator" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span class="sidebar-text">Dasbor Kreator</span>
                  </div>
                </a>

                <?php if ($currentUserRole === 'admin'): ?>
                <!-- Galeri Foto -->
                <?php $isActive = ($tab === 'gallery'); ?>
                <a href="?tab=gallery" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                    </svg>
                    <span class="sidebar-text">Galeri Foto</span>
                  </div>
                </a>

                <!-- Video -->
                <?php $isActive = ($tab === 'videos'); ?>
                <a href="?tab=videos" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                    </svg>
                    <span class="sidebar-text">Video</span>
                  </div>
                </a>

                <!-- Siaran -->
                <?php $isActive = ($tab === 'broadcast'); ?>
                <a href="?tab=broadcast" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/>
                    </svg>
                    <span class="sidebar-text">Siaran</span>
                  </div>
                </a>
                <?php endif; ?>
              </div>
            </div>

            <?php if ($currentUserRole === 'admin'): ?>
            <!-- KATEGORI: AFFILIATE -->
            <div>
              <div class="sidebar-text px-2.5 pb-1.5">
                <span class="text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">Affiliate</span>
              </div>
              <div class="space-y-0.5">
                <?php $isActive = ($tab === 'affiliate'); ?>
                <a href="?tab=affiliate" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/>
                    </svg>
                    <span class="sidebar-text">Link Affiliate</span>
                  </div>
                </a>

              </div>
            </div>

            <!-- KATEGORI: KOL -->
            <?php $kolSub = $_GET['sub'] ?? 'projects'; ?>
            <div>
              <div class="sidebar-text px-2.5 pb-1.5">
                <span class="text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">KOL</span>
              </div>
              <div class="space-y-0.5">
                <?php $isActive = ($tab === 'kol' && $kolSub === 'projects'); ?>
                <a href="?tab=kol&sub=projects" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span class="sidebar-text">Proyek &amp; Invoice</span>
                  </div>
                </a>
                <?php $isActive = ($tab === 'kol' && $kolSub === 'packages'); ?>
                <a href="?tab=kol&sub=packages" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                    <span class="sidebar-text">Paket Proyek</span>
                  </div>
                </a>
                <?php $isActive = ($tab === 'kol' && $kolSub === 'clients'); ?>
                <a href="?tab=kol&sub=clients" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span class="sidebar-text">Data Pelanggan</span>
                  </div>
                </a>
                <?php $isActive = ($tab === 'kol' && $kolSub === 'verification'); ?>
                <a href="?tab=kol&sub=verification" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span class="sidebar-text">Verifikasi Tugas</span>
                  </div>
                </a>
              </div>
            </div>

            <!-- KATEGORI: KEUANGAN -->
            <?php $finSub = $_GET['sub'] ?? 'gentspay'; ?>
            <div>
              <div class="sidebar-text px-2.5 pb-1.5">
                <span class="text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">Keuangan</span>
              </div>
              <div class="space-y-0.5">
                <!-- gentsPay -->
                <?php $isActive = ($tab === 'finance' && $finSub === 'gentspay'); ?>
                <a href="?tab=finance&sub=gentspay" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-emerald-50 text-emerald-700 border border-emerald-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-emerald-600' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                    </svg>
                    <span class="sidebar-text">gentsPay</span>
                  </div>
                </a>

                <!-- Verifikasi Top Up -->
                <?php $isActive = ($tab === 'finance' && $finSub === 'topup'); ?>
                <a href="?tab=finance&sub=topup" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-emerald-50 text-emerald-700 border border-emerald-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-emerald-600' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/>
                    </svg>
                    <span class="sidebar-text">Verifikasi Top Up</span>
                  </div>
                  <?php if ($pendingTopupCount > 0): ?>
                    <span class="sidebar-text px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-700 text-[10px] font-black"><?= $pendingTopupCount ?></span>
                  <?php endif; ?>
                </a>

                <!-- Verifikasi Tarik Tunai -->
                <?php $isActive = ($tab === 'finance' && $finSub === 'withdraw'); ?>
                <a href="?tab=finance&sub=withdraw" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-emerald-50 text-emerald-700 border border-emerald-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-emerald-600' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                    <span class="sidebar-text">Verifikasi Tarik Tunai</span>
                  </div>
                  <?php if ($pendingWithdrawCount > 0): ?>
                    <span class="sidebar-text px-1.5 py-0.5 rounded-full bg-amber-100 text-amber-700 text-[10px] font-black"><?= $pendingWithdrawCount ?></span>
                  <?php endif; ?>
                </a>
              </div>
            </div>

            <!-- KATEGORI: LAPORAN -->
            <div>
              <div class="sidebar-text px-2.5 pb-1.5">
                <span class="text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">Laporan</span>
              </div>
              <div class="space-y-0.5">
                <!-- Moderasi Konten -->
                <?php $isActive = ($tab === 'reports'); ?>
                <a href="?tab=reports" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-rose-50 text-rose-600 border border-rose-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-rose-600' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                    <span class="sidebar-text">Moderasi Konten</span>
                  </div>
                  <?php if ($pendingReportsCount > 0): ?>
                    <span class="sidebar-text px-1.5 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[10px] font-black"><?= $pendingReportsCount ?></span>
                  <?php endif; ?>
                </a>

                <!-- CS (Pesan Pengguna) -->
                <?php $isActive = ($tab === 'cs'); ?>
                <a href="?tab=cs" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-blue-50 text-blue-700 border border-blue-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-blue-600' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
                    </svg>
                    <span class="sidebar-text">CS Gents</span>
                  </div>
                  <?php if ($pendingCsCount > 0): ?>
                    <span class="sidebar-text px-1.5 py-0.5 rounded-full bg-blue-100 text-blue-700 text-[10px] font-black"><?= $pendingCsCount ?></span>
                  <?php endif; ?>
                </a>
              </div>
            </div>

            <!-- KATEGORI: PENGGUNA -->
            <div>
              <div class="sidebar-text px-2.5 pb-1.5">
                <span class="text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">Pengguna</span>
              </div>
              <div class="space-y-0.5">
                <?php $isActive = ($tab === 'users'); ?>
                <a href="?tab=users" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                    </svg>
                    <span class="sidebar-text">Pengguna</span>
                  </div>
                  <?php if ($pendingVerifCount > 0): ?>
                    <span class="sidebar-text px-1.5 py-0.5 rounded-full bg-blue-100 text-blue-700 text-[10px] font-black"><?= $pendingVerifCount ?></span>
                  <?php endif; ?>
                </a>
              </div>
            </div>

            <!-- KATEGORI: SISTEM -->
            <div>
              <div class="sidebar-text px-2.5 pb-1.5">
                <span class="text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">Sistem</span>
              </div>
              <div class="space-y-0.5">
                <?php $isActive = ($tab === 'settings' && $settingSection === 'analytics'); ?>
                <a href="?tab=settings&section=analytics" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span class="sidebar-text">Analisis Kunjungan</span>
                  </div>
                </a>

                <?php $isActive = ($tab === 'settings' && $settingSection === 'database'); ?>
                <a href="?tab=settings&section=database" class="group flex items-center justify-between px-3 py-2 rounded-xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
                  <div class="flex items-center gap-2.5">
                    <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4m0 5c0 2.21-3.582 4-8 4s-8-1.79-8-4"/>
                    </svg>
                    <span class="sidebar-text">Basis Data</span>
                  </div>
                </a>
              </div>
            </div>
            <?php endif; ?>
          </nav>
        </div>

        <!-- Sidebar Footer: Pinned Profile Card Inside Studio Frame -->
        <div class="p-3 border-t border-zinc-100 bg-white shrink-0">
          <div id="sidebarUserCard" class="bg-zinc-50 border border-zinc-200/80 rounded-2xl p-2.5 flex items-center gap-2.5 transition <?= ($tab === 'profile') ? 'ring-2 ring-[#CC0000]/20 bg-red-50/40' : '' ?>">
            <!-- Avatar -->
            <a href="?tab=profile" class="relative shrink-0 block group" title="Halaman Profil Penulis">
              <?php if (!empty($currentUser['avatar'])): ?>
                <img src="<?= htmlspecialchars($currentUser['avatar']) ?>" alt="Avatar" class="w-9 h-9 rounded-full object-cover border border-zinc-200 shadow-2xs group-hover:opacity-90">
              <?php else: ?>
                <div class="w-9 h-9 rounded-full bg-red-100 text-[#CC0000] font-black text-xs flex items-center justify-center border border-red-200 shadow-2xs group-hover:bg-red-200">
                  <?= strtoupper(substr($currentUser['name'] ?: 'R', 0, 1)) ?>
                </div>
              <?php endif; ?>
            </a>
            <!-- Name & Role / Username -->
            <a href="?tab=profile" class="sidebar-text flex-1 min-w-0 block overflow-hidden group" title="Buka Halaman Pengaturan Profil">
              <div class="text-xs font-bold text-zinc-900 truncate leading-tight group-hover:text-[#CC0000]"><?= htmlspecialchars($currentUser['name'] ?: 'Admin Utama GNN') ?></div>
              <div class="text-[10px] mt-1 flex items-center gap-1.5 min-w-0">
                <span class="px-1.5 py-0.5 rounded-sm bg-red-100 text-[#CC0000] font-black text-[9px] uppercase tracking-wider shrink-0"><?= htmlspecialchars($currentUser['role'] ?: 'ADMIN') ?></span>
                <span class="text-zinc-500 font-mono text-[10px] truncate leading-none">@<?= htmlspecialchars($currentUser['username'] ?: 'user') ?></span>
              </div>
            </a>
            <!-- Action Icons: View Public Profile + Logout -->
            <div class="sidebar-text flex items-center gap-0.5 shrink-0">
              <a href="/penulis/<?= urlencode($currentUser['username'] ?: slugify($currentUser['name'])) ?>" target="_blank" title="Lihat Halaman Profil Publik" class="w-7 h-7 flex items-center justify-center rounded-lg text-zinc-400 hover:text-zinc-700 hover:bg-zinc-200/60 transition">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
              </a>
              <a href="?action=logout" title="Keluar / Logout" class="w-7 h-7 flex items-center justify-center rounded-lg text-zinc-400 hover:text-red-600 hover:bg-red-50 transition">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
              </a>
            </div>
          </div>
        </div>
      </aside>

      <!-- MAIN CONTENT WRAPPER -->
      <div class="flex-1 flex flex-col min-w-0">
        
        <!-- TOP NAVIGATION BAR -->
        <header class="h-[64px] sm:h-[72px] bg-white border-b border-zinc-200 px-4 sm:px-8 flex items-center justify-between sticky top-0 z-30">
          
          <!-- Left: Mobile Menu Trigger + Icon Badge & Title -->
          <div class="flex items-center gap-2 sm:gap-3 min-w-0">
            <!-- Mobile Hamburger Toggle -->
            <button type="button" onclick="openMobileSidebar()" class="lg:hidden w-9 h-9 rounded-xl bg-zinc-100 hover:bg-zinc-200 text-zinc-700 flex items-center justify-center shrink-0 transition" title="Buka Menu Studio">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>

            <div class="w-9 h-9 sm:w-10 sm:h-10 rounded-2xl bg-zinc-100/90 border border-zinc-200/60 flex items-center justify-center text-[#CC0000] shrink-0 shadow-2xs">
              <?php if ($tab === 'gallery'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
              <?php elseif ($tab === 'series'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
              <?php elseif ($tab === 'videos'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
              <?php elseif ($tab === 'affiliate'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
              <?php elseif ($tab === 'finance'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
              <?php elseif ($tab === 'cs'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
              <?php elseif ($tab === 'users'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
              <?php elseif ($tab === 'settings'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/></svg>
              <?php elseif ($tab === 'reports'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
              <?php elseif ($tab === 'profile'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
              <?php else: ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
              <?php endif; ?>
            </div>
            <h1 class="text-sm sm:text-lg font-extrabold text-zinc-900 tracking-tight truncate flex items-center gap-2">
              <span>
                <?php
                  if ($tab === 'write') echo $editArticle ? 'Edit Artikel' : 'Tulis Artikel';
                  elseif ($tab === 'series') echo 'Kelola Series';
                  elseif ($tab === 'creator') echo 'Dasbor Kreator';
                  elseif ($tab === 'gallery') echo 'Galeri Foto';
                  elseif ($tab === 'videos') echo 'Video GNN TV';
                  elseif ($tab === 'broadcast') echo 'Siaran Pesan (@gents)';
                  elseif ($tab === 'affiliate') echo 'Link Affiliate';
                  elseif ($tab === 'kol') echo 'Kelola Projek KOL';
                  elseif ($tab === 'finance') {
                    $finSubTitle = $_GET['sub'] ?? 'gentspay';
                    echo $finSubTitle === 'topup' ? 'Verifikasi Top Up' : ($finSubTitle === 'withdraw' ? 'Verifikasi Tarik Tunai' : 'gentsPay');
                  }
                  elseif ($tab === 'cs') echo 'CS Gents (Pesan Pengguna)';
                  elseif ($tab === 'users') echo ($usersSubTab === 'verifications' ? 'Pengajuan Verifikasi Akun' : 'Kelola Tim Pengguna');
                  elseif ($tab === 'reports') echo 'Laporan Konten & Moderasi';
                  elseif ($tab === 'settings') echo 'Sistem';
                  elseif ($tab === 'profile') echo 'Profil Penulis';
                  else echo 'Kelola Artikel';
                ?>
              </span>
              <?php if ($tab === 'gallery'): ?>
                <span class="text-xs font-bold text-zinc-400 font-sans">(<?= count($gallery) ?>)</span>
              <?php elseif ($tab === 'videos'): ?>
                <span class="text-xs font-bold text-zinc-400 font-sans">(<?= count($videos) ?>)</span>
              <?php elseif ($tab === 'affiliate'): ?>
                <span class="text-xs font-bold text-zinc-400 font-sans">(<?= count($affiliates) ?>)</span>
              <?php elseif ($tab === 'finance'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
              <?php elseif ($tab === 'cs'): ?>
                <svg class="w-4 h-4 sm:w-5 sm:h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
              <?php elseif ($tab === 'users'): ?>
                <span class="text-xs font-bold text-zinc-400 font-sans">(<?= $totalUsersFiltered ?>)</span>
              <?php elseif ($tab === 'articles'): ?>
                <span class="text-xs font-bold text-zinc-400 font-sans">(<?= $artTotalFiltered ?>)</span>
              <?php endif; ?>
            </h1>
          </div>

          <!-- Right: Search, Filter, Action Button (Responsive for Mobile) -->
          <div class="flex items-center gap-1.5 sm:gap-3 shrink-0">
            
            <?php if ($tab === 'kol'): ?>
              <form method="GET" action="" class="relative hidden sm:block">
                <input type="hidden" name="tab" value="kol">
                <div class="flex items-center bg-white border border-zinc-200 rounded-full px-3.5 py-2 text-xs text-zinc-700 shadow-xs focus-within:border-zinc-400 transition w-36 sm:w-52">
                  <svg class="w-3.5 h-3.5 text-zinc-400 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                  <input type="text" name="q" value="<?= htmlspecialchars($_GET['q'] ?? '') ?>" placeholder="Cari projek KOL..." class="bg-transparent outline-none w-full text-xs">
                  <?php if (!empty($_GET['q'])): ?>
                    <a href="?tab=kol" class="text-zinc-400 hover:text-zinc-600 text-xs ml-1">&times;</a>
                  <?php endif; ?>
                </div>
              </form>
              <a href="/studio/kol/proyek-baru" class="inline-flex items-center justify-center w-9 h-9 rounded-full bg-[#CC0000] hover:bg-[#b00000] text-white shadow-xs transition" title="Buat Projek KOL Baru">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
              </a>
            <?php endif; ?>

            <?php if ($tab === 'articles'): ?>
              <!-- Search Input Pill (Desktop & Tablet) -->
              <form method="GET" action="" class="relative hidden md:block">
                <input type="hidden" name="tab" value="articles">
                <input type="hidden" name="status" value="<?= htmlspecialchars($filterStatus) ?>">
                <input type="hidden" name="category" value="<?= htmlspecialchars($filterCategory) ?>">
                <div class="flex items-center bg-white border border-zinc-200 rounded-full px-3.5 py-2 text-xs text-zinc-700 shadow-xs focus-within:border-zinc-400 transition w-36 sm:w-52">
                  <svg class="w-3.5 h-3.5 text-zinc-400 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                  <input type="text" name="q" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="Cari..." class="bg-transparent outline-none w-full text-xs">
                  <?php if ($searchQuery): ?>
                    <a href="?tab=articles&status=<?= urlencode($filterStatus) ?>&category=<?= urlencode($filterCategory) ?>" class="text-zinc-400 hover:text-zinc-600 text-xs ml-1">&times;</a>
                  <?php endif; ?>
                </div>
              </form>

              <!-- Category Dropdown Pill (Desktop) -->
              <div class="relative hidden sm:block">
                <select onchange="window.location.href='?tab=articles&q=<?= urlencode($searchQuery) ?>&status=<?= urlencode($filterStatus) ?>&category=' + encodeURIComponent(this.value)" class="appearance-none bg-white border border-zinc-200 rounded-full pl-3 pr-7 py-2 text-xs font-semibold text-zinc-700 shadow-xs outline-none cursor-pointer hover:border-zinc-300 transition max-w-[140px] truncate">
                  <option value="all" <?= $filterCategory === 'all' ? 'selected' : '' ?>>Semua Kategori</option>
                  <?php foreach ($categoriesList as $cat): ?>
                    <option value="<?= $cat ?>" <?= (strcasecmp($filterCategory, $cat) === 0) ? 'selected' : '' ?>><?= $cat ?></option>
                  <?php endforeach; ?>
                </select>
                <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-zinc-400">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </div>
              </div>

              <!-- Status Dropdown Pill (Desktop) -->
              <div class="relative hidden sm:block">
                <select onchange="window.location.href='?tab=articles&q=<?= urlencode($searchQuery) ?>&category=<?= urlencode($filterCategory) ?>&status=' + this.value" class="appearance-none bg-white border border-zinc-200 rounded-full pl-3 pr-7 py-2 text-xs font-semibold text-zinc-700 shadow-xs outline-none cursor-pointer hover:border-zinc-300 transition">
                  <option value="all" <?= $filterStatus === 'all' ? 'selected' : '' ?>>Semua Status</option>
                  <option value="publish" <?= $filterStatus === 'publish' ? 'selected' : '' ?>>Publish</option>
                  <option value="draft" <?= $filterStatus === 'draft' ? 'selected' : '' ?>>Draft</option>
                </select>
                <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-2 text-zinc-400">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </div>
              </div>

              <!-- Action Button: + Buat Artikel -->
              <a href="?tab=write" class="bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-full px-3.5 sm:px-5 py-2 sm:py-2.5 flex items-center gap-1 sm:gap-1.5 shadow-xs transition shrink-0">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span class="inline">Tulis</span>
                <span class="hidden sm:inline">Artikel</span>
              </a>
            
            <?php elseif ($tab === 'series'): ?>
              <!-- Button: + Buat Series Baru -->
              <button type="button" onclick="openCreateSeriesModal()" class="bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-full px-4 sm:px-5 py-2.5 flex items-center gap-1.5 shadow-xs transition shrink-0 cursor-pointer">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>Buat Series Baru</span>
              </button>

            <?php elseif ($tab === 'creator'): ?>
            <?php
              $creatorInfo = ['account_privacy' => 'public', 'subscription_price' => 0, 'subscription_benefits' => ''];
              $activeSubsCount = 0;
              $creatorRevenue = 0;
              $exclusivePostsCount = 0;
              $pendingFollows = [];
              try {
                  $stCI = $db->prepare("SELECT account_privacy, subscription_price, subscription_benefits FROM users WHERE id = ? LIMIT 1");
                  $stCI->execute([$currentUserId]);
                  if ($rCI = $stCI->fetch()) $creatorInfo = $rCI;

                  $stSub = $db->prepare("SELECT COUNT(*) as cnt, COALESCE(SUM(amount_paid - platform_fee), 0) as rev FROM gentspay_subscriptions WHERE creator_id = ? AND status = 'active'");
                  $stSub->execute([$currentUserId]);
                  if ($rSub = $stSub->fetch()) {
                      $activeSubsCount = intval($rSub['cnt']);
                      $creatorRevenue = intval($rSub['rev']);
                  }

                  $stEx = $db->prepare("SELECT COUNT(*) FROM feeds WHERE author_id = ? AND visibility = 'subscribers'");
                  $stEx->execute([$currentUserId]);
                  $exclusivePostsCount = intval($stEx->fetchColumn());

                  $stPF = $db->prepare("SELECT f.follower_id, u.name, u.username, u.avatar FROM follows f JOIN users u ON f.follower_id = u.id WHERE f.following_id = ? AND f.status = 'pending' LIMIT 20");
                  $stPF->execute([$currentUserId]);
                  $pendingFollows = $stPF->fetchAll() ?: [];
              } catch (Exception $e) {}
            ?>
            <div class="space-y-6">
              <!-- 1. Insight Kreator -->
              <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl border border-zinc-200 p-4">
                  <div class="text-[11px] font-bold uppercase text-zinc-400">Pelanggan Aktif</div>
                  <div class="text-2xl font-black text-zinc-900 mt-1"><?= number_format($activeSubsCount) ?></div>
                </div>
                <div class="bg-white rounded-2xl border border-zinc-200 p-4">
                  <div class="text-[11px] font-bold uppercase text-zinc-400">Estimasi Pendapatan Bersih</div>
                  <div class="text-2xl font-black text-emerald-600 mt-1">Rp <?= number_format($creatorRevenue, 0, ',', '.') ?></div>
                </div>
                <div class="bg-white rounded-2xl border border-zinc-200 p-4">
                  <div class="text-[11px] font-bold uppercase text-zinc-400">Postingan Eksklusif</div>
                  <div class="text-2xl font-black text-[#CC0000] mt-1"><?= number_format($exclusivePostsCount) ?></div>
                </div>
              </div>

              <!-- 2. Kelola Tarif Langganan & Privasi Akun -->
              <div class="bg-white rounded-2xl border border-zinc-200 p-5 sm:p-6">
                <h3 class="text-sm font-black text-zinc-900 mb-4">Kelola Privasi Akun &amp; Tarif Langganan</h3>
                <form method="POST" action="" class="space-y-4">
                  <input type="hidden" name="action" value="save_creator_settings">
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 mb-1.5">Mode Akun</label>
                      <select name="account_privacy" class="w-full px-3.5 py-2.5 text-xs font-bold border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                        <option value="public" <?= ($creatorInfo['account_privacy'] ?? '') === 'public' ? 'selected' : '' ?>>🌐 Publik (Terbuka untuk semua)</option>
                        <option value="private" <?= ($creatorInfo['account_privacy'] ?? '') === 'private' ? 'selected' : '' ?>>🔒 Privat (Butuh persetujuan follower)</option>
                        <option value="subscription" <?= ($creatorInfo['account_privacy'] ?? '') === 'subscription' ? 'selected' : '' ?>>👑 Akun Berlangganan (Monetisasi)</option>
                      </select>
                    </div>
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 mb-1.5">Tarif Langganan Bulanan (Rp)</label>
                      <input type="number" name="subscription_price" min="0" step="1000" value="<?= intval($creatorInfo['subscription_price'] ?? 0) ?>" placeholder="Contoh: 25000" class="w-full px-3.5 py-2.5 text-xs font-bold border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                    </div>
                  </div>
                  <div>
                    <label class="block text-xs font-bold text-zinc-700 mb-1.5">Keuntungan Pelanggan (Benefits)</label>
                    <textarea name="subscription_benefits" rows="3" placeholder="Misal: Akses semua postingan eksklusif, diskusi privat, dan konten premium..." class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none"><?= htmlspecialchars($creatorInfo['subscription_benefits'] ?? '') ?></textarea>
                  </div>
                  <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#CC0000] hover:bg-red-700 text-white text-xs font-bold cursor-pointer">Simpan Pengaturan Kreator</button>
                </form>
              </div>

              <!-- 3. Permintaan Mengikuti (Khusus Akun Private) -->
              <?php if (!empty($pendingFollows)): ?>
                <div class="bg-white rounded-2xl border border-zinc-200 p-5 space-y-3">
                  <h3 class="text-sm font-black text-zinc-900">Permintaan Mengikuti (<?= count($pendingFollows) ?>)</h3>
                  <?php foreach ($pendingFollows as $pf): ?>
                    <div class="flex items-center justify-between gap-3 py-2 border-b border-zinc-100 last:border-0">
                      <div class="text-xs font-bold text-zinc-800"><?= htmlspecialchars($pf['name']) ?> <span class="text-zinc-400">@<?= htmlspecialchars($pf['username']) ?></span></div>
                      <div class="flex items-center gap-2">
                        <form method="POST"><input type="hidden" name="action" value="accept_follow_req"><input type="hidden" name="follower_id" value="<?= htmlspecialchars($pf['follower_id']) ?>"><button class="px-3 py-1 rounded-lg bg-[#CC0000] text-white text-[11px] font-bold">Terima</button></form>
                        <form method="POST"><input type="hidden" name="action" value="reject_follow_req"><input type="hidden" name="follower_id" value="<?= htmlspecialchars($pf['follower_id']) ?>"><button class="px-3 py-1 rounded-lg bg-zinc-100 text-zinc-600 text-[11px] font-bold">Tolak</button></form>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <!-- 4. Alur Kerja Berlangganan -->
              <div class="bg-zinc-50 rounded-2xl border border-zinc-200 p-5">
                <h3 class="text-xs font-black uppercase tracking-wider text-zinc-500 mb-3">Alur Kerja Berlangganan</h3>
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
                  <div class="bg-white p-3 rounded-xl border border-zinc-200"><div class="font-black text-[#CC0000]">1. Atur Tarif</div><p class="text-zinc-500 mt-1">Aktifkan mode Berlangganan &amp; tentukan tarif bulanan.</p></div>
                  <div class="bg-white p-3 rounded-xl border border-zinc-200"><div class="font-black text-[#CC0000]">2. Buat Konten</div><p class="text-zinc-500 mt-1">Pilih audiens <b>👑 Berlangganan</b> saat posting Gent.</p></div>
                  <div class="bg-white p-3 rounded-xl border border-zinc-200"><div class="font-black text-[#CC0000]">3. Pembayaran</div><p class="text-zinc-500 mt-1">Pembaca checkout via GentsPay dan status aktif 30 hari.</p></div>
                  <div class="bg-white p-3 rounded-xl border border-zinc-200"><div class="font-black text-[#CC0000]">4. Pendapatan</div><p class="text-zinc-500 mt-1">Konten terbuka otomatis &amp; saldo kreator bertambah.</p></div>
                </div>
              </div>
            </div>

          <?php elseif ($tab === 'gallery'): ?>
              <!-- Search Gallery Pill -->
              <form method="GET" action="" class="relative">
                <input type="hidden" name="tab" value="gallery">
                <div class="flex items-center bg-white border border-zinc-200 rounded-full px-3.5 py-2 text-xs text-zinc-700 shadow-xs focus-within:border-zinc-400 transition w-44 sm:w-64">
                  <svg class="w-3.5 h-3.5 text-zinc-400 mr-2.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                  <input type="text" name="q" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="Cari di galeri foto..." class="bg-transparent outline-none w-full text-xs placeholder:text-zinc-400">
                  <?php if ($searchQuery): ?>
                    <a href="?tab=gallery" class="text-zinc-400 hover:text-zinc-600 text-xs ml-1">&times;</a>
                  <?php endif; ?>
                </div>
              </form>

              <!-- Button: + Tambah Foto (Single Button) -->
              <button type="button" onclick="document.getElementById('modalAddGallery').classList.remove('hidden')" class="bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-full px-4 sm:px-5 py-2.5 flex items-center gap-1.5 shadow-xs transition shrink-0 cursor-pointer">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>Tambah Foto</span>
              </button>

            <?php elseif ($tab === 'videos'): ?>
              <!-- Search Video Pill -->
              <form method="GET" action="" class="relative">
                <input type="hidden" name="tab" value="videos">
                <div class="flex items-center bg-white border border-zinc-200 rounded-full px-3.5 py-2 text-xs text-zinc-700 shadow-xs focus-within:border-zinc-400 transition w-44 sm:w-64">
                  <svg class="w-3.5 h-3.5 text-zinc-400 mr-2.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                  <input type="text" name="q" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="Cari video YouTube..." class="bg-transparent outline-none w-full text-xs placeholder:text-zinc-400">
                  <?php if ($searchQuery): ?>
                    <a href="?tab=videos" class="text-zinc-400 hover:text-zinc-600 text-xs ml-1">&times;</a>
                  <?php endif; ?>
                </div>
              </form>

              <!-- Button: + Tambah Video (Single Button) -->
              <button type="button" onclick="document.getElementById('modalAddVideo').classList.remove('hidden')" class="bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-full px-4 sm:px-5 py-2.5 flex items-center gap-1.5 shadow-xs transition shrink-0 cursor-pointer">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>Tambah Video</span>
              </button>

            <?php elseif ($tab === 'affiliate'): ?>
              <!-- Search Affiliate Pill -->
              <form method="GET" action="" class="relative">
                <input type="hidden" name="tab" value="affiliate">
                <div class="flex items-center bg-white border border-zinc-200 rounded-full px-3.5 py-2 text-xs text-zinc-700 shadow-xs focus-within:border-zinc-400 transition w-44 sm:w-64">
                  <svg class="w-3.5 h-3.5 text-zinc-400 mr-2.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                  <input type="text" name="q" value="<?= htmlspecialchars($searchQuery) ?>" placeholder="Cari link affiliate..." class="bg-transparent outline-none w-full text-xs placeholder:text-zinc-400">
                  <?php if ($searchQuery): ?>
                    <a href="?tab=affiliate" class="text-zinc-400 hover:text-zinc-600 text-xs ml-1">&times;</a>
                  <?php endif; ?>
                </div>
              </form>

              <!-- Button: + Tambah Link Affiliate -->
              <button type="button" onclick="openAddAffiliateModal()" class="bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-full px-4 sm:px-5 py-2.5 flex items-center gap-1.5 shadow-xs transition shrink-0 cursor-pointer">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                <span>Tambah Link Affiliate</span>
              </button>

            <?php elseif ($tab === 'users'): ?>
              <?php if ($usersSubTab === 'verifications'): ?>
                <a href="?tab=users" class="px-4 py-2 border border-zinc-200 rounded-full text-xs font-bold text-zinc-600 hover:bg-zinc-50 transition flex items-center gap-1.5 shadow-2xs">
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                  <span>Daftar Pengguna</span>
                </a>
              <?php else: ?>
                <a href="?tab=users&sub=verifications" class="bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-full px-3.5 sm:px-5 py-2 sm:py-2.5 flex items-center gap-1.5 shadow-xs transition shrink-0 cursor-pointer">
                  <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20">
                    <path fill-rule="evenodd" d="M6.267 3.455a3.066 3.066 0 001.745-.723 3.066 3.066 0 013.976 0 3.066 3.066 0 001.745.723 3.066 3.066 0 012.812 2.812c.051.643.304 1.254.723 1.745a3.066 3.066 0 010 3.976 3.066 3.066 0 00-.723 1.745 3.066 3.066 0 01-2.812 2.812 3.066 3.066 0 00-1.745.723 3.066 3.066 0 01-3.976 0 3.066 3.066 0 00-1.745-.723 3.066 3.066 0 01-2.812-2.812 3.066 3.066 0 00-.723-1.745 3.066 3.066 0 010-3.976 3.066 3.066 0 00.723-1.745 3.066 3.066 0 012.812-2.812zm7.44 5.252a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                  </svg>
                  <span>Data Verifikasi</span>
                  <?php if ($pendingVerifCount > 0): ?>
                    <span class="px-1.5 py-0.2 rounded-full bg-red-500 text-white text-[10px]"><?= $pendingVerifCount ?></span>
                  <?php endif; ?>
                </a>
              <?php endif; ?>

            <?php elseif ($tab === 'write'): ?>
              <a href="?tab=articles" class="px-4 py-2 border border-zinc-200 rounded-full text-xs font-bold text-zinc-600 hover:bg-zinc-50 transition">
                &larr; Kembali ke Daftar
              </a>
            <?php endif; ?>

          </div>
        </header>

        <!-- FLASH NOTIFICATIONS -->
        <div class="px-3 sm:px-6 lg:px-8 pt-3 sm:pt-4">
          <?php if (!empty($msg) || !empty($_GET['msg'])): ?>
            <div class="bg-green-50 text-green-800 p-3 sm:p-3.5 rounded-2xl border border-green-200 text-xs font-bold flex items-center justify-between">
              <span><?= htmlspecialchars($msg ?: $_GET['msg']) ?></span>
              <button onclick="this.parentElement.remove()" class="text-green-600 font-black text-sm">&times;</button>
            </div>
          <?php endif; ?>
          <?php if (!empty($err)): ?>
            <div class="bg-red-50 text-red-800 p-3 sm:p-3.5 rounded-2xl border border-red-200 text-xs font-bold flex items-center justify-between">
              <span><?= htmlspecialchars($err) ?></span>
              <button onclick="this.parentElement.remove()" class="text-red-600 font-black text-sm">&times;</button>
            </div>
          <?php endif; ?>
        </div>

        <!-- MODAL POP-UP SUKSES SIMPAN / UNGGAH ARTIKEL -->
        <?php if (!empty($_GET['success_modal'])): 
          $modalSavedSlug = $_GET['saved_slug'] ?? '';
          $modalIsPub = !empty($_GET['is_pub']);
          $modalMsg = $_GET['msg'] ?? 'Berita berhasil disimpan.';
        ?>
        <div id="modalArticleSuccess" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-[99999] flex items-center justify-center p-4">
          <div class="bg-white rounded-3xl max-w-md w-full p-6 sm:p-7 shadow-2xl text-center space-y-4 animate-in fade-in zoom-in-95 duration-200 border border-zinc-100">
            <div class="w-16 h-16 rounded-full bg-emerald-100 text-emerald-600 mx-auto flex items-center justify-center shadow-inner">
              <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
              </svg>
            </div>
            <div>
              <h3 class="text-lg font-black text-zinc-900 leading-tight">Berhasil!</h3>
              <p class="text-xs sm:text-sm text-zinc-600 font-medium mt-1.5 leading-relaxed">
                <?= htmlspecialchars($modalMsg) ?>
              </p>
            </div>

            <div class="pt-2 flex flex-col sm:flex-row items-center justify-center gap-2">
              <?php if ($modalIsPub && !empty($modalSavedSlug)): ?>
                <a href="/<?= htmlspecialchars($modalSavedSlug) ?>" target="_blank" class="w-full sm:w-auto px-5 py-2.5 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-xs transition flex items-center justify-center gap-1.5 cursor-pointer">
                  <span>Lihat Artikel Publik</span>
                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                </a>
              <?php endif; ?>
              <button type="button" onclick="closeArticleSuccessModal()" class="w-full sm:w-auto px-5 py-2.5 bg-zinc-100 hover:bg-zinc-200 text-zinc-800 font-bold text-xs rounded-xl transition cursor-pointer">
                Tutup
              </button>
            </div>
          </div>
        </div>
        <script>
          function closeArticleSuccessModal() {
            const m = document.getElementById('modalArticleSuccess');
            if (m) m.remove();
            // Bersihkan parameter success_modal dari URL tanpa reload
            const url = new URL(window.location);
            url.searchParams.delete('success_modal');
            url.searchParams.delete('saved_slug');
            url.searchParams.delete('is_pub');
            url.searchParams.delete('msg');
            window.history.replaceState({}, document.title, url.toString());
          }
        </script>
        <?php endif; ?>

        <!-- MAIN BODY VIEW -->
        <main class="p-3 sm:p-6 lg:p-8 flex-1">

          <!-- TAB: ARTICLES -->
          <?php if ($tab === 'articles'): ?>
            <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-3.5 sm:p-6 lg:p-8 min-h-[480px] flex flex-col justify-between">
              
              <?php if (empty($articles)): ?>
                <!-- EMPTY STATE (MATCHING SCREENSHOT) -->
                <div class="my-auto py-16 flex flex-col items-center justify-center text-center">
                  <div class="w-16 h-16 rounded-full border-2 border-zinc-300 flex items-center justify-center text-zinc-300 text-2xl font-bold mb-4 select-none">
                    !
                  </div>
                  <p class="text-zinc-500 font-medium text-sm">Tidak ada artikel yang ditemukan.</p>
                </div>
              <?php else: ?>
                <!-- ARTICLES DATA TABLE -->
                <div class="overflow-x-auto">
                  <table class="w-full text-left text-xs text-zinc-700">
                    <thead>
                      <tr class="border-b border-zinc-100 text-[11px] font-bold text-zinc-400 uppercase tracking-wider">
                        <th class="pb-3 px-2">Artikel</th>
                        <th class="pb-3 px-2">Kategori</th>
                        <th class="pb-3 px-2">Penulis</th>
                        <th class="pb-3 px-2">Status</th>
                        <th class="pb-3 px-2">Pembaca</th>
                        <th class="pb-3 px-2 text-right">Aksi</th>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                      <?php foreach ($articles as $art): ?>
                        <tr class="hover:bg-zinc-50/70 transition group">
                          <!-- Image + Title -->
                          <td class="py-3 px-2 max-w-sm">
                            <div class="flex items-center gap-3">
                              <?php if (!empty($art['image'])): ?>
                                <img src="<?= htmlspecialchars($art['image']) ?>" alt="Cover" class="w-12 h-12 rounded-xl object-cover border border-zinc-100 shrink-0">
                              <?php else: ?>
                                <div class="w-12 h-12 rounded-xl bg-zinc-100 text-zinc-400 flex items-center justify-center font-bold shrink-0">G</div>
                              <?php endif; ?>
                              <div>
                                <a href="?edit_art=<?= urlencode($art['id']) ?>" class="font-bold text-zinc-900 group-hover:text-[#CC0000] transition line-clamp-2">
                                  <?= htmlspecialchars($art['title']) ?>
                                </a>
                                <span class="text-[10px] text-zinc-400"><?= htmlspecialchars($art['date'] ?: date('d M Y', strtotime($art['created_at']))) ?></span>
                              </div>
                            </div>
                          </td>
                          <!-- Category -->
                          <td class="py-3 px-2">
                            <span class="px-2.5 py-1 bg-red-50 text-[#CC0000] rounded-lg font-bold text-[10px]">
                              <?= htmlspecialchars($art['category']) ?>
                            </span>
                          </td>
                          <!-- Author -->
                          <td class="py-3 px-2 font-medium text-zinc-600">
                            <?= htmlspecialchars($art['author'] ?: 'Redaksi GNN') ?>
                          </td>
                          <!-- Status -->
                          <td class="py-3 px-2">
                            <span class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase <?= ($art['status'] === 'publish') ? 'bg-emerald-50 text-emerald-700 border border-emerald-100' : 'bg-amber-50 text-amber-700 border border-amber-100' ?>">
                              <?= strtoupper($art['status'] ?: 'PUBLISH') ?>
                            </span>
                          </td>
                          <!-- Views -->
                          <td class="py-3 px-2 font-semibold text-zinc-500">
                            <?= number_format($art['views']) ?> views
                          </td>
                          <!-- Action Buttons -->
                          <td class="py-3 px-2 text-right">
                            <div class="inline-flex items-center gap-1.5">
                              <a href="?edit_art=<?= urlencode($art['id']) ?>" title="Edit" class="p-1.5 rounded-lg text-zinc-400 hover:text-blue-600 hover:bg-blue-50 transition">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                              </a>
                              <a href="/?article=<?= urlencode($art['id']) ?>" target="_blank" title="Lihat di Web" class="p-1.5 rounded-lg text-zinc-400 hover:text-zinc-800 hover:bg-zinc-100 transition">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                              </a>
                              <a href="?delete_art=<?= urlencode($art['id']) ?>" onclick="return confirm('Apakah Anda yakin ingin menghapus artikel ini?')" title="Hapus" class="p-1.5 rounded-lg text-zinc-400 hover:text-red-600 hover:bg-red-50 transition">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                              </a>
                            </div>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>

                <!-- Pagination Controls & Footer Summary (10 artikel/halaman) -->
                <?php
                  $pageStartIdx = ($artTotalFiltered > 0) ? ($artOffset + 1) : 0;
                  $pageEndIdx = min($artOffset + count($articles), $artTotalFiltered);
                  
                  // Query string builder untuk link navigasi pagination
                  function buildStudioPageUrl($targetPage, $status, $category, $q) {
                      $params = ['tab' => 'articles', 'p' => $targetPage];
                      if ($status && $status !== 'all') $params['status'] = $status;
                      if ($category && $category !== 'all') $params['category'] = $category;
                      if ($q) $params['q'] = $q;
                      return '?' . http_build_query($params);
                  }
                ?>
                <div class="mt-6 pt-4 border-t border-zinc-100 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs">
                  <!-- Info Data yang Ditampilkan -->
                  <div class="text-zinc-500 font-medium text-center sm:text-left">
                    Menampilkan <strong class="text-zinc-800"><?= $pageStartIdx ?> - <?= $pageEndIdx ?></strong> dari <strong class="text-zinc-800"><?= $artTotalFiltered ?></strong> artikel
                    <?php if ($artTotalFiltered < $totalArticlesCount): ?>
                      <span class="text-zinc-400 font-normal">(difilter dari <?= $totalArticlesCount ?> total)</span>
                    <?php endif; ?>
                  </div>

                  <!-- Pagination Buttons -->
                  <?php if ($artTotalPages > 1): ?>
                    <div class="inline-flex items-center gap-1.5 select-none">
                      <!-- Tombol Sebelumnya (Previous) -->
                      <?php if ($artPage > 1): ?>
                        <a href="<?= buildStudioPageUrl($artPage - 1, $filterStatus, $filterCategory, $searchQuery) ?>" class="px-3 py-1.5 rounded-xl border border-zinc-200 hover:border-zinc-300 hover:bg-zinc-50 text-zinc-700 font-bold transition flex items-center gap-1 shadow-2xs">
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                          <span>Sebelumnya</span>
                        </a>
                      <?php else: ?>
                        <span class="px-3 py-1.5 rounded-xl border border-zinc-100 bg-zinc-50/60 text-zinc-300 font-bold cursor-not-allowed flex items-center gap-1">
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                          <span>Sebelumnya</span>
                        </span>
                      <?php endif; ?>

                      <!-- Nomor Halaman -->
                      <div class="flex items-center gap-1">
                        <?php
                          $maxPagesToShow = 5;
                          $startPage = max(1, $artPage - 2);
                          $endPage = min($artTotalPages, $startPage + $maxPagesToShow - 1);
                          if ($endPage - $startPage < $maxPagesToShow - 1) {
                              $startPage = max(1, $endPage - $maxPagesToShow + 1);
                          }
                        ?>

                        <?php if ($startPage > 1): ?>
                          <a href="<?= buildStudioPageUrl(1, $filterStatus, $filterCategory, $searchQuery) ?>" class="w-8 h-8 rounded-xl border border-zinc-200 hover:bg-zinc-50 text-zinc-700 font-bold flex items-center justify-center transition shadow-2xs">1</a>
                          <?php if ($startPage > 2): ?>
                            <span class="px-1 text-zinc-300 font-bold">...</span>
                          <?php endif; ?>
                        <?php endif; ?>

                        <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                          <?php if ($i === $artPage): ?>
                            <span class="w-8 h-8 rounded-xl bg-[#CC0000] text-white font-extrabold flex items-center justify-center shadow-xs">
                              <?= $i ?>
                            </span>
                          <?php else: ?>
                            <a href="<?= buildStudioPageUrl($i, $filterStatus, $filterCategory, $searchQuery) ?>" class="w-8 h-8 rounded-xl border border-zinc-200 hover:border-zinc-300 hover:bg-zinc-50 text-zinc-700 font-bold flex items-center justify-center transition shadow-2xs">
                              <?= $i ?>
                            </a>
                          <?php endif; ?>
                        <?php endfor; ?>

                        <?php if ($endPage < $artTotalPages): ?>
                          <?php if ($endPage < $artTotalPages - 1): ?>
                            <span class="px-1 text-zinc-300 font-bold">...</span>
                          <?php endif; ?>
                          <a href="<?= buildStudioPageUrl($artTotalPages, $filterStatus, $filterCategory, $searchQuery) ?>" class="w-8 h-8 rounded-xl border border-zinc-200 hover:bg-zinc-50 text-zinc-700 font-bold flex items-center justify-center transition shadow-2xs"><?= $artTotalPages ?></a>
                        <?php endif; ?>
                      </div>

                      <!-- Tombol Selanjutnya (Next) -->
                      <?php if ($artPage < $artTotalPages): ?>
                        <a href="<?= buildStudioPageUrl($artPage + 1, $filterStatus, $filterCategory, $searchQuery) ?>" class="px-3 py-1.5 rounded-xl border border-zinc-200 hover:border-zinc-300 hover:bg-zinc-50 text-zinc-700 font-bold transition flex items-center gap-1 shadow-2xs">
                          <span>Berikutnya</span>
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        </a>
                      <?php else: ?>
                        <span class="px-3 py-1.5 rounded-xl border border-zinc-100 bg-zinc-50/60 text-zinc-300 font-bold cursor-not-allowed flex items-center gap-1">
                          <span>Berikutnya</span>
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        </span>
                      <?php endif; ?>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>

            </div>

          <!-- TAB: WRITE / EDIT ARTICLE -->
          <?php elseif ($tab === 'write'): ?>
            <div class="max-w-5xl mx-auto bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-6 lg:p-8">
              
              <!-- Form Header -->
              <div class="flex items-center justify-between pb-4 mb-6 border-b border-zinc-100">
                <div>
                  <h2 class="font-extrabold text-xl text-zinc-900 tracking-tight">
                    <?= $editArticle ? 'Edit Naskah Artikel' : 'Tulis Artikel Baru' ?>
                  </h2>
                  <p class="text-xs text-zinc-500 mt-0.5">Kelola penerbitan kabar baik, karya, dan inspirasi Nusantara</p>
                </div>
                <a href="?tab=articles" class="px-4 py-2 border border-zinc-200 hover:bg-zinc-50 rounded-full text-xs font-bold text-zinc-600 transition flex items-center gap-1.5 shadow-2xs">
                  <span>&times;</span>
                  <span>Batal &amp; Tutup</span>
                </a>
              </div>

              <?php include __DIR__ . '/../api/write_article_form.php'; ?>
            </div>

            <!-- MODAL: PILIH DARI GALERI FOTO (GOOGLE IMAGE SEARCH STYLE) -->
            <div id="modalGalleryPicker" class="fixed inset-0 bg-black/70 backdrop-blur-xs z-50 flex items-center justify-center p-3 sm:p-5 hidden">
              <div class="bg-white rounded-3xl max-w-4xl w-full shadow-2xl flex flex-col max-h-[90vh] overflow-hidden border border-zinc-200">
                
                <!-- Google Search Style Header -->
                <div class="p-5 sm:p-6 border-b border-zinc-100 bg-white shrink-0">
                  <div class="flex items-center justify-between gap-3 mb-3">
                    <div class="flex items-center gap-2.5">
                      <div class="w-8 h-8 rounded-xl bg-red-50 text-[#CC0000] flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                      </div>
                      <div>
                        <h3 class="font-extrabold text-sm sm:text-base text-zinc-900 leading-tight">Pencarian Foto Galeri Redaksi</h3>
                        <p class="text-[11px] text-zinc-500">Cari dan pilih foto yang cocok untuk dijadikan cover artikel</p>
                      </div>
                    </div>
                    <button type="button" onclick="closeGalleryPickerModal()" class="w-8 h-8 rounded-full bg-zinc-100 hover:bg-zinc-200 text-zinc-500 hover:text-zinc-800 flex items-center justify-center text-lg font-bold transition cursor-pointer">&times;</button>
                  </div>

                  <!-- Google-Style Search Bar -->
                  <div class="relative">
                    <div class="flex items-center bg-zinc-50 hover:bg-zinc-100/80 focus-within:bg-white border border-zinc-200 focus-within:border-red-500 rounded-full px-4 py-2.5 shadow-2xs transition-all duration-200 focus-within:shadow-md focus-within:ring-2 focus-within:ring-red-100">
                      <!-- Search Icon -->
                      <svg class="w-4 h-4 text-zinc-400 mr-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                      </svg>
                      
                      <!-- Input Search -->
                      <input type="text" id="gallerySearchInput" placeholder="Ketik kata kunci foto (misal: presiden, ikn, bromo, teknologi, sawah)..." oninput="filterGalleryPhotos()" class="w-full bg-transparent text-xs sm:text-sm text-zinc-800 placeholder-zinc-400 outline-none">
                      
                      <!-- Clear Search Button -->
                      <button type="button" id="gallerySearchClearBtn" onclick="clearGallerySearch()" class="hidden text-zinc-400 hover:text-zinc-600 ml-2 p-1 text-xs font-bold cursor-pointer">
                        ✕
                      </button>
                    </div>

                    <!-- Filter Tags / Quick Chips (Google Style) -->
                    <div class="flex items-center gap-1.5 overflow-x-auto pt-2.5 pb-0.5 no-scrollbar text-xs">
                      <span class="text-[11px] font-bold text-zinc-400 uppercase tracking-wider shrink-0 mr-1">Filter Cepat:</span>
                      <button type="button" onclick="setGalleryChipFilter('')" class="chip-filter px-3 py-1 rounded-full text-[11px] font-bold bg-zinc-900 text-white transition shrink-0 cursor-pointer" data-chip="">Semua Foto</button>
                      <button type="button" onclick="setGalleryChipFilter('ikn')" class="chip-filter px-3 py-1 rounded-full text-[11px] font-bold bg-zinc-100 hover:bg-zinc-200 text-zinc-600 transition shrink-0 cursor-pointer" data-chip="ikn">IKN &amp; Infrastruktur</button>
                      <button type="button" onclick="setGalleryChipFilter('alam')" class="chip-filter px-3 py-1 rounded-full text-[11px] font-bold bg-zinc-100 hover:bg-zinc-200 text-zinc-600 transition shrink-0 cursor-pointer" data-chip="alam">Pariwisata &amp; Alam</button>
                      <button type="button" onclick="setGalleryChipFilter('budaya')" class="chip-filter px-3 py-1 rounded-full text-[11px] font-bold bg-zinc-100 hover:bg-zinc-200 text-zinc-600 transition shrink-0 cursor-pointer" data-chip="budaya">Budaya &amp; Tradisi</button>
                      <button type="button" onclick="setGalleryChipFilter('ekonomi')" class="chip-filter px-3 py-1 rounded-full text-[11px] font-bold bg-zinc-100 hover:bg-zinc-200 text-zinc-600 transition shrink-0 cursor-pointer" data-chip="ekonomi">Ekonomi &amp; Bisnis</button>
                      <button type="button" onclick="setGalleryChipFilter('teknologi')" class="chip-filter px-3 py-1 rounded-full text-[11px] font-bold bg-zinc-100 hover:bg-zinc-200 text-zinc-600 transition shrink-0 cursor-pointer" data-chip="teknologi">Teknologi &amp; Sains</button>
                      <button type="button" onclick="setGalleryChipFilter('tokoh')" class="chip-filter px-3 py-1 rounded-full text-[11px] font-bold bg-zinc-100 hover:bg-zinc-200 text-zinc-600 transition shrink-0 cursor-pointer" data-chip="tokoh">Tokoh &amp; Pemimpin</button>
                    </div>
                  </div>
                </div>

                <!-- Photos Grid (Google Image Results Style) -->
                <div class="overflow-y-auto flex-1 p-4 sm:p-6 bg-zinc-50/50">
                  <div class="flex items-center justify-between mb-3 text-xs text-zinc-500 font-semibold px-1">
                    <span id="galleryResultCount">Menampilkan seluruh foto redaksi</span>
                    <span class="text-[11px] text-zinc-400">Klik foto untuk memilih</span>
                  </div>

                  <div id="galleryGridContainer" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3 sm:gap-4">
                    <?php foreach ($gallery as $gItem): 
                      $gTitle = $gItem['title'] ?? 'Foto Galeri';
                      $gCaption = $gItem['caption'] ?? $gTitle;
                      $gAuthor = $gItem['author'] ?? 'Redaksi GNN';
                      $gKeywords = strtolower($gTitle . ' ' . $gCaption . ' ' . $gAuthor);
                    ?>
                      <div class="gallery-photo-card group bg-white rounded-2xl overflow-hidden border border-zinc-200/90 hover:border-red-500 hover:shadow-lg transition-all duration-200 flex flex-col cursor-pointer"
                           data-title="<?= htmlspecialchars($gTitle, ENT_QUOTES) ?>"
                           data-caption="<?= htmlspecialchars($gCaption, ENT_QUOTES) ?>"
                           data-keywords="<?= htmlspecialchars($gKeywords, ENT_QUOTES) ?>"
                           onclick="selectGalleryPhoto('<?= htmlspecialchars($gItem['image_url'], ENT_QUOTES) ?>', '<?= htmlspecialchars($gCaption, ENT_QUOTES) ?>', '<?= htmlspecialchars($gAuthor, ENT_QUOTES) ?>')">
                        
                        <!-- Image Container with Clean Aspect Ratio -->
                        <div class="relative aspect-4/3 w-full bg-zinc-100 overflow-hidden">
                          <img src="<?= htmlspecialchars($gItem['image_url']) ?>" alt="<?= htmlspecialchars($gTitle) ?>" loading="lazy" class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300">
                          
                          <!-- Hover Overlay Pill -->
                          <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity duration-200 flex items-center justify-center p-2">
                            <span class="px-3 py-1.5 bg-[#CC0000] text-white font-bold text-[11px] rounded-full shadow-md flex items-center gap-1.5 transform scale-90 group-hover:scale-100 transition">
                              <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                              Gunakan Foto
                            </span>
                          </div>
                        </div>

                        <!-- Card Info -->
                        <div class="p-2.5 sm:p-3 flex-1 flex flex-col justify-between">
                          <h4 class="font-bold text-xs text-zinc-900 group-hover:text-[#CC0000] transition line-clamp-2 leading-snug">
                            <?= htmlspecialchars($gTitle) ?>
                          </h4>
                          <div class="mt-1.5 flex items-center justify-between text-[10px] text-zinc-400">
                            <span class="truncate"><?= htmlspecialchars($gAuthor) ?></span>
                            <span class="text-zinc-300 shrink-0">•</span>
                            <span class="shrink-0 font-mono text-[9px] text-zinc-400">16:9</span>
                          </div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>

                  <!-- Empty State -->
                  <div id="galleryEmptyState" class="hidden py-16 text-center">
                    <div class="w-14 h-14 rounded-2xl bg-zinc-100 text-zinc-400 flex items-center justify-center mx-auto mb-3">
                      <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <h4 class="font-extrabold text-sm text-zinc-700">Tidak ada foto yang cocok</h4>
                    <p class="text-xs text-zinc-400 mt-1">Coba kata kunci lain atau gunakan tombol unggah gambar sendiri.</p>
                    <button type="button" onclick="clearGallerySearch()" class="mt-4 px-4 py-2 bg-zinc-100 hover:bg-zinc-200 text-zinc-700 font-bold text-xs rounded-xl transition cursor-pointer">
                      Tampilkan Semua Foto
                    </button>
                  </div>

                  <?php if (empty($gallery)): ?>
                    <div class="py-16 text-center text-xs text-zinc-400">
                      Belum ada foto tersimpan di galeri redaksi. Silakan gunakan tombol Unggah Gambar.
                    </div>
                  <?php endif; ?>
                </div>

                <!-- Footer -->
                <div class="p-4 border-t border-zinc-100 bg-white flex items-center justify-between shrink-0">
                  <div class="text-[11px] text-zinc-400 flex items-center gap-1.5">
                    <span>💡 Tip: Foto yang Anda pilih dapat langsung dipotong / diatur rasio pada pratinjau cover.</span>
                  </div>
                  <button type="button" onclick="closeGalleryPickerModal()" class="px-5 py-2 text-xs font-bold text-zinc-600 bg-zinc-100 hover:bg-zinc-200 rounded-xl transition cursor-pointer">Tutup</button>
                </div>

              </div>
            </div>

            <!-- MODAL: POTONG & ATUR RASIO FOTO -->
            <div id="modalCropRatio" class="fixed inset-0 bg-black/80 backdrop-blur-xs z-50 flex items-center justify-center p-3 sm:p-4 hidden">
              <div class="bg-white rounded-3xl max-w-xl w-full shadow-2xl overflow-hidden flex flex-col max-h-[95vh] animate-in fade-in zoom-in-95 duration-200">
                <div class="px-5 py-3.5 border-b border-zinc-100 flex items-center justify-between bg-zinc-50">
                  <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-red-50 text-[#CC0000] flex items-center justify-center font-bold">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v16h16M8 4v8a2 2 0 002 2h8"/></svg>
                    </div>
                    <div>
                      <h3 class="font-extrabold text-sm sm:text-base text-zinc-900 leading-tight">Potong &amp; Geser Foto Cover</h3>
                      <p class="text-[11px] text-zinc-500">File asli tetap utuh di database, cover tampil terpotong presisi</p>
                    </div>
                  </div>
                  <button type="button" onclick="closeCropRatioModal()" class="w-8 h-8 rounded-full bg-zinc-200/80 hover:bg-zinc-300 text-zinc-600 flex items-center justify-center text-lg font-bold transition cursor-pointer">&times;</button>
                </div>

                <div class="p-4 sm:p-5 space-y-4 overflow-y-auto">
                  <!-- Interactive Viewport -->
                  <div id="cropInteractiveViewport" class="relative w-full aspect-video bg-zinc-950 rounded-2xl overflow-hidden border-2 border-zinc-300 select-none flex items-center justify-center cursor-grab active:cursor-grabbing shadow-inner">
                    <img id="cropModalPreview" src="" alt="Preview" class="max-w-none max-h-none select-none pointer-events-none transition-transform duration-75">

                    <!-- Grid Overlay -->
                    <div class="absolute inset-0 grid grid-cols-3 grid-rows-3 pointer-events-none">
                      <div class="border-r border-b border-white/25"></div>
                      <div class="border-r border-b border-white/25"></div>
                      <div class="border-b border-white/25"></div>
                      <div class="border-r border-b border-white/25"></div>
                      <div class="border-r border-b border-white/25"></div>
                      <div class="border-b border-white/25"></div>
                      <div class="border-r border-white/25"></div>
                      <div class="border-r border-white/25"></div>
                      <div></div>
                    </div>

                    <!-- Drag Hint Overlay -->
                    <div class="absolute bottom-2.5 left-1/2 -translate-x-1/2 bg-black/70 backdrop-blur-xs text-white text-[10px] font-bold px-3 py-1 rounded-full flex items-center gap-1.5 pointer-events-none shadow-md">
                      <span>🖐️ Geser foto untuk menentukan area fokus cover</span>
                    </div>
                  </div>

                  <!-- Zoom Controls -->
                  <div class="px-4 py-2.5 bg-zinc-900 rounded-2xl flex items-center justify-between gap-3 text-white">
                    <div class="flex items-center gap-2.5 flex-1">
                      <span class="text-xs text-zinc-400 font-bold">Zoom:</span>
                      <input type="range" id="cropZoomSlider" min="1" max="3" step="0.05" value="1" oninput="handleCropZoomChange(parseFloat(this.value))" class="w-full accent-red-600 cursor-pointer h-1.5">
                      <span id="cropZoomLabel" class="text-xs font-mono font-bold text-zinc-300 w-12 text-right">100%</span>
                    </div>
                    <button type="button" onclick="resetCropModalPanZoom()" class="px-3 py-1 bg-zinc-800 hover:bg-zinc-700 text-zinc-200 text-xs font-bold rounded-xl transition cursor-pointer">
                      Reset
                    </button>
                  </div>

                  <!-- Quick Position Presets -->
                  <div class="flex items-center justify-between gap-2 pt-1">
                    <span class="text-[11px] font-bold text-zinc-500 uppercase tracking-wider">Fokus Cepat:</span>
                    <div class="flex items-center gap-1.5">
                      <button type="button" onclick="setQuickFocusPreset('top')" class="px-3 py-1.5 border border-zinc-200 hover:border-red-600 text-zinc-700 text-xs font-bold rounded-xl transition">Atas (Top)</button>
                      <button type="button" onclick="setQuickFocusPreset('center')" class="px-3 py-1.5 border border-zinc-200 hover:border-red-600 text-zinc-700 text-xs font-bold rounded-xl transition">Tengah (Center)</button>
                      <button type="button" onclick="setQuickFocusPreset('bottom')" class="px-3 py-1.5 border border-zinc-200 hover:border-red-600 text-zinc-700 text-xs font-bold rounded-xl transition">Bawah (Bottom)</button>
                    </div>
                  </div>
                </div>

                <div class="px-5 py-3 border-t border-zinc-100 flex items-center justify-between bg-zinc-50">
                  <span class="text-[11px] text-zinc-500 font-medium">16:9 Standard Portal Frame</span>
                  <div class="flex items-center gap-2">
                    <button type="button" onclick="closeCropRatioModal()" class="px-4 py-2 text-xs font-bold text-zinc-600 bg-zinc-200 hover:bg-zinc-300 rounded-xl transition cursor-pointer">Batal</button>
                    <button type="button" onclick="applyCropSetting()" class="px-5 py-2 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-md transition cursor-pointer">Terapkan Pengaturan</button>
                  </div>
                </div>
              </div>
            </div>

            <!-- MODAL: SISIPKAN FOTO / SLIDE FOTO (CAROUSEL) KE DALAM NASKAH -->
            <div id="modalInsertArticlePhoto" style="display: none;" class="fixed inset-0 bg-black/70 backdrop-blur-xs z-[9999] flex items-center justify-center p-3 sm:p-4">
              <div class="bg-white rounded-3xl max-w-2xl w-full p-5 sm:p-6 shadow-2xl space-y-4 animate-in fade-in zoom-in-95 duration-200 flex flex-col max-h-[92vh] overflow-hidden">
                
                <!-- Modal Header -->
                <div class="flex items-center justify-between pb-3 border-b border-zinc-100 shrink-0">
                  <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-red-50 text-[#CC0000] flex items-center justify-center font-bold">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    </div>
                    <div>
                      <h3 id="inlinePhotoModalTitle" class="font-extrabold text-sm sm:text-base text-zinc-900 leading-tight">Sisipkan Foto ke Dalam Naskah</h3>
                      <p id="inlinePhotoModalDesc" class="text-[11px] text-zinc-500">Pilih format Foto Tunggal atau Slide Foto (Carousel)</p>
                    </div>
                  </div>
                  <button type="button" onclick="closeInsertPhotoModal()" class="w-7 h-7 rounded-full hover:bg-zinc-100 text-zinc-400 hover:text-zinc-700 text-xl font-bold flex items-center justify-center cursor-pointer">&times;</button>
                </div>

                <!-- Tabs Mode: Foto Tunggal vs Slide Foto (Carousel) -->
                <div class="flex items-center gap-2 p-1 bg-zinc-100 rounded-2xl shrink-0">
                  <button type="button" id="tabBtnSinglePhoto" onclick="switchInsertPhotoMode('single')" class="flex-1 py-2 text-xs font-bold rounded-xl transition bg-white text-zinc-900 shadow-2xs cursor-pointer flex items-center justify-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    <span>Foto Tunggal</span>
                  </button>
                  <button type="button" id="tabBtnSlidePhoto" onclick="switchInsertPhotoMode('slide')" class="flex-1 py-2 text-xs font-bold rounded-xl transition text-zinc-500 hover:text-zinc-900 cursor-pointer flex items-center justify-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-zinc-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/></svg>
                    <span>Slide Foto (Carousel)</span>
                  </button>
                </div>

                <!-- Aspect Ratio Selector (Berlaku untuk Foto Tunggal maupun Slide) -->
                <div class="p-3 bg-zinc-50 border border-zinc-200/80 rounded-2xl shrink-0 space-y-1.5">
                  <div class="flex items-center justify-between">
                    <span class="text-[11px] font-extrabold text-zinc-700 uppercase tracking-wider flex items-center gap-1.5">
                      <svg class="w-3.5 h-3.5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/></svg>
                      <span>Rasio Aspek Foto (Aspect Ratio)</span>
                    </span>
                    <span class="text-[10px] text-zinc-400 font-medium">Default: 16:9 Landscape</span>
                  </div>
                  <div class="flex items-center gap-1.5 overflow-x-auto pb-1 text-xs font-bold">
                    <button type="button" onclick="setInlinePhotoRatio('16:9')" id="ratioBtn_16_9" class="px-3 py-1.5 rounded-xl border transition cursor-pointer bg-red-50 text-[#CC0000] border-red-300 font-extrabold shadow-2xs">
                      16:9 Landscape
                    </button>
                    <button type="button" onclick="setInlinePhotoRatio('4:3')" id="ratioBtn_4_3" class="px-3 py-1.5 rounded-xl border transition cursor-pointer bg-white text-zinc-600 border-zinc-200 hover:border-zinc-300">
                      4:3 Klasik
                    </button>
                    <button type="button" onclick="setInlinePhotoRatio('1:1')" id="ratioBtn_1_1" class="px-3 py-1.5 rounded-xl border transition cursor-pointer bg-white text-zinc-600 border-zinc-200 hover:border-zinc-300">
                      1:1 Persegi
                    </button>
                    <button type="button" onclick="setInlinePhotoRatio('4:5')" id="ratioBtn_4_5" class="px-3 py-1.5 rounded-xl border transition cursor-pointer bg-white text-zinc-600 border-zinc-200 hover:border-zinc-300">
                      4:5 Portrait
                    </button>
                    <button type="button" onclick="setInlinePhotoRatio('9:16')" id="ratioBtn_9_16" class="px-3 py-1.5 rounded-xl border transition cursor-pointer bg-white text-zinc-600 border-zinc-200 hover:border-zinc-300">
                      9:16 Vertical
                    </button>
                  </div>
                </div>

                <div class="overflow-y-auto flex-1 space-y-4 pr-1">
                  
                  <!-- PANE 1: FOTO TUNGGAL -->
                  <div id="paneSinglePhoto" class="space-y-3.5">
                    <!-- Area Unggah / Drop -->
                    <div onclick="document.getElementById('fileUploadArticleInline').click()" class="border-2 border-dashed border-zinc-300 hover:border-[#CC0000] rounded-2xl p-4 text-center cursor-pointer bg-zinc-50/70 hover:bg-red-50/20 transition group">
                      <input type="file" id="fileUploadArticleInline" accept="image/*" class="hidden" onchange="handleArticleImageSelected(this)">
                      <div class="flex flex-col items-center justify-center gap-1.5">
                        <div class="w-9 h-9 rounded-full bg-white shadow-2xs border border-zinc-200 group-hover:border-red-300 flex items-center justify-center text-zinc-600 group-hover:text-[#CC0000] transition">
                          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        </div>
                        <span class="text-xs font-bold text-zinc-800">Klik untuk Pilih &amp; Unggah / Ganti Foto</span>
                        <span class="text-[10px] text-zinc-400">JPG, PNG, WebP (Otomatis kompres jernih &le; 60 KB)</span>
                      </div>
                    </div>

                    <!-- Live Interactive Preview Box (Aspect Ratio & Position) -->
                    <div id="inlinePhotoPreviewContainer" class="hidden space-y-2">
                      <div class="flex items-center justify-between text-[11px] font-bold text-zinc-500">
                        <span class="flex items-center gap-1.5">
                          <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                          <span>Pratinjau Crop &amp; Posisi Foto</span>
                        </span>
                        <div class="flex items-center gap-2">
                          <span id="inlinePhotoSizeBadge" class="text-zinc-400 font-mono text-[10px]"></span>
                          <button type="button" onclick="openCropPositionModalForSingle()" class="text-[#CC0000] hover:underline text-xs font-bold flex items-center gap-1 cursor-pointer">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v16h16M8 4v8a2 2 0 002 2h8"/></svg>
                            <span>Atur Posisi Crop (Geser)</span>
                          </button>
                        </div>
                      </div>

                      <div id="inlineSingleViewport" class="w-full aspect-video rounded-2xl overflow-hidden border border-zinc-200 bg-zinc-950 relative shadow-2xs group">
                        <img id="inlinePhotoPreviewImg" src="" alt="Pratinjau Foto" style="object-position: 50% 50%;" class="w-full h-full object-cover select-none">
                        <!-- Caption Layer Overlay Preview -->
                        <div class="absolute bottom-0 inset-x-0 bg-gradient-to-t from-black/90 via-black/55 to-transparent p-3 pt-6 text-left text-white pointer-events-none">
                          <div id="inlinePreviewOverlayCaption" class="text-[11px] font-semibold leading-tight line-clamp-1">Keterangan foto akan muncul di sini...</div>
                          <div id="inlinePreviewOverlayCredit" class="text-[10px] text-zinc-300 mt-0.5">Foto: Dok. Redaksi</div>
                        </div>
                      </div>
                    </div>

                    <!-- Keterangan & Kredit Foto Tunggal -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                      <div>
                        <label class="block text-[11px] font-bold text-zinc-700 uppercase tracking-wider mb-1">
                          Keterangan / Caption Foto
                        </label>
                        <input type="text" id="inlinePhotoCaption" oninput="updateSinglePreviewOverlay()" placeholder="Contoh: Suasana peluncuran program..." class="w-full px-3 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                      </div>
                      <div>
                        <label class="block text-[11px] font-bold text-zinc-700 uppercase tracking-wider mb-1">
                          Kredit Foto
                        </label>
                        <input type="text" id="inlinePhotoCredit" oninput="updateSinglePreviewOverlay()" placeholder="Contoh: Dok. Redaksi / Antara" class="w-full px-3 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                      </div>
                    </div>
                  </div>

                  <!-- PANE 2: SLIDE FOTO (CAROUSEL) -->
                  <div id="paneSlidePhoto" class="hidden space-y-3.5">
                    <!-- Area Unggah Banyak Foto -->
                    <div onclick="document.getElementById('fileUploadArticleSlide').click()" class="border-2 border-dashed border-zinc-300 hover:border-[#CC0000] rounded-2xl p-4 text-center cursor-pointer bg-zinc-50/70 hover:bg-red-50/20 transition group">
                      <input type="file" id="fileUploadArticleSlide" accept="image/*" multiple class="hidden" onchange="handleArticleSlideImagesSelected(this)">
                      <div class="flex flex-col items-center justify-center gap-1.5">
                        <div class="w-9 h-9 rounded-full bg-white shadow-2xs border border-zinc-200 group-hover:border-red-300 flex items-center justify-center text-zinc-600 group-hover:text-[#CC0000] transition">
                          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        </div>
                        <span class="text-xs font-bold text-zinc-800">Klik untuk Tambah Foto Slide</span>
                        <span class="text-[10px] text-zinc-400">Pilih 2 atau lebih foto (seluruh foto menggunakan 1 rasio yang sama)</span>
                      </div>
                    </div>

                    <!-- Slide Thumbnails Grid List dengan Input Deskripsi & Kredit per Foto -->
                    <div id="slideListContainer" class="hidden space-y-3">
                      <div class="flex items-center justify-between text-xs font-bold text-zinc-700 pb-1 border-b border-zinc-100">
                        <span id="slideCountLabel">0 Foto Terpilih</span>
                        <button type="button" onclick="document.getElementById('fileUploadArticleSlide').click()" class="text-[#CC0000] hover:underline text-[11px] font-bold">+ Tambah Foto Lagi</button>
                      </div>
                      <div id="slideThumbsList" class="space-y-3 max-h-72 overflow-y-auto p-1 pr-2">
                        <!-- Items rendered by JS -->
                      </div>
                    </div>
                  </div>

                </div>

                <!-- Footer Actions -->
                <div class="pt-3 border-t border-zinc-100 flex items-center justify-end gap-2 shrink-0">
                  <button type="button" onclick="closeInsertPhotoModal()" class="px-4 py-2 text-xs font-bold text-zinc-500 hover:text-zinc-800 cursor-pointer">Batal</button>
                  <button type="button" id="btnConfirmInsertPhoto" onclick="confirmInsertArticlePhoto()" disabled class="px-5 py-2.5 bg-[#CC0000] hover:bg-red-700 disabled:opacity-50 text-white font-bold text-xs rounded-xl shadow-xs transition cursor-pointer">
                    Sisipkan ke Naskah
                  </button>
                </div>
              </div>
            </div>

            <!-- MODAL KHUSUS ATUR POSISI FOTO (CROP & DRAG PAN) UNTUK FOTO DI NASKAH -->
            <div id="modalInlineCropAdjuster" class="fixed inset-0 bg-black/85 backdrop-blur-xs z-[10000] flex items-center justify-center p-3 sm:p-4 hidden">
              <div class="bg-white rounded-3xl max-w-lg w-full shadow-2xl overflow-hidden flex flex-col max-h-[92vh] animate-in fade-in zoom-in-95 duration-200">
                <div class="px-5 py-3.5 border-b border-zinc-100 flex items-center justify-between bg-zinc-50">
                  <div class="flex items-center gap-2">
                    <span class="w-7 h-7 rounded-lg bg-red-50 text-[#CC0000] flex items-center justify-center font-black text-xs">&#9986;</span>
                    <h4 class="font-extrabold text-sm text-zinc-900">Atur Posisi Crop Foto</h4>
                  </div>
                  <button type="button" onclick="closeInlineCropAdjuster()" class="w-7 h-7 rounded-full bg-zinc-200/80 hover:bg-zinc-300 text-zinc-600 flex items-center justify-center text-lg font-bold transition cursor-pointer">&times;</button>
                </div>

                <div class="p-4 space-y-3 overflow-y-auto">
                  <div id="inlineCropViewport" class="relative w-full aspect-video bg-zinc-950 rounded-2xl overflow-hidden border-2 border-zinc-300 select-none flex items-center justify-center cursor-grab active:cursor-grabbing shadow-inner">
                    <img id="inlineCropImg" src="" alt="Crop Preview" class="max-w-none max-h-none select-none pointer-events-none transition-transform duration-75">
                    <!-- Rule of Thirds Grid -->
                    <div class="absolute inset-0 grid grid-cols-3 grid-rows-3 pointer-events-none">
                      <div class="border-r border-b border-white/20"></div>
                      <div class="border-r border-b border-white/20"></div>
                      <div class="border-b border-white/20"></div>
                      <div class="border-r border-b border-white/20"></div>
                      <div class="border-r border-b border-white/20"></div>
                      <div class="border-b border-white/20"></div>
                      <div class="border-r border-b border-white/20"></div>
                      <div class="border-r border-b border-white/20"></div>
                      <div></div>
                    </div>
                    <div class="absolute bottom-2 left-1/2 -translate-x-1/2 bg-black/75 backdrop-blur-xs text-white text-[10px] font-bold px-2.5 py-0.5 rounded-full pointer-events-none">
                      🖐️ Geser foto untuk atur fokus
                    </div>
                  </div>

                  <!-- Focus Presets -->
                  <div class="flex items-center justify-between gap-1 text-xs font-bold pt-1">
                    <span class="text-[11px] text-zinc-500 font-bold uppercase">Fokus Cepat:</span>
                    <div class="flex items-center gap-1.5">
                      <button type="button" onclick="setInlineQuickFocus('top')" class="px-2.5 py-1 border border-zinc-200 hover:border-red-600 text-zinc-700 text-xs font-bold rounded-lg transition">Atas</button>
                      <button type="button" onclick="setInlineQuickFocus('center')" class="px-2.5 py-1 border border-zinc-200 hover:border-red-600 text-zinc-700 text-xs font-bold rounded-lg transition">Tengah</button>
                      <button type="button" onclick="setInlineQuickFocus('bottom')" class="px-2.5 py-1 border border-zinc-200 hover:border-red-600 text-zinc-700 text-xs font-bold rounded-lg transition">Bawah</button>
                    </div>
                  </div>
                </div>

                <div class="px-5 py-3 border-t border-zinc-100 flex items-center justify-end gap-2 bg-zinc-50">
                  <button type="button" onclick="closeInlineCropAdjuster()" class="px-4 py-2 text-xs font-bold text-zinc-600 bg-zinc-200 hover:bg-zinc-300 rounded-xl transition cursor-pointer">Batal</button>
                  <button type="button" onclick="applyInlineCropAdjuster()" class="px-5 py-2 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-md transition cursor-pointer">Terapkan Posisi</button>
                </div>
              </div>
            </div>

            <!-- MODAL: SISIPKAN MEDIA SOSIAL DENGAN PREVIEW (FACEBOOK, INSTAGRAM, X / TWITTER, YOUTUBE) -->
            <div id="modalSocialEmbed" style="display: none;" class="fixed inset-0 bg-black/60 backdrop-blur-xs z-[9999] flex items-center justify-center p-4">
              <div class="bg-white rounded-3xl max-w-xl w-full p-6 shadow-2xl space-y-4 animate-in fade-in zoom-in-95 duration-200">
                <div class="flex items-center justify-between pb-3 border-b border-zinc-100">
                  <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                    </div>
                    <div>
                      <h3 class="font-extrabold text-sm sm:text-base text-zinc-900 leading-tight">Sisipkan Media Sosial di Naskah</h3>
                      <p class="text-[11px] text-zinc-500">Mendukung Facebook, Instagram, X (Twitter), dan YouTube dengan pratinjau langsung</p>
                    </div>
                  </div>
                  <button type="button" onclick="closeSocialEmbedModal()" class="w-7 h-7 rounded-full hover:bg-zinc-100 text-zinc-400 hover:text-zinc-700 text-xl font-bold flex items-center justify-center">&times;</button>
                </div>

                <div class="space-y-4">
                  <!-- Platform Tabs -->
                  <div class="grid grid-cols-4 gap-1.5 p-1 bg-zinc-100 rounded-2xl">
                    <button type="button" onclick="setSocialPlatform('youtube')" id="tabSocialYoutube" class="py-2 text-xs font-bold rounded-xl transition flex items-center justify-center gap-1.5 bg-red-600 text-white shadow-xs">
                      <span>YouTube</span>
                    </button>
                    <button type="button" onclick="setSocialPlatform('instagram')" id="tabSocialInstagram" class="py-2 text-xs font-bold rounded-xl transition flex items-center justify-center gap-1.5 text-zinc-600 hover:text-zinc-900">
                      <span>Instagram</span>
                    </button>
                    <button type="button" onclick="setSocialPlatform('twitter')" id="tabSocialTwitter" class="py-2 text-xs font-bold rounded-xl transition flex items-center justify-center gap-1.5 text-zinc-600 hover:text-zinc-900">
                      <span>X (Twitter)</span>
                    </button>
                    <button type="button" onclick="setSocialPlatform('facebook')" id="tabSocialFacebook" class="py-2 text-xs font-bold rounded-xl transition flex items-center justify-center gap-1.5 text-zinc-600 hover:text-zinc-900">
                      <span>Facebook</span>
                    </button>
                  </div>

                  <!-- Input URL -->
                  <div>
                    <label class="block text-xs font-bold text-zinc-700 uppercase tracking-wider mb-1" id="socialUrlLabel">
                      URL Video YouTube
                    </label>
                    <div class="flex gap-2">
                      <input type="url" id="socialEmbedUrlInput" placeholder="https://www.youtube.com/watch?v=..." class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none font-mono" oninput="handleSocialUrlInput(this.value)">
                      <button type="button" onclick="generateSocialPreview()" class="px-4 py-2.5 bg-zinc-900 hover:bg-zinc-800 text-white font-bold text-xs rounded-xl transition shrink-0">
                        Pratinjau
                      </button>
                    </div>
                  </div>

                  <!-- Live Interactive Preview Box -->
                  <div class="border border-zinc-200 rounded-2xl p-3 bg-zinc-50/70 space-y-2">
                    <div class="flex items-center justify-between">
                      <span class="text-[11px] font-bold text-zinc-500 uppercase tracking-wider flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        Pratinjau Tampilan di Tengah Paragraf
                      </span>
                    </div>

                    <div id="socialPreviewArea" class="min-h-[160px] max-h-[340px] overflow-y-auto rounded-xl bg-white border border-zinc-200 flex items-center justify-center p-3 text-xs text-zinc-400">
                      Masukkan URL di atas dan klik "Pratinjau" untuk melihat tampilan embed media sosial.
                    </div>
                  </div>
                </div>

                <div class="pt-3 border-t border-zinc-100 flex items-center justify-end gap-2">
                  <button type="button" onclick="closeSocialEmbedModal()" class="px-4 py-2 text-xs font-bold text-zinc-500 hover:text-zinc-800">Batal</button>
                  <button type="button" id="btnConfirmSocialEmbed" onclick="confirmInsertSocialEmbed()" disabled class="px-5 py-2.5 bg-[#CC0000] hover:bg-red-700 disabled:opacity-50 text-white font-bold text-xs rounded-xl shadow-xs transition cursor-pointer">
                    Sisipkan ke Tengah Paragraf
                  </button>
                </div>
              </div>
            </div>

          <!-- TAB: KELOLA SERIES (CERITA BERSAMBUNG / PLAYLIST ARTIKEL) -->
          <?php elseif ($tab === 'series'): ?>
            <?php
              $allSeries = [];
              try {
                $seriesStmt = $db->query("SELECT s.*, (SELECT COUNT(*) FROM articles WHERE series_id = s.id) AS episode_count FROM series s ORDER BY s.created_at DESC");
                $allSeries = $seriesStmt->fetchAll();
              } catch (Exception $e) {}
            ?>
            <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-3.5 sm:p-6 lg:p-8 min-h-[480px]">
              <div class="pb-4 mb-6 border-b border-zinc-100">
                <h2 class="text-base font-extrabold text-zinc-900">Kumpulan Cerita Bersambung &amp; Playlist</h2>
                <p class="text-xs text-zinc-500 mt-0.5">Kelompokkan artikel-artikel berseri agar pembaca dapat menikmati episode demi episode secara berurutan.</p>
              </div>

              <?php if (empty($allSeries)): ?>
                <div class="py-16 text-center text-zinc-400">
                  <div class="w-16 h-16 rounded-full bg-red-50 text-[#CC0000] flex items-center justify-center mx-auto mb-3">
                    <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                  </div>
                  <h3 class="text-sm font-bold text-zinc-700">Belum Ada Cerita Bersambung</h3>
                  <p class="text-xs text-zinc-400 mt-1 max-w-sm mx-auto">Klik tombol <strong>"+ Buat Series Baru"</strong> di kanan atas untuk membuat kelompok artikel berseri pertama Anda.</p>
                </div>
              <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                  <?php foreach ($allSeries as $ser): ?>
                    <div class="rounded-2xl border border-zinc-200 shadow-xs bg-white overflow-hidden hover:shadow-md transition flex flex-col justify-between group">
                      <div>
                        <!-- Cover Image -->
                        <div class="aspect-video w-full bg-zinc-100 relative overflow-hidden">
                          <img src="<?= htmlspecialchars($ser['cover_image'] ?: 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=800&q=80') ?>" alt="<?= htmlspecialchars($ser['title']) ?>" class="w-full h-full object-cover group-hover:scale-103 transition duration-300">
                          <span class="absolute top-2 left-2 px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-black/75 text-white backdrop-blur-xs">
                            <?= htmlspecialchars($ser['category'] ?: 'KABAR BAIK') ?>
                          </span>
                          <span class="absolute bottom-2 right-2 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-[#CC0000] text-white shadow-xs">
                            <?= intval($ser['episode_count']) ?> Episode
                          </span>
                        </div>

                        <!-- Info -->
                        <div class="p-4 space-y-2">
                          <h3 class="font-extrabold text-sm text-zinc-900 group-hover:text-[#CC0000] transition line-clamp-1">
                            <?= htmlspecialchars($ser['title']) ?>
                          </h3>
                          <p class="text-xs text-zinc-500 line-clamp-2 leading-relaxed">
                            <?= htmlspecialchars($ser['description'] ?: 'Tidak ada sinopsis deskripsi.') ?>
                          </p>
                          <div class="text-[10px] text-zinc-400 font-medium pt-1 flex items-center justify-between border-t border-zinc-100">
                            <span>Oleh: <?= htmlspecialchars($ser['author']) ?></span>
                            <span class="uppercase font-bold <?= $ser['status'] === 'publish' ? 'text-emerald-600' : 'text-amber-600' ?>">
                              <?= htmlspecialchars($ser['status']) ?>
                            </span>
                          </div>
                        </div>
                      </div>

                      <!-- Action Buttons -->
                      <div class="p-3 bg-zinc-50 border-t border-zinc-100 flex items-center justify-between">
                        <a href="/series/<?= htmlspecialchars($ser['slug']) ?>" target="_blank" class="text-xs font-bold text-zinc-600 hover:text-zinc-900 flex items-center gap-1 transition">
                          <svg class="w-3.5 h-3.5 text-zinc-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                          <span>Buka Playlist</span>
                        </a>
                        <div class="flex items-center gap-2">
                          <button type="button" onclick='openEditSeriesModal(<?= json_encode($ser, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>)' class="px-2.5 py-1 text-xs font-bold text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-lg transition cursor-pointer">
                            Edit
                          </button>
                          <a href="?delete_series=<?= urlencode($ser['id']) ?>" onclick="return confirm('Hapus Series ini? Artikel di dalamnya akan tetap tersimpan aman.')" class="px-2.5 py-1 text-xs font-bold text-red-700 bg-red-50 hover:bg-red-100 rounded-lg transition">
                            Hapus
                          </a>
                        </div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- MODAL: BUAT / EDIT SERIES -->
            <div id="modalSeriesForm" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-3 sm:p-4 hidden backdrop-blur-xs">
              <div class="bg-white rounded-3xl max-w-lg w-full max-h-[90vh] flex flex-col shadow-2xl overflow-hidden animate-in fade-in zoom-in-95 duration-150">
                <!-- Modal Header (Fixed) -->
                <div class="px-6 py-4 border-b border-zinc-100 flex items-center justify-between shrink-0 bg-white">
                  <h3 id="modalSeriesTitle" class="font-bold text-base text-zinc-900">Buat Series Baru</h3>
                  <button type="button" onclick="closeSeriesModal()" class="w-8 h-8 rounded-full hover:bg-zinc-100 flex items-center justify-center text-zinc-400 hover:text-zinc-700 text-xl font-bold cursor-pointer transition">&times;</button>
                </div>

                <!-- Modal Body (Scrollable) -->
                <form method="POST" action="" class="flex flex-col flex-1 min-h-0 overflow-hidden">
                  <input type="hidden" name="action" value="save_series">
                  <input type="hidden" name="series_id" id="inputSeriesId" value="">

                  <div class="overflow-y-auto px-6 py-4 space-y-4 flex-1">
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Judul Series *</label>
                      <input type="text" name="title" id="inputSeriesTitle" required placeholder="Contoh: Ekspedisi Rempah Maluku" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none font-bold">
                    </div>

                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Kategori</label>
                      <select name="category" id="inputSeriesCategory" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none font-bold bg-white cursor-pointer">
                        <?php foreach ($categoriesList as $c): ?>
                          <option value="<?= htmlspecialchars($c) ?>"><?= htmlspecialchars($c) ?></option>
                        <?php endforeach; ?>
                      </select>
                    </div>

                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Sinopsis / Deskripsi Series</label>
                      <textarea name="description" id="inputSeriesDesc" rows="3" placeholder="Ceritakan gambaran besar dari kumpulan artikel bersambung ini..." class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none leading-relaxed"></textarea>
                    </div>

                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Foto Cover Series *</label>
                      
                      <!-- Hidden field to store compressed dataUrl or image URL -->
                      <input type="hidden" name="cover_image" id="inputSeriesCover" value="">

                      <!-- File Upload Input (Hidden) -->
                      <input type="file" id="fileUploadSeriesCover" accept="image/*" class="hidden" onchange="handleSeriesCoverSelected(this)">

                      <!-- Upload Trigger Box -->
                      <div onclick="document.getElementById('fileUploadSeriesCover').click()" class="border-2 border-dashed border-zinc-300 hover:border-[#CC0000] rounded-2xl p-4 text-center cursor-pointer bg-zinc-50/70 hover:bg-red-50/20 transition group">
                        <div class="flex flex-col items-center justify-center gap-1.5">
                          <div class="w-9 h-9 rounded-full bg-white shadow-2xs border border-zinc-200 group-hover:border-red-300 flex items-center justify-center text-zinc-600 group-hover:text-[#CC0000] transition">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                          </div>
                          <span class="text-xs font-bold text-zinc-800" id="seriesCoverUploadLabel">Klik untuk Unggah Foto Cover</span>
                          <span class="text-[10px] text-zinc-400">JPG, PNG, atau WebP (Otomatis dikompresi optimal &le; 60 KB)</span>
                        </div>
                      </div>

                      <!-- Cover Preview Container -->
                      <div id="seriesCoverPreviewCont" class="mt-2.5 hidden">
                        <div class="w-full max-h-56 rounded-2xl overflow-hidden border border-zinc-200 bg-zinc-100 relative shadow-2xs flex items-center justify-center">
                          <img id="seriesCoverPreviewImg" src="" alt="Pratinjau Cover Series" class="w-full max-h-56 object-cover">
                          <span id="seriesCoverSizeBadge" class="absolute bottom-2 right-2 bg-black/75 backdrop-blur-xs text-white text-[10px] font-mono px-2 py-0.5 rounded-full"></span>
                        </div>
                      </div>
                    </div>

                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Status</label>
                      <select name="status" id="inputSeriesStatus" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none font-bold bg-white cursor-pointer">
                        <option value="publish">Publish</option>
                        <option value="draft">Draft</option>
                      </select>
                    </div>
                  </div>

                  <!-- Modal Footer (Fixed at bottom) -->
                  <div class="px-6 py-3.5 bg-zinc-50 border-t border-zinc-100 flex items-center justify-end gap-2 shrink-0">
                    <button type="button" onclick="closeSeriesModal()" class="px-4 py-2 text-xs font-bold text-zinc-500 hover:text-zinc-800 rounded-xl hover:bg-zinc-200/60 transition cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2.5 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-sm transition cursor-pointer">
                      Simpan Series
                    </button>
                  </div>
                </form>
              </div>
            </div>

            <script>
              async function handleSeriesCoverSelected(input) {
                if (input.files && input.files[0]) {
                  const file = input.files[0];
                  try {
                    const label = document.getElementById('seriesCoverUploadLabel');
                    if (label) label.textContent = 'Mengompresi cover...';

                    const res = await compressImageToUnder60KB(file, 60);
                    document.getElementById('inputSeriesCover').value = res.dataUrl;

                    const previewImg = document.getElementById('seriesCoverPreviewImg');
                    previewImg.src = res.dataUrl;

                    const badge = document.getElementById('seriesCoverSizeBadge');
                    if (badge) badge.textContent = `Tersimpan: ${res.sizeKb} KB (Jernih)`;

                    document.getElementById('seriesCoverPreviewCont').classList.remove('hidden');
                    if (label) label.textContent = 'Ganti Foto Cover';
                  } catch (err) {
                    alert('Gagal memproses cover series: ' + err.message);
                  }
                }
              }

              function openCreateSeriesModal() {
                document.getElementById('modalSeriesTitle').textContent = 'Buat Series Baru';
                document.getElementById('inputSeriesId').value = '';
                document.getElementById('inputSeriesTitle').value = '';
                document.getElementById('inputSeriesDesc').value = '';
                document.getElementById('inputSeriesCover').value = '';
                document.getElementById('inputSeriesStatus').value = 'publish';
                document.getElementById('fileUploadSeriesCover').value = '';
                document.getElementById('seriesCoverPreviewCont').classList.add('hidden');
                document.getElementById('seriesCoverUploadLabel').textContent = 'Klik untuk Unggah Foto Cover';
                document.getElementById('modalSeriesForm').classList.remove('hidden');
              }

              function openEditSeriesModal(data) {
                document.getElementById('modalSeriesTitle').textContent = 'Edit Series';
                document.getElementById('inputSeriesId').value = data.id || '';
                document.getElementById('inputSeriesTitle').value = data.title || '';
                document.getElementById('inputSeriesCategory').value = data.category || 'KABAR BAIK';
                document.getElementById('inputSeriesDesc').value = data.description || '';
                document.getElementById('inputSeriesCover').value = data.cover_image || '';
                document.getElementById('inputSeriesStatus').value = data.status || 'publish';
                document.getElementById('fileUploadSeriesCover').value = '';

                if (data.cover_image) {
                  document.getElementById('seriesCoverPreviewImg').src = data.cover_image;
                  document.getElementById('seriesCoverPreviewCont').classList.remove('hidden');
                  document.getElementById('seriesCoverSizeBadge').textContent = 'Cover Terpasang';
                  document.getElementById('seriesCoverUploadLabel').textContent = 'Ganti Foto Cover';
                } else {
                  document.getElementById('seriesCoverPreviewCont').classList.add('hidden');
                  document.getElementById('seriesCoverUploadLabel').textContent = 'Klik untuk Unggah Foto Cover';
                }

                document.getElementById('modalSeriesForm').classList.remove('hidden');
              }

              function closeSeriesModal() {
                document.getElementById('modalSeriesForm').classList.add('hidden');
              }
            </script>

          <!-- TAB: GALERI FOTO -->
          <?php elseif ($tab === 'creator'): ?>
            <?php
              $creatorInfo = ['account_privacy' => 'public', 'subscription_price' => 0, 'subscription_benefits' => ''];
              $activeSubsCount = 0;
              $creatorRevenue = 0;
              $exclusivePostsCount = 0;
              $pendingFollows = [];
              try {
                  $stCI = $db->prepare("SELECT account_privacy, subscription_price, subscription_benefits FROM users WHERE id = ? LIMIT 1");
                  $stCI->execute([$currentUserId]);
                  if ($rCI = $stCI->fetch()) $creatorInfo = $rCI;

                  $stSub = $db->prepare("SELECT COUNT(*) as cnt, COALESCE(SUM(amount_paid - platform_fee), 0) as rev FROM gentspay_subscriptions WHERE creator_id = ? AND status = 'active'");
                  $stSub->execute([$currentUserId]);
                  if ($rSub = $stSub->fetch()) {
                      $activeSubsCount = intval($rSub['cnt']);
                      $creatorRevenue = intval($rSub['rev']);
                  }

                  $stEx = $db->prepare("SELECT COUNT(*) FROM feeds WHERE author_id = ? AND visibility = 'subscribers'");
                  $stEx->execute([$currentUserId]);
                  $exclusivePostsCount = intval($stEx->fetchColumn());

                  $stPF = $db->prepare("SELECT f.follower_id, u.name, u.username, u.avatar FROM follows f JOIN users u ON f.follower_id = u.id WHERE f.following_id = ? AND f.status = 'pending' LIMIT 20");
                  $stPF->execute([$currentUserId]);
                  $pendingFollows = $stPF->fetchAll() ?: [];
              } catch (Exception $e) {}
            ?>
            <div class="space-y-6">
              <!-- 1. Insight Kreator -->
              <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl border border-zinc-200 p-4">
                  <div class="text-[11px] font-bold uppercase text-zinc-400">Pelanggan Aktif</div>
                  <div class="text-2xl font-black text-zinc-900 mt-1"><?= number_format($activeSubsCount) ?></div>
                </div>
                <div class="bg-white rounded-2xl border border-zinc-200 p-4">
                  <div class="text-[11px] font-bold uppercase text-zinc-400">Estimasi Pendapatan Bersih</div>
                  <div class="text-2xl font-black text-emerald-600 mt-1">Rp <?= number_format($creatorRevenue, 0, ',', '.') ?></div>
                </div>
                <div class="bg-white rounded-2xl border border-zinc-200 p-4">
                  <div class="text-[11px] font-bold uppercase text-zinc-400">Postingan Eksklusif</div>
                  <div class="text-2xl font-black text-[#CC0000] mt-1"><?= number_format($exclusivePostsCount) ?></div>
                </div>
              </div>

              <!-- 2. Kelola Tarif Langganan & Privasi Akun -->
              <div class="bg-white rounded-2xl border border-zinc-200 p-5 sm:p-6">
                <h3 class="text-sm font-black text-zinc-900 mb-4">Kelola Privasi Akun &amp; Tarif Langganan</h3>
                <form method="POST" action="" class="space-y-4">
                  <input type="hidden" name="action" value="save_creator_settings">
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 mb-1.5">Mode Akun</label>
                      <select name="account_privacy" class="w-full px-3.5 py-2.5 text-xs font-bold border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                        <option value="public" <?= ($creatorInfo['account_privacy'] ?? '') === 'public' ? 'selected' : '' ?>>🌐 Publik (Terbuka untuk semua)</option>
                        <option value="private" <?= ($creatorInfo['account_privacy'] ?? '') === 'private' ? 'selected' : '' ?>>🔒 Privat (Butuh persetujuan follower)</option>
                        <option value="subscription" <?= ($creatorInfo['account_privacy'] ?? '') === 'subscription' ? 'selected' : '' ?>>👑 Akun Berlangganan (Monetisasi)</option>
                      </select>
                    </div>
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 mb-1.5">Tarif Langganan Bulanan (Rp)</label>
                      <input type="number" name="subscription_price" min="0" step="1000" value="<?= intval($creatorInfo['subscription_price'] ?? 0) ?>" placeholder="Contoh: 25000" class="w-full px-3.5 py-2.5 text-xs font-bold border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                    </div>
                  </div>
                  <div>
                    <label class="block text-xs font-bold text-zinc-700 mb-1.5">Keuntungan Pelanggan (Benefits)</label>
                    <textarea name="subscription_benefits" rows="3" placeholder="Misal: Akses semua postingan eksklusif, diskusi privat, dan konten premium..." class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none"><?= htmlspecialchars($creatorInfo['subscription_benefits'] ?? '') ?></textarea>
                  </div>
                  <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#CC0000] hover:bg-red-700 text-white text-xs font-bold cursor-pointer">Simpan Pengaturan Kreator</button>
                </form>
              </div>

              <!-- 3. Permintaan Mengikuti (Khusus Akun Private) -->
              <?php if (!empty($pendingFollows)): ?>
                <div class="bg-white rounded-2xl border border-zinc-200 p-5 space-y-3">
                  <h3 class="text-sm font-black text-zinc-900">Permintaan Mengikuti (<?= count($pendingFollows) ?>)</h3>
                  <?php foreach ($pendingFollows as $pf): ?>
                    <div class="flex items-center justify-between gap-3 py-2 border-b border-zinc-100 last:border-0">
                      <div class="text-xs font-bold text-zinc-800"><?= htmlspecialchars($pf['name']) ?> <span class="text-zinc-400">@<?= htmlspecialchars($pf['username']) ?></span></div>
                      <div class="flex items-center gap-2">
                        <form method="POST"><input type="hidden" name="action" value="accept_follow_req"><input type="hidden" name="follower_id" value="<?= htmlspecialchars($pf['follower_id']) ?>"><button class="px-3 py-1 rounded-lg bg-[#CC0000] text-white text-[11px] font-bold">Terima</button></form>
                        <form method="POST"><input type="hidden" name="action" value="reject_follow_req"><input type="hidden" name="follower_id" value="<?= htmlspecialchars($pf['follower_id']) ?>"><button class="px-3 py-1 rounded-lg bg-zinc-100 text-zinc-600 text-[11px] font-bold">Tolak</button></form>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>

              <!-- 4. Alur Kerja Berlangganan -->
              <div class="bg-zinc-50 rounded-2xl border border-zinc-200 p-5">
                <h3 class="text-xs font-black uppercase tracking-wider text-zinc-500 mb-3">Alur Kerja Berlangganan</h3>
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
                  <div class="bg-white p-3 rounded-xl border border-zinc-200"><div class="font-black text-[#CC0000]">1. Atur Tarif</div><p class="text-zinc-500 mt-1">Aktifkan mode Berlangganan &amp; tentukan tarif bulanan.</p></div>
                  <div class="bg-white p-3 rounded-xl border border-zinc-200"><div class="font-black text-[#CC0000]">2. Buat Konten</div><p class="text-zinc-500 mt-1">Pilih audiens <b>👑 Berlangganan</b> saat posting Gent.</p></div>
                  <div class="bg-white p-3 rounded-xl border border-zinc-200"><div class="font-black text-[#CC0000]">3. Pembayaran</div><p class="text-zinc-500 mt-1">Pembaca checkout via GentsPay dan status aktif 30 hari.</p></div>
                  <div class="bg-white p-3 rounded-xl border border-zinc-200"><div class="font-black text-[#CC0000]">4. Pendapatan</div><p class="text-zinc-500 mt-1">Konten terbuka otomatis &amp; saldo kreator bertambah.</p></div>
                </div>
              </div>
            </div>

          <?php elseif ($tab === 'gallery'): ?>
            <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-3.5 sm:p-6 lg:p-8 min-h-[480px]">
              <?php if (empty($gallery)): ?>
                <div class="py-16 text-center text-zinc-400">
                  <p class="text-sm">Belum ada foto di galeri.</p>
                </div>
              <?php else: ?>
                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
                  <?php foreach ($gallery as $gal): ?>
                    <div class="group relative rounded-2xl overflow-hidden border border-zinc-200 shadow-xs bg-white flex flex-col justify-between hover:shadow-md transition">
                      <div class="w-full overflow-hidden bg-zinc-100 relative aspect-video" style="aspect-ratio: 16/9;">
                        <img src="<?= htmlspecialchars($gal['image_url']) ?>" alt="<?= htmlspecialchars($gal['title']) ?>" class="w-full h-full object-cover group-hover:scale-105 transition duration-300">
                      </div>
                      <div class="p-3 bg-white flex items-center justify-between gap-2 border-t border-zinc-100">
                        <div class="truncate">
                          <div class="font-bold text-xs text-zinc-900 truncate"><?= htmlspecialchars($gal['title']) ?></div>
                          <div class="text-[10px] text-zinc-400"><?= htmlspecialchars($gal['author'] ?: 'Redaksi GNN') ?></div>
                        </div>
                        <a href="?delete_gal=<?= urlencode($gal['id']) ?>" onclick="return confirm('Hapus foto ini?')" class="p-1 text-zinc-400 hover:text-red-600 transition shrink-0" title="Hapus foto">
                          <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </a>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- Modal Add Gallery -->
            <div id="modalAddGallery" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4 hidden">
              <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
                <div class="flex items-center justify-between mb-4 pb-2 border-b border-zinc-100">
                  <h3 class="font-bold text-base text-zinc-900">+ Unggah / Tambah Foto Baru</h3>
                  <button onclick="document.getElementById('modalAddGallery').classList.add('hidden')" class="text-zinc-400 hover:text-zinc-700 text-lg">&times;</button>
                </div>
                <form method="POST" action="" class="space-y-3.5">
                  <input type="hidden" name="action" value="save_gallery">
                  <div>
                    <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Judul / Nama Foto</label>
                    <input type="text" name="title" required placeholder="Judul dokumentasi foto..." class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                  </div>
                  <div>
                    <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Pilih File Foto atau Masukkan URL</label>
                    <div class="flex items-center gap-2 mb-2">
                      <button type="button" onclick="document.getElementById('fileUploadGalleryModal').click()" class="px-3 py-1.5 bg-zinc-100 hover:bg-zinc-200 text-zinc-700 text-xs font-bold rounded-xl transition flex items-center gap-1.5 shadow-2xs">
                        📁 Unggah dari Komputer
                      </button>
                      <input type="file" id="fileUploadGalleryModal" accept="image/*" class="hidden" onchange="handleModalGalleryUpload(this)">
                      <span id="galleryModalFileNotice" class="text-[11px] text-zinc-400 truncate">Atau tempel URL di bawah</span>
                    </div>
                    <input type="text" id="inputModalGalleryImageUrl" name="image_url" required placeholder="https://images.unsplash.com/... atau DataURL" class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                  </div>
                  <div>
                    <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Keterangan / Caption (Opsional)</label>
                    <input type="text" name="caption" placeholder="Keterangan foto..." class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                  </div>
                  <div class="pt-3 flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modalAddGallery').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-zinc-400 hover:text-zinc-700">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-full">Simpan ke Galeri</button>
                  </div>
                </form>
              </div>
            </div>

          <!-- TAB: VIDEO YOUTUBE -->
          <?php elseif ($tab === 'videos'): ?>
            <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-3.5 sm:p-6 lg:p-8 min-h-[480px]">
              <?php if (empty($videos)): ?>
                <div class="py-16 text-center text-zinc-400">
                  <p class="text-sm">Belum ada video yang ditambahkan.</p>
                </div>
              <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                  <?php foreach ($videos as $vid): ?>
                    <div class="border border-zinc-200 rounded-2xl overflow-hidden shadow-xs flex flex-col justify-between bg-white">
                      <div class="aspect-video w-full bg-black">
                        <iframe class="w-full h-full" src="https://www.youtube.com/embed/<?= htmlspecialchars($vid['youtube_id']) ?>" title="<?= htmlspecialchars($vid['title']) ?>" frameborder="0" allowfullscreen></iframe>
                      </div>
                      <div class="p-4 flex flex-col justify-between flex-1">
                        <div>
                          <span class="text-[10px] font-bold text-[#CC0000] uppercase"><?= htmlspecialchars($vid['category']) ?></span>
                          <h4 class="font-bold text-xs text-zinc-900 line-clamp-2 mt-1"><?= htmlspecialchars($vid['title']) ?></h4>
                        </div>
                        <div class="mt-3 pt-3 border-t border-zinc-100 flex items-center justify-between text-[11px] text-zinc-400">
                          <span><?= htmlspecialchars($vid['date']) ?></span>
                          <a href="?delete_vid=<?= urlencode($vid['id']) ?>" onclick="return confirm('Hapus video ini?')" class="text-red-600 font-bold hover:underline">Hapus</a>
                        </div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- Modal Add Video -->
            <div id="modalAddVideo" class="fixed inset-0 bg-black/60 z-50 flex items-center justify-center p-4 hidden">
              <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl">
                <div class="flex items-center justify-between mb-4 pb-2 border-b border-zinc-100">
                  <h3 class="font-bold text-base text-zinc-900">+ Tambah Video YouTube</h3>
                  <button onclick="document.getElementById('modalAddVideo').classList.add('hidden')" class="text-zinc-400 hover:text-zinc-700 text-lg">&times;</button>
                </div>
                <form method="POST" action="" class="space-y-3.5">
                  <input type="hidden" name="action" value="save_video">
                  <div>
                    <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Judul Video</label>
                    <input type="text" name="title" required placeholder="Judul liputan video..." class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                  </div>
                  <div>
                    <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">URL YouTube</label>
                    <input type="url" name="youtube_url" required placeholder="https://www.youtube.com/watch?v=..." class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                  </div>
                  <div>
                    <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Kategori</label>
                    <select name="category" class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none bg-white font-bold">
                      <?php foreach ($categoriesList as $cat): ?>
                        <option value="<?= $cat ?>"><?= $cat ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <div class="pt-3 flex justify-end gap-2">
                    <button type="button" onclick="document.getElementById('modalAddVideo').classList.add('hidden')" class="px-4 py-2 text-xs font-bold text-zinc-400 hover:text-zinc-700">Batal</button>
                    <button type="submit" class="px-5 py-2 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-full">Simpan Video</button>
                  </div>
                </form>
              </div>
            </div>

          <!-- TAB: LINK AFFILIATE (SHOPEE & TIKTOK SHOP) -->
          <?php elseif ($tab === 'affiliate'): ?>
            <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-3.5 sm:p-6 lg:p-8 min-h-[480px]">
              <?php if (empty($affiliates)): ?>
                <div class="py-16 text-center text-zinc-400">
                  <div class="w-14 h-14 rounded-2xl bg-orange-50 text-orange-500 mx-auto flex items-center justify-center text-2xl mb-3">🛍️</div>
                  <h4 class="font-extrabold text-sm text-zinc-800">Belum ada Link Affiliate</h4>
                  <p class="text-xs text-zinc-400 mt-1 max-w-sm mx-auto">Tambahkan produk dari Shopee atau TikTok Shop untuk dipasangkan ke artikel.</p>
                  <button type="button" onclick="openAddAffiliateModal()" class="mt-4 px-5 py-2.5 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-full shadow-xs transition">
                    + Tambah Link Affiliate Pertama
                  </button>
                </div>
              <?php else: ?>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                  <?php foreach ($affiliates as $aff): ?>
                    <?php 
                      $isShopee = (strtolower($aff['platform'] ?? 'shopee') === 'shopee');
                      $affImg = !empty($aff['image_url']) ? $aff['image_url'] : '';
                    ?>
                    <div class="border border-zinc-200 rounded-2xl overflow-hidden shadow-xs flex flex-col justify-between bg-white hover:border-orange-300 transition group">
                      <div>
                        <!-- Header Preview -->
                        <div class="aspect-video w-full bg-zinc-100 relative overflow-hidden flex items-center justify-center">
                          <?php if (!empty($affImg)): ?>
                            <img src="<?= htmlspecialchars($affImg) ?>" alt="<?= htmlspecialchars($aff['title']) ?>" class="w-full h-full object-cover group-hover:scale-105 transition duration-300" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1523275335684-37898b6baf30?auto=format&fit=crop&w=800&q=80';">
                          <?php else: ?>
                            <div class="w-16 h-16 rounded-2xl <?= $isShopee ? 'bg-orange-500 text-white' : 'bg-black text-white' ?> flex items-center justify-center text-2xl font-bold shadow-md">
                              🛍️
                            </div>
                          <?php endif; ?>

                          <!-- Platform Badge -->
                          <span class="absolute top-2.5 left-2.5 px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider <?= $isShopee ? 'bg-orange-500 text-white shadow-xs' : 'bg-black text-white shadow-xs' ?>">
                            <?= $isShopee ? '🟠 Shopee' : '⚫ TikTok Shop' ?>
                          </span>

                          <?php if (!empty($aff['price'])): ?>
                            <span class="absolute bottom-2.5 right-2.5 px-2.5 py-1 rounded-lg text-xs font-black bg-white/95 text-zinc-900 shadow-sm border border-zinc-100">
                              <?= htmlspecialchars($aff['price']) ?>
                            </span>
                          <?php endif; ?>
                        </div>

                        <!-- Body Content -->
                        <div class="p-4">
                          <h4 class="font-extrabold text-sm text-zinc-900 line-clamp-2 leading-snug group-hover:text-red-700 transition">
                            <?= htmlspecialchars($aff['title']) ?>
                          </h4>
                          <a href="<?= htmlspecialchars($aff['product_url']) ?>" target="_blank" rel="noopener noreferrer nofollow" class="mt-2 text-[11px] text-zinc-400 hover:text-orange-600 truncate block flex items-center gap-1 font-mono">
                            <span class="truncate"><?= htmlspecialchars($aff['product_url']) ?></span>
                            <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                          </a>
                        </div>
                      </div>

                      <!-- Footer Action -->
                      <div class="px-4 py-3 bg-zinc-50 border-t border-zinc-100 flex items-center justify-between text-xs">
                        <span class="text-[10px] text-zinc-400 font-bold uppercase"><?= htmlspecialchars($aff['author'] ?? 'Admin') ?></span>
                        <div class="flex items-center gap-2">
                          <button type="button" onclick="editAffiliate(<?= htmlspecialchars(json_encode($aff), ENT_QUOTES) ?>)" class="text-zinc-600 hover:text-zinc-900 font-bold text-[11px]">Edit</button>
                          <span class="text-zinc-300">•</span>
                          <a href="?delete_aff=<?= urlencode($aff['id']) ?>" onclick="return confirm('Hapus link affiliate ini?')" class="text-red-600 hover:text-red-800 font-bold text-[11px]">Hapus</a>
                        </div>
                      </div>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- Modal Add/Edit Affiliate (Minimalist & Clean) -->
            <div id="modalAffiliateForm" class="fixed inset-0 bg-black/50 backdrop-blur-xs z-50 flex items-center justify-center p-4 hidden transition-opacity duration-200">
              <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl border border-zinc-100 space-y-5">
                
                <!-- Modal Header -->
                <div class="flex items-center justify-between pb-3 border-b border-zinc-100">
                  <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-lg bg-orange-50 text-orange-600 flex items-center justify-center font-bold text-sm">
                      🛍️
                    </div>
                    <div>
                      <h3 id="affModalTitle" class="font-bold text-sm text-zinc-900">Tambah Link Affiliate</h3>
                      <p class="text-[11px] text-zinc-400">Shopee &amp; TikTok Shop</p>
                    </div>
                  </div>
                  <button type="button" onclick="closeAffiliateModal()" class="w-7 h-7 rounded-full hover:bg-zinc-100 text-zinc-400 hover:text-zinc-700 flex items-center justify-center text-lg font-bold transition">&times;</button>
                </div>

                <form method="POST" action="" class="space-y-4">
                  <input type="hidden" name="action" value="save_affiliate">
                  <input type="hidden" name="id" id="affIdInput" value="">
                  <input type="hidden" name="platform" id="affPlatformInput" value="shopee">
                  <input type="hidden" name="title" id="affTitleInput" value="">
                  <input type="hidden" name="price" id="affPriceInput" value="">
                  <input type="hidden" name="image_url" id="affImageInput" value="">

                  <!-- Single Clean Input -->
                  <div>
                    <div class="flex items-center justify-between mb-1.5">
                      <label class="block text-xs font-semibold text-zinc-700">Tautan Produk (URL)</label>
                      <span id="affDetectBadge" class="text-[10px] font-semibold text-zinc-400"></span>
                    </div>
                    <div class="relative">
                      <input type="url" name="product_url" id="affUrlInput" required oninput="handleAffiliateUrlChange()" placeholder="https://s.shopee.co.id/... atau https://vt.tiktok.com/..." class="w-full pl-3.5 pr-9 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-zinc-900 outline-none transition text-zinc-800 placeholder-zinc-400 font-mono">
                      <div id="affLoadingSpinner" class="absolute right-3 top-1/2 -translate-y-1/2 hidden">
                        <svg class="animate-spin h-3.5 w-3.5 text-zinc-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                      </div>
                    </div>
                  </div>

                  <!-- Clean Minimalist Live Preview -->
                  <div>
                    <label class="block text-[11px] font-medium text-zinc-400 mb-1.5">Pratinjau Widget Artikel</label>
                    <div id="affLivePreviewCard" class="p-3.5 rounded-xl border border-zinc-200 bg-white shadow-2xs transition">
                      <div class="flex items-center gap-3">
                        <div id="prevAffImgContainer" class="w-12 h-12 rounded-lg bg-zinc-100 flex items-center justify-center text-lg shrink-0 overflow-hidden border border-zinc-100">
                          <span id="prevAffIcon" class="text-zinc-400">🛍️</span>
                          <img id="prevAffImg" src="" class="w-full h-full object-cover hidden">
                        </div>
                        <div class="min-w-0 flex-1">
                          <div class="flex items-center gap-1.5 mb-0.5">
                            <span id="prevAffBadge" class="text-[9px] font-bold text-orange-600">Shopee</span>
                          </div>
                          <h5 id="prevAffTitle" class="font-bold text-xs text-zinc-900 truncate">Menunggu link...</h5>
                          <p id="prevAffPrice" class="text-[11px] text-zinc-400 mt-0.5">Lihat Penawaran</p>
                        </div>
                        <div class="shrink-0">
                          <span id="prevAffBtn" class="px-3 py-1.5 rounded-lg font-semibold text-[11px] bg-zinc-900 text-white">Lihat &rarr;</span>
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- Action Buttons -->
                  <div class="pt-3 border-t border-zinc-100 flex items-center justify-end gap-2">
                    <button type="button" onclick="closeAffiliateModal()" class="px-4 py-2 text-xs font-semibold text-zinc-500 hover:text-zinc-800 transition">Batal</button>
                    <button type="submit" id="btnSubmitAffiliate" class="px-5 py-2 bg-zinc-900 hover:bg-black text-white font-bold text-xs rounded-xl shadow-xs transition">
                      Simpan
                    </button>
                  </div>
                </form>
              </div>
            </div>

            <script>
              let scrapeDebounceTimer = null;

              function openAddAffiliateModal() {
                document.getElementById('affModalTitle').textContent = 'Tambah Link Affiliate';
                document.getElementById('affIdInput').value = '';
                document.getElementById('affPlatformInput').value = 'shopee';
                document.getElementById('affUrlInput').value = '';
                document.getElementById('affTitleInput').value = '';
                document.getElementById('affPriceInput').value = '';
                document.getElementById('affImageInput').value = '';
                document.getElementById('affDetectBadge').textContent = '';
                renderAffiliatePreview();
                document.getElementById('modalAffiliateForm').classList.remove('hidden');
              }

              function editAffiliate(aff) {
                document.getElementById('affModalTitle').textContent = 'Edit Link Affiliate';
                document.getElementById('affIdInput').value = aff.id || '';
                document.getElementById('affPlatformInput').value = aff.platform || 'shopee';
                document.getElementById('affUrlInput').value = aff.product_url || '';
                document.getElementById('affTitleInput').value = aff.title || '';
                document.getElementById('affPriceInput').value = aff.price || '';
                document.getElementById('affImageInput').value = aff.image_url || '';
                renderAffiliatePreview();
                document.getElementById('modalAffiliateForm').classList.remove('hidden');
              }

              function closeAffiliateModal() {
                document.getElementById('modalAffiliateForm').classList.add('hidden');
              }

              function handleAffiliateUrlChange() {
                const url = document.getElementById('affUrlInput').value.trim();
                const badge = document.getElementById('affDetectBadge');
                const platInput = document.getElementById('affPlatformInput');

                if (!url) {
                  badge.textContent = '';
                  renderAffiliatePreview();
                  return;
                }

                // Quick Platform Detection
                const lower = url.toLowerCase();
                let detectedPlat = 'shopee';
                if (lower.includes('tiktok.com') || lower.includes('tiktokshop')) {
                  detectedPlat = 'tiktok';
                  badge.className = 'text-[10px] font-bold text-zinc-800';
                  badge.textContent = 'TikTok Shop';
                } else if (lower.includes('shopee') || lower.includes('shp.ee')) {
                  detectedPlat = 'shopee';
                  badge.className = 'text-[10px] font-bold text-orange-600';
                  badge.textContent = 'Shopee';
                } else {
                  badge.className = 'text-[10px] font-bold text-zinc-400';
                  badge.textContent = 'Link Affiliate';
                }
                platInput.value = detectedPlat;
                renderAffiliatePreview();

                // Auto Scrape Preview Title & Image
                clearTimeout(scrapeDebounceTimer);
                const spinner = document.getElementById('affLoadingSpinner');
                if (spinner) spinner.classList.remove('hidden');

                scrapeDebounceTimer = setTimeout(async () => {
                  try {
                    const res = await fetch('/api/affiliate-scrape.php?url=' + encodeURIComponent(url));
                    const data = await res.json();
                    if (data && data.success) {
                      if (data.platform) platInput.value = data.platform;
                      if (data.title) {
                        document.getElementById('affTitleInput').value = data.title;
                      }
                      if (data.image_url) {
                        document.getElementById('affImageInput').value = data.image_url;
                      }
                      if (data.price) {
                        document.getElementById('affPriceInput').value = data.price;
                      }
                    }
                  } catch (e) {
                    console.log('Scrape info:', e);
                  } finally {
                    if (spinner) spinner.classList.add('hidden');
                    renderAffiliatePreview();
                  }
                }, 400);
              }

              function renderAffiliatePreview() {
                const plat = document.getElementById('affPlatformInput').value;
                const title = document.getElementById('affTitleInput').value.trim() || 'Menunggu link produk...';
                const price = document.getElementById('affPriceInput').value.trim();
                const img = document.getElementById('affImageInput').value.trim();

                const card = document.getElementById('affLivePreviewCard');
                const badge = document.getElementById('prevAffBadge');
                const titleEl = document.getElementById('prevAffTitle');
                const priceEl = document.getElementById('prevAffPrice');
                const btn = document.getElementById('prevAffBtn');
                const imgEl = document.getElementById('prevAffImg');
                const iconEl = document.getElementById('prevAffIcon');

                titleEl.textContent = title;
                priceEl.textContent = price || 'Lihat Penawaran';

                if (plat === 'shopee') {
                  badge.className = 'text-[9px] font-bold text-orange-600 uppercase';
                  badge.textContent = 'Shopee';
                  btn.className = 'px-3 py-1.5 rounded-lg font-bold text-[11px] bg-orange-500 hover:bg-orange-600 text-white transition';
                  btn.textContent = 'Lihat di Shopee →';
                } else {
                  badge.className = 'text-[9px] font-bold text-zinc-900 uppercase';
                  badge.textContent = 'TikTok Shop';
                  btn.className = 'px-3 py-1.5 rounded-lg font-bold text-[11px] bg-zinc-900 hover:bg-black text-white transition';
                  btn.textContent = 'Lihat di TikTok →';
                }

                if (img) {
                  imgEl.src = img;
                  imgEl.classList.remove('hidden');
                  iconEl.classList.add('hidden');
                } else {
                  imgEl.classList.add('hidden');
                  iconEl.classList.remove('hidden');
                }
              }
            </script>

          <!-- TAB: PENGGUNA -->
          <?php elseif ($tab === 'users'): ?>
            <?php if ($usersSubTab === 'verifications'): ?>
              <!-- ============================================== -->
              <!-- SUB-TAB: DATA PENGAJUAN VERIFIKASI AKUN       -->
              <!-- ============================================== -->
              <?php
                // Action: Review Verifikasi (Approve / Reject)
                if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'review_verification') {
                    if (($currentUser['role'] ?? '') === 'admin') {
                        $reqId = trim($_POST['request_id'] ?? '');
                        $verifStatus = trim($_POST['status'] ?? 'approved'); // approved / rejected
                        $adminNotes = trim($_POST['notes'] ?? '');

                        try {
                            $stG = $db->prepare("SELECT * FROM verifications WHERE id = ? LIMIT 1");
                            $stG->execute([$reqId]);
                            $vReq = $stG->fetch(PDO::FETCH_ASSOC);

                            if ($vReq) {
                                $stUpd = $db->prepare("UPDATE verifications SET status = ?, notes = ?, reviewed_by = ?, reviewed_at = CURRENT_TIMESTAMP WHERE id = ?");
                                $stUpd->execute([$verifStatus, $adminNotes, $currentUser['username'] ?? 'admin', $reqId]);

                                if ($verifStatus === 'approved') {
                                    $stBadge = $db->prepare("UPDATE users SET verified_badge = ? WHERE id = ?");
                                    $stBadge->execute([$vReq['tier_requested'], $vReq['user_id']]);
                                }
                                $msg = "Pengajuan verifikasi untuk @" . htmlspecialchars($vReq['username']) . " berhasil diperbarui menjadi " . strtoupper($verifStatus);
                            }
                        } catch (Exception $e) {
                            $err = "Gagal memproses verifikasi: " . $e->getMessage();
                        }
                    }
                }

                $filterVStatus = $_GET['vstatus'] ?? 'pending';
                $verificationsList = [];
                try {
                    // Pastikan tabel verifications ada
                    $db->exec("CREATE TABLE IF NOT EXISTS verifications (
                        id VARCHAR(100) PRIMARY KEY,
                        user_id VARCHAR(100) NOT NULL,
                        username VARCHAR(100) NOT NULL,
                        name VARCHAR(200) NOT NULL,
                        email VARCHAR(200) NOT NULL,
                        tier_requested VARCHAR(50) NOT NULL,
                        total_views INT DEFAULT 0,
                        real_photo_url LONGTEXT DEFAULT NULL,
                        id_document_url LONGTEXT DEFAULT NULL,
                        id_document_type VARCHAR(50) DEFAULT 'KTP',
                        notes TEXT DEFAULT NULL,
                        status VARCHAR(50) DEFAULT 'pending',
                        reviewed_by VARCHAR(100) DEFAULT NULL,
                        reviewed_at DATETIME DEFAULT NULL,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        INDEX (user_id),
                        INDEX (status)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

                    if ($filterVStatus === 'all') {
                        $stV = $db->query("SELECT * FROM verifications ORDER BY created_at DESC LIMIT 100");
                    } else {
                        $stV = $db->prepare("SELECT * FROM verifications WHERE status = ? ORDER BY created_at DESC LIMIT 100");
                        $stV->execute([$filterVStatus]);
                    }
                    $verificationsList = $stV->fetchAll(PDO::FETCH_ASSOC);
                } catch (Exception $e) {}
              ?>

              <div class="space-y-6">
                <!-- Header Sub-Tab Verifikasi -->
                <div class="flex items-center justify-between flex-wrap gap-4">
                  <div>
                    <h2 class="text-xl sm:text-2xl font-black text-zinc-900 flex items-center gap-2">
                      <span>Data Pengajuan Verifikasi Akun</span>
                      <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-blue-100 text-blue-700">Moderasi Lencana</span>
                    </h2>
                    <p class="text-xs text-zinc-500 mt-1">Daftar pengguna yang mengajukan verifikasi lencana resmi (Silver, Gold, Blue, Platinum Red) beserta dokumen pendukung.</p>
                  </div>

                  <!-- Filter Status Verifikasi -->
                  <div class="flex items-center gap-2 bg-zinc-100 p-1 rounded-2xl text-xs font-bold">
                    <a href="?tab=users&sub=verifications&vstatus=pending" class="px-3 py-1.5 rounded-xl transition <?= ($filterVStatus === 'pending') ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-500 hover:text-zinc-900' ?>">Menunggu</a>
                    <a href="?tab=users&sub=verifications&vstatus=approved" class="px-3 py-1.5 rounded-xl transition <?= ($filterVStatus === 'approved') ? 'bg-white text-emerald-700 shadow-2xs' : 'text-zinc-500 hover:text-zinc-900' ?>">Disetujui</a>
                    <a href="?tab=users&sub=verifications&vstatus=rejected" class="px-3 py-1.5 rounded-xl transition <?= ($filterVStatus === 'rejected') ? 'bg-white text-rose-700 shadow-2xs' : 'text-zinc-500 hover:text-zinc-900' ?>">Ditolak</a>
                    <a href="?tab=users&sub=verifications&vstatus=all" class="px-3 py-1.5 rounded-xl transition <?= ($filterVStatus === 'all') ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-500 hover:text-zinc-900' ?>">Semua</a>
                  </div>
                </div>

                <!-- Tabel Data Verifikasi -->
                <div class="bg-white rounded-3xl border border-zinc-200/80 overflow-hidden shadow-2xs">
                  <?php if (empty($verificationsList)): ?>
                    <div class="p-12 text-center text-zinc-400">
                      <svg class="w-10 h-10 mx-auto mb-2 text-zinc-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                      <p class="text-sm font-bold text-zinc-700">Tidak ada pengajuan verifikasi dengan status ini.</p>
                      <p class="text-xs text-zinc-400 mt-1">Seluruh pengajuan telah selesai ditinjau.</p>
                    </div>
                  <?php else: ?>
                    <div class="overflow-x-auto">
                      <table class="w-full text-left text-xs">
                        <thead class="bg-zinc-50 border-b border-zinc-100 text-zinc-500 uppercase font-black tracking-wider text-[10px]">
                          <tr>
                            <th class="py-3 px-4">Pengguna</th>
                            <th class="py-3 px-4">Tier Diminta</th>
                            <th class="py-3 px-4">Tayangan</th>
                            <th class="py-3 px-4">Dokumen Identitas</th>
                            <th class="py-3 px-4">Foto Asli / Selfie</th>
                            <th class="py-3 px-4">Waktu</th>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                          </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                          <?php foreach ($verificationsList as $vr): ?>
                            <tr class="hover:bg-zinc-50/60 transition">
                              <td class="py-3.5 px-4">
                                <div class="font-bold text-zinc-900"><?= htmlspecialchars($vr['name']) ?></div>
                                <div class="text-[11px] text-zinc-400 font-mono">@<?= htmlspecialchars($vr['username']) ?></div>
                                <div class="text-[10px] text-zinc-400"><?= htmlspecialchars($vr['email']) ?></div>
                              </td>
                              <td class="py-3.5 px-4 whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-xl text-[10px] font-black uppercase tracking-wider <?= $vr['tier_requested'] === 'platinum_red' ? 'bg-red-50 text-red-700 border border-red-200' : ($vr['tier_requested'] === 'premium_blue' ? 'bg-blue-50 text-blue-700 border border-blue-200' : ($vr['tier_requested'] === 'gold' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-slate-100 text-slate-700 border border-slate-300')) ?>">
                                  <?= htmlspecialchars(str_replace('_', ' ', $vr['tier_requested'])) ?>
                                </span>
                              </td>
                              <td class="py-3.5 px-4 whitespace-nowrap font-bold text-zinc-800">
                                <?= number_format($vr['total_views'] ?? 0) ?> views
                              </td>
                              <td class="py-3.5 px-4">
                                <?php if (!empty($vr['id_document_url'])): ?>
                                  <a href="<?= htmlspecialchars($vr['id_document_url']) ?>" target="_blank" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-zinc-100 hover:bg-zinc-200 text-zinc-700 font-bold text-[11px] transition">
                                    <span>Lihat <?= htmlspecialchars($vr['id_document_type'] ?: 'KTP') ?></span>
                                    <svg class="w-3 h-3 text-zinc-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                  </a>
                                <?php else: ?>
                                  <span class="text-zinc-400 text-[11px]">-</span>
                                <?php endif; ?>
                              </td>
                              <td class="py-3.5 px-4">
                                <?php if (!empty($vr['real_photo_url'])): ?>
                                  <a href="<?= htmlspecialchars($vr['real_photo_url']) ?>" target="_blank" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-zinc-100 hover:bg-zinc-200 text-zinc-700 font-bold text-[11px] transition">
                                    <span>Lihat Foto</span>
                                    <svg class="w-3 h-3 text-zinc-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                  </a>
                                <?php else: ?>
                                  <span class="text-zinc-400 text-[11px]">-</span>
                                <?php endif; ?>
                              </td>
                              <td class="py-3.5 px-4 whitespace-nowrap text-zinc-500 text-[11px]">
                                <?= htmlspecialchars($vr['created_at'] ?? '') ?>
                              </td>
                              <td class="py-3.5 px-4 whitespace-nowrap">
                                <?php if ($vr['status'] === 'pending'): ?>
                                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Menunggu</span>
                                <?php elseif ($vr['status'] === 'approved'): ?>
                                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Disetujui</span>
                                <?php else: ?>
                                  <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">Ditolak</span>
                                <?php endif; ?>
                              </td>
                              <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <?php if ($vr['status'] === 'pending'): ?>
                                  <div class="inline-flex items-center gap-1.5">
                                    <form method="POST" onsubmit="return confirm('Setujui pengajuan verifikasi ini dan berikan lencana?');">
                                      <input type="hidden" name="action" value="review_verification">
                                      <input type="hidden" name="request_id" value="<?= htmlspecialchars($vr['id']) ?>">
                                      <input type="hidden" name="status" value="approved">
                                      <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] transition cursor-pointer shadow-2xs">
                                        Setujui
                                      </button>
                                    </form>
                                    <form method="POST" onsubmit="return confirm('Tolak pengajuan verifikasi ini?');">
                                      <input type="hidden" name="action" value="review_verification">
                                      <input type="hidden" name="request_id" value="<?= htmlspecialchars($vr['id']) ?>">
                                      <input type="hidden" name="status" value="rejected">
                                      <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold text-[10px] transition border border-rose-200 cursor-pointer">
                                        Tolak
                                      </button>
                                    </form>
                                  </div>
                                <?php else: ?>
                                  <span class="text-[10px] text-zinc-400">Oleh @<?= htmlspecialchars($vr['reviewed_by'] ?? 'admin') ?></span>
                                <?php endif; ?>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>
              </div>

              <!-- Modal Edit Paket Proyek KOL -->
              <div id="modalEditPkg" class="hidden fixed inset-0 bg-zinc-950/60 backdrop-blur-xs z-50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl space-y-4">
                  <div class="flex justify-between items-center">
                    <h4 class="font-extrabold text-sm">Edit Paket Proyek KOL</h4>
                    <button type="button" onclick="document.getElementById('modalEditPkg').classList.add('hidden')" class="text-zinc-400 font-bold text-lg cursor-pointer">&times;</button>
                  </div>
                  <form method="POST" class="space-y-3 text-xs">
                    <input type="hidden" name="action" value="edit_kol_package">
                    <input type="hidden" name="pkg_id" id="editPkgId">
                    <div>
                      <label class="block font-bold mb-1">Platform</label>
                      <select name="pkg_platform" id="editPkgPlatform" class="w-full px-3 py-2 border border-zinc-200 rounded-xl bg-zinc-50">
                        <option value="Instagram">Instagram</option>
                        <option value="TikTok">TikTok</option>
                        <option value="YouTube">YouTube</option>
                        <option value="Google Maps">Google Maps</option>
                        <option value="Shopee & Tokopedia">Shopee &amp; Tokopedia</option>
                        <option value="WhatsApp & Telegram">WhatsApp &amp; Telegram</option>
                        <option value="X (Twitter) & Lainnya">X (Twitter) &amp; Lainnya</option>
                      </select>
                    </div>
                    <div><label class="block font-bold mb-1">Layanan / Tugas *</label><input type="text" name="pkg_name" id="editPkgName" required class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    <div><label class="block font-bold mb-1">Format / Kriteria</label><input type="text" name="pkg_format" id="editPkgFormat" class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    <div class="grid grid-cols-2 gap-2">
                      <div><label class="block font-bold mb-1">Rate Klien (Rp) *</label><input type="number" name="pkg_rate" id="editPkgRate" required class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                      <div><label class="block font-bold mb-1">Min. Transaksi</label><input type="number" name="pkg_min" id="editPkgMin" min="1" class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    </div>
                    <div><label class="block font-bold mb-1">Keterangan Paket</label><input type="text" name="pkg_ket" id="editPkgKet" class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#CC0000] hover:bg-red-700 text-white font-bold cursor-pointer">Simpan Perubahan</button>
                  </form>
                </div>
              </div>
              <script>
                function openEditPkgModal(p) {
                  document.getElementById('editPkgId').value = p.id || '';
                  document.getElementById('editPkgPlatform').value = p.platform || 'Instagram';
                  document.getElementById('editPkgName').value = p.name || '';
                  document.getElementById('editPkgFormat').value = p.format_kriteria || '';
                  document.getElementById('editPkgRate').value = p.ratePerTask || 0;
                  document.getElementById('editPkgMin').value = p.minimal_transaksi || 1;
                  document.getElementById('editPkgKet').value = p.paket_ket || '';
                  document.getElementById('modalEditPkg').classList.remove('hidden');
                }
              </script>

            <?php else: ?>
            <div class="space-y-4">
              <!-- TOOLBAR: PENCARIAN, FILTER, LIMIT BARIS, & SORTING -->
              <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-5">
                <form method="GET" action="" class="space-y-3.5">
                  <input type="hidden" name="tab" value="users">
                  <input type="hidden" name="sub" value="list">
                  <input type="hidden" name="up" value="1">

                  <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
                    <!-- Search Input -->
                    <div class="relative flex-1">
                      <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-zinc-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                      </div>
                      <input type="text" name="uq" value="<?= htmlspecialchars($userSearch) ?>" placeholder="Cari nama, @username, email, nomor WhatsApp, kota..." class="w-full pl-10 pr-9 py-2.5 bg-zinc-50 border border-zinc-200 rounded-xl text-xs text-zinc-800 placeholder-zinc-400 focus:outline-none focus:ring-2 focus:ring-[#CC0000]/20 focus:border-[#CC0000] transition">
                      <?php if ($userSearch !== ''): ?>
                        <a href="?tab=users&sub=list&ulimit=<?= urlencode($userLimit) ?>&uverif=<?= urlencode($userFilterVerif) ?>&urole=<?= urlencode($userFilterRole) ?>&ustatus=<?= urlencode($userFilterStatus) ?>&usort=<?= urlencode($userSort) ?>" class="absolute inset-y-0 right-0 pr-3 flex items-center text-zinc-400 hover:text-zinc-600 text-sm font-bold" title="Hapus pencarian">&times;</a>
                      <?php endif; ?>
                    </div>

                    <!-- Filter Dropdowns Container -->
                    <div class="flex flex-wrap sm:flex-nowrap items-center gap-2">
                      <!-- Filter: Lencana Verifikasi -->
                      <select name="uverif" onchange="this.form.submit()" class="px-3 py-2.5 bg-zinc-50 border border-zinc-200 rounded-xl text-xs font-semibold text-zinc-700 outline-none focus:border-[#CC0000] cursor-pointer hover:bg-zinc-100 transition shadow-2xs" title="Filter Verifikasi">
                        <option value="all" <?= $userFilterVerif === 'all' ? 'selected' : '' ?>>Semua Verifikasi</option>
                        <option value="verified" <?= $userFilterVerif === 'verified' ? 'selected' : '' ?>>🛡️ Terverifikasi</option>
                        <option value="unverified" <?= $userFilterVerif === 'unverified' ? 'selected' : '' ?>>Belum Verifikasi</option>
                      </select>

                      <!-- Filter: Role -->
                      <select name="urole" onchange="this.form.submit()" class="px-3 py-2.5 bg-zinc-50 border border-zinc-200 rounded-xl text-xs font-semibold text-zinc-700 outline-none focus:border-[#CC0000] cursor-pointer hover:bg-zinc-100 transition shadow-2xs" title="Filter Peran">
                        <option value="all" <?= $userFilterRole === 'all' ? 'selected' : '' ?>>Semua Peran</option>
                        <option value="admin" <?= $userFilterRole === 'admin' ? 'selected' : '' ?>>Admin</option>
                        <option value="reviewer" <?= $userFilterRole === 'reviewer' ? 'selected' : '' ?>>Reviewer</option>
                        <option value="sahabat" <?= $userFilterRole === 'sahabat' ? 'selected' : '' ?>>Sahabat</option>
                      </select>

                      <!-- Filter: Status -->
                      <select name="ustatus" onchange="this.form.submit()" class="px-3 py-2.5 bg-zinc-50 border border-zinc-200 rounded-xl text-xs font-semibold text-zinc-700 outline-none focus:border-[#CC0000] cursor-pointer hover:bg-zinc-100 transition shadow-2xs" title="Filter Status Akun">
                        <option value="all" <?= $userFilterStatus === 'all' ? 'selected' : '' ?>>Semua Status</option>
                        <option value="active" <?= $userFilterStatus === 'active' ? 'selected' : '' ?>>🟢 Aktif</option>
                        <option value="inactive" <?= $userFilterStatus === 'inactive' ? 'selected' : '' ?>>🟡 Nonaktif</option>
                        <option value="blocked" <?= $userFilterStatus === 'blocked' ? 'selected' : '' ?>>🔴 Diblokir</option>
                      </select>

                      <!-- Sort Order -->
                      <select name="usort" onchange="this.form.submit()" class="px-3 py-2.5 bg-zinc-50 border border-zinc-200 rounded-xl text-xs font-semibold text-zinc-700 outline-none focus:border-[#CC0000] cursor-pointer hover:bg-zinc-100 transition shadow-2xs" title="Urutan Data">
                        <option value="newest" <?= $userSort === 'newest' ? 'selected' : '' ?>>Terbaru</option>
                        <option value="oldest" <?= $userSort === 'oldest' ? 'selected' : '' ?>>Terlama</option>
                        <option value="name_asc" <?= $userSort === 'name_asc' ? 'selected' : '' ?>>Nama (A-Z)</option>
                        <option value="name_desc" <?= $userSort === 'name_desc' ? 'selected' : '' ?>>Nama (Z-A)</option>
                      </select>

                      <!-- Limit Data Baris -->
                      <select name="ulimit" onchange="this.form.submit()" class="px-3 py-2.5 bg-zinc-50 border border-zinc-200 rounded-xl text-xs font-bold text-zinc-800 outline-none focus:border-[#CC0000] cursor-pointer hover:bg-zinc-100 transition shadow-2xs" title="Tampilkan Data per Halaman">
                        <option value="10" <?= $userLimit === 10 ? 'selected' : '' ?>>10 baris</option>
                        <option value="25" <?= $userLimit === 25 ? 'selected' : '' ?>>25 baris</option>
                        <option value="50" <?= $userLimit === 50 ? 'selected' : '' ?>>50 baris</option>
                        <option value="100" <?= $userLimit === 100 ? 'selected' : '' ?>>100 baris</option>
                      </select>

                      <button type="submit" class="px-4 py-2.5 bg-zinc-900 hover:bg-black text-white font-bold text-xs rounded-xl transition cursor-pointer shadow-2xs">
                        Terapkan
                      </button>
                    </div>
                  </div>
                </form>
              </div>

              <!-- TABEL DATA PENGGUNA DENGAN KONTROL GESER KANAN / KIRI -->
              <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-3.5 sm:p-6 lg:p-8 min-h-[480px]">
                <!-- Header Tabel & Tombol Geser Data Horizontal -->
                <div class="flex items-center justify-between pb-3.5 mb-2 border-b border-zinc-100 gap-2">
                  <div class="text-xs text-zinc-500 font-medium">
                    Menampilkan <strong class="text-zinc-900"><?= min($userLimit, count($users)) ?></strong> dari <strong class="text-zinc-900"><?= number_format($totalUsersFiltered) ?></strong> pengguna terdaftar
                    <?php if ($userSearch || $userFilterVerif !== 'all' || $userFilterRole !== 'all' || $userFilterStatus !== 'all'): ?>
                      <span class="text-zinc-400 ml-1">(difilter)</span>
                    <?php endif; ?>
                  </div>

                  <div class="flex items-center gap-1.5 shrink-0">
                    <span class="text-[11px] font-bold text-zinc-400 hidden sm:inline">Geser Tabel:</span>
                    <button type="button" onclick="scrollUsersTable(-280)" class="w-8 h-8 rounded-xl bg-zinc-50 hover:bg-zinc-100 border border-zinc-200 text-zinc-600 flex items-center justify-center transition shadow-2xs cursor-pointer" title="Geser ke Kiri">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                    </button>
                    <button type="button" onclick="scrollUsersTable(280)" class="w-8 h-8 rounded-xl bg-zinc-50 hover:bg-zinc-100 border border-zinc-200 text-zinc-600 flex items-center justify-center transition shadow-2xs cursor-pointer" title="Geser ke Kanan">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </button>
                  </div>
                </div>

                <div id="usersTableScrollContainer" class="overflow-x-auto scroll-smooth">
                <table class="w-full text-left text-xs text-zinc-700 whitespace-nowrap">
                  <thead>
                    <tr class="border-b border-zinc-100 text-[11px] font-bold text-zinc-400 uppercase tracking-wider">
                      <th class="pb-3 px-4">Nama Pengguna</th>
                      <th class="pb-3 px-4">Peran (Role)</th>
                      <th class="pb-3 px-4">Status</th>
                      <th class="pb-3 px-4 text-right">Aksi Manajemen</th>
                    </tr>
                  </thead>
                  <tbody class="divide-y divide-zinc-100">
                    <?php foreach ($users as $u): ?>
                      <?php
                        $uStatus = strtolower($u['status'] ?? 'active');
                        $isSuperAdmin = in_array(strtolower($u['email'] ?? ''), ['fadhilalanshor511@gmail.com', 'admin@gnn.my.id']);
                        $isSelf = ($u['id'] === ($currentUser['id'] ?? ''));
                        $userSafeJson = htmlspecialchars(json_encode([
                          'id' => $u['id'],
                          'name' => $u['name'],
                          'username' => $u['username'],
                          'email' => $u['email'],
                          'role' => $u['role'] ?? 'sahabat',
                          'status' => $uStatus,
                          'avatar' => $u['avatar'] ?? '',
                          'whatsapp' => $u['whatsapp'] ?? '',
                          'gender' => $u['gender'] ?? '',
                          'birth_date' => $u['birth_date'] ?? '',
                          'country' => $u['country'] ?? '',
                          'province' => $u['province'] ?? '',
                          'city' => $u['city'] ?? '',
                          'address' => $u['address'] ?? '',
                          'created_at' => $u['created_at'] ?? ''
                        ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8');
                      ?>
                      <tr class="hover:bg-zinc-50/70 transition">
                        <td class="py-3.5 px-4 font-bold text-zinc-900">
                          <div class="flex items-center gap-3">
                            <?php if (!empty($u['avatar'])): ?>
                              <img src="<?= htmlspecialchars($u['avatar']) ?>" class="w-9 h-9 rounded-full object-cover border border-zinc-200 shadow-2xs">
                            <?php else: ?>
                              <div class="w-9 h-9 rounded-full bg-gradient-to-tr from-zinc-100 to-zinc-200 text-zinc-700 font-extrabold flex items-center justify-center text-xs border border-zinc-200 shadow-2xs">
                                <?= strtoupper(substr($u['name'] ?: 'U', 0, 1)) ?>
                              </div>
                            <?php endif; ?>
                            <div>
                              <div class="text-xs sm:text-sm font-extrabold text-zinc-900 flex items-center gap-1.5">
                                <span><?= htmlspecialchars($u['name']) ?></span>
                                <?= renderVerifiedBadge($u['verified_badge'] ?? '', 'w-4 h-4') ?>
                              </div>
                              <div class="text-[11px] text-zinc-400">@<?= htmlspecialchars($u['username']) ?></div>
                              <?php if ($isSuperAdmin): ?>
                                <span class="inline-flex items-center gap-1 text-[9px] font-bold text-red-600 bg-red-50 border border-red-200 px-1.5 py-0.5 rounded-md mt-0.5">Super Admin</span>
                              <?php elseif ($isSelf): ?>
                                <span class="inline-flex items-center gap-1 text-[9px] font-bold text-blue-600 bg-blue-50 border border-blue-200 px-1.5 py-0.5 rounded-md mt-0.5">Akun Anda</span>
                              <?php endif; ?>
                            </div>
                          </div>
                        </td>
                        <td class="py-3.5 px-4">
                          <span class="px-2.5 py-1 rounded-lg font-bold text-[10px] uppercase border <?= $u['role'] === 'admin' ? 'bg-red-50 text-[#CC0000] border-red-200' : ($u['role'] === 'reviewer' ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200') ?>">
                            <?= htmlspecialchars($u['role']) ?>
                          </span>
                        </td>
                        <td class="py-3.5 px-4">
                          <?php if ($uStatus === 'active'): ?>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-full font-bold text-[10px] uppercase">
                              <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span> Aktif
                            </span>
                          <?php elseif ($uStatus === 'inactive'): ?>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-amber-50 text-amber-700 border border-amber-200 rounded-full font-bold text-[10px] uppercase">
                              <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Nonaktif
                            </span>
                          <?php elseif ($uStatus === 'blocked'): ?>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-rose-50 text-rose-700 border border-rose-200 rounded-full font-bold text-[10px] uppercase">
                              <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Diblokir
                            </span>
                          <?php else: ?>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-zinc-50 text-zinc-700 border border-zinc-200 rounded-full font-bold text-[10px] uppercase">
                              <?= htmlspecialchars($uStatus) ?>
                            </span>
                          <?php endif; ?>
                        </td>
                        <td class="py-3.5 px-4 text-right">
                          <div class="inline-flex items-center gap-1.5 justify-end">
                            <!-- Tombol Lihat Info -->
                            <button type="button" onclick='openModalUserInfo(<?= $userSafeJson ?>)' class="px-2.5 py-1.5 text-zinc-700 hover:text-zinc-900 bg-zinc-100 hover:bg-zinc-200 rounded-xl border border-zinc-200/80 transition inline-flex items-center gap-1 text-[11px] font-bold shadow-2xs hover:scale-103 cursor-pointer" title="Lihat Profil Lengkap">
                              <svg class="w-3.5 h-3.5 text-zinc-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                              <span>Info</span>
                            </button>

                            <?php if (($currentUser['role'] ?? '') === 'admin'): ?>
                              <!-- Tombol Edit Data -->
                              <button type="button" onclick='openModalUserEdit(<?= $userSafeJson ?>)' class="px-2.5 py-1.5 text-blue-700 hover:text-blue-900 bg-blue-50 hover:bg-blue-100 rounded-xl border border-blue-200 transition inline-flex items-center gap-1 text-[11px] font-bold shadow-2xs hover:scale-103 cursor-pointer" title="Edit Data Pengguna">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                <span>Edit</span>
                              </button>

                              <!-- Tombol Reset Sandi -->
                              <button type="button" onclick='openModalUserReset(<?= $userSafeJson ?>)' class="px-2.5 py-1.5 text-amber-700 hover:text-amber-900 bg-amber-50 hover:bg-amber-100 rounded-xl border border-amber-200 transition inline-flex items-center gap-1 text-[11px] font-bold shadow-2xs hover:scale-103 cursor-pointer" title="Reset Kata Sandi">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                                <span>Sandi</span>
                              </button>

                              <!-- Lencana Verifikasi Selector -->
                              <form method="POST" action="" class="inline-block">
                                <input type="hidden" name="action" value="update_user_badge">
                                <input type="hidden" name="user_id" value="<?= htmlspecialchars($u['id']) ?>">
                                <?php $curB = strtolower($u['verified_badge'] ?? 'none'); ?>
                                <select name="new_badge" onchange="this.form.submit();" class="px-2 py-1.5 text-[11px] font-bold rounded-xl border cursor-pointer outline-none transition shadow-2xs <?= $curB === 'platinum_red' ? 'bg-red-50 text-red-700 border-red-200' : ($curB === 'premium_blue' ? 'bg-blue-50 text-blue-700 border-blue-200' : ($curB === 'gold' ? 'bg-amber-50 text-amber-700 border-amber-200' : ($curB === 'silver' ? 'bg-slate-100 text-slate-700 border-slate-300' : 'bg-zinc-50 text-zinc-500 border-zinc-200'))) ?>" title="Ubah Lencana Verifikasi">
                                  <option value="none" <?= $curB === 'none' ? 'selected' : '' ?>>Tanpa Lencana</option>
                                  <option value="silver" <?= $curB === 'silver' ? 'selected' : '' ?>>🥈 Silver (10rb)</option>
                                  <option value="gold" <?= $curB === 'gold' ? 'selected' : '' ?>>🥇 Gold (50rb)</option>
                                  <option value="premium_blue" <?= $curB === 'premium_blue' ? 'selected' : '' ?>>💎 Blue (100rb)</option>
                                  <option value="platinum_red" <?= $curB === 'platinum_red' ? 'selected' : '' ?>>🏆 Red (250rb)</option>
                                </select>
                              </form>

                              <!-- Status Selector: Aktif / Nonaktifkan / Blokir -->
                              <?php if (!$isSuperAdmin && !$isSelf): ?>
                                <form method="POST" action="" class="inline-block">
                                  <input type="hidden" name="action" value="update_user_status">
                                  <input type="hidden" name="user_id" value="<?= htmlspecialchars($u['id']) ?>">
                                  <select name="new_status" onchange="this.form.submit();" class="px-2.5 py-1.5 text-[11px] font-bold rounded-xl border cursor-pointer outline-none transition shadow-2xs <?= $uStatus === 'active' ? 'bg-emerald-50 text-emerald-800 border-emerald-200 hover:bg-emerald-100' : ($uStatus === 'inactive' ? 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100' : 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-100') ?>" title="Ubah Status Akses">
                                    <option value="active" <?= $uStatus === 'active' ? 'selected' : '' ?>>🟢 Aktif</option>
                                    <option value="inactive" <?= $uStatus === 'inactive' ? 'selected' : '' ?>>🟡 Nonaktif</option>
                                    <option value="blocked" <?= $uStatus === 'blocked' ? 'selected' : '' ?>>🔴 Blokir</option>
                                  </select>
                                </form>

                                <!-- Tombol Hapus Pengguna (Modal Trigger) -->
                                <button type="button" onclick='openModalUserDelete(<?= $userSafeJson ?>)' class="px-2.5 py-1.5 text-red-600 hover:text-red-800 bg-red-50 hover:bg-red-100 rounded-xl border border-red-200 transition inline-flex items-center gap-1 text-[11px] font-bold shadow-2xs hover:scale-103 cursor-pointer" title="Hapus Pengguna Secara Permanen">
                                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                  <span>Hapus</span>
                                </button>
                              <?php endif; ?>
                            <?php endif; ?>
                          </div>
                        </td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>

              <!-- NAVIGASI GESER HALAMAN (PAGINATION) -->
              <?php
                // Helper query string pagination URL
                function buildUserPageUrl($p, $limit, $q, $verif, $role, $status, $sort) {
                    return '?tab=users&sub=list&up=' . urlencode($p) . 
                           '&ulimit=' . urlencode($limit) . 
                           ($q !== '' ? '&uq=' . urlencode($q) : '') . 
                           ($verif !== 'all' ? '&uverif=' . urlencode($verif) : '') . 
                           ($role !== 'all' ? '&urole=' . urlencode($role) : '') . 
                           ($status !== 'all' ? '&ustatus=' . urlencode($status) : '') . 
                           ($sort !== 'newest' ? '&usort=' . urlencode($sort) : '');
                }
              ?>

              <?php if ($totalUsersFiltered === 0): ?>
                <div class="py-16 text-center">
                  <div class="w-12 h-12 rounded-2xl bg-zinc-50 text-zinc-400 flex items-center justify-center mx-auto mb-3 border border-zinc-100">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                  </div>
                  <h4 class="text-sm font-bold text-zinc-800 mb-1">Pengguna Tidak Ditemukan</h4>
                  <p class="text-xs text-zinc-400 max-w-sm mx-auto">Tidak ada akun yang sesuai dengan kriteria filter atau pencarian Anda.</p>
                </div>
              <?php endif; ?>

              <?php if ($userTotalPages > 1): ?>
                <div class="pt-6 mt-4 border-t border-zinc-100 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs">
                  <div class="text-zinc-500 font-medium">
                    Halaman <strong class="text-zinc-900"><?= $userPage ?></strong> dari <strong class="text-zinc-900"><?= $userTotalPages ?></strong>
                  </div>

                  <div class="flex items-center gap-1.5 flex-wrap justify-center">
                    <!-- Tombol Geser Kiri / Halaman Sebelumnya -->
                    <?php if ($userPage > 1): ?>
                      <a href="<?= buildUserPageUrl($userPage - 1, $userLimit, $userSearch, $userFilterVerif, $userFilterRole, $userFilterStatus, $userSort) ?>" class="px-3 py-1.5 rounded-xl border border-zinc-200 hover:bg-zinc-50 text-zinc-700 font-bold flex items-center gap-1 transition shadow-2xs" title="Halaman Sebelumnya">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                        <span>Sebelumnya</span>
                      </a>
                    <?php else: ?>
                      <span class="px-3 py-1.5 rounded-xl border border-zinc-100 text-zinc-300 font-bold flex items-center gap-1 cursor-not-allowed">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                        <span>Sebelumnya</span>
                      </span>
                    <?php endif; ?>

                    <!-- Nomor Halaman -->
                    <?php
                      $maxPagesToShow = 5;
                      $startPage = max(1, $userPage - 2);
                      $endPage = min($userTotalPages, $startPage + $maxPagesToShow - 1);
                      if ($endPage - $startPage < $maxPagesToShow - 1) {
                          $startPage = max(1, $endPage - $maxPagesToShow + 1);
                      }
                    ?>

                    <?php if ($startPage > 1): ?>
                      <a href="<?= buildUserPageUrl(1, $userLimit, $userSearch, $userFilterVerif, $userFilterRole, $userFilterStatus, $userSort) ?>" class="w-8 h-8 rounded-xl border border-zinc-200 hover:bg-zinc-50 text-zinc-700 font-bold flex items-center justify-center transition shadow-2xs">1</a>
                      <?php if ($startPage > 2): ?>
                        <span class="px-1 text-zinc-400 font-bold">...</span>
                      <?php endif; ?>
                    <?php endif; ?>

                    <?php for ($i = $startPage; $i <= $endPage; $i++): ?>
                      <?php if ($i === $userPage): ?>
                        <span class="w-8 h-8 rounded-xl bg-[#CC0000] text-white font-bold flex items-center justify-center shadow-xs"><?= $i ?></span>
                      <?php else: ?>
                        <a href="<?= buildUserPageUrl($i, $userLimit, $userSearch, $userFilterVerif, $userFilterRole, $userFilterStatus, $userSort) ?>" class="w-8 h-8 rounded-xl border border-zinc-200 hover:bg-zinc-50 text-zinc-700 font-bold flex items-center justify-center transition shadow-2xs"><?= $i ?></a>
                      <?php endif; ?>
                    <?php endfor; ?>

                    <?php if ($endPage < $userTotalPages): ?>
                      <?php if ($endPage < $userTotalPages - 1): ?>
                        <span class="px-1 text-zinc-400 font-bold">...</span>
                      <?php endif; ?>
                      <a href="<?= buildUserPageUrl($userTotalPages, $userLimit, $userSearch, $userFilterVerif, $userFilterRole, $userFilterStatus, $userSort) ?>" class="w-8 h-8 rounded-xl border border-zinc-200 hover:bg-zinc-50 text-zinc-700 font-bold flex items-center justify-center transition shadow-2xs"><?= $userTotalPages ?></a>
                    <?php endif; ?>

                    <!-- Tombol Geser Kanan / Halaman Berikutnya -->
                    <?php if ($userPage < $userTotalPages): ?>
                      <a href="<?= buildUserPageUrl($userPage + 1, $userLimit, $userSearch, $userFilterVerif, $userFilterRole, $userFilterStatus, $userSort) ?>" class="px-3 py-1.5 rounded-xl border border-zinc-200 hover:bg-zinc-50 text-zinc-700 font-bold flex items-center gap-1 transition shadow-2xs" title="Halaman Berikutnya">
                        <span>Berikutnya</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                      </a>
                    <?php else: ?>
                      <span class="px-3 py-1.5 rounded-xl border border-zinc-100 text-zinc-300 font-bold flex items-center gap-1 cursor-not-allowed">
                        <span>Berikutnya</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                      </span>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endif; ?>

              <!-- SCRIPT SMOOTH SCROLL TABEL PENGGUNA -->
              <script>
                function scrollUsersTable(offset) {
                  const el = document.getElementById('usersTableScrollContainer');
                  if (el) {
                    el.scrollBy({ left: offset, behavior: 'smooth' });
                  }
                }
              </script>
            </div>
          </div>

            <!-- MODAL: LIHAT INFO PENGGUNA -->
            <div id="modalUserInfo" class="fixed inset-0 bg-zinc-950/70 backdrop-blur-md z-50 flex items-center justify-center p-4 hidden transition-all duration-300">
              <div class="bg-white rounded-[2rem] max-w-lg w-full shadow-2xl relative overflow-hidden border border-zinc-100 max-h-[92vh] flex flex-col">
                <!-- Cover Banner Header -->
                <div class="h-28 bg-gradient-to-r from-red-600 via-rose-600 to-amber-500 relative p-4 flex justify-between items-start shrink-0">
                  <div class="flex items-center gap-2 text-white/90 font-bold text-xs">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    <span>Profil Pengguna Studio</span>
                  </div>
                  <button type="button" onclick="document.getElementById('modalUserInfo').classList.add('hidden')" class="w-8 h-8 rounded-full bg-black/25 hover:bg-black/50 text-white backdrop-blur-sm flex items-center justify-center font-bold text-lg transition cursor-pointer" title="Tutup">&times;</button>
                </div>

                <!-- Scrollable Body -->
                <div class="p-6 pt-0 overflow-y-auto space-y-4">
                  <!-- Header Profile Info -->
                  <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3 -mt-12">
                    <div class="flex items-end gap-3.5">
                      <img id="infoAvatar" src="" class="w-20 h-20 rounded-2xl object-cover ring-4 ring-white shadow-md bg-white hidden">
                      <div id="infoAvatarFallback" class="w-20 h-20 rounded-2xl bg-gradient-to-tr from-red-600 to-rose-500 text-white font-black text-2xl flex items-center justify-center ring-4 ring-white shadow-md">U</div>
                      <div class="pb-1">
                        <h4 id="infoName" class="font-black text-lg sm:text-xl text-zinc-900 leading-tight">-</h4>
                        <p id="infoUsername" class="text-xs text-zinc-500 font-mono mt-0.5">-</p>
                      </div>
                    </div>
                    <div class="flex items-center gap-1.5 pb-1">
                      <span id="infoRole" class="px-2.5 py-1 rounded-xl text-[10px] font-bold uppercase bg-blue-50 text-blue-700 border border-blue-200">-</span>
                      <span id="infoStatus" class="px-2.5 py-1 rounded-xl text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">-</span>
                    </div>
                  </div>

                  <!-- Group 1: Kontak & Komunikasi -->
                  <div class="bg-zinc-50/80 rounded-2xl p-4 border border-zinc-100 space-y-3">
                    <div class="text-[11px] font-extrabold text-zinc-400 uppercase tracking-wider flex items-center gap-1.5">
                      <svg class="w-3.5 h-3.5 text-zinc-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                      <span>Kontak & Akses</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                      <div>
                        <span class="text-[10px] text-zinc-400 block mb-0.5">Alamat Email</span>
                        <div class="font-bold text-zinc-800 break-all flex items-center gap-1.5">
                          <span id="infoEmail">-</span>
                        </div>
                      </div>
                      <div>
                        <span class="text-[10px] text-zinc-400 block mb-0.5">No. WhatsApp / HP</span>
                        <div class="flex items-center gap-2">
                          <span id="infoWhatsapp" class="font-bold text-zinc-800">-</span>
                          <a id="infoWaLink" href="#" target="_blank" class="hidden px-2 py-0.5 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 rounded-lg text-[10px] font-bold border border-emerald-200 transition">Chat WA</a>
                        </div>
                      </div>
                    </div>
                  </div>

                  <!-- Group 2: Biodata & Wilayah -->
                  <div class="bg-zinc-50/80 rounded-2xl p-4 border border-zinc-100 space-y-3">
                    <div class="text-[11px] font-extrabold text-zinc-400 uppercase tracking-wider flex items-center gap-1.5">
                      <svg class="w-3.5 h-3.5 text-zinc-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                      <span>Biodata & Lokasi Domisili</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                      <div>
                        <span class="text-[10px] text-zinc-400 block mb-0.5">Jenis Kelamin</span>
                        <span id="infoGender" class="font-bold text-zinc-800">-</span>
                      </div>
                      <div>
                        <span class="text-[10px] text-zinc-400 block mb-0.5">Tanggal Lahir</span>
                        <span id="infoBirthDate" class="font-bold text-zinc-800">-</span>
                      </div>
                      <div class="sm:col-span-2">
                        <span class="text-[10px] text-zinc-400 block mb-0.5">Kota / Provinsi / Negara</span>
                        <span id="infoLocation" class="font-bold text-zinc-800">-</span>
                      </div>
                      <div class="sm:col-span-2">
                        <span class="text-[10px] text-zinc-400 block mb-0.5">Alamat Lengkap</span>
                        <span id="infoAddress" class="font-semibold text-zinc-700">-</span>
                      </div>
                    </div>
                  </div>

                  <!-- Group 3: Waktu Pendaftaran -->
                  <div class="p-3 bg-zinc-50 rounded-xl border border-zinc-100 flex items-center justify-between text-xs text-zinc-500">
                    <span class="text-[11px]">Terdaftar pada:</span>
                    <span id="infoCreatedAt" class="font-mono font-bold text-zinc-700 text-[11px]">-</span>
                  </div>
                </div>

                <!-- Footer -->
                <div class="p-4 px-6 border-t border-zinc-100 flex items-center justify-between bg-zinc-50/50 shrink-0">
                  <button type="button" onclick="document.getElementById('modalUserInfo').classList.add('hidden')" class="px-5 py-2.5 bg-zinc-100 hover:bg-zinc-200 text-zinc-700 font-bold text-xs rounded-xl transition cursor-pointer">
                    Tutup
                  </button>
                  <?php if (($currentUser['role'] ?? '') === 'admin'): ?>
                    <button type="button" id="btnEditFromInfo" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                      <span>Edit Pengguna</span>
                    </button>
                  <?php endif; ?>
                </div>
              </div>
            </div>

            <!-- MODAL: EDIT DATA PENGGUNA -->
            <div id="modalUserEdit" class="fixed inset-0 bg-zinc-950/70 backdrop-blur-md z-50 flex items-center justify-center p-4 hidden transition-all duration-300">
              <div class="bg-white rounded-[2rem] max-w-md w-full shadow-2xl relative overflow-hidden border border-zinc-100 max-h-[92vh] flex flex-col">
                <div class="p-6 pb-4 border-b border-zinc-100 flex items-center justify-between bg-zinc-50/50 shrink-0">
                  <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-100 shadow-2xs">
                      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </div>
                    <div>
                      <h3 class="font-extrabold text-base text-zinc-900">Edit Data Pengguna</h3>
                      <p class="text-[11px] text-zinc-400">Perbarui profil, hak akses peran, dan status akun</p>
                    </div>
                  </div>
                  <button type="button" onclick="document.getElementById('modalUserEdit').classList.add('hidden')" class="w-8 h-8 rounded-full bg-zinc-100 hover:bg-zinc-200 text-zinc-500 flex items-center justify-center font-bold text-lg transition cursor-pointer">&times;</button>
                </div>

                <form method="POST" action="" class="p-6 overflow-y-auto space-y-4">
                  <input type="hidden" name="action" value="admin_update_user">
                  <input type="hidden" name="user_id" id="editUserId">

                  <div>
                    <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Nama Lengkap *</label>
                    <input type="text" name="name" id="editUserName" required class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-blue-600 focus:ring-2 focus:ring-blue-100 outline-none transition font-semibold text-zinc-800">
                  </div>

                  <div class="grid grid-cols-2 gap-3">
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Username *</label>
                      <input type="text" name="username" id="editUserUsername" required class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-blue-600 focus:ring-2 focus:ring-blue-100 outline-none transition font-mono text-zinc-800">
                    </div>
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">No. WhatsApp</label>
                      <input type="text" name="whatsapp" id="editUserWhatsapp" placeholder="08xxxxxxxxxx" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-blue-600 focus:ring-2 focus:ring-blue-100 outline-none transition text-zinc-800">
                    </div>
                  </div>

                  <div>
                    <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Alamat Email *</label>
                    <input type="email" name="email" id="editUserEmail" required class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-blue-600 focus:ring-2 focus:ring-blue-100 outline-none transition text-zinc-800">
                  </div>

                  <div class="grid grid-cols-2 gap-3 pt-1">
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Peran (Role)</label>
                      <select name="role" id="editUserRole" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-blue-600 outline-none font-bold bg-white cursor-pointer shadow-2xs">
                        <option value="sahabat">SAHABAT (Draft)</option>
                        <option value="reviewer">REVIEWER (Publikasi)</option>
                        <option value="admin">ADMIN (Akses Penuh)</option>
                      </select>
                    </div>
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Status Akun</label>
                      <select name="status" id="editUserStatus" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-blue-600 outline-none font-bold bg-white cursor-pointer shadow-2xs">
                        <option value="active">🟢 AKTIF</option>
                        <option value="inactive">🟡 NONAKTIF</option>
                        <option value="blocked">🔴 DIBLOKIR</option>
                      </select>
                    </div>
                  </div>

                  <div class="pt-4 flex justify-end gap-2.5 border-t border-zinc-100">
                    <button type="button" onclick="document.getElementById('modalUserEdit').classList.add('hidden')" class="px-5 py-2.5 text-xs font-bold text-zinc-500 hover:text-zinc-800 bg-zinc-100 hover:bg-zinc-200 rounded-xl transition cursor-pointer">Batal</button>
                    <button type="submit" class="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-md shadow-blue-500/20 transition cursor-pointer">
                      Simpan Perubahan
                    </button>
                  </div>
                </form>
              </div>
            </div>

            <!-- MODAL: RESET KATA SANDI -->
            <div id="modalUserResetPassword" class="fixed inset-0 bg-zinc-950/70 backdrop-blur-md z-50 flex items-center justify-center p-4 hidden transition-all duration-300">
              <div class="bg-white rounded-[2rem] max-w-sm w-full shadow-2xl relative overflow-hidden border border-zinc-100 p-6">
                <div class="flex items-center justify-between pb-4 mb-4 border-b border-zinc-100">
                  <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center border border-amber-100 shadow-2xs">
                      <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                    </div>
                    <h3 class="font-extrabold text-base text-zinc-900">Reset Sandi</h3>
                  </div>
                  <button type="button" onclick="document.getElementById('modalUserResetPassword').classList.add('hidden')" class="w-8 h-8 rounded-full bg-zinc-100 hover:bg-zinc-200 text-zinc-500 flex items-center justify-center font-bold text-lg transition cursor-pointer">&times;</button>
                </div>

                <form method="POST" action="" class="space-y-4">
                  <input type="hidden" name="action" value="reset_user_password">
                  <input type="hidden" name="user_id" id="resetUserId">

                  <div class="p-3.5 bg-amber-50/80 rounded-2xl border border-amber-200/80 text-xs text-amber-900">
                    <span class="text-[10px] uppercase font-bold text-amber-700 block tracking-wider">Target Akun Pengguna</span>
                    <strong id="resetUserDisplayName" class="block font-black text-sm mt-0.5 text-zinc-900">-</strong>
                  </div>

                  <div>
                    <div class="flex items-center justify-between mb-1.5">
                      <label class="block text-xs font-bold text-zinc-700 uppercase">Kata Sandi Baru *</label>
                      <button type="button" onclick="generateRandomPassword()" class="text-[11px] font-bold text-amber-600 hover:text-amber-800 transition">🎲 Acak Sandi</button>
                    </div>
                    <div class="relative">
                      <input type="text" name="new_password" id="resetNewPassword" required minlength="6" placeholder="Minimal 6 karakter..." class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-amber-600 focus:ring-2 focus:ring-amber-100 outline-none font-mono transition">
                    </div>
                    <p class="text-[11px] text-zinc-400 mt-1.5">Pengguna dapat langsung menggunakan sandi baru ini untuk login.</p>
                  </div>

                  <div class="pt-2 flex justify-end gap-2.5">
                    <button type="button" onclick="document.getElementById('modalUserResetPassword').classList.add('hidden')" class="px-4 py-2.5 text-xs font-bold text-zinc-500 hover:text-zinc-800 bg-zinc-100 hover:bg-zinc-200 rounded-xl transition cursor-pointer">Batal</button>
                    <button type="submit" class="px-5 py-2.5 bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs rounded-xl shadow-md shadow-amber-500/20 transition cursor-pointer">
                      Reset Sandi Sekarang
                    </button>
                  </div>
                </form>
              </div>
            </div>

            <!-- MODAL: HAPUS PENGGUNA -->
            <div id="modalUserDelete" class="fixed inset-0 bg-zinc-950/70 backdrop-blur-md z-50 flex items-center justify-center p-4 hidden transition-all duration-300">
              <div class="bg-white rounded-[2rem] max-w-sm w-full shadow-2xl relative overflow-hidden border border-zinc-100 p-6 text-center">
                <div class="w-12 h-12 rounded-2xl bg-red-50 text-red-600 border border-red-100 flex items-center justify-center mx-auto mb-3 shadow-2xs">
                  <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </div>
                
                <h3 class="font-extrabold text-base text-zinc-900 mb-1">Hapus Pengguna Permanen?</h3>
                <p class="text-xs text-zinc-500 mb-4">
                  Akun <strong id="deleteUserNameDisplay" class="text-zinc-900">-</strong> beserta seluruh hak aksesnya akan dihapus permanen.
                </p>

                <form method="POST" action="" class="flex items-center justify-center gap-2.5">
                  <input type="hidden" name="action" value="delete_user">
                  <input type="hidden" name="user_id" id="deleteUserId">
                  <button type="button" onclick="document.getElementById('modalUserDelete').classList.add('hidden')" class="w-1/2 py-2.5 text-xs font-bold text-zinc-600 bg-zinc-100 hover:bg-zinc-200 rounded-xl transition cursor-pointer">Batal</button>
                  <button type="submit" class="w-1/2 py-2.5 text-xs font-bold text-white bg-red-600 hover:bg-red-700 rounded-xl shadow-md shadow-red-500/20 transition cursor-pointer">Ya, Hapus</button>
                </form>
              </div>
            </div>

            <?php endif; // End of usersSubTab ?>

          <!-- TAB: LAPORAN KONTEN & MODERASI -->
          <?php elseif ($tab === 'reports'): ?>
            <?php
              // Self-healing database untuk tabel reports
              try {
                  $db->exec("CREATE TABLE IF NOT EXISTS reports (
                      id INT AUTO_INCREMENT PRIMARY KEY,
                      target_type VARCHAR(50) NOT NULL,
                      target_id VARCHAR(100) NOT NULL,
                      target_title VARCHAR(255) NULL,
                      target_url VARCHAR(255) NULL,
                      reason VARCHAR(100) NOT NULL,
                      notes TEXT NULL,
                      reported_by VARCHAR(100) NULL,
                      reported_by_name VARCHAR(150) NULL,
                      status ENUM('pending', 'resolved', 'dismissed') DEFAULT 'pending',
                      admin_notes TEXT NULL,
                      resolved_by VARCHAR(100) NULL,
                      resolved_at DATETIME NULL,
                      created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                      INDEX idx_status (status),
                      INDEX idx_target (target_type, target_id)
                  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

                  // Pastikan kolom baru tersedia jika sebelumnya sudah ada tabel
                  $cols = $db->query("SHOW COLUMNS FROM reports")->fetchAll(PDO::FETCH_COLUMN);
                  if (!in_array('admin_notes', $cols)) {
                      $db->exec("ALTER TABLE reports ADD COLUMN admin_notes TEXT NULL AFTER status");
                  }
                  if (!in_array('resolved_by', $cols)) {
                      $db->exec("ALTER TABLE reports ADD COLUMN resolved_by VARCHAR(100) NULL AFTER admin_notes");
                  }
                  if (!in_array('resolved_at', $cols)) {
                      $db->exec("ALTER TABLE reports ADD COLUMN resolved_at DATETIME NULL AFTER resolved_by");
                  }
              } catch (Throwable $e) {
                  error_log('Reports table init error: ' . $e->getMessage());
              }

              // Handler Aksi Moderasi
              if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['resolve_report', 'dismiss_report'])) {
                  $roleLower = strtolower(trim($currentUser['role'] ?? ''));
                  if (in_array($roleLower, ['admin', 'superadmin', 'super_admin', 'owner', 'pemred', 'moderator', 'editor', 'reviewer'])) {
                      $reportId = trim((string)($_POST['report_id'] ?? ''));
                      $adminNotes = trim($_POST['admin_notes'] ?? '');
                      $newStatus = ($_POST['action'] === 'resolve_report') ? 'resolved' : 'dismissed';

                      if ($reportId !== '') {
                          try {
                              $stUp = $db->prepare("UPDATE reports SET status = ?, admin_notes = ?, resolved_by = ?, resolved_at = NOW() WHERE id = ?");
                              $stUp->execute([$newStatus, $adminNotes, $currentUser['username'] ?? 'admin', $reportId]);
                              echo "<script>window.location.href = '?tab=reports&filter=" . urlencode($_GET['filter'] ?? 'pending') . "&msg=success';</script>";
                              exit;
                          } catch (Throwable $e) {
                              $reportError = 'Gagal memperbarui status laporan: ' . $e->getMessage();
                          }
                      }
                  }
              }

              // Filter status laporan
              $repFilter = $_GET['filter'] ?? 'pending';
              $whereSql = "";
              $params = [];
              if (in_array($repFilter, ['pending', 'resolved', 'dismissed'])) {
                  $whereSql = "WHERE status = ?";
                  $params[] = $repFilter;
              }

              // Hitung statistik counter
              $cPending = 0; $cResolved = 0; $cDismissed = 0; $cAll = 0;
              try {
                  $stCounts = $db->query("SELECT status, COUNT(*) as cnt FROM reports GROUP BY status");
                  while ($row = $stCounts->fetch(PDO::FETCH_ASSOC)) {
                      if ($row['status'] === 'pending') $cPending = (int)$row['cnt'];
                      elseif ($row['status'] === 'resolved') $cResolved = (int)$row['cnt'];
                      elseif ($row['status'] === 'dismissed') $cDismissed = (int)$row['cnt'];
                  }
                  $cAll = $cPending + $cResolved + $cDismissed;
              } catch (Throwable $e) {}

              // Query list laporan
              $reportsList = [];
              try {
                  $stR = $db->prepare("SELECT * FROM reports {$whereSql} ORDER BY id DESC LIMIT 100");
                  $stR->execute($params);
                  $reportsList = $stR->fetchAll(PDO::FETCH_ASSOC);
              } catch (Throwable $e) {
                  error_log('Fetch reports error: ' . $e->getMessage());
              }
            ?>

            <div class="space-y-6">
              <!-- Sub Header & Filter Tabs -->
              <div class="bg-white rounded-2xl border border-zinc-200/80 shadow-xs p-4 flex flex-col sm:flex-row items-center justify-between gap-4">
                <div class="flex items-center gap-2 overflow-x-auto w-full sm:w-auto">
                  <a href="?tab=reports&filter=pending" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 <?= $repFilter === 'pending' ? 'bg-rose-600 text-white shadow-xs' : 'text-zinc-600 hover:bg-zinc-100' ?>">
                    <span>Menunggu</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] <?= $repFilter === 'pending' ? 'bg-white/20 text-white' : 'bg-rose-100 text-rose-700 font-black' ?>"><?= $cPending ?></span>
                  </a>
                  <a href="?tab=reports&filter=resolved" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 <?= $repFilter === 'resolved' ? 'bg-emerald-600 text-white shadow-xs' : 'text-zinc-600 hover:bg-zinc-100' ?>">
                    <span>Selesai Diproses</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] <?= $repFilter === 'resolved' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-700 font-black' ?>"><?= $cResolved ?></span>
                  </a>
                  <a href="?tab=reports&filter=dismissed" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 <?= $repFilter === 'dismissed' ? 'bg-zinc-800 text-white shadow-xs' : 'text-zinc-600 hover:bg-zinc-100' ?>">
                    <span>Ditolak / Valid</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] <?= $repFilter === 'dismissed' ? 'bg-white/20 text-white' : 'bg-zinc-200 text-zinc-700 font-black' ?>"><?= $cDismissed ?></span>
                  </a>
                  <a href="?tab=reports&filter=all" class="px-3.5 py-1.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 <?= $repFilter === 'all' ? 'bg-zinc-900 text-white shadow-xs' : 'text-zinc-600 hover:bg-zinc-100' ?>">
                    <span>Semua</span>
                    <span class="px-1.5 py-0.2 rounded-full text-[10px] <?= $repFilter === 'all' ? 'bg-white/20 text-white' : 'bg-zinc-100 text-zinc-600' ?>"><?= $cAll ?></span>
                  </a>
                </div>

                <div class="text-xs text-zinc-500 font-medium shrink-0">
                  Total: <strong class="text-zinc-900"><?= count($reportsList) ?></strong> laporan ditampilkan
                </div>
              </div>

              <!-- Tabel Laporan Konten -->
              <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-6 min-h-[420px]">
                <?php if (empty($reportsList)): ?>
                  <div class="flex flex-col items-center justify-center py-20 text-center">
                    <div class="w-14 h-14 rounded-2xl bg-zinc-50 text-zinc-400 flex items-center justify-center mb-3 border border-zinc-100">
                      <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <h4 class="text-sm font-bold text-zinc-800 mb-1">Tidak ada laporan pada kategori ini</h4>
                    <p class="text-xs text-zinc-400 max-w-sm">Semua konten yang dilaporkan oleh komunitas telah ditangani atau belum ada laporan baru yang masuk.</p>
                  </div>
                <?php else: ?>
                  <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-zinc-700">
                      <thead>
                        <tr class="border-b border-zinc-100 text-[11px] font-bold text-zinc-400 uppercase tracking-wider">
                          <th class="py-3 px-4">Target Konten</th>
                          <th class="py-3 px-4">Alasan & Catatan</th>
                          <th class="py-3 px-4">Pelapor</th>
                          <th class="py-3 px-4">Waktu Lapor</th>
                          <th class="py-3 px-4">Status</th>
                          <th class="py-3 px-4 text-right">Aksi Moderasi</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-zinc-100">
                        <?php foreach ($reportsList as $rp): ?>
                          <tr class="hover:bg-zinc-50/60 transition">
                            <td class="py-3.5 px-4">
                              <div class="flex items-center gap-2 mb-1">
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider <?= $rp['target_type'] === 'comment' ? 'bg-purple-50 text-purple-700 border border-purple-200' : ($rp['target_type'] === 'user' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-blue-50 text-blue-700 border border-blue-200') ?>">
                                  <?= htmlspecialchars($rp['target_type'] ?? 'konten') ?>
                                </span>
                                <span class="text-[11px] text-zinc-400 font-mono">#<?= htmlspecialchars($rp['target_id'] ?? '-') ?></span>
                              </div>
                              <div class="font-bold text-zinc-900 line-clamp-1 max-w-xs">
                                <?= htmlspecialchars($rp['target_title'] ?: ('ID: ' . $rp['target_id'])) ?>
                              </div>
                              <?php if (!empty($rp['target_url'])): ?>
                                <a href="<?= htmlspecialchars($rp['target_url']) ?>" target="_blank" class="inline-flex items-center gap-1 text-[11px] text-blue-600 hover:underline mt-0.5">
                                  <span>Buka Link Konten</span>
                                  <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                </a>
                              <?php endif; ?>
                            </td>

                            <td class="py-3.5 px-4 max-w-xs">
                              <div class="font-bold text-rose-600 mb-0.5"><?= htmlspecialchars($rp['reason'] ?? 'Pelanggaran Aturan') ?></div>
                              <?php if (!empty($rp['notes'])): ?>
                                <p class="text-[11px] text-zinc-600 italic bg-zinc-50 p-2 rounded-xl border border-zinc-100">"<?= htmlspecialchars($rp['notes']) ?>"</p>
                              <?php endif; ?>
                              <?php if (!empty($rp['admin_notes'])): ?>
                                <div class="mt-1 text-[10px] text-emerald-700 font-medium">
                                  Tindakan: <?= htmlspecialchars($rp['admin_notes']) ?>
                                </div>
                              <?php endif; ?>
                            </td>

                            <td class="py-3.5 px-4 whitespace-nowrap">
                              <div class="font-semibold text-zinc-800"><?= htmlspecialchars($rp['reported_by_name'] ?: 'Anonim') ?></div>
                              <div class="text-[10px] text-zinc-400 font-mono">@<?= htmlspecialchars($rp['reported_by'] ?: 'guest') ?></div>
                            </td>

                            <td class="py-3.5 px-4 whitespace-nowrap text-zinc-500 text-[11px]">
                              <?= htmlspecialchars($rp['created_at'] ?? '-') ?>
                            </td>

                            <td class="py-3.5 px-4 whitespace-nowrap">
                              <?php if ($rp['status'] === 'pending'): ?>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">Menunggu</span>
                              <?php elseif ($rp['status'] === 'resolved'): ?>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Selesai Diproses</span>
                              <?php else: ?>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-zinc-100 text-zinc-600 border border-zinc-200">Ditolak</span>
                              <?php endif; ?>
                            </td>

                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                              <?php if ($rp['status'] === 'pending'): ?>
                                <div class="inline-flex items-center gap-1.5">
                                  <!-- Selesaikan & Tindak -->
                                  <form method="POST" onsubmit="return confirm('Tandai laporan ini selesai dan telah ditindak?');">
                                    <input type="hidden" name="action" value="resolve_report">
                                    <input type="hidden" name="report_id" value="<?= htmlspecialchars($rp['id']) ?>">
                                    <input type="hidden" name="admin_notes" value="Telah ditindaklanjuti oleh admin">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] transition cursor-pointer shadow-2xs">
                                      Tindak & Selesaikan
                                    </button>
                                  </form>

                                  <!-- Tolak Laporan -->
                                  <form method="POST" onsubmit="return confirm('Abaikan / tolak laporan ini karena konten tidak melanggar aturan?');">
                                    <input type="hidden" name="action" value="dismiss_report">
                                    <input type="hidden" name="report_id" value="<?= htmlspecialchars($rp['id']) ?>">
                                    <input type="hidden" name="admin_notes" value="Laporan ditolak / konten valid">
                                    <button type="submit" class="px-2.5 py-1 rounded-lg bg-zinc-100 hover:bg-zinc-200 text-zinc-600 font-bold text-[10px] transition border border-zinc-200 cursor-pointer">
                                      Abaikan
                                    </button>
                                  </form>
                                </div>
                              <?php else: ?>
                                <div class="text-[10px] text-zinc-400">
                                  Oleh: <strong class="text-zinc-600 font-mono">@<?= htmlspecialchars($rp['resolved_by'] ?? 'admin') ?></strong>
                                  <br>
                                  <span><?= htmlspecialchars($rp['resolved_at'] ?? '') ?></span>
                                </div>
                              <?php endif; ?>
                            </td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                <?php endif; ?>
              </div>
            </div>

          <!-- TAB: SIARAN PESAN (@gents) -->
          <?php elseif ($tab === 'broadcast'): ?>
            <?php
              try {
                  $db->exec("CREATE TABLE IF NOT EXISTS broadcast_logs (
                      id INT AUTO_INCREMENT PRIMARY KEY,
                      sender_username VARCHAR(64) DEFAULT 'gents',
                      target_type VARCHAR(64) NOT NULL,
                      target_detail VARCHAR(255) NULL,
                      message TEXT NOT NULL,
                      sent_count INT DEFAULT 0,
                      created_by VARCHAR(100) NULL,
                      created_at DATETIME DEFAULT CURRENT_TIMESTAMP
                  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
              } catch (Throwable $e) {}

              if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'send_broadcast') {
                  if ($currentUserRole === 'admin') {
                      $targetType = trim($_POST['target_type'] ?? 'all');
                      $specificUser = trim($_POST['specific_username'] ?? '');
                      $bcMessage = trim($_POST['message'] ?? '');

                      if ($bcMessage !== '') {
                          try {
                              // Pastikan akun resmi @gents tersedia di tabel users
                              $gentsId = $db->query("SELECT id FROM users WHERE LOWER(username) = 'gents' LIMIT 1")->fetchColumn();
                              if (!$gentsId) {
                                  $gentsId = 'usr-gents-official';
                                  $db->prepare("INSERT IGNORE INTO users (id, username, email, name, role, status, verified_badge) VALUES (?, 'gents', 'official@gents.my.id', 'Gents Official', 'admin', 'active', 'official')")
                                     ->execute([$gentsId]);
                              }

                              // Ambil daftar penerima sesuai target
                              $receivers = [];
                              if ($targetType === 'all') {
                                  $stRec = $db->prepare("SELECT id FROM users WHERE status = 'active' AND id != ?");
                                  $stRec->execute([$gentsId]);
                                  $receivers = $stRec->fetchAll(PDO::FETCH_COLUMN);
                              } elseif ($targetType === 'verified') {
                                  $stRec = $db->prepare("SELECT id FROM users WHERE status = 'active' AND verified_badge IS NOT NULL AND verified_badge != '' AND id != ?");
                                  $stRec->execute([$gentsId]);
                                  $receivers = $stRec->fetchAll(PDO::FETCH_COLUMN);
                              } elseif (in_array($targetType, ['sahabat', 'reviewer', 'admin'])) {
                                  $stRec = $db->prepare("SELECT id FROM users WHERE status = 'active' AND role = ? AND id != ?");
                                  $stRec->execute([$targetType, $gentsId]);
                                  $receivers = $stRec->fetchAll(PDO::FETCH_COLUMN);
                              } elseif ($targetType === 'specific' && $specificUser !== '') {
                                  $cleanU = ltrim($specificUser, '@');
                                  $stRec = $db->prepare("SELECT id FROM users WHERE LOWER(username) = LOWER(?) LIMIT 1");
                                  $stRec->execute([$cleanU]);
                                  $uidFound = $stRec->fetchColumn();
                                  if ($uidFound) $receivers = [$uidFound];
                              }

                              $sentCount = 0;
                              if (!empty($receivers)) {
                                  $stDm = $db->prepare("INSERT INTO direct_messages (id, sender_id, receiver_id, message, is_read, created_at) VALUES (?, ?, ?, ?, 0, NOW())");
                                  foreach ($receivers as $rid) {
                                      $stDm->execute(['bc-' . time() . '-' . rand(1000, 9999), $gentsId, $rid, $bcMessage]);
                                      $sentCount++;
                                  }
                              }

                              $db->prepare("INSERT INTO broadcast_logs (sender_username, target_type, target_detail, message, sent_count, created_by) VALUES ('gents', ?, ?, ?, ?, ?)")
                                 ->execute([$targetType, $specificUser, $bcMessage, $sentCount, $currentUser['username'] ?? 'admin']);

                              echo "<script>window.location.href='?tab=broadcast&msg=" . urlencode("Siaran dari @gents berhasil dikirim ke {$sentCount} pengguna!") . "';</script>";
                              exit;
                          } catch (Throwable $e) {
                              $bcErr = 'Gagal mengirim siaran: ' . $e->getMessage();
                          }
                      }
                  }
              }

              $bcLogs = [];
              try {
                  $bcLogs = $db->query("SELECT * FROM broadcast_logs ORDER BY id DESC LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
              } catch (Throwable $e) {}
            ?>
            <div class="space-y-6">
              <?php if (!empty($bcErr)): ?>
                <div class="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-2xl text-xs font-bold"><?= htmlspecialchars($bcErr) ?></div>
              <?php endif; ?>

              <!-- Form Kirim Siaran -->
              <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-6">
                <div class="flex items-center justify-between mb-4">
                  <div>
                    <h3 class="font-extrabold text-sm text-zinc-900">Kirim Siaran Pesan (Direct Message)</h3>
                    <p class="text-xs text-zinc-500">Pesan akan dikirim langsung ke kotak masuk DM pengguna atas nama akun resmi <strong class="text-[#CC0000]">@gents</strong>.</p>
                  </div>
                  <span class="px-3 py-1 rounded-full bg-red-50 text-[#CC0000] border border-red-100 text-[11px] font-black">@gents Official</span>
                </div>

                <form method="POST" class="space-y-4 text-xs" onsubmit="return confirm('Kirim pesan siaran ini sekarang?');">
                  <input type="hidden" name="action" value="send_broadcast">
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                      <label class="block font-bold text-zinc-700 mb-1.5">Target Penerima</label>
                      <select name="target_type" id="bcTargetType" onchange="document.getElementById('bcSpecificWrap').classList.toggle('hidden', this.value !== 'specific')" class="w-full px-3.5 py-2.5 bg-zinc-50 border border-zinc-200 rounded-xl font-semibold outline-none focus:border-[#CC0000]">
                        <option value="all">Semua Pengguna Aktif</option>
                        <option value="verified">Pengguna Terverifikasi</option>
                        <option value="sahabat">Peran: Sahabat</option>
                        <option value="reviewer">Peran: Reviewer</option>
                        <option value="admin">Peran: Admin</option>
                        <option value="specific">Pengguna Tertentu (@username)</option>
                      </select>
                    </div>
                    <div id="bcSpecificWrap" class="hidden">
                      <label class="block font-bold text-zinc-700 mb-1.5">Username Target</label>
                      <input type="text" name="specific_username" placeholder="Contoh: @fadhil" class="w-full px-3.5 py-2.5 bg-zinc-50 border border-zinc-200 rounded-xl outline-none focus:border-[#CC0000]">
                    </div>
                  </div>

                  <div>
                    <label class="block font-bold text-zinc-700 mb-1.5">Isi Pesan Siaran *</label>
                    <textarea name="message" rows="4" required placeholder="Tulis pengumuman, informasi terbaru, atau pesan penting untuk pengguna..." class="w-full px-3.5 py-2.5 bg-zinc-50 border border-zinc-200 rounded-xl outline-none focus:bg-white focus:border-[#CC0000]"></textarea>
                  </div>

                  <div class="flex justify-end">
                    <button type="submit" class="px-6 py-2.5 rounded-xl bg-[#CC0000] hover:bg-red-700 text-white font-extrabold text-xs shadow-xs transition cursor-pointer">
                      Kirim Siaran Sekarang
                    </button>
                  </div>
                </form>
              </div>

              <!-- Riwayat Siaran -->
              <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-6">
                <h3 class="font-extrabold text-sm text-zinc-900 mb-4">Riwayat Siaran Terkirim</h3>
                <?php if (empty($bcLogs)): ?>
                  <p class="text-xs text-zinc-400 py-8 text-center">Belum ada riwayat siaran yang dikirim.</p>
                <?php else: ?>
                  <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-zinc-700">
                      <thead>
                        <tr class="border-b border-zinc-100 text-[11px] font-bold text-zinc-400 uppercase">
                          <th class="py-2.5 px-3">Waktu</th>
                          <th class="py-2.5 px-3">Target</th>
                          <th class="py-2.5 px-3">Pesan</th>
                          <th class="py-2.5 px-3 text-right">Terkirim</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-zinc-100">
                        <?php foreach ($bcLogs as $bl): ?>
                          <tr>
                            <td class="py-3 px-3 text-zinc-400 whitespace-nowrap"><?= htmlspecialchars($bl['created_at'] ?? '-') ?></td>
                            <td class="py-3 px-3 font-bold uppercase text-[11px]"><?= htmlspecialchars($bl['target_type'] ?? '-') ?> <?= !empty($bl['target_detail']) ? '(' . htmlspecialchars($bl['target_detail']) . ')' : '' ?></td>
                            <td class="py-3 px-3 max-w-md truncate"><?= htmlspecialchars($bl['message'] ?? '') ?></td>
                            <td class="py-3 px-3 text-right font-black text-emerald-700"><?= (int)($bl['sent_count'] ?? 0) ?> user</td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                <?php endif; ?>
              </div>
            </div>

          <!-- TAB: KELOLA PROJEK KOL -->
          <?php elseif ($tab === 'kol'): ?>
            <?php
              if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_kol_project_status') {
                  if ($currentUserRole === 'admin') {
                      if (isset($_POST['action']) && $_POST['action'] === 'mark_kol_paid') {
                          $paidId = trim($_POST['project_id'] ?? '');
                          if ($paidId !== '') {
                              try {
                                  $stPr = $db->prepare("SELECT * FROM projects WHERE id = ? LIMIT 1");
                                  $stPr->execute([$paidId]);
                                  $prRow = $stPr->fetch(PDO::FETCH_ASSOC);
                                  if ($prRow && !in_array(strtolower($prRow['status'] ?? ''), ['paid', 'lunas', 'completed'])) {
                                      $db->prepare("UPDATE projects SET status = 'paid' WHERE id = ?")->execute([$paidId]);
                                      $prAmt = (float)($prRow['budget'] ?? 0);
                                      $prDesc = json_decode($prRow['description'] ?? '{}', true) ?: [];
                                      $invLabel = $prDesc['invoice_no'] ?? $paidId;
                                      if ($prAmt > 0) {
                                          require_once __DIR__ . '/../api/finance_config.php';
                                          $fdb = getFinanceDBConnection();
                                          $fdb->prepare("INSERT INTO gentspay_transactions (id, user_id, type, amount, status, description, created_at) VALUES (?, 'gents_kas', 'kol_invoice_paid', ?, 'success', ?, NOW())")
                                              ->execute(['gp-inv-' . time() . '-' . rand(100,999), $prAmt, 'Pelunasan Invoice KOL: ' . $invLabel]);
                                      }
                                  }
                                  echo "<script>window.location.href='?tab=kol&msg=" . urlencode("Invoice ditandai Lunas & dicatat ke laporan gentsPay!") . "';</script>";
                                  exit;
                              } catch (Throwable $e) {}
                          }
                      }
                      if (isset($_POST['action']) && $_POST['action'] === 'delete_kol_project') {
                          $delId = trim($_POST['project_id'] ?? '');
                          if ($delId !== '') {
                              $cntSub = 0;
                              try {
                                  $stChk = $db->prepare("SELECT COUNT(*) FROM submissions WHERE projectId = ?");
                                  $stChk->execute([$delId]);
                                  $cntSub = (int)$stChk->fetchColumn();
                              } catch (Throwable $e) {}
                              if ($cntSub > 0) {
                                  echo "<script>window.location.href='?tab=kol&msg=" . urlencode("Gagal: Proyek tidak dapat dihapus karena sudah memiliki {$cntSub} transaksi/submission terikat.") . "';</script>";
                                  exit;
                              }
                              $db->prepare("DELETE FROM projects WHERE id = ?")->execute([$delId]);
                              echo "<script>window.location.href='?tab=kol&msg=" . urlencode("Proyek KOL berhasil dihapus.") . "';</script>";
                              exit;
                          }
                      }
                      $projId = trim($_POST['project_id'] ?? '');
                      $newStatus = trim($_POST['status'] ?? 'active');
                      if ($projId !== '') {
                          try {
                              $db->prepare("UPDATE projects SET status = ? WHERE id = ?")->execute([$newStatus, $projId]);
                              echo "<script>window.location.href='?tab=kol&msg=" . urlencode("Status projek KOL diperbarui.") . "';</script>";
                              exit;
                          } catch (Throwable $e) {}
                      }
                  }
              }

              $kolProjects = [];
              $kolTotal = 0; $kolActive = 0; $kolSubmissions = 0;
              try {
                  $kolProjects = $db->query("SELECT * FROM projects ORDER BY createdAt DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
              } catch (Throwable $e) {
                  try { $kolProjects = $db->query("SELECT * FROM projects LIMIT 100")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e2) {}
              }
              try {
                  $kolTotal = count($kolProjects);
                  foreach ($kolProjects as $kp) {
                      if (in_array(strtolower($kp['status'] ?? ''), ['active', 'open', 'published'])) $kolActive++;
                  }
                  $kolSubmissions = (int)$db->query("SELECT COUNT(*) FROM submissions")->fetchColumn();
              } catch (Throwable $e) {}
            ?>
            <?php $kolSub = $_GET['sub'] ?? 'projects'; ?>
            <?php if ($kolSub === 'packages'): ?>
              <?php
                // Self-healing kolom database kol_packages sesuai Rate Card KOL
                try {
                    $db->exec("CREATE TABLE IF NOT EXISTS kol_packages (
                        id VARCHAR(64) PRIMARY KEY,
                        platform VARCHAR(100) NOT NULL,
                        name VARCHAR(255) NOT NULL,
                        format_kriteria VARCHAR(150) NULL,
                        fee_talent DECIMAL(12,2) DEFAULT 0,
                        ratePerTask DECIMAL(12,2) DEFAULT 0,
                        paket_ket VARCHAR(150) NULL,
                        minimal_transaksi INT DEFAULT 1,
                        fee_verifikator DECIMAL(12,2) DEFAULT 0,
                        fee_manajemen DECIMAL(12,2) DEFAULT 0,
                        createdAt DATETIME DEFAULT CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

                    $pkgCols = $db->query("SHOW COLUMNS FROM kol_packages")->fetchAll(PDO::FETCH_COLUMN);
                    $addCols = [
                        'format_kriteria' => "VARCHAR(150) NULL AFTER name",
                        'fee_talent' => "DECIMAL(12,2) DEFAULT 0 AFTER format_kriteria",
                        'paket_ket' => "VARCHAR(150) NULL AFTER ratePerTask",
                        'minimal_transaksi' => "INT DEFAULT 1 AFTER paket_ket",
                        'fee_verifikator' => "DECIMAL(12,2) DEFAULT 0 AFTER minimal_transaksi",
                        'fee_manajemen' => "DECIMAL(12,2) DEFAULT 0 AFTER fee_verifikator"
                    ];
                    foreach ($addCols as $col => $def) {
                        if (!in_array($col, $pkgCols)) {
                            $db->exec("ALTER TABLE kol_packages ADD COLUMN $col $def");
                        }
                    }

                    // Seed 41 layanan Rate Card KOL jika masih kosong
                    $cntPkg = (int)$db->query("SELECT COUNT(*) FROM kol_packages")->fetchColumn();
                    if ($cntPkg === 0) {
                        $rateCard = [
                            ['Instagram','Follow Akun','Per 1 Akun',900,1500,'Min. 100 Akun (Rp 150.000)',100,225,375],
                            ['Instagram','Like + Save / Bookmark','Per 1 Akun',900,1500,'Min. 50 Akun (Rp 75.000)',50,225,375],
                            ['Instagram','Komentar Singkat / Emoji','Per 1 Akun',1200,2000,'Min. 50 Akun (Rp 100.000)',50,300,500],
                            ['Instagram','Komentar Panjang / Storytelling','Sesuai Brief',2100,3500,'Min. 50 Akun (Rp 175.000)',50,525,875],
                            ['Instagram','Share ke IG Story','Per 1 Akun',2400,4000,'Min. 50 Akun (Rp 175k – Rp 225k)',50,600,1000],
                            ['Instagram','Paket Komplit (Like+Komen+Save+Share)','Per 1 Akun',3300,5500,'Min. 50 Akun (Rp 250k – Rp 300k)',50,825,1375],
                            ['Instagram','Voting / Polling IG Story','Per 1 Akun',1200,2000,'Min. 50 Akun (Rp 75k – Rp 125k)',50,300,500],
                            ['Instagram','Nano KOL — IG Story / Mirroring','1.000 – 5.000 Followers',25500,42500,'Per Post / Content',1,6375,10625],
                            ['Instagram','Nano KOL — Video Reels (Non-Visit)','1.000 – 5.000 Followers',58500,97500,'Per Post / Content',1,14625,24375],
                            ['Instagram','Nano KOL — Video Reels (Visit Lokasi)','1.000 – 5.000 Followers',75000,125000,'Per Post / Content',1,18750,31250],
                            ['Instagram','Micro KOL — IG Story (1-2 Slide)','5.000 – 20.000 Followers',55500,92500,'Per Post / Content',1,13875,23125],
                            ['Instagram','Micro KOL — Video Reels (Non-Visit)','5.000 – 20.000 Followers',135000,225000,'Per Post / Content',1,33750,56250],
                            ['Instagram','Micro KOL — Video Reels (Visit Lokasi)','5.000 – 20.000 Followers',195000,325000,'Per Post / Content',1,48750,81250],
                            ['TikTok','Follow Akun','Per 1 Akun',900,1500,'Min. 100 Akun (Rp 150.000)',100,225,375],
                            ['TikTok','Like + Save / Bookmark','Per 1 Akun',900,1500,'Min. 50 Akun (Rp 75.000)',50,225,375],
                            ['TikTok','Komentar Singkat / Emoji','Per 1 Akun',1200,2000,'Min. 50 Akun (Rp 100.000)',50,300,500],
                            ['TikTok','Komentar Panjang / Storytelling','Sesuai Brief',2100,3500,'Min. 50 Akun (Rp 175.000)',50,525,875],
                            ['TikTok','Repost TikTok','Per 1 Akun',2400,4000,'Min. 50 Akun (Rp 175k – Rp 225k)',50,600,1000],
                            ['TikTok','Paket Komplit (Like+Komen+Save+Share)','Per 1 Akun',3300,5500,'Min. 50 Akun (Rp 250k – Rp 300k)',50,825,1375],
                            ['TikTok','Live Streaming Crowd (10-15 mnt)','Nonton + Tap-Tap + Komen',5250,8750,'Min. 30 Akun (Rp 225k – Rp 300k)',30,1312.5,2187.5],
                            ['TikTok','Nano KOL — Video TikTok (Non-Visit)','1.000 – 5.000 Followers',58500,97500,'Per Post / Content',1,14625,24375],
                            ['TikTok','Nano KOL — Video TikTok (Visit Lokasi)','1.000 – 5.000 Followers',75000,125000,'Per Post / Content',1,18750,31250],
                            ['TikTok','Micro KOL — Video TikTok (Non-Visit)','5.000 – 20.000 Followers',135000,225000,'Per Post / Content',1,33750,56250],
                            ['TikTok','Micro KOL — Video TikTok (Visit Lokasi)','5.000 – 20.000 Followers',195000,325000,'Per Post / Content',1,48750,81250],
                            ['TikTok','UGC Creator (Video Mentah Tanpa Posting)','Kamera & Editing Estetik',90000,150000,'Per Content',1,22500,37500],
                            ['TikTok','Live Streaming Affiliate (Per Jam)','Public Speaking Baik',82500,137500,'Per Jam',1,20625,34375],
                            ['TikTok','Endorse TikTok Shop (Keranjang Kuning)','Kreator Aktif Affiliate',97500,162500,'Per Post / Content',1,24375,40625],
                            ['YouTube','Subscribe Channel','Per 1 Akun',1200,2000,'Min. 100 Akun (Rp 200.000)',100,300,500],
                            ['YouTube','Subscribe + Like + Nonton (min. 2 mnt)','Per 1 Akun',2100,3500,'Min. 100 Akun (Rp 350.000)',100,525,875],
                            ['YouTube','Komentar Panjang / Storytelling','Sesuai Brief',2100,3500,'Min. 50 Akun (Rp 175.000)',50,525,875],
                            ['YouTube','Unboxing & Review Produk (Shorts)','Nano / Micro (1K–10K)',69000,115000,'Per Content',1,17250,28750],
                            ['Google Maps','Rating Bintang 5 + Ulasan Teks Organik','Per 1 Akun',3300,5500,'Min. 30 Akun (Rp 150k – Rp 180k)',30,825,1375],
                            ['Google Maps','Rating Bintang 5 + Ulasan + Upload Foto','Foto Disediakan Brief',4650,7750,'Min. 30 Akun (Rp 210k – Rp 255k)',30,1162.5,1937.5],
                            ['Google Maps','Ulasan Akun Google Local Guide','Akun Level 4+',6600,11000,'Min. 30 Akun (Rp 300k – Rp 360k)',30,1650,2750],
                            ['Shopee & Tokopedia','Follow Toko + Wishlist / Favorit Produk','Shopee / Tokopedia / TikTok Shop',1200,2000,'Min. 30 Akun (Rp 60.000)',30,300,500],
                            ['Shopee & Tokopedia','Live Streaming Crowd (10-15 mnt)','Shopee Live / TikTok Live',5250,8750,'Min. 30 Akun (Rp 225k – Rp 300k)',30,1312.5,2187.5],
                            ['Shopee & Tokopedia','Endorse Shopee Video (Keranjang Oranye)','Kreator Aktif Affiliate',97500,162500,'Per Post / Content',1,24375,40625],
                            ['WhatsApp & Telegram','Join Grup / Saluran','WA Channel / Telegram',900,1500,'Min. 100 Akun (Rp 150.000)',100,225,375],
                            ['X (Twitter) & Lainnya','Like + Save / Bookmark','Per 1 Akun X (Twitter)',900,1500,'Min. 50 Akun (Rp 75.000)',50,225,375],
                            ['X (Twitter) & Lainnya','Komentar Singkat (Facebook)','Per 1 Akun FB',1200,2000,'Min. 50 Akun (Rp 100.000)',50,300,500],
                            ['X (Twitter) & Lainnya','Voting / Polling / Lomba Online','Web / FB / Platform Lain',1200,2000,'Min. 50 Akun (Rp 75k – Rp 125k)',50,300,500]
                        ];
                        $stIns = $db->prepare("INSERT INTO kol_packages (id, platform, name, format_kriteria, fee_talent, ratePerTask, paket_ket, minimal_transaksi, fee_verifikator, fee_manajemen) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
                        foreach ($rateCard as $idx => $rc) {
                            $stIns->execute(['pkg-' . ($idx + 1), $rc[0], $rc[1], $rc[2], $rc[3], $rc[4], $rc[5], $rc[6], $rc[7], $rc[8]]);
                        }
                    }
                } catch (Throwable $e) {}

                // Handler Tambah / Edit / Hapus Paket Baru
                if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['add_kol_package', 'edit_kol_package', 'delete_kol_package'])) {
                    if ($currentUserRole === 'admin') {
                        if ($_POST['action'] === 'delete_kol_package') {
                            $delPkgId = trim($_POST['pkg_id'] ?? '');
                            if ($delPkgId !== '') {
                                $db->prepare("DELETE FROM kol_packages WHERE id = ?")->execute([$delPkgId]);
                                echo "<script>window.location.href='?tab=kol&sub=packages&msg=" . urlencode("Paket KOL berhasil dihapus!") . "';</script>";
                                exit;
                            }
                        }
                        $pPlatform = trim($_POST['pkg_platform'] ?? '');
                        $pName = trim($_POST['pkg_name'] ?? '');
                        $pFormat = trim($_POST['pkg_format'] ?? '');
                        $pRate = (float)($_POST['pkg_rate'] ?? 0);
                        $pKet = trim($_POST['pkg_ket'] ?? '');
                        $pMin = max(1, (int)($_POST['pkg_min'] ?? 1));
                        $pTalent = $pRate * 0.60;
                        $pVerif = $pRate * 0.15;
                        $pMgmt = $pRate * 0.25;
                        if ($_POST['action'] === 'edit_kol_package') {
                            $editPkgId = trim($_POST['pkg_id'] ?? '');
                            if ($editPkgId !== '' && $pName !== '') {
                                $db->prepare("UPDATE kol_packages SET platform=?, name=?, format_kriteria=?, fee_talent=?, ratePerTask=?, paket_ket=?, minimal_transaksi=?, fee_verifikator=?, fee_manajemen=? WHERE id=?")
                                   ->execute([$pPlatform, $pName, $pFormat, $pTalent, $pRate, $pKet, $pMin, $pVerif, $pMgmt, $editPkgId]);
                                echo "<script>window.location.href='?tab=kol&sub=packages&msg=" . urlencode("Paket KOL berhasil diperbarui!") . "';</script>";
                                exit;
                            }
                        } elseif ($pPlatform !== '' && $pName !== '') {
                            $db->prepare("INSERT INTO kol_packages (id, platform, name, format_kriteria, fee_talent, ratePerTask, paket_ket, minimal_transaksi, fee_verifikator, fee_manajemen) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                               ->execute(['pkg-' . time() . '-' . rand(10,99), $pPlatform, $pName, $pFormat, $pTalent, $pRate, $pKet, $pMin, $pVerif, $pMgmt]);
                            echo "<script>window.location.href='?tab=kol&sub=packages&msg=" . urlencode("Paket KOL baru berhasil disimpan!") . "';</script>";
                            exit;
                        }
                    }
                }

                $kolPackages = [];
                try { $kolPackages = $db->query("SELECT * FROM kol_packages ORDER BY platform ASC, ratePerTask ASC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
              ?>
              <div class="space-y-6">
                <div class="bg-white rounded-2xl border border-zinc-200/80 shadow-xs p-5">
                  <h3 class="font-extrabold text-sm text-zinc-900 mb-3">Buat Paket Proyek Baru (Rate Card KOL)</h3>
                  <form method="POST" class="grid grid-cols-1 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                    <input type="hidden" name="action" value="add_kol_package">
                    <select name="pkg_platform" class="px-3 py-2 text-xs border border-zinc-200 rounded-xl bg-zinc-50" required>
                      <option value="Instagram">Instagram</option>
                      <option value="TikTok">TikTok</option>
                      <option value="YouTube">YouTube</option>
                      <option value="Google Maps">Google Maps</option>
                      <option value="Shopee & Tokopedia">Shopee &amp; Tokopedia</option>
                      <option value="WhatsApp & Telegram">WhatsApp &amp; Telegram</option>
                      <option value="X (Twitter) & Lainnya">X (Twitter) &amp; Lainnya</option>
                    </select>
                    <input type="text" name="pkg_name" placeholder="Layanan / Tugas *" class="px-3 py-2 text-xs border border-zinc-200 rounded-xl" required>
                    <input type="text" name="pkg_format" placeholder="Format / Kriteria" class="px-3 py-2 text-xs border border-zinc-200 rounded-xl">
                    <input type="number" name="pkg_rate" placeholder="Rate Klien (Rp) *" class="px-3 py-2 text-xs border border-zinc-200 rounded-xl" required>
                    <input type="number" name="pkg_min" value="1" min="1" placeholder="Min. Transaksi" class="px-3 py-2 text-xs border border-zinc-200 rounded-xl">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#CC0000] hover:bg-[#b00000] text-white text-xs font-bold cursor-pointer">+ Simpan Paket</button>
                  </form>
                  <p class="text-[10px] text-zinc-400 mt-2">* Pembagian otomatis: Fee Talent (60%), Fee Verifikator (15%), Fee Manajemen (25%).</p>
                </div>
                <div class="bg-white rounded-2xl border border-zinc-200/80 shadow-xs p-5">
                  <h3 class="font-extrabold text-sm text-zinc-900 mb-3">Daftar Rate Card Paket Proyek KOL (<?= count($kolPackages) ?>)</h3>
                  <?php if (empty($kolPackages)): ?>
                    <p class="text-xs text-zinc-400 py-8 text-center">Belum ada paket proyek yang terdaftar.</p>
                  <?php else: ?>
                    <div class="overflow-x-auto">
                      <table class="w-full text-left text-xs text-zinc-700 whitespace-nowrap">
                        <thead>
                          <tr class="border-b border-zinc-100 text-[10px] font-bold text-zinc-400 uppercase">
                            <th class="py-2.5 px-3">Platform</th>
                            <th class="py-2.5 px-3">Layanan / Tugas</th>
                            <th class="py-2.5 px-3">Format / Kriteria</th>
                            <th class="py-2.5 px-3 text-right">Fee Talent (60%)</th>
                            <th class="py-2.5 px-3 text-right">Rate Klien</th>
                            <th class="py-2.5 px-3">Min. Transaksi</th>
                            <th class="py-2.5 px-3 text-right">Verifikator (15%)</th>
                            <th class="py-2.5 px-3 text-right">Manajemen (25%)</th>
                            <th class="py-2.5 px-3 text-right">Aksi</th>
                          </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100">
                          <?php foreach ($kolPackages as $pkg): ?>
                            <tr class="hover:bg-zinc-50/60">
                              <td class="py-2.5 px-3 font-bold text-zinc-800"><?= htmlspecialchars($pkg['platform']) ?></td>
                              <td class="py-2.5 px-3 font-bold text-zinc-900"><?= htmlspecialchars($pkg['name']) ?></td>
                              <td class="py-2.5 px-3 text-zinc-500"><?= htmlspecialchars($pkg['format_kriteria'] ?? '-') ?></td>
                              <td class="py-2.5 px-3 text-right font-semibold text-emerald-700">Rp <?= number_format((float)($pkg['fee_talent'] ?? 0), 0, ',', '.') ?></td>
                              <td class="py-2.5 px-3 text-right font-black text-[#CC0000]">Rp <?= number_format((float)$pkg['ratePerTask'], 0, ',', '.') ?></td>
                              <td class="py-2.5 px-3 text-zinc-600"><?= (int)($pkg['minimal_transaksi'] ?? 1) ?> <span class="text-[10px] text-zinc-400"><?= htmlspecialchars($pkg['paket_ket'] ?? '') ?></span></td>
                              <td class="py-2.5 px-3 text-right text-zinc-600">Rp <?= number_format((float)($pkg['fee_verifikator'] ?? 0), 0, ',', '.') ?></td>
                              <td class="py-2.5 px-3 text-right text-zinc-600">Rp <?= number_format((float)($pkg['fee_manajemen'] ?? 0), 0, ',', '.') ?></td>
                              <td class="py-2.5 px-3 text-right">
                                <div class="inline-flex items-center gap-1">
                                  <button type="button" onclick='openEditPkgModal(<?= htmlspecialchars(json_encode($pkg), ENT_QUOTES) ?>)' class="px-2 py-1 text-[10px] font-bold rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100 border border-blue-200 cursor-pointer">Edit</button>
                                  <form method="POST" class="inline-block" onsubmit="return confirm('Hapus paket proyek ini?');">
                                    <input type="hidden" name="action" value="delete_kol_package">
                                    <input type="hidden" name="pkg_id" value="<?= htmlspecialchars($pkg['id']) ?>">
                                    <button type="submit" class="px-2 py-1 text-[10px] font-bold rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 cursor-pointer">Hapus</button>
                                  </form>
                                </div>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>
              </div>

              <!-- Modal Edit Paket Proyek KOL -->
              <div id="modalEditPkg" class="hidden fixed inset-0 bg-zinc-950/60 backdrop-blur-xs z-50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl space-y-4">
                  <div class="flex justify-between items-center">
                    <h4 class="font-extrabold text-sm">Edit Paket Proyek KOL</h4>
                    <button type="button" onclick="document.getElementById('modalEditPkg').classList.add('hidden')" class="text-zinc-400 font-bold text-lg cursor-pointer">&times;</button>
                  </div>
                  <form method="POST" class="space-y-3 text-xs">
                    <input type="hidden" name="action" value="edit_kol_package">
                    <input type="hidden" name="pkg_id" id="editPkgId">
                    <div>
                      <label class="block font-bold mb-1">Platform</label>
                      <select name="pkg_platform" id="editPkgPlatform" class="w-full px-3 py-2 border border-zinc-200 rounded-xl bg-zinc-50">
                        <option value="Instagram">Instagram</option>
                        <option value="TikTok">TikTok</option>
                        <option value="YouTube">YouTube</option>
                        <option value="Google Maps">Google Maps</option>
                        <option value="Shopee & Tokopedia">Shopee &amp; Tokopedia</option>
                        <option value="WhatsApp & Telegram">WhatsApp &amp; Telegram</option>
                        <option value="X (Twitter) & Lainnya">X (Twitter) &amp; Lainnya</option>
                      </select>
                    </div>
                    <div><label class="block font-bold mb-1">Layanan / Tugas *</label><input type="text" name="pkg_name" id="editPkgName" required class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    <div><label class="block font-bold mb-1">Format / Kriteria</label><input type="text" name="pkg_format" id="editPkgFormat" class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    <div class="grid grid-cols-2 gap-2">
                      <div><label class="block font-bold mb-1">Rate Klien (Rp) *</label><input type="number" name="pkg_rate" id="editPkgRate" required class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                      <div><label class="block font-bold mb-1">Min. Transaksi</label><input type="number" name="pkg_min" id="editPkgMin" min="1" class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    </div>
                    <div><label class="block font-bold mb-1">Keterangan Paket</label><input type="text" name="pkg_ket" id="editPkgKet" class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#CC0000] hover:bg-red-700 text-white font-bold cursor-pointer">Simpan Perubahan</button>
                  </form>
                </div>
              </div>
              <script>
                function openEditPkgModal(p) {
                  document.getElementById('editPkgId').value = p.id || '';
                  document.getElementById('editPkgPlatform').value = p.platform || 'Instagram';
                  document.getElementById('editPkgName').value = p.name || '';
                  document.getElementById('editPkgFormat').value = p.format_kriteria || '';
                  document.getElementById('editPkgRate').value = p.ratePerTask || 0;
                  document.getElementById('editPkgMin').value = p.minimal_transaksi || 1;
                  document.getElementById('editPkgKet').value = p.paket_ket || '';
                  document.getElementById('modalEditPkg').classList.remove('hidden');
                }
              </script>
            <?php elseif ($kolSub === 'clients'): ?>
              <?php
                if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['add_kol_client', 'edit_kol_client', 'delete_kol_client'])) {
                    if ($currentUserRole === 'admin') {
                        if ($_POST['action'] === 'delete_kol_client') {
                            $delCid = trim($_POST['client_id'] ?? '');
                            if ($delCid !== '') {
                                $cntPrj = 0;
                                try {
                                    $stChk = $db->prepare("SELECT COUNT(*) FROM projects WHERE clientId = ?");
                                    $stChk->execute([$delCid]);
                                    $cntPrj = (int)$stChk->fetchColumn();
                                } catch (Throwable $e) {}
                                if ($cntPrj > 0) {
                                    echo "<script>window.location.href='?tab=kol&sub=clients&msg=" . urlencode("Gagal: Pelanggan tidak dapat dihapus karena memiliki {$cntPrj} proyek/invoice terikat.") . "';</script>";
                                    exit;
                                }
                                $db->prepare("DELETE FROM clients WHERE id = ?")->execute([$delCid]);
                                echo "<script>window.location.href='?tab=kol&sub=clients&msg=" . urlencode("Data pelanggan berhasil dihapus!") . "';</script>";
                                exit;
                            }
                        }
                        $cName = trim($_POST['client_name'] ?? '');
                        $cPhone = trim($_POST['client_phone'] ?? '');
                        if ($_POST['action'] === 'edit_kol_client') {
                            $editCid = trim($_POST['client_id'] ?? '');
                            if ($editCid !== '' && $cName !== '') {
                                $db->prepare("UPDATE clients SET name = ?, phone = ? WHERE id = ?")->execute([$cName, $cPhone, $editCid]);
                                echo "<script>window.location.href='?tab=kol&sub=clients&msg=" . urlencode("Data pelanggan berhasil diperbarui!") . "';</script>";
                                exit;
                            }
                        } elseif ($cName !== '') {
                            $db->prepare("INSERT INTO clients (id, name, phone) VALUES (?, ?, ?)")->execute(['cli-' . time() . '-' . rand(100,999), $cName, $cPhone]);
                            echo "<script>window.location.href='?tab=kol&sub=clients&msg=" . urlencode("Pelanggan baru berhasil ditambahkan!") . "';</script>";
                            exit;
                        }
                    }
                }
                $kolClients = [];
                try { $kolClients = $db->query("SELECT * FROM clients ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
              ?>
              <div class="space-y-6">
                <div class="bg-white rounded-2xl border border-zinc-200/80 shadow-xs p-5">
                  <h3 class="font-extrabold text-sm text-zinc-900 mb-3">Tambah Pelanggan / Brand Baru</h3>
                  <form method="POST" class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <input type="hidden" name="action" value="add_kol_client">
                    <input type="text" name="client_name" placeholder="Nama Pelanggan / Brand *" class="px-3 py-2 text-xs border border-zinc-200 rounded-xl" required>
                    <input type="text" name="client_phone" placeholder="No. WhatsApp (misal: 081122334455)" class="px-3 py-2 text-xs border border-zinc-200 rounded-xl">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#CC0000] hover:bg-[#b00000] text-white text-xs font-bold cursor-pointer">+ Tambah Pelanggan</button>
                  </form>
                </div>
                <div class="bg-white rounded-2xl border border-zinc-200/80 shadow-xs p-5">
                  <h3 class="font-extrabold text-sm text-zinc-900 mb-4">Data Pelanggan / Brand (<?= count($kolClients) ?>)</h3>
                  <?php if (empty($kolClients)): ?>
                    <p class="text-xs text-zinc-400 py-8 text-center">Belum ada data pelanggan.</p>
                  <?php else: ?>
                    <div class="divide-y divide-zinc-100">
                      <?php foreach ($kolClients as $cl): ?>
                        <div class="py-3 flex items-center justify-between text-xs gap-3">
                          <div>
                            <div class="font-bold text-zinc-900"><?= htmlspecialchars($cl['name']) ?></div>
                            <div class="text-zinc-500 font-mono text-[11px]"><?= htmlspecialchars($cl['phone'] ?? '-') ?></div>
                          </div>
                          <div class="inline-flex items-center gap-1.5 shrink-0">
                            <button type="button" onclick='openEditClientModal(<?= htmlspecialchars(json_encode($cl), ENT_QUOTES) ?>)' class="px-2.5 py-1 text-[11px] font-bold rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100 border border-blue-200 cursor-pointer">Edit</button>
                            <form method="POST" class="inline-block" onsubmit="return confirm('Hapus data pelanggan ini?');">
                              <input type="hidden" name="action" value="delete_kol_client">
                              <input type="hidden" name="client_id" value="<?= htmlspecialchars($cl['id']) ?>">
                              <button type="submit" class="px-2.5 py-1 text-[11px] font-bold rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 cursor-pointer">Hapus</button>
                            </form>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>
              </div>

              <!-- Modal Edit Paket Proyek KOL -->
              <div id="modalEditPkg" class="hidden fixed inset-0 bg-zinc-950/60 backdrop-blur-xs z-50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-md w-full p-5 shadow-xl space-y-4">
                  <div class="flex justify-between items-center">
                    <h4 class="font-extrabold text-sm">Edit Paket Proyek KOL</h4>
                    <button type="button" onclick="document.getElementById('modalEditPkg').classList.add('hidden')" class="text-zinc-400 font-bold text-lg cursor-pointer">&times;</button>
                  </div>
                  <form method="POST" class="space-y-3 text-xs">
                    <input type="hidden" name="action" value="edit_kol_package">
                    <input type="hidden" name="pkg_id" id="editPkgId">
                    <div>
                      <label class="block font-bold mb-1">Platform</label>
                      <select name="pkg_platform" id="editPkgPlatform" class="w-full px-3 py-2 border border-zinc-200 rounded-xl bg-zinc-50">
                        <option value="Instagram">Instagram</option>
                        <option value="TikTok">TikTok</option>
                        <option value="YouTube">YouTube</option>
                        <option value="Google Maps">Google Maps</option>
                        <option value="Shopee & Tokopedia">Shopee &amp; Tokopedia</option>
                        <option value="WhatsApp & Telegram">WhatsApp &amp; Telegram</option>
                        <option value="X (Twitter) & Lainnya">X (Twitter) &amp; Lainnya</option>
                      </select>
                    </div>
                    <div><label class="block font-bold mb-1">Layanan / Tugas *</label><input type="text" name="pkg_name" id="editPkgName" required class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    <div><label class="block font-bold mb-1">Format / Kriteria</label><input type="text" name="pkg_format" id="editPkgFormat" class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    <div class="grid grid-cols-2 gap-2">
                      <div><label class="block font-bold mb-1">Rate Klien (Rp) *</label><input type="number" name="pkg_rate" id="editPkgRate" required class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                      <div><label class="block font-bold mb-1">Min. Transaksi</label><input type="number" name="pkg_min" id="editPkgMin" min="1" class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    </div>
                    <div><label class="block font-bold mb-1">Keterangan Paket</label><input type="text" name="pkg_ket" id="editPkgKet" class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#CC0000] hover:bg-red-700 text-white font-bold cursor-pointer">Simpan Perubahan</button>
                  </form>
                </div>
              </div>
              <script>
                function openEditPkgModal(p) {
                  document.getElementById('editPkgId').value = p.id || '';
                  document.getElementById('editPkgPlatform').value = p.platform || 'Instagram';
                  document.getElementById('editPkgName').value = p.name || '';
                  document.getElementById('editPkgFormat').value = p.format_kriteria || '';
                  document.getElementById('editPkgRate').value = p.ratePerTask || 0;
                  document.getElementById('editPkgMin').value = p.minimal_transaksi || 1;
                  document.getElementById('editPkgKet').value = p.paket_ket || '';
                  document.getElementById('modalEditPkg').classList.remove('hidden');
                }
              </script>

              <!-- Modal Edit Pelanggan -->
              <div id="modalEditClient" class="hidden fixed inset-0 bg-zinc-950/60 backdrop-blur-xs z-50 flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-sm w-full p-5 shadow-xl space-y-4">
                  <div class="flex justify-between items-center"><h4 class="font-extrabold text-sm">Edit Data Pelanggan</h4><button type="button" onclick="document.getElementById('modalEditClient').classList.add('hidden')" class="text-zinc-400 font-bold text-lg">&times;</button></div>
                  <form method="POST" class="space-y-3 text-xs">
                    <input type="hidden" name="action" value="edit_kol_client">
                    <input type="hidden" name="client_id" id="editClientId">
                    <div><label class="block font-bold mb-1">Nama Pelanggan / Brand</label><input type="text" name="client_name" id="editClientName" required class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    <div><label class="block font-bold mb-1">No. WhatsApp</label><input type="text" name="client_phone" id="editClientPhone" class="w-full px-3 py-2 border border-zinc-200 rounded-xl"></div>
                    <button type="submit" class="w-full py-2.5 rounded-xl bg-[#CC0000] text-white font-bold cursor-pointer">Simpan Perubahan</button>
                  </form>
                </div>
              </div>
              <script>
                function openEditClientModal(c) {
                  document.getElementById('editClientId').value = c.id || '';
                  document.getElementById('editClientName').value = c.name || '';
                  document.getElementById('editClientPhone').value = c.phone || '';
                  document.getElementById('modalEditClient').classList.remove('hidden');
                }
              </script>
            <?php elseif ($kolSub === 'verification'): ?>
              <?php
                if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'approve_kol_submission') {
                    if ($currentUserRole === 'admin') {
                        $subId = trim($_POST['submission_id'] ?? '');
                        if ($subId !== '') {
                            try {
                                $stSb = $db->prepare("SELECT s.*, p.budget, p.description as proj_desc FROM submissions s LEFT JOIN projects p ON s.projectId = p.id WHERE s.id = ? LIMIT 1");
                                $stSb->execute([$subId]);
                                $sbRow = $stSb->fetch(PDO::FETCH_ASSOC);
                                if ($sbRow && strtolower($sbRow['status'] ?? '') !== 'approved') {
                                    $db->prepare("UPDATE submissions SET status = 'approved' WHERE id = ?")->execute([$subId]);
                                    $baseAmt = (float)($sbRow['reward'] ?? $sbRow['amount'] ?? 0);
                                    if ($baseAmt <= 0) $baseAmt = (float)($sbRow['budget'] ?? 0);
                                    if ($baseAmt > 0) {
                                        $talentFee = $baseAmt * 0.60;
                                        $verifFee = $baseAmt * 0.15;
                                        $gentsFee = $baseAmt * 0.25;
                                        $talentId = $sbRow['kolId'] ?? $sbRow['userId'] ?? '';
                                        $verifId = $currentUser['id'] ?? 'admin';
                                        $refId = trim($sbRow['referral_user_id'] ?? '');
                                        $refFee = ($refId !== '') ? ($gentsFee * 0.20) : 0; // Referral diambil dari porsi 25% jatah Gents
                                        $gentsNet = $gentsFee - $refFee;

                                        require_once __DIR__ . '/../api/finance_config.php';
                                        $fdb = getFinanceDBConnection();
                                        if ($talentId !== '') {
                                            $fdb->prepare("INSERT INTO gentspay_wallets (user_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + VALUES(balance)")->execute([$talentId, $talentFee]);
                                            $fdb->prepare("INSERT INTO gentspay_transactions (id, user_id, type, amount, status, description, created_at) VALUES (?, ?, 'kol_reward', ?, 'success', ?, NOW())")->execute(['gp-tal-' . time() . '-' . rand(10,99), $talentId, $talentFee, 'Fee Talent KOL (60%) - Sub #' . $subId]);
                                        }
                                        $fdb->prepare("INSERT INTO gentspay_wallets (user_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + VALUES(balance)")->execute([$verifId, $verifFee]);
                                        $fdb->prepare("INSERT INTO gentspay_transactions (id, user_id, type, amount, status, description, created_at) VALUES (?, ?, 'verifikator_fee', ?, 'success', ?, NOW())")->execute(['gp-ver-' . time() . '-' . rand(10,99), $verifId, $verifFee, 'Fee Verifikator (15%) - Sub #' . $subId]);
                                        if ($refId !== '' && $refFee > 0) {
                                            $fdb->prepare("INSERT INTO gentspay_wallets (user_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + VALUES(balance)")->execute([$refId, $refFee]);
                                            $fdb->prepare("INSERT INTO gentspay_transactions (id, user_id, type, amount, status, description, created_at) VALUES (?, ?, 'referral_fee', ?, 'success', ?, NOW())")->execute(['gp-ref-' . time() . '-' . rand(10,99), $refId, $refFee, 'Komisi Referral (dari 25% Gents) - Sub #' . $subId]);
                                        }
                                        $fdb->prepare("INSERT INTO gentspay_transactions (id, user_id, type, amount, status, description, created_at) VALUES (?, 'gents_kas', 'gents_margin', ?, 'success', ?, NOW())")->execute(['gp-gnt-' . time() . '-' . rand(10,99), $gentsNet, 'Margin Bersih Gents (25%) - Sub #' . $subId]);
                                    }
                                    echo "<script>window.location.href='?tab=kol&sub=verification&msg=" . urlencode("Tugas disetujui & fee 60%/15%/25% dicairkan ke gentsPay!") . "';</script>";
                                    exit;
                                }
                            } catch (Throwable $e) {}
                        }
                    }
                }
                $kolSubs = [];
                try { $kolSubs = $db->query("SELECT * FROM submissions ORDER BY createdAt DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
              ?>
              <div class="bg-white rounded-2xl border border-zinc-200/80 shadow-xs p-5">
                <div class="flex items-center justify-between mb-4">
                  <h3 class="font-extrabold text-sm text-zinc-900">Verifikasi Tugas &amp; Keuangan gentsPay</h3>
                  <a href="?tab=finance" class="text-xs font-bold text-[#CC0000] hover:underline">Buka gentsPay &rarr;</a>
                </div>
                <?php if (empty($kolSubs)): ?>
                  <p class="text-xs text-zinc-400 py-8 text-center">Belum ada tugas KOL yang disetor untuk diverifikasi.</p>
                <?php else: ?>
                  <div class="divide-y divide-zinc-100 text-xs">
                    <?php foreach ($kolSubs as $sb): ?>
                      <div class="py-3 flex items-center justify-between">
                        <div>
                          <div class="font-bold text-zinc-900">Submission #<?= htmlspecialchars($sb['id']) ?></div>
                          <div class="text-zinc-400">Status: <?= htmlspecialchars($sb['status']) ?></div>
                        </div>
                        <div class="inline-flex items-center gap-1.5">
                          <?php if (strtolower($sb['status'] ?? '') !== 'approved'): ?>
                            <form method="POST" onsubmit="return confirm('Setujui tugas ini dan cairkan fee 60%/15%/25% ke gentsPay?');">
                              <input type="hidden" name="action" value="approve_kol_submission">
                              <input type="hidden" name="submission_id" value="<?= htmlspecialchars($sb['id']) ?>">
                              <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer">Setujui &amp; Cairkan</button>
                            </form>
                          <?php endif; ?>
                          <a href="/gentsight/admin/proyek-detail.php?id=<?= urlencode($sb['projectId']) ?>" class="px-3 py-1.5 rounded-lg bg-zinc-100 hover:bg-zinc-200 font-bold text-zinc-700">Periksa</a>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php else: ?>
            <div class="space-y-6">
              <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white rounded-2xl border border-zinc-200/80 p-5 shadow-xs">
                  <div class="text-[11px] font-bold text-zinc-400 uppercase">Total Projek KOL</div>
                  <div class="text-2xl font-black text-zinc-900 mt-1"><?= number_format($kolTotal) ?> Projek</div>
                </div>
                <div class="bg-white rounded-2xl border border-zinc-200/80 p-5 shadow-xs">
                  <div class="text-[11px] font-bold text-zinc-400 uppercase">Projek Aktif</div>
                  <div class="text-2xl font-black text-emerald-600 mt-1"><?= number_format($kolActive) ?> Aktif</div>
                </div>
                <div class="bg-white rounded-2xl border border-zinc-200/80 p-5 shadow-xs">
                  <div class="text-[11px] font-bold text-zinc-400 uppercase">Total Submission KOL</div>
                  <div class="text-2xl font-black text-blue-600 mt-1"><?= number_format($kolSubmissions) ?> Konten</div>
                </div>
              </div>

              <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-6">
                <h3 class="font-extrabold text-sm text-zinc-900 mb-4">Daftar Projek KOL</h3>
                <?php if (empty($kolProjects)): ?>
                  <p class="text-xs text-zinc-400 py-10 text-center">Belum ada projek KOL yang terdaftar.</p>
                <?php else: ?>
                  <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs text-zinc-700">
                      <thead>
                        <tr class="border-b border-zinc-100 text-[11px] font-bold text-zinc-400 uppercase">
                          <th class="py-2.5 px-3">Judul Projek</th>
                          <th class="py-2.5 px-3">Budget / Reward</th>
                          <th class="py-2.5 px-3">Status</th>
                          <th class="py-2.5 px-3">Dibuat</th>
                          <th class="py-2.5 px-3 text-right">Ubah Status</th>
                        </tr>
                      </thead>
                      <tbody class="divide-y divide-zinc-100">
                        <?php foreach ($kolProjects as $kp): ?>
                          <?php $kpStatus = strtolower($kp['status'] ?? 'active'); ?>
                          <tr class="hover:bg-zinc-50/60 transition">
                            <td class="py-3 px-3 font-bold text-zinc-900"><?= htmlspecialchars($kp['title'] ?? $kp['name'] ?? ('Projek #' . ($kp['id'] ?? '-'))) ?></td>
                            <td class="py-3 px-3 font-bold text-emerald-700">Rp <?= number_format((float)($kp['budget'] ?? $kp['reward'] ?? 0), 0, ',', '.') ?></td>
                            <td class="py-3 px-3">
                              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase <?= in_array($kpStatus, ['active', 'open']) ? 'bg-emerald-50 text-emerald-700' : 'bg-zinc-100 text-zinc-600' ?>">
                                <?= htmlspecialchars($kp['status'] ?? 'active') ?>
                              </span>
                            </td>
                            <td class="py-3 px-3 text-zinc-400"><?= htmlspecialchars($kp['createdAt'] ?? $kp['created_at'] ?? '-') ?></td>
                            <td class="py-3 px-3 text-right">
                              <div class="inline-flex items-center gap-1.5">
                                <?php if (!in_array($kpStatus, ['paid', 'lunas', 'completed', 'cancelled_refunded'])): ?>
                                  <form method="POST" class="inline-block" onsubmit="return confirm('Tandai invoice proyek ini LUNAS dan catat ke gentsPay?');">
                                    <input type="hidden" name="action" value="mark_kol_paid">
                                    <input type="hidden" name="project_id" value="<?= htmlspecialchars($kp['id'] ?? '') ?>">
                                    <button type="submit" class="px-2.5 py-1 text-[11px] font-bold rounded-lg bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 cursor-pointer">Tandai Lunas</button>
                                  </form>
                                <?php endif; ?>
                                <a href="/studio/kol/proyek-baru?edit=<?= urlencode($kp['id'] ?? '') ?>" class="px-2.5 py-1 text-[11px] font-bold rounded-lg bg-blue-50 text-blue-700 hover:bg-blue-100 border border-blue-200 transition">Edit</a>
                                <form method="POST" class="inline-block">
                                  <input type="hidden" name="action" value="update_kol_project_status">
                                  <input type="hidden" name="project_id" value="<?= htmlspecialchars($kp['id'] ?? '') ?>">
                                  <select name="status" onchange="this.form.submit()" class="px-2 py-1 text-[11px] font-bold rounded-lg border border-zinc-200 bg-zinc-50 cursor-pointer outline-none">
                                    <option value="active" <?= $kpStatus === 'active' ? 'selected' : '' ?>>Aktif</option>
                                    <option value="paid" <?= in_array($kpStatus, ['paid', 'lunas', 'completed']) ? 'selected' : '' ?>>Lunas</option>
                                    <option value="closed" <?= $kpStatus === 'closed' ? 'selected' : '' ?>>Ditutup</option>
                                  </select>
                                </form>
                                <form method="POST" class="inline-block" onsubmit="return confirm('Hapus proyek KOL ini?');">
                                  <input type="hidden" name="action" value="delete_kol_project">
                                  <input type="hidden" name="project_id" value="<?= htmlspecialchars($kp['id'] ?? '') ?>">
                                  <button type="submit" class="px-2 py-1 text-[11px] font-bold rounded-lg bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 cursor-pointer">Hapus</button>
                                </form>
                              </div>
                            </td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                    </table>
                  </div>
                <?php endif; ?>
              </div>
            </div>
            <?php endif; ?>

          <!-- TAB: KEUANGAN (gentsPay, Verifikasi Top Up, Verifikasi Tarik Tunai) -->
          <?php elseif ($tab === 'finance'): ?>
            <?php
              $finSub = $_GET['sub'] ?? 'gentspay';
              if (!in_array($finSub, ['gentspay', 'topup', 'withdraw'])) $finSub = 'gentspay';

              // Handler Verifikasi Top Up
              if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_topup') {
                  if ($currentUserRole === 'admin') {
                      $txId = trim($_POST['tx_id'] ?? '');
                      $decision = $_POST['decision'] ?? 'approved';
                      if ($txId !== '') {
                          try {
                              $stTx = $db->prepare("SELECT * FROM transactions WHERE id = ? LIMIT 1");
                              $stTx->execute([$txId]);
                              $txRow = $stTx->fetch(PDO::FETCH_ASSOC);
                              if ($txRow && ($txRow['status'] ?? '') === 'pending') {
                                  if ($decision === 'approved') {
                                      $db->prepare("UPDATE transactions SET status = 'success' WHERE id = ?")->execute([$txId]);
                                      $amt = (float)($txRow['amount'] ?? 0);
                                      $uid = $txRow['user_id'] ?? '';
                                      if ($uid !== '' && $amt > 0) {
                                          $db->prepare("INSERT INTO wallets (user_id, balance) VALUES (?, ?) ON DUPLICATE KEY UPDATE balance = balance + VALUES(balance)")->execute([$uid, $amt]);
                                      }
                                  } else {
                                      $db->prepare("UPDATE transactions SET status = 'rejected' WHERE id = ?")->execute([$txId]);
                                  }
                                  echo "<script>window.location.href='?tab=finance&sub=topup&msg=" . urlencode("Status Top Up diperbarui.") . "';</script>";
                                  exit;
                              }
                          } catch (Throwable $e) {}
                      }
                  }
              }

              // Handler Verifikasi Tarik Tunai
              if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'verify_withdraw') {
                  if ($currentUserRole === 'admin') {
                      $wdId = trim($_POST['wd_id'] ?? '');
                      $decision = $_POST['decision'] ?? 'approved';
                      if ($wdId !== '') {
                          try {
                              $stWd = $db->prepare("SELECT * FROM withdrawals WHERE id = ? LIMIT 1");
                              $stWd->execute([$wdId]);
                              $wdRow = $stWd->fetch(PDO::FETCH_ASSOC);
                              if ($wdRow && ($wdRow['status'] ?? '') === 'pending') {
                                  if ($decision === 'approved') {
                                      $db->prepare("UPDATE withdrawals SET status = 'approved' WHERE id = ?")->execute([$wdId]);
                                  } else {
                                      $db->prepare("UPDATE withdrawals SET status = 'rejected' WHERE id = ?")->execute([$wdId]);
                                      $amt = (float)($wdRow['amount'] ?? 0);
                                      $uid = $wdRow['user_id'] ?? '';
                                      if ($uid !== '' && $amt > 0) {
                                          $db->prepare("UPDATE wallets SET balance = balance + ? WHERE user_id = ?")->execute([$amt, $uid]);
                                      }
                                  }
                                  echo "<script>window.location.href='?tab=finance&sub=withdraw&msg=" . urlencode("Status Tarik Tunai diperbarui.") . "';</script>";
                                  exit;
                              }
                          } catch (Throwable $e) {}
                      }
                  }
              }
            ?>
            <div class="space-y-6">
              <?php if ($finSub === 'gentspay'): ?>
                <?php
                  $totalWalletBalance = 0; $totalWalletsCount = 0; $recentTx = []; $activeWalletsList = [];
                  try {
                      require_once __DIR__ . '/../api/finance_config.php';
                      $fdb = getFinanceDBConnection();
                      $totalWalletBalance = (float)$fdb->query("SELECT COALESCE(SUM(balance),0) FROM gentspay_wallets")->fetchColumn();
                      $totalWalletsCount = (int)$fdb->query("SELECT COUNT(*) FROM gentspay_wallets WHERE is_enabled = 1")->fetchColumn();
                      $activeWalletsList = $fdb->query("SELECT user_id, balance, is_enabled, is_blocked, updated_at FROM gentspay_wallets WHERE is_enabled = 1 ORDER BY updated_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
                      $recentTx = $fdb->query("SELECT id, sender_id as user_name, receiver_id, type, amount, note, status, created_at FROM gentspay_transactions ORDER BY created_at DESC LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
                  } catch (Throwable $e) {}
                ?>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                  <div class="bg-white rounded-2xl border border-zinc-200/80 p-5 shadow-xs">
                    <div class="text-[11px] font-bold text-zinc-400 uppercase">Total Saldo gentsPay</div>
                    <div class="text-2xl font-black text-emerald-600 mt-1">Rp <?= number_format($totalWalletBalance, 0, ',', '.') ?></div>
                  </div>
                  <div onclick="document.getElementById('studioActiveWalletsModal').classList.remove('hidden')" class="bg-white rounded-2xl border border-zinc-200/80 p-5 shadow-xs cursor-pointer hover:border-emerald-400 transition" title="Klik untuk lihat detail dompet aktif">
                    <div class="text-[11px] font-bold text-zinc-400 uppercase">Dompet Aktif (Klik Detail)</div>
                    <div class="text-2xl font-black text-zinc-900 mt-1"><?= number_format($totalWalletsCount) ?> Akun</div>
                  </div>
                  <div id="studioActiveWalletsModal" class="hidden fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60" onclick="if(event.target===this)this.classList.add('hidden')">
                    <div class="bg-white rounded-3xl max-w-lg w-full p-6 space-y-3 shadow-xl">
                      <div class="flex justify-between items-center"><h4 class="font-black text-sm">Detail Dompet Aktif</h4><button type="button" onclick="document.getElementById('studioActiveWalletsModal').classList.add('hidden')" class="text-lg font-bold">&times;</button></div>
                      <div class="max-h-72 overflow-y-auto space-y-2 text-xs">
                        <?php if (empty($activeWalletsList)): ?>
                          <p class="text-zinc-400 py-4 text-center">Belum ada dompet aktif.</p>
                        <?php else: foreach ($activeWalletsList as $aw): ?>
                          <div class="p-3 rounded-xl bg-zinc-50 border border-zinc-200 flex justify-between"><span><b><?= htmlspecialchars($aw['user_id']) ?></b></span><span class="font-bold text-emerald-600">Rp <?= number_format((int)$aw['balance'], 0, ',', '.') ?></span></div>
                        <?php endforeach; endif; ?>
                      </div>
                    </div>
                  </div>
                  <div class="bg-white rounded-2xl border border-zinc-200/80 p-5 shadow-xs">
                    <div class="text-[11px] font-bold text-zinc-400 uppercase">Antrean Verifikasi</div>
                    <div class="text-2xl font-black text-amber-600 mt-1"><?= $pendingTopupCount + $pendingWithdrawCount ?> Pending</div>
                  </div>
                </div>

                <?php
                  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gp_vault_action']) && isset($fdb)) {
                      if ($_POST['gp_vault_action'] === 'add') {
                          $vBank = trim($_POST['v_bank'] ?? '');
                          $vNum = trim($_POST['v_num'] ?? '');
                          $vName = trim($_POST['v_name'] ?? '');
                          if ($vBank && $vNum && $vName) {
                              $vId = 'vault_' . time() . '_' . bin2hex(random_bytes(2));
                              $vLabel = "{$vBank} - {$vNum}";
                              $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, 'SYSTEM_VAULT', 'vault', ?, ?, ?, ?, 1, ?)")
                                  ->execute([$vId, $vLabel, $vBank, $vNum, $vName, date('Y-m-d H:i:s')]);
                          }
                      } elseif ($_POST['gp_vault_action'] === 'toggle' && !empty($_POST['v_id'])) {
                          $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND account_role = 'vault'")
                              ->execute([$_POST['v_id']]);
                      }
                  }
                  $vaultAccounts = isset($fdb) ? $fdb->query("SELECT * FROM gentspay_bank_accounts WHERE account_role = 'vault' ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC) : [];
                ?>
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-6 space-y-4">
                  <h3 class="font-extrabold text-sm text-zinc-900">Kelola Rekening Brankas Gents (Tujuan Top Up)</h3>
                  <form method="POST" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                    <input type="hidden" name="gp_vault_action" value="add">
                    <input type="text" name="v_bank" placeholder="Bank / E-Wallet" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <input type="text" name="v_num" placeholder="Nomor Rekening / HP" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <input type="text" name="v_name" placeholder="Atas Nama" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold cursor-pointer">+ Tambah Brankas</button>
                  </form>
                  <div class="space-y-2 text-xs">
                    <?php foreach ($vaultAccounts as $va): ?>
                      <div class="p-3 rounded-xl bg-zinc-50 border border-zinc-200 flex items-center justify-between gap-2">
                        <div><b><?= htmlspecialchars($va['label']) ?></b> <span class="text-zinc-500">(a.n <?= htmlspecialchars($va['account_name']) ?>)</span></div>
                        <form method="POST">
                          <input type="hidden" name="gp_vault_action" value="toggle">
                          <input type="hidden" name="v_id" value="<?= htmlspecialchars($va['id']) ?>">
                          <button type="submit" class="px-3 py-1 rounded-lg text-[11px] font-bold cursor-pointer <?= !empty($va['is_active']) ? 'bg-emerald-100 text-emerald-700' : 'bg-zinc-200 text-zinc-600' ?>"><?= !empty($va['is_active']) ? 'Aktif' : 'Nonaktif' ?></button>
                        </form>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>

                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-6">
                  <h3 class="font-extrabold text-sm text-zinc-900 mb-4">Riwayat Transaksi gentsPay Terbaru</h3>
                  <?php if (empty($recentTx)): ?>
                    <p class="text-xs text-zinc-400 py-8 text-center">Belum ada transaksi gentsPay.</p>
                  <?php else: ?>
                    <div class="overflow-x-auto">
                      <table class="w-full text-left text-xs text-zinc-700">
                        <thead><tr class="border-b border-zinc-100 text-[11px] font-bold text-zinc-400 uppercase"><th class="py-2.5 px-3">Pengguna</th><th class="py-2.5 px-3">Tipe</th><th class="py-2.5 px-3">Nominal</th><th class="py-2.5 px-3">Status</th><th class="py-2.5 px-3">Waktu</th></tr></thead>
                        <tbody class="divide-y divide-zinc-100">
                          <?php foreach ($recentTx as $tx): ?>
                            <tr>
                              <td class="py-3 px-3 font-bold"><?= htmlspecialchars($tx['user_name'] ?? $tx['user_id'] ?? '-') ?></td>
                              <td class="py-3 px-3 uppercase font-semibold text-[11px]"><?= htmlspecialchars($tx['type'] ?? '-') ?></td>
                              <td class="py-3 px-3 font-bold">Rp <?= number_format((float)($tx['amount'] ?? 0), 0, ',', '.') ?></td>
                              <td class="py-3 px-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-zinc-100 text-zinc-700"><?= htmlspecialchars($tx['status'] ?? '-') ?></span></td>
                              <td class="py-3 px-3 text-zinc-400"><?= htmlspecialchars($tx['created_at'] ?? '-') ?></td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>

              <?php elseif ($finSub === 'topup'): ?>
                <?php
                  $topupList = [];
                  try {
                      $topupList = $db->query("SELECT t.*, u.name as user_name, u.username FROM transactions t LEFT JOIN users u ON t.user_id = u.id WHERE t.type = 'topup' ORDER BY FIELD(t.status, 'pending') DESC, t.created_at DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
                  } catch (Throwable $e) {}
                ?>
                <?php
                  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gp_vault_action']) && isset($fdb)) {
                      if ($_POST['gp_vault_action'] === 'add') {
                          $vBank = trim($_POST['v_bank'] ?? '');
                          $vNum = trim($_POST['v_num'] ?? '');
                          $vName = trim($_POST['v_name'] ?? '');
                          if ($vBank && $vNum && $vName) {
                              $vId = 'vault_' . time() . '_' . bin2hex(random_bytes(2));
                              $vLabel = "{$vBank} - {$vNum}";
                              $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, 'SYSTEM_VAULT', 'vault', ?, ?, ?, ?, 1, ?)")
                                  ->execute([$vId, $vLabel, $vBank, $vNum, $vName, date('Y-m-d H:i:s')]);
                          }
                      } elseif ($_POST['gp_vault_action'] === 'toggle' && !empty($_POST['v_id'])) {
                          $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND account_role = 'vault'")
                              ->execute([$_POST['v_id']]);
                      }
                  }
                  $vaultAccounts = isset($fdb) ? $fdb->query("SELECT * FROM gentspay_bank_accounts WHERE account_role = 'vault' ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC) : [];
                ?>
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-6 space-y-4">
                  <h3 class="font-extrabold text-sm text-zinc-900">Kelola Rekening Brankas Gents (Tujuan Top Up)</h3>
                  <form method="POST" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                    <input type="hidden" name="gp_vault_action" value="add">
                    <input type="text" name="v_bank" placeholder="Bank / E-Wallet" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <input type="text" name="v_num" placeholder="Nomor Rekening / HP" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <input type="text" name="v_name" placeholder="Atas Nama" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold cursor-pointer">+ Tambah Brankas</button>
                  </form>
                  <div class="space-y-2 text-xs">
                    <?php foreach ($vaultAccounts as $va): ?>
                      <div class="p-3 rounded-xl bg-zinc-50 border border-zinc-200 flex items-center justify-between gap-2">
                        <div><b><?= htmlspecialchars($va['label']) ?></b> <span class="text-zinc-500">(a.n <?= htmlspecialchars($va['account_name']) ?>)</span></div>
                        <form method="POST">
                          <input type="hidden" name="gp_vault_action" value="toggle">
                          <input type="hidden" name="v_id" value="<?= htmlspecialchars($va['id']) ?>">
                          <button type="submit" class="px-3 py-1 rounded-lg text-[11px] font-bold cursor-pointer <?= !empty($va['is_active']) ? 'bg-emerald-100 text-emerald-700' : 'bg-zinc-200 text-zinc-600' ?>"><?= !empty($va['is_active']) ? 'Aktif' : 'Nonaktif' ?></button>
                        </form>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>

                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-6">
                  <h3 class="font-extrabold text-sm text-zinc-900 mb-4">Verifikasi Pengajuan Top Up</h3>
                  <?php if (empty($topupList)): ?>
                    <p class="text-xs text-zinc-400 py-10 text-center">Belum ada pengajuan Top Up.</p>
                  <?php else: ?>
                    <div class="overflow-x-auto">
                      <table class="w-full text-left text-xs text-zinc-700">
                        <thead><tr class="border-b border-zinc-100 text-[11px] font-bold text-zinc-400 uppercase"><th class="py-2.5 px-3">Pengguna</th><th class="py-2.5 px-3">Nominal</th><th class="py-2.5 px-3">Status</th><th class="py-2.5 px-3">Waktu</th><th class="py-2.5 px-3 text-right">Aksi</th></tr></thead>
                        <tbody class="divide-y divide-zinc-100">
                          <?php foreach ($topupList as $tp): ?>
                            <tr>
                              <td class="py-3 px-3 font-bold"><?= htmlspecialchars($tp['user_name'] ?? $tp['user_id'] ?? '-') ?> <span class="text-zinc-400 font-normal">@<?= htmlspecialchars($tp['username'] ?? '') ?></span></td>
                              <td class="py-3 px-3 font-black text-emerald-700">Rp <?= number_format((float)($tp['amount'] ?? 0), 0, ',', '.') ?></td>
                              <td class="py-3 px-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= ($tp['status'] ?? '') === 'pending' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700' ?>"><?= htmlspecialchars($tp['status'] ?? '-') ?></span></td>
                              <td class="py-3 px-3 text-zinc-400"><?= htmlspecialchars($tp['created_at'] ?? '-') ?></td>
                              <td class="py-3 px-3 text-right">
                                <?php if (($tp['status'] ?? '') === 'pending'): ?>
                                  <div class="inline-flex gap-1.5">
                                    <form method="POST"><input type="hidden" name="action" value="verify_topup"><input type="hidden" name="tx_id" value="<?= htmlspecialchars($tp['id']) ?>"><input type="hidden" name="decision" value="approved"><button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-bold text-[10px] cursor-pointer">Setujui</button></form>
                                    <form method="POST"><input type="hidden" name="action" value="verify_topup"><input type="hidden" name="tx_id" value="<?= htmlspecialchars($tp['id']) ?>"><input type="hidden" name="decision" value="rejected"><button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 font-bold text-[10px] cursor-pointer">Tolak</button></form>
                                  </div>
                                <?php else: ?>
                                  <span class="text-[10px] text-zinc-400">Selesai</span>
                                <?php endif; ?>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>

              <?php elseif ($finSub === 'withdraw'): ?>
                <?php
                  $wdList = [];
                  try {
                      $wdList = $db->query("SELECT w.*, u.name as user_name, u.username FROM withdrawals w LEFT JOIN users u ON w.user_id = u.id ORDER BY FIELD(w.status, 'pending') DESC, w.created_at DESC LIMIT 100")->fetchAll(PDO::FETCH_ASSOC);
                  } catch (Throwable $e) {}
                ?>
                <?php
                  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gp_vault_action']) && isset($fdb)) {
                      if ($_POST['gp_vault_action'] === 'add') {
                          $vBank = trim($_POST['v_bank'] ?? '');
                          $vNum = trim($_POST['v_num'] ?? '');
                          $vName = trim($_POST['v_name'] ?? '');
                          if ($vBank && $vNum && $vName) {
                              $vId = 'vault_' . time() . '_' . bin2hex(random_bytes(2));
                              $vLabel = "{$vBank} - {$vNum}";
                              $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, 'SYSTEM_VAULT', 'vault', ?, ?, ?, ?, 1, ?)")
                                  ->execute([$vId, $vLabel, $vBank, $vNum, $vName, date('Y-m-d H:i:s')]);
                          }
                      } elseif ($_POST['gp_vault_action'] === 'toggle' && !empty($_POST['v_id'])) {
                          $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND account_role = 'vault'")
                              ->execute([$_POST['v_id']]);
                      }
                  }
                  $vaultAccounts = isset($fdb) ? $fdb->query("SELECT * FROM gentspay_bank_accounts WHERE account_role = 'vault' ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC) : [];
                ?>
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-6 space-y-4">
                  <h3 class="font-extrabold text-sm text-zinc-900">Kelola Rekening Brankas Gents (Tujuan Top Up)</h3>
                  <form method="POST" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                    <input type="hidden" name="gp_vault_action" value="add">
                    <input type="text" name="v_bank" placeholder="Bank / E-Wallet" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <input type="text" name="v_num" placeholder="Nomor Rekening / HP" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <input type="text" name="v_name" placeholder="Atas Nama" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold cursor-pointer">+ Tambah Brankas</button>
                  </form>
                  <div class="space-y-2 text-xs">
                    <?php foreach ($vaultAccounts as $va): ?>
                      <div class="p-3 rounded-xl bg-zinc-50 border border-zinc-200 flex items-center justify-between gap-2">
                        <div><b><?= htmlspecialchars($va['label']) ?></b> <span class="text-zinc-500">(a.n <?= htmlspecialchars($va['account_name']) ?>)</span></div>
                        <form method="POST">
                          <input type="hidden" name="gp_vault_action" value="toggle">
                          <input type="hidden" name="v_id" value="<?= htmlspecialchars($va['id']) ?>">
                          <button type="submit" class="px-3 py-1 rounded-lg text-[11px] font-bold cursor-pointer <?= !empty($va['is_active']) ? 'bg-emerald-100 text-emerald-700' : 'bg-zinc-200 text-zinc-600' ?>"><?= !empty($va['is_active']) ? 'Aktif' : 'Nonaktif' ?></button>
                        </form>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>

                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-6">
                  <h3 class="font-extrabold text-sm text-zinc-900 mb-4">Verifikasi Pengajuan Tarik Tunai</h3>
                  <?php if (empty($wdList)): ?>
                    <p class="text-xs text-zinc-400 py-10 text-center">Belum ada pengajuan Tarik Tunai.</p>
                  <?php else: ?>
                    <div class="overflow-x-auto">
                      <table class="w-full text-left text-xs text-zinc-700">
                        <thead><tr class="border-b border-zinc-100 text-[11px] font-bold text-zinc-400 uppercase"><th class="py-2.5 px-3">Pengguna</th><th class="py-2.5 px-3">Nominal</th><th class="py-2.5 px-3">Rekening Tujuan</th><th class="py-2.5 px-3">Status</th><th class="py-2.5 px-3 text-right">Aksi</th></tr></thead>
                        <tbody class="divide-y divide-zinc-100">
                          <?php foreach ($wdList as $wd): ?>
                            <tr>
                              <td class="py-3 px-3 font-bold"><?= htmlspecialchars($wd['user_name'] ?? $wd['user_id'] ?? '-') ?></td>
                              <td class="py-3 px-3 font-black text-rose-600">Rp <?= number_format((float)($wd['amount'] ?? 0), 0, ',', '.') ?></td>
                              <td class="py-3 px-3 text-zinc-600"><?= htmlspecialchars(($wd['bank_name'] ?? '') . ' ' . ($wd['account_number'] ?? '') . ' (' . ($wd['account_name'] ?? '') . ')') ?></td>
                              <td class="py-3 px-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= ($wd['status'] ?? '') === 'pending' ? 'bg-amber-50 text-amber-700' : 'bg-emerald-50 text-emerald-700' ?>"><?= htmlspecialchars($wd['status'] ?? '-') ?></span></td>
                              <td class="py-3 px-3 text-right">
                                <?php if (($wd['status'] ?? '') === 'pending'): ?>
                                  <div class="inline-flex gap-1.5">
                                    <form method="POST"><input type="hidden" name="action" value="verify_withdraw"><input type="hidden" name="wd_id" value="<?= htmlspecialchars($wd['id']) ?>"><input type="hidden" name="decision" value="approved"><button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 text-white font-bold text-[10px] cursor-pointer">Setujui</button></form>
                                    <form method="POST"><input type="hidden" name="action" value="verify_withdraw"><input type="hidden" name="wd_id" value="<?= htmlspecialchars($wd['id']) ?>"><input type="hidden" name="decision" value="rejected"><button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-700 font-bold text-[10px] cursor-pointer">Tolak</button></form>
                                  </div>
                                <?php else: ?>
                                  <span class="text-[10px] text-zinc-400">Selesai</span>
                                <?php endif; ?>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>

          <!-- TAB: CS GENTS (PESAN PENGGUNA BERBASIS DIRECT MESSAGES) -->
          <?php elseif ($tab === 'cs'): ?>
            <?php
              $csSelectedUser = trim($_GET['uid'] ?? '');
              if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'cs_send_reply') {
                  $toUid = trim($_POST['to_user_id'] ?? '');
                  $replyMsg = trim($_POST['message'] ?? '');
                  if ($toUid !== '' && $replyMsg !== '') {
                      try {
                          $stRep = $db->prepare("INSERT INTO direct_messages (id, sender_id, receiver_id, message, is_read, created_at) VALUES (?, 'cs_gents', ?, ?, 0, NOW())");
                          $stRep->execute(['cs-' . time() . '-' . rand(100, 999), $toUid, $replyMsg]);
                          echo "<script>window.location.href='?tab=cs&uid=" . urlencode($toUid) . "';</script>";
                          exit;
                      } catch (Throwable $e) {}
                  }
              }

              // Ambil daftar pengguna yang pernah mengirim pesan ke cs_gents
              $csThreads = [];
              try {
                  $csThreads = $db->query("
                      SELECT m.sender_id as uid, u.name, u.username, u.avatar,
                             MAX(m.created_at) as last_time,
                             SUM(CASE WHEN m.receiver_id = 'cs_gents' AND m.is_read = 0 THEN 1 ELSE 0 END) as unread_cnt
                      FROM direct_messages m
                      LEFT JOIN users u ON m.sender_id = u.id
                      WHERE m.receiver_id = 'cs_gents' OR m.sender_id = 'cs_gents'
                      GROUP BY IF(m.sender_id = 'cs_gents', m.receiver_id, m.sender_id)
                      ORDER BY last_time DESC
                  ")->fetchAll(PDO::FETCH_ASSOC);
              } catch (Throwable $e) {}

              $csMessages = [];
              if ($csSelectedUser !== '') {
                  try {
                      $db->prepare("UPDATE direct_messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = 'cs_gents'")->execute([$csSelectedUser]);
                      $stMs = $db->prepare("SELECT * FROM direct_messages WHERE (sender_id = ? AND receiver_id = 'cs_gents') OR (sender_id = 'cs_gents' AND receiver_id = ?) ORDER BY created_at ASC LIMIT 100");
                      $stMs->execute([$csSelectedUser, $csSelectedUser]);
                      $csMessages = $stMs->fetchAll(PDO::FETCH_ASSOC);
                  } catch (Throwable $e) {}
              }
            ?>
            <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs overflow-hidden grid grid-cols-1 md:grid-cols-3 min-h-[520px]">
              <!-- Daftar Percakapan Masuk -->
              <div class="border-r border-zinc-100 p-4 space-y-2 overflow-y-auto max-h-[560px]">
                <div class="text-xs font-extrabold text-zinc-900 pb-2 border-b border-zinc-100">Pesan Masuk CS Gents</div>
                <?php if (empty($csThreads)): ?>
                  <p class="text-xs text-zinc-400 py-8 text-center">Belum ada pesan masuk ke CS Gents.</p>
                <?php else: ?>
                  <?php foreach ($csThreads as $th): ?>
                    <?php if (($th['uid'] ?? '') === 'cs_gents') continue; ?>
                    <a href="?tab=cs&uid=<?= urlencode($th['uid']) ?>" class="flex items-center justify-between p-2.5 rounded-xl transition <?= $csSelectedUser === $th['uid'] ? 'bg-blue-50 border border-blue-100' : 'hover:bg-zinc-50' ?>">
                      <div class="min-w-0">
                        <div class="text-xs font-bold text-zinc-900 truncate"><?= htmlspecialchars($th['name'] ?: $th['uid']) ?></div>
                        <div class="text-[10px] text-zinc-400 truncate">@<?= htmlspecialchars($th['username'] ?: 'user') ?></div>
                      </div>
                      <?php if ((int)($th['unread_cnt'] ?? 0) > 0): ?>
                        <span class="px-1.5 py-0.5 rounded-full bg-blue-600 text-white text-[10px] font-bold"><?= (int)$th['unread_cnt'] ?></span>
                      <?php endif; ?>
                    </a>
                  <?php endforeach; ?>
                <?php endif; ?>
              </div>

              <!-- Ruang Obrolan CS -->
              <div class="md:col-span-2 flex flex-col justify-between p-4 bg-zinc-50/40">
                <?php if ($csSelectedUser === ''): ?>
                  <div class="flex-1 flex items-center justify-center text-xs text-zinc-400">Pilih percakapan di sebelah kiri untuk membalas pesan pengguna.</div>
                <?php else: ?>
                  <div class="flex-1 space-y-3 overflow-y-auto max-h-[420px] pr-1">
                    <?php foreach ($csMessages as $cm): ?>
                      <?php $isFromCs = ($cm['sender_id'] === 'cs_gents'); ?>
                      <div class="flex <?= $isFromCs ? 'justify-end' : 'justify-start' ?>">
                        <div class="max-w-[78%] px-3.5 py-2.5 rounded-2xl text-xs <?= $isFromCs ? 'bg-blue-600 text-white' : 'bg-white border border-zinc-200 text-zinc-800' ?>">
                          <div><?= nl2br(htmlspecialchars($cm['message'] ?? '')) ?></div>
                          <div class="text-[9px] mt-1 opacity-70"><?= htmlspecialchars($cm['created_at'] ?? '') ?></div>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  </div>
                  <form method="POST" class="mt-3 pt-3 border-t border-zinc-200 flex items-center gap-2">
                    <input type="hidden" name="action" value="cs_send_reply">
                    <input type="hidden" name="to_user_id" value="<?= htmlspecialchars($csSelectedUser) ?>">
                    <input type="text" name="message" required placeholder="Tulis balasan CS Gents..." class="flex-1 px-3.5 py-2.5 bg-white border border-zinc-200 rounded-xl text-xs outline-none focus:border-blue-600">
                    <button type="submit" class="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl transition cursor-pointer">Kirim</button>
                  </form>
                <?php endif; ?>
              </div>
            </div>

          <!-- TAB: PENGATURAN (SUB MENU: ANALISIS & DATABASE) -->
          <?php elseif ($tab === 'settings'): ?>
            <div class="space-y-6">
              
              <?php if ($settingSection === 'analytics'): ?>
                <!-- ============================================================== -->
                <!-- SUB-MENU 1: ANALISIS KUNJUNGAN & PETA DUNIA INTERAKTIF -->
                <!-- ============================================================== -->
                <?php
                  $analyticsView = $_GET['view'] ?? 'overview'; // overview, visitors, countries, referrers, pages, logs
                  $filterTime = $_GET['time'] ?? 'all'; // all, y (1 year), m (30 days), d (24h/today), h (1 hour)
                  $filterCountry = trim($_GET['country'] ?? 'all');
                  $filterLimit = isset($_GET['limit']) ? ($_GET['limit'] === 'all' ? 'all' : max(5, intval($_GET['limit']))) : ($analyticsView === 'overview' ? 10 : 25);

                  // Build SQL WHERE condition
                  $whereClauses = ["1=1"];
                  $whereParams = [];

                  if ($filterTime === 'h') {
                      $whereClauses[] = "created_at >= DATE_SUB(NOW(), INTERVAL 1 HOUR)";
                  } elseif ($filterTime === 'd') {
                      $whereClauses[] = "created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)";
                  } elseif ($filterTime === 'm') {
                      $whereClauses[] = "created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)";
                  } elseif ($filterTime === 'y') {
                      $whereClauses[] = "created_at >= DATE_SUB(NOW(), INTERVAL 1 YEAR)";
                  }

                  if (!empty($filterCountry) && $filterCountry !== 'all') {
                      $whereClauses[] = "country_code = ?";
                      $whereParams[] = strtoupper($filterCountry);
                  }

                  $whereSql = implode(' AND ', $whereClauses);

                  // Helper Limit SQL clause
                  $limitSql = ($filterLimit === 'all') ? "" : "LIMIT " . intval($filterLimit);

                  // 1. Total Visits in current filter
                  $stmtTotal = $db->prepare("SELECT COUNT(*) FROM visits WHERE {$whereSql}");
                  $stmtTotal->execute($whereParams);
                  $totalVisitsCount = (int)$stmtTotal->fetchColumn();

                  // 2. Unique IPs
                  $stmtUniq = $db->prepare("SELECT COUNT(DISTINCT ip_address) FROM visits WHERE {$whereSql}");
                  $stmtUniq->execute($whereParams);
                  $totalUniqueVisitors = (int)$stmtUniq->fetchColumn();

                  // 2b. Akumulasi Tayangan Konten Keseluruhan (All-Time) agar balance dengan Profil
                  $totalArticleViews = 0;
                  $totalPostViews = 0;
                  $totalProfileViews = 0;
                  try { $totalArticleViews = (int)$db->query("SELECT COALESCE(SUM(views), 0) FROM articles")->fetchColumn(); } catch (Exception $eAv) {}
                  try { $totalPostViews = (int)$db->query("SELECT COALESCE(SUM(views), 0) FROM posts")->fetchColumn(); } catch (Exception $ePv) {}
                  try { $totalProfileViews = (int)$db->query("SELECT COALESCE(SUM(profile_views), 0) FROM users")->fetchColumn(); } catch (Exception $ePrv) {}
                  $totalPlatformViews = $totalArticleViews + $totalPostViews + $totalProfileViews;

                  // 3. Country Breakdown (for world map and country filter list)
                  $stmtCountries = $db->prepare("SELECT country_code, country_name, COUNT(*) as visit_count 
                      FROM visits WHERE {$whereSql} 
                      GROUP BY country_code, country_name 
                      ORDER BY visit_count DESC");
                  $stmtCountries->execute($whereParams);
                  $countriesData = $stmtCountries->fetchAll();

                  // Distinct countries list for dropdown
                  $allCountriesList = $db->query("SELECT DISTINCT country_code, country_name FROM visits WHERE country_code != '' ORDER BY country_name ASC")->fetchAll();

                  // Prepare Map Values JSON: { 'ID': 150, 'US': 20, ... }
                  $mapValues = [];
                  foreach ($countriesData as $c) {
                      $code = strtoupper($c['country_code']);
                      if (!empty($code)) {
                          $mapValues[$code] = (int)$c['visit_count'];
                      }
                  }

                  // 4. Device Breakdown
                  $stmtDevice = $db->prepare("SELECT device, COUNT(*) as dev_count FROM visits WHERE {$whereSql} GROUP BY device");
                  $stmtDevice->execute($whereParams);
                  $deviceRows = $stmtDevice->fetchAll();
                  $deviceCounts = ['desktop' => 0, 'mobile' => 0, 'tablet' => 0];
                  foreach ($deviceRows as $d) {
                      $devName = strtolower($d['device']);
                      if (isset($deviceCounts[$devName])) {
                          $deviceCounts[$devName] = (int)$d['dev_count'];
                      }
                  }

                  // 5. Sumber Web Rujukan Trafik Tertinggi (Top Referrers)
                  $stmtReferrers = $db->prepare("SELECT 
                      CASE 
                        WHEN referrer IS NULL OR referrer = '' OR referrer LIKE '%goodnewsnusantara%' OR referrer LIKE '%gnn.web.id%' THEN 'Langsung (Direct / Bookmark)'
                        WHEN referrer LIKE '%google.%' THEN 'Google Search'
                        WHEN referrer LIKE '%whatsapp%' THEN 'WhatsApp'
                        WHEN referrer LIKE '%facebook%' OR referrer LIKE '%fb.com%' THEN 'Facebook'
                        WHEN referrer LIKE '%twitter%' OR referrer LIKE '%t.co%' OR referrer LIKE '%x.com%' THEN 'X / Twitter'
                        WHEN referrer LIKE '%instagram%' THEN 'Instagram'
                        WHEN referrer LIKE '%bing.%' THEN 'Bing Search'
                        WHEN referrer LIKE '%yahoo.%' THEN 'Yahoo Search'
                        WHEN referrer LIKE '%tiktok%' THEN 'TikTok'
                        ELSE SUBSTRING_INDEX(REPLACE(REPLACE(referrer, 'https://', ''), 'http://', ''), '/', 1)
                      END AS source_name,
                      COUNT(*) as ref_count 
                      FROM visits WHERE {$whereSql} 
                      GROUP BY source_name 
                      ORDER BY ref_count DESC 
                      {$limitSql}");
                  $stmtReferrers->execute($whereParams);
                  $topReferrers = $stmtReferrers->fetchAll();

                  // 6. Tautan / Halaman yang Paling Banyak Dikunjungi (Top Pages/Articles)
                  $stmtPages = $db->prepare("SELECT page_path, article_title, COUNT(*) as page_count 
                      FROM visits WHERE {$whereSql} 
                      GROUP BY page_path, article_title 
                      ORDER BY page_count DESC 
                      {$limitSql}");
                  $stmtPages->execute($whereParams);
                  $topPages = $stmtPages->fetchAll();

                  // 7. Recent Visits Log
                  $stmtRecent = $db->prepare("SELECT ip_address, country_code, country_name, page_path, article_title, referrer, device, created_at 
                      FROM visits WHERE {$whereSql} 
                      ORDER BY created_at DESC 
                      {$limitSql}");
                  $stmtRecent->execute($whereParams);
                  $recentVisits = $stmtRecent->fetchAll();

                  // 8. Unique Visitors Breakdown (IP Unik)
                  $stmtVisitors = $db->prepare("SELECT ip_address, country_code, country_name, device, COUNT(*) as pageviews, MIN(created_at) as first_seen, MAX(created_at) as last_seen 
                      FROM visits WHERE {$whereSql} 
                      GROUP BY ip_address, country_code, country_name, device 
                      ORDER BY last_seen DESC 
                      {$limitSql}");
                  $stmtVisitors->execute($whereParams);
                  $topVisitors = $stmtVisitors->fetchAll();

                  // Active Filter Country Label
                  $activeCountryName = '';
                  if (!empty($filterCountry) && $filterCountry !== 'all') {
                      foreach ($allCountriesList as $ac) {
                          if (strtoupper($ac['country_code']) === strtoupper($filterCountry)) {
                              $activeCountryName = $ac['country_name'] ?: $ac['country_code'];
                              break;
                          }
                      }
                      if (!$activeCountryName) $activeCountryName = strtoupper($filterCountry);
                  }
                ?>

                <!-- FILTER BAR (Country & Time Filter) -->
                <?php
                  if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['gp_vault_action']) && isset($fdb)) {
                      if ($_POST['gp_vault_action'] === 'add') {
                          $vBank = trim($_POST['v_bank'] ?? '');
                          $vNum = trim($_POST['v_num'] ?? '');
                          $vName = trim($_POST['v_name'] ?? '');
                          if ($vBank && $vNum && $vName) {
                              $vId = 'vault_' . time() . '_' . bin2hex(random_bytes(2));
                              $vLabel = "{$vBank} - {$vNum}";
                              $fdb->prepare("INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES (?, 'SYSTEM_VAULT', 'vault', ?, ?, ?, ?, 1, ?)")
                                  ->execute([$vId, $vLabel, $vBank, $vNum, $vName, date('Y-m-d H:i:s')]);
                          }
                      } elseif ($_POST['gp_vault_action'] === 'toggle' && !empty($_POST['v_id'])) {
                          $fdb->prepare("UPDATE gentspay_bank_accounts SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END WHERE id = ? AND account_role = 'vault'")
                              ->execute([$_POST['v_id']]);
                      }
                  }
                  $vaultAccounts = isset($fdb) ? $fdb->query("SELECT * FROM gentspay_bank_accounts WHERE account_role = 'vault' ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC) : [];
                ?>
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-6 space-y-4">
                  <h3 class="font-extrabold text-sm text-zinc-900">Kelola Rekening Brankas Gents (Tujuan Top Up)</h3>
                  <form method="POST" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                    <input type="hidden" name="gp_vault_action" value="add">
                    <input type="text" name="v_bank" placeholder="Bank / E-Wallet" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <input type="text" name="v_num" placeholder="Nomor Rekening / HP" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <input type="text" name="v_name" placeholder="Atas Nama" required class="px-3 py-2 rounded-xl border border-zinc-200 text-xs font-bold">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold cursor-pointer">+ Tambah Brankas</button>
                  </form>
                  <div class="space-y-2 text-xs">
                    <?php foreach ($vaultAccounts as $va): ?>
                      <div class="p-3 rounded-xl bg-zinc-50 border border-zinc-200 flex items-center justify-between gap-2">
                        <div><b><?= htmlspecialchars($va['label']) ?></b> <span class="text-zinc-500">(a.n <?= htmlspecialchars($va['account_name']) ?>)</span></div>
                        <form method="POST">
                          <input type="hidden" name="gp_vault_action" value="toggle">
                          <input type="hidden" name="v_id" value="<?= htmlspecialchars($va['id']) ?>">
                          <button type="submit" class="px-3 py-1 rounded-lg text-[11px] font-bold cursor-pointer <?= !empty($va['is_active']) ? 'bg-emerald-100 text-emerald-700' : 'bg-zinc-200 text-zinc-600' ?>"><?= !empty($va['is_active']) ? 'Aktif' : 'Nonaktif' ?></button>
                        </form>
                      </div>
                    <?php endforeach; ?>
                  </div>
                </div>

                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-4 sm:p-6">
                  <form method="GET" action="" class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <input type="hidden" name="tab" value="settings">
                    <input type="hidden" name="section" value="analytics">
                    <?php if ($analyticsView !== 'overview'): ?>
                      <input type="hidden" name="view" value="<?= htmlspecialchars($analyticsView) ?>">
                    <?php endif; ?>

                    <!-- Filter Title & Description -->
                    <div>
                      <h2 class="font-extrabold text-base sm:text-lg text-zinc-900 tracking-tight flex items-center gap-2">
                        <span>Peta Kunjungan Global</span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-red-50 text-[#CC0000] border border-red-100 uppercase">Live Telemetry</span>
                      </h2>
                      <p class="text-xs text-zinc-500 mt-0.5">Pantau persebaran pembaca dan intensitas lalu lintas situs secara real-time di seluruh dunia.</p>
                    </div>

                    <!-- Filter Controls -->
                    <div class="flex flex-wrap items-center gap-2.5">
                      <!-- 1. Country Selector -->
                      <div class="flex items-center gap-1.5 bg-zinc-50 border border-zinc-200 rounded-xl px-2.5 py-1.5">
                        <svg class="w-3.5 h-3.5 text-zinc-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <select name="country" onchange="this.form.submit()" class="bg-transparent text-xs font-bold text-zinc-700 outline-none cursor-pointer pr-1">
                          <option value="all" <?= $filterCountry === 'all' ? 'selected' : '' ?>>Semua Negara (All)</option>
                          <?php foreach ($allCountriesList as $ac): ?>
                            <option value="<?= htmlspecialchars($ac['country_code']) ?>" <?= strtoupper($filterCountry) === strtoupper($ac['country_code']) ? 'selected' : '' ?>>
                              <?= htmlspecialchars($ac['country_name'] ?: $ac['country_code']) ?> (<?= htmlspecialchars($ac['country_code']) ?>)
                            </option>
                          <?php endforeach; ?>
                        </select>
                      </div>

                      <!-- 2. Limit Selector (5 / 10 / 25 / 50 / 100 / All) -->
                      <div class="flex items-center gap-1.5 bg-zinc-50 border border-zinc-200 rounded-xl px-2.5 py-1.5">
                        <span class="text-[10px] font-extrabold text-zinc-400 uppercase tracking-wider">Baris:</span>
                        <select name="limit" onchange="this.form.submit()" class="bg-transparent text-xs font-bold text-zinc-700 outline-none cursor-pointer pr-1">
                          <option value="5" <?= (string)$filterLimit === '5' ? 'selected' : '' ?>>5 baris</option>
                          <option value="10" <?= (string)$filterLimit === '10' ? 'selected' : '' ?>>10 baris</option>
                          <option value="25" <?= (string)$filterLimit === '25' ? 'selected' : '' ?>>25 baris</option>
                          <option value="50" <?= (string)$filterLimit === '50' ? 'selected' : '' ?>>50 baris</option>
                          <option value="100" <?= (string)$filterLimit === '100' ? 'selected' : '' ?>>100 baris</option>
                          <option value="all" <?= $filterLimit === 'all' ? 'selected' : '' ?>>Semua Data</option>
                        </select>
                      </div>

                      <!-- 3. Time Filter Segment (all / y / m / d / h) -->
                      <div class="inline-flex items-center bg-zinc-100 p-1 rounded-xl border border-zinc-200/70 text-xs font-bold">
                        <a href="?tab=settings&section=analytics&view=<?= urlencode($analyticsView) ?>&country=<?= urlencode($filterCountry) ?>&limit=<?= urlencode($filterLimit) ?>&time=all" class="px-2.5 py-1 rounded-lg transition <?= $filterTime === 'all' ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-500 hover:text-zinc-800' ?>">All</a>
                        <a href="?tab=settings&section=analytics&country=<?= urlencode($filterCountry) ?>&limit=<?= urlencode($filterLimit) ?>&view=<?= urlencode($analyticsView) ?>&time=y" class="px-2.5 py-1 rounded-lg transition <?= $filterTime === 'y' ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-500 hover:text-zinc-800' ?>" title="1 Tahun Terakhir">Y</a>
                        <a href="?tab=settings&section=analytics&country=<?= urlencode($filterCountry) ?>&limit=<?= urlencode($filterLimit) ?>&view=<?= urlencode($analyticsView) ?>&time=m" class="px-2.5 py-1 rounded-lg transition <?= $filterTime === 'm' ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-500 hover:text-zinc-800' ?>" title="30 Hari Terakhir">M</a>
                        <a href="?tab=settings&section=analytics&country=<?= urlencode($filterCountry) ?>&limit=<?= urlencode($filterLimit) ?>&view=<?= urlencode($analyticsView) ?>&time=d" class="px-2.5 py-1 rounded-lg transition <?= $filterTime === 'd' ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-500 hover:text-zinc-800' ?>" title="24 Jam Terakhir">D</a>
                        <a href="?tab=settings&section=analytics&country=<?= urlencode($filterCountry) ?>&limit=<?= urlencode($filterLimit) ?>&view=<?= urlencode($analyticsView) ?>&time=h" class="px-2.5 py-1 rounded-lg transition <?= $filterTime === 'h' ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-500 hover:text-zinc-800' ?>" title="1 Jam Terakhir">H</a>
                      </div>
                    </div>
                  </form>

                  <?php if (!empty($filterCountry) && $filterCountry !== 'all'): ?>
                    <!-- Active Country Filter Indicator -->
                    <div class="mt-3.5 pt-3 border-t border-zinc-100 flex items-center justify-between">
                      <div class="flex items-center gap-2">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        <span class="text-xs text-zinc-600 font-medium">Memfilter khusus negara: <strong class="text-zinc-900 font-extrabold"><?= htmlspecialchars($activeCountryName) ?> (<?= htmlspecialchars(strtoupper($filterCountry)) ?>)</strong></span>
                      </div>
                      <a href="?tab=settings&section=analytics&view=<?= urlencode($analyticsView) ?>&time=<?= urlencode($filterTime) ?>&limit=<?= urlencode($filterLimit) ?>" class="text-[11px] font-bold text-[#CC0000] hover:underline flex items-center gap-1">
                        <span>Hapus Filter Negara (Tampilkan Semua)</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                      </a>
                    </div>
                  <?php endif; ?>
                </div>

                <!-- RINGKASAN TAYANGAN PLATFORM (ALL-TIME) -->
                <div class="bg-gradient-to-r from-zinc-900 to-zinc-800 text-white rounded-2xl p-4 shadow-xs mb-3.5 flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <div class="text-[11px] font-extrabold uppercase tracking-wider text-zinc-400">Total Tayangan Seluruh Platform (All-Time)</div>
                    <div class="text-2xl font-black mt-0.5"><?= number_format($totalPlatformViews) ?> <span class="text-xs font-semibold text-zinc-400">tayangan konten</span></div>
                  </div>
                  <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="px-2.5 py-1 rounded-xl bg-white/10 font-semibold">Artikel: <strong><?= number_format($totalArticleViews) ?></strong></span>
                    <span class="px-2.5 py-1 rounded-xl bg-white/10 font-semibold">Gent: <strong><?= number_format($totalPostViews) ?></strong></span>
                    <span class="px-2.5 py-1 rounded-xl bg-white/10 font-semibold">Profil: <strong><?= number_format($totalProfileViews) ?></strong></span>
                  </div>
                </div>

                <!-- KPI STATS CARDS -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3.5">
                  <a href="?tab=settings&section=analytics&view=logs&country=<?= urlencode($filterCountry) ?>&time=<?= urlencode($filterTime) ?>" class="block bg-white rounded-2xl border border-zinc-200/80 p-4 shadow-xs hover:border-red-500 hover:shadow-md transition group" title="Klik untuk melihat riwayat log kunjungan lengkap">
                    <div class="flex items-center justify-between text-[11px] font-extrabold uppercase tracking-wider text-zinc-400 group-hover:text-[#CC0000] transition">
                      <span>Total Kunjungan</span>
                      <svg class="w-3.5 h-3.5 opacity-0 group-hover:opacity-100 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    </div>
                    <div class="text-2xl font-black text-zinc-900 mt-1"><?= number_format($totalVisitsCount) ?></div>
                    <div class="text-[11px] text-zinc-400 group-hover:text-red-700 font-medium mt-0.5 flex items-center gap-1">
                      <span>Tampilan halaman</span>
                      <span class="text-[10px] underline font-bold">Lihat Log &rarr;</span>
                    </div>
                  </a>

                  <a href="?tab=settings&section=analytics&view=visitors&country=<?= urlencode($filterCountry) ?>&time=<?= urlencode($filterTime) ?>" class="block bg-white rounded-2xl border border-zinc-200/80 p-4 shadow-xs hover:border-emerald-500 hover:shadow-md transition group" title="Klik untuk melihat detail semua Pengunjung & IP Unik">
                    <div class="flex items-center justify-between text-[11px] font-extrabold uppercase tracking-wider text-zinc-400 group-hover:text-emerald-600 transition">
                      <span>Pengunjung Unik</span>
                      <svg class="w-3.5 h-3.5 opacity-0 group-hover:opacity-100 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    </div>
                    <div class="text-2xl font-black text-emerald-600 mt-1"><?= number_format($totalUniqueVisitors) ?></div>
                    <div class="text-[11px] text-zinc-400 group-hover:text-emerald-700 font-medium mt-0.5 flex items-center gap-1">
                      <span>Alamat IP unik</span>
                      <span class="text-[10px] underline font-bold">Lihat Detail &rarr;</span>
                    </div>
                  </a>

                  <a href="?tab=settings&section=analytics&view=countries&country=<?= urlencode($filterCountry) ?>&time=<?= urlencode($filterTime) ?>" class="block bg-white rounded-2xl border border-zinc-200/80 p-4 shadow-xs hover:border-blue-500 hover:shadow-md transition group" title="Klik untuk melihat rincian kunjungan semua negara">
                    <div class="flex items-center justify-between text-[11px] font-extrabold uppercase tracking-wider text-zinc-400 group-hover:text-blue-600 transition">
                      <span>Jangkauan Negara</span>
                      <svg class="w-3.5 h-3.5 opacity-0 group-hover:opacity-100 transition" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    </div>
                    <div class="text-2xl font-black text-blue-600 mt-1"><?= count($countriesData) ?></div>
                    <div class="text-[11px] text-zinc-400 group-hover:text-blue-700 font-medium mt-0.5 flex items-center gap-1">
                      <span>Negara terdeteksi</span>
                      <span class="text-[10px] underline font-bold">Lihat Detail &rarr;</span>
                    </div>
                  </a>

                  <div class="bg-white rounded-2xl border border-zinc-200/80 p-4 shadow-xs">
                    <div class="text-[11px] font-extrabold uppercase tracking-wider text-zinc-400">Perangkat Terbanyak</div>
                    <div class="text-base font-extrabold text-zinc-900 mt-1 truncate capitalize">
                      <?php
                        arsort($deviceCounts);
                        $topDevice = key($deviceCounts) ?: 'desktop';
                        echo $topDevice . ' (' . ($totalVisitsCount > 0 ? round(($deviceCounts[$topDevice] / $totalVisitsCount) * 100) : 0) . '%)';
                      ?>
                    </div>
                    <div class="text-[11px] text-zinc-400 mt-0.5">HP / Komputer</div>
                  </div>
                </div>

                <?php if ($analyticsView === 'overview'): ?>
                <!-- WORLD MAP VISUALIZATION CARD -->
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-7">
                  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 mb-4 border-b border-zinc-100">
                    <div>
                      <h3 class="font-extrabold text-base text-zinc-900 tracking-tight flex items-center gap-2">
                        <span>Peta Kepadatan Kunjungan Dunia</span>
                        <span class="text-xs font-bold text-zinc-400">(Choropleth Heatmap)</span>
                      </h3>
                      <p class="text-xs text-zinc-500 mt-0.5">Arahkan kursor mouse ke negara mana saja di peta untuk melihat detail angka kunjungan.</p>
                    </div>

                    <!-- Legend: Ketebalan Warna -->
                    <div class="flex items-center gap-2 text-[11px] font-bold text-zinc-500 self-start sm:self-auto">
                      <span>Sedikit</span>
                      <div class="flex items-center h-3 rounded-full overflow-hidden w-28 border border-zinc-200 shadow-2xs">
                        <div class="h-full flex-1 bg-[#fed7d7]"></div>
                        <div class="h-full flex-1 bg-[#f87171]"></div>
                        <div class="h-full flex-1 bg-[#dc2626]"></div>
                        <div class="h-full flex-1 bg-[#991b1b]"></div>
                        <div class="h-full flex-1 bg-[#450a0a]"></div>
                      </div>
                      <span>Banyak (Gelap)</span>
                    </div>
                  </div>

                  <!-- MAP CONTAINER -->
                  <div class="relative w-full h-[360px] sm:h-[460px] bg-slate-50/60 rounded-2xl border border-zinc-100 overflow-hidden flex items-center justify-center">
                    <div id="worldMapChart" class="w-full h-full"></div>
                  </div>
                </div>

                <!-- TWO COLUMN: TOP COUNTRIES TABLE & TOP REFERRERS -->
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                  
                  <!-- Left: Top Countries List (Clickable Drilldown) -->
                  <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-6 flex flex-col justify-between">
                    <div>
                      <div class="flex items-center justify-between pb-3 mb-3 border-b border-zinc-100">
                        <div class="flex items-center gap-2">
                          <h3 class="font-extrabold text-sm text-zinc-900 tracking-tight">Kunjungan Berdasarkan Negara</h3>
                          <span class="text-[10px] font-bold text-zinc-400 bg-zinc-100 px-2 py-0.5 rounded-full hidden sm:inline-block">Klik negara untuk drilldown</span>
                        </div>
                        <div class="flex items-center gap-2.5">
                          <span class="text-[11px] font-bold text-zinc-400"><?= count($countriesData) ?> Negara</span>
                          <a href="?tab=settings&section=analytics&view=countries&country=<?= urlencode($filterCountry) ?>&time=<?= urlencode($filterTime) ?>" class="text-[11px] font-extrabold text-[#CC0000] hover:text-red-700 hover:underline flex items-center gap-1 bg-red-50 hover:bg-red-100/80 px-2 py-0.5 rounded-lg transition" title="Buka Halaman Detail Negara">
                            <span>Detail &rarr;</span>
                          </a>
                        </div>
                      </div>

                      <?php if (empty($countriesData)): ?>
                        <div class="py-12 text-center text-xs text-zinc-400">Belum ada rekaman kunjungan pada periode filter ini.</div>
                      <?php else: ?>
                        <div class="space-y-2 max-h-[380px] overflow-y-auto pr-1">
                          <?php
                            $maxVisits = !empty($countriesData[0]['visit_count']) ? (int)$countriesData[0]['visit_count'] : 1;
                            foreach ($countriesData as $row):
                              $cCode = strtoupper($row['country_code']);
                              $cName = $row['country_name'] ?: $cCode;
                              $cnt = (int)$row['visit_count'];
                              $pct = $totalVisitsCount > 0 ? round(($cnt / $totalVisitsCount) * 100, 1) : 0;
                              $barWidth = max(4, round(($cnt / $maxVisits) * 100));
                              $isCurrentSelected = (strtoupper($filterCountry) === $cCode);
                          ?>
                            <a href="?tab=settings&section=analytics&country=<?= urlencode($cCode) ?>&time=<?= urlencode($filterTime) ?>&limit=<?= urlencode($filterLimit) ?>" class="block p-2.5 rounded-xl hover:bg-red-50/40 transition border <?= $isCurrentSelected ? 'bg-red-50/60 border-red-300 ring-1 ring-red-400/30' : 'border-transparent hover:border-zinc-200' ?>" title="Klik untuk melihat artikel yang dibaca dari <?= htmlspecialchars($cName) ?>">
                              <div class="flex items-center justify-between text-xs font-bold mb-1">
                                <span class="flex items-center gap-2 text-zinc-800">
                                  <span class="w-6 text-center font-mono text-[10px] font-black <?= $isCurrentSelected ? 'bg-[#CC0000] text-white' : 'bg-zinc-100 text-zinc-600' ?> py-0.5 rounded uppercase"><?= htmlspecialchars($cCode) ?></span>
                                  <span class="<?= $isCurrentSelected ? 'text-[#CC0000] font-black' : 'text-zinc-800' ?>"><?= htmlspecialchars($cName) ?></span>
                                  <?php if ($isCurrentSelected): ?>
                                    <span class="text-[9px] font-extrabold uppercase bg-red-100 text-red-700 px-1.5 py-0.2 rounded-full">Aktif</span>
                                  <?php endif; ?>
                                </span>
                                <span class="text-zinc-900 font-extrabold"><?= number_format($cnt) ?> <span class="text-[10px] text-zinc-400 font-normal">(<?= $pct ?>%)</span></span>
                              </div>
                              <div class="w-full bg-zinc-100 h-1.5 rounded-full overflow-hidden">
                                <div class="bg-[#CC0000] h-full rounded-full transition-all duration-500" style="width: <?= $barWidth ?>%;"></div>
                              </div>
                            </a>
                          <?php endforeach; ?>
                        </div>
                      <?php endif; ?>
                    </div>
                  </div>

                  <!-- Right: Top Referrers (Sumber Trafik Rujukan Web Tertinggi) -->
                  <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-6 flex flex-col justify-between">
                    <div>
                      <div class="flex items-center justify-between pb-3 mb-3 border-b border-zinc-100">
                        <div class="flex items-center gap-2">
                          <h3 class="font-extrabold text-sm text-zinc-900 tracking-tight">Sumber Trafik Web Tertinggi</h3>
                          <span class="text-[10px] font-bold text-zinc-400 bg-zinc-100 px-2 py-0.5 rounded-full hidden sm:inline-block">Top Referrer</span>
                        </div>
                        <div class="flex items-center gap-2.5">
                          <span class="text-[11px] font-bold text-zinc-400"><?= count($topReferrers) ?> Sumber</span>
                          <a href="?tab=settings&section=analytics&view=referrers&country=<?= urlencode($filterCountry) ?>&time=<?= urlencode($filterTime) ?>" class="text-[11px] font-extrabold text-[#CC0000] hover:text-red-700 hover:underline flex items-center gap-1 bg-red-50 hover:bg-red-100/80 px-2 py-0.5 rounded-lg transition" title="Buka Halaman Detail Sumber Trafik">
                            <span>Detail &rarr;</span>
                          </a>
                        </div>
                      </div>

                      <?php if (empty($topReferrers)): ?>
                        <div class="py-12 text-center text-xs text-zinc-400">Belum ada data rujukan trafik pada filter ini.</div>
                      <?php else: ?>
                        <div class="space-y-2 max-h-[380px] overflow-y-auto pr-1">
                          <?php
                            $maxRef = !empty($topReferrers[0]['ref_count']) ? (int)$topReferrers[0]['ref_count'] : 1;
                            foreach ($topReferrers as $r):
                              $refName = $r['source_name'] ?: 'Langsung / Direct';
                              $rCount = (int)$r['ref_count'];
                              $rPct = $totalVisitsCount > 0 ? round(($rCount / $totalVisitsCount) * 100, 1) : 0;
                              $rBarWidth = max(4, round(($rCount / $maxRef) * 100));
                          ?>
                            <div class="p-2.5 rounded-xl bg-zinc-50/70 border border-zinc-100">
                              <div class="flex items-center justify-between text-xs font-bold mb-1">
                                <span class="flex items-center gap-2 text-zinc-800 truncate">
                                  <svg class="w-3.5 h-3.5 text-zinc-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                  <span class="truncate"><?= htmlspecialchars($refName) ?></span>
                                </span>
                                <span class="text-zinc-900 font-extrabold shrink-0 ml-2"><?= number_format($rCount) ?> <span class="text-[10px] text-zinc-400 font-normal">(<?= $rPct ?>%)</span></span>
                              </div>
                              <div class="w-full bg-zinc-200/70 h-1.5 rounded-full overflow-hidden">
                                <div class="bg-blue-600 h-full rounded-full transition-all duration-500" style="width: <?= $rBarWidth ?>%;"></div>
                              </div>
                            </div>
                          <?php endforeach; ?>
                        </div>
                      <?php endif; ?>
                    </div>
                  </div>

                </div>



                <!-- JAVASCRIPT INITIALIZATION FOR JSVECTORMAP -->
                <script>
                  document.addEventListener('DOMContentLoaded', function() {
                    const mapData = <?= json_encode($mapValues) ?>;
                    const container = document.getElementById('worldMapChart');
                    if (!container) return;

                    try {
                      const map = new jsVectorMap({
                        selector: '#worldMapChart',
                        map: 'world',
                        backgroundColor: 'transparent',
                        draggable: true,
                        zoomButtons: true,
                        zoomOnScroll: false,
                        showTooltip: true,
                        regionStyle: {
                          initial: {
                            fill: '#e4e4e7',
                            fillOpacity: 1,
                            stroke: '#ffffff',
                            strokeWidth: 0.6,
                            strokeOpacity: 1
                          },
                          hover: {
                            fillOpacity: 0.85,
                            cursor: 'pointer'
                          },
                          selected: {
                            fill: '#991b1b'
                          }
                        },
                        series: {
                          regions: [{
                            values: mapData,
                            scale: ['#fee2e2', '#ef4444', '#b91c1c', '#7f1d1d', '#450a0a'],
                            normalizeFunction: 'polynomial'
                          }]
                        },
                        onRegionTooltipShow(event, tooltip, code) {
                          const count = mapData[code.toUpperCase()] || 0;
                          tooltip.text(
                            `<div class="text-center">
                              <div class="font-extrabold text-white">${tooltip.text()} (${code.toUpperCase()})</div>
                              <div class="text-red-400 font-black mt-0.5 text-xs">${count.toLocaleString('id-ID')} Kunjungan</div>
                              <div class="text-[10px] text-zinc-300 mt-1 italic">Klik untuk filter tautan negara ini</div>
                            </div>`,
                            true // Enable HTML
                          );
                        },
                        onRegionClick(event, code) {
                          const countryCode = code.toUpperCase();
                          const currentUrl = new URL(window.location.href);
                          currentUrl.searchParams.set('tab', 'settings');
                          currentUrl.searchParams.set('section', 'analytics');
                          currentUrl.searchParams.set('country', countryCode);
                          window.location.href = currentUrl.toString();
                        }
                      });
                    } catch (err) {
                      console.error('jsVectorMap initialization error:', err);
                    }
                  });
                </script>

                <?php elseif ($analyticsView === 'visitors'): ?>
                <!-- ============================================================== -->
                <!-- SUBPAGE: DETAIL PENGUNJUNG UNIK (UNIQUE VISITORS / IP) -->
                <!-- ============================================================== -->
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-7 space-y-6">
                  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-zinc-100">
                    <div>
                      <div class="flex items-center gap-2 mb-1">
                        <a href="?tab=settings&section=analytics&view=overview&country=<?= urlencode($filterCountry) ?>&time=<?= urlencode($filterTime) ?>" class="inline-flex items-center gap-1 text-xs font-bold text-zinc-500 hover:text-zinc-900 bg-zinc-100 hover:bg-zinc-200 px-2.5 py-1 rounded-lg transition">
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                          <span>Kembali ke Ringkasan Analisis</span>
                        </a>
                      </div>
                      <h3 class="font-extrabold text-lg text-zinc-900 tracking-tight flex items-center gap-2">
                        <span>Detail Pengunjung Unik (Alamat IP)</span>
                        <span class="text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 px-2 py-0.5 rounded-full"><?= number_format($totalUniqueVisitors) ?> Pengunjung Unik</span>
                      </h3>
                      <p class="text-xs text-zinc-500 mt-0.5">Daftar semua pengunjung berdasarkan keunikan IP address, negara asal, perangkat, jumlah halaman yang dilihat, dan waktu aktivitas.</p>
                    </div>

                    <div class="flex items-center gap-2">
                      <a href="?tab=settings&section=analytics&view=overview" class="px-3 py-1.5 text-xs font-bold text-zinc-600 bg-zinc-100 hover:bg-zinc-200 rounded-xl transition">Tutup Detail</a>
                    </div>
                  </div>

                  <?php if (empty($topVisitors)): ?>
                    <div class="py-16 text-center text-xs text-zinc-400">Belum ada rekaman pengunjung unik pada filter ini.</div>
                  <?php else: ?>
                    <div class="overflow-x-auto">
                      <table class="w-full text-left border-collapse">
                        <thead>
                          <tr class="border-b border-zinc-200 text-[11px] font-black uppercase tracking-wider text-zinc-400 bg-zinc-50/60">
                            <th class="py-3 px-3">No</th>
                            <th class="py-3 px-3">Alamat IP</th>
                            <th class="py-3 px-3">Negara Asal</th>
                            <th class="py-3 px-3">Perangkat</th>
                            <th class="py-3 px-3 text-center">Tayangan Halaman</th>
                            <th class="py-3 px-3">Aktivitas Terakhir</th>
                            <th class="py-3 px-3 text-right">Aksi Filter</th>
                          </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 text-xs">
                          <?php foreach ($topVisitors as $vIdx => $v): ?>
                            <tr class="hover:bg-zinc-50/80 transition">
                              <td class="py-3 px-3 text-zinc-400 font-mono"><?= $vIdx + 1 ?></td>
                              <td class="py-3 px-3 font-mono font-bold text-zinc-800">
                                <?= htmlspecialchars(substr($v['ip_address'], 0, 8) . '***') ?>
                              </td>
                              <td class="py-3 px-3">
                                <span class="inline-flex items-center gap-1.5">
                                  <span class="w-6 text-center font-mono text-[10px] font-black bg-zinc-100 text-zinc-600 py-0.5 rounded uppercase"><?= htmlspecialchars($v['country_code'] ?: '??') ?></span>
                                  <span class="font-bold text-zinc-800"><?= htmlspecialchars($v['country_name'] ?: 'Tidak Diketahui') ?></span>
                                </span>
                              </td>
                              <td class="py-3 px-3 capitalize font-medium text-zinc-600">
                                <?= htmlspecialchars($v['device'] ?: 'Desktop') ?>
                              </td>
                              <td class="py-3 px-3 text-center">
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full font-black text-xs bg-emerald-50 text-emerald-700">
                                  <?= number_format($v['pageviews']) ?> views
                                </span>
                              </td>
                              <td class="py-3 px-3 text-zinc-500 font-medium text-[11px]">
                                <?= date('d M Y, H:i:s', strtotime($v['last_seen'])) ?>
                              </td>
                              <td class="py-3 px-3 text-right">
                                <?php if (!empty($v['country_code'])): ?>
                                  <a href="?tab=settings&section=analytics&view=logs&country=<?= urlencode($v['country_code']) ?>&time=<?= urlencode($filterTime) ?>" class="inline-flex items-center gap-1 text-[11px] font-bold text-[#CC0000] hover:underline bg-red-50 hover:bg-red-100/70 px-2.5 py-1 rounded-lg transition" title="Lihat semua riwayat kunjungan dari negara ini">
                                    <span>Lihat Log</span>
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                  </a>
                                <?php endif; ?>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>

                <?php elseif ($analyticsView === 'countries'): ?>
                <!-- ============================================================== -->
                <!-- SUBPAGE: DETAIL KUNJUNGAN BERDASARKAN NEGARA -->
                <!-- ============================================================== -->
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-7 space-y-6">
                  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-zinc-100">
                    <div>
                      <div class="flex items-center gap-2 mb-1">
                        <a href="?tab=settings&section=analytics&view=overview&country=<?= urlencode($filterCountry) ?>&time=<?= urlencode($filterTime) ?>" class="inline-flex items-center gap-1 text-xs font-bold text-zinc-500 hover:text-zinc-900 bg-zinc-100 hover:bg-zinc-200 px-2.5 py-1 rounded-lg transition">
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                          <span>Kembali ke Ringkasan Analisis</span>
                        </a>
                      </div>
                      <h3 class="font-extrabold text-lg text-zinc-900 tracking-tight flex items-center gap-2">
                        <span>Detail Kunjungan Berdasarkan Negara</span>
                        <span class="text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200 px-2 py-0.5 rounded-full"><?= count($countriesData) ?> Negara Terdata</span>
                      </h3>
                      <p class="text-xs text-zinc-500 mt-0.5">Daftar lengkap negara asal pengunjung, proporsi persentase lalu lintas, dan tautan drilldown untuk melihat artikel yang paling banyak dibaca.</p>
                    </div>

                    <div class="flex items-center gap-2">
                      <a href="?tab=settings&section=analytics&view=overview" class="px-3 py-1.5 text-xs font-bold text-zinc-600 bg-zinc-100 hover:bg-zinc-200 rounded-xl transition">Tutup Detail</a>
                    </div>
                  </div>

                  <?php if (empty($countriesData)): ?>
                    <div class="py-16 text-center text-xs text-zinc-400">Belum ada data kunjungan negara pada filter ini.</div>
                  <?php else: ?>
                    <div class="overflow-x-auto">
                      <table class="w-full text-left border-collapse">
                        <thead>
                          <tr class="border-b border-zinc-200 text-[11px] font-black uppercase tracking-wider text-zinc-400 bg-zinc-50/60">
                            <th class="py-3 px-3">Peringkat</th>
                            <th class="py-3 px-3">Kode ISO</th>
                            <th class="py-3 px-3">Nama Negara</th>
                            <th class="py-3 px-3">Total Kunjungan</th>
                            <th class="py-3 px-3">Persentase</th>
                            <th class="py-3 px-3 w-40">Distribusi</th>
                            <th class="py-3 px-3 text-right">Tautan / Aksi</th>
                          </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 text-xs">
                          <?php
                            $maxC = !empty($countriesData[0]['visit_count']) ? (int)$countriesData[0]['visit_count'] : 1;
                            foreach ($countriesData as $cIdx => $row):
                              $cCode = strtoupper($row['country_code']);
                              $cName = $row['country_name'] ?: $cCode;
                              $cnt = (int)$row['visit_count'];
                              $pct = $totalVisitsCount > 0 ? round(($cnt / $totalVisitsCount) * 100, 1) : 0;
                              $barW = max(4, round(($cnt / $maxC) * 100));
                              $isSelected = (strtoupper($filterCountry) === $cCode);
                          ?>
                            <tr class="hover:bg-zinc-50/80 transition <?= $isSelected ? 'bg-red-50/40' : '' ?>">
                              <td class="py-3 px-3 text-zinc-400 font-mono font-bold"><?= $cIdx + 1 ?></td>
                              <td class="py-3 px-3 font-mono font-black text-zinc-700 uppercase"><?= htmlspecialchars($cCode) ?></td>
                              <td class="py-3 px-3 font-bold text-zinc-900">
                                <?= htmlspecialchars($cName) ?>
                                <?php if ($isSelected): ?>
                                  <span class="text-[9px] font-extrabold uppercase bg-red-100 text-red-700 px-1.5 py-0.2 rounded-full ml-1">Aktif</span>
                                <?php endif; ?>
                              </td>
                              <td class="py-3 px-3 font-extrabold text-zinc-900"><?= number_format($cnt) ?> views</td>
                              <td class="py-3 px-3 font-bold text-zinc-600"><?= $pct ?>%</td>
                              <td class="py-3 px-3">
                                <div class="w-full bg-zinc-100 h-2 rounded-full overflow-hidden">
                                  <div class="bg-[#CC0000] h-full rounded-full" style="width: <?= $barW ?>%;"></div>
                                </div>
                              </td>
                              <td class="py-3 px-3 text-right">
                                <a href="?tab=settings&section=analytics&view=pages&country=<?= urlencode($cCode) ?>&time=<?= urlencode($filterTime) ?>" class="inline-flex items-center gap-1 text-[11px] font-bold text-[#CC0000] hover:underline bg-red-50 hover:bg-red-100/70 px-2.5 py-1 rounded-lg transition" title="Lihat artikel apa saja yang dibaca dari <?= htmlspecialchars($cName) ?>">
                                  <span>Lihat Tautan Dibaca &rarr;</span>
                                </a>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>

                <?php elseif ($analyticsView === 'referrers'): ?>
                <!-- ============================================================== -->
                <!-- SUBPAGE: DETAIL SUMBER TRAFIK WEB TERTINGGI (REFERRERS) -->
                <!-- ============================================================== -->
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-7 space-y-6">
                  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-zinc-100">
                    <div>
                      <div class="flex items-center gap-2 mb-1">
                        <a href="?tab=settings&section=analytics&view=overview&country=<?= urlencode($filterCountry) ?>&time=<?= urlencode($filterTime) ?>" class="inline-flex items-center gap-1 text-xs font-bold text-zinc-500 hover:text-zinc-900 bg-zinc-100 hover:bg-zinc-200 px-2.5 py-1 rounded-lg transition">
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                          <span>Kembali ke Ringkasan Analisis</span>
                        </a>
                      </div>
                      <h3 class="font-extrabold text-lg text-zinc-900 tracking-tight flex items-center gap-2">
                        <span>Detail Sumber Trafik Web Tertinggi (Top Referrers)</span>
                        <span class="text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200 px-2 py-0.5 rounded-full"><?= count($topReferrers) ?> Sumber Rujukan</span>
                      </h3>
                      <p class="text-xs text-zinc-500 mt-0.5">Analisis domain, mesin pencari, dan media sosial yang mengalirkan pengunjung ke portal Good News Nusantara.</p>
                    </div>

                    <div class="flex items-center gap-2">
                      <a href="?tab=settings&section=analytics&view=overview" class="px-3 py-1.5 text-xs font-bold text-zinc-600 bg-zinc-100 hover:bg-zinc-200 rounded-xl transition">Tutup Detail</a>
                    </div>
                  </div>

                  <?php if (empty($topReferrers)): ?>
                    <div class="py-16 text-center text-xs text-zinc-400">Belum ada rujukan trafik pada filter ini.</div>
                  <?php else: ?>
                    <div class="overflow-x-auto">
                      <table class="w-full text-left border-collapse">
                        <thead>
                          <tr class="border-b border-zinc-200 text-[11px] font-black uppercase tracking-wider text-zinc-400 bg-zinc-50/60">
                            <th class="py-3 px-3">No</th>
                            <th class="py-3 px-3">Sumber Rujukan (Referrer / Platform)</th>
                            <th class="py-3 px-3">Jumlah Kunjungan</th>
                            <th class="py-3 px-3">Kontribusi Persentase</th>
                            <th class="py-3 px-3 w-48">Grafik Volume</th>
                          </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 text-xs">
                          <?php
                            $maxR = !empty($topReferrers[0]['ref_count']) ? (int)$topReferrers[0]['ref_count'] : 1;
                            foreach ($topReferrers as $rIdx => $r):
                              $rName = $r['source_name'] ?: 'Langsung / Direct';
                              $rCount = (int)$r['ref_count'];
                              $rPct = $totalVisitsCount > 0 ? round(($rCount / $totalVisitsCount) * 100, 1) : 0;
                              $rBarW = max(4, round(($rCount / $maxR) * 100));
                          ?>
                            <tr class="hover:bg-zinc-50/80 transition">
                              <td class="py-3 px-3 text-zinc-400 font-mono font-bold"><?= $rIdx + 1 ?></td>
                              <td class="py-3 px-3 font-bold text-zinc-900 flex items-center gap-2">
                                <svg class="w-4 h-4 text-blue-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                <span><?= htmlspecialchars($rName) ?></span>
                              </td>
                              <td class="py-3 px-3 font-black text-zinc-900"><?= number_format($rCount) ?> kunjungan</td>
                              <td class="py-3 px-3 font-bold text-zinc-600"><?= $rPct ?>%</td>
                              <td class="py-3 px-3">
                                <div class="w-full bg-zinc-100 h-2 rounded-full overflow-hidden">
                                  <div class="bg-blue-600 h-full rounded-full" style="width: <?= $rBarW ?>%;"></div>
                                </div>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>

                <?php elseif ($analyticsView === 'pages'): ?>
                <!-- ============================================================== -->
                <!-- SUBPAGE: DETAIL TAUTAN & ARTIKEL TERPOPULER (PAGES) -->
                <!-- ============================================================== -->
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-7 space-y-6">
                  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-zinc-100">
                    <div>
                      <div class="flex items-center gap-2 mb-1">
                        <a href="?tab=settings&section=analytics&view=overview&country=<?= urlencode($filterCountry) ?>&time=<?= urlencode($filterTime) ?>" class="inline-flex items-center gap-1 text-xs font-bold text-zinc-500 hover:text-zinc-900 bg-zinc-100 hover:bg-zinc-200 px-2.5 py-1 rounded-lg transition">
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                          <span>Kembali ke Ringkasan Analisis</span>
                        </a>
                      </div>
                      <h3 class="font-extrabold text-lg text-zinc-900 tracking-tight flex items-center gap-2">
                        <span>Detail Tautan & Artikel Terpopuler</span>
                        <?php if (!empty($filterCountry) && $filterCountry !== 'all'): ?>
                          <span class="text-xs font-bold bg-red-50 text-red-700 border border-red-200 px-2 py-0.5 rounded-full">Khusus: <?= htmlspecialchars($activeCountryName) ?></span>
                        <?php else: ?>
                          <span class="text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 px-2 py-0.5 rounded-full"><?= count($topPages) ?> Tautan Terdata</span>
                        <?php endif; ?>
                      </h3>
                      <p class="text-xs text-zinc-500 mt-0.5">Daftar semua tautan dan artikel yang paling banyak diakses oleh pembaca berserta jumlah tayangan halaman.</p>
                    </div>

                    <div class="flex items-center gap-2">
                      <a href="?tab=settings&section=analytics&view=overview" class="px-3 py-1.5 text-xs font-bold text-zinc-600 bg-zinc-100 hover:bg-zinc-200 rounded-xl transition">Tutup Detail</a>
                    </div>
                  </div>

                  <?php if (empty($topPages)): ?>
                    <div class="py-16 text-center text-xs text-zinc-400">Belum ada rekaman artikel/tautan pada filter ini.</div>
                  <?php else: ?>
                    <div class="overflow-x-auto">
                      <table class="w-full text-left border-collapse">
                        <thead>
                          <tr class="border-b border-zinc-200 text-[11px] font-black uppercase tracking-wider text-zinc-400 bg-zinc-50/60">
                            <th class="py-3 px-3">No</th>
                            <th class="py-3 px-3">Judul Artikel & Path Tautan</th>
                            <th class="py-3 px-3">Total Views</th>
                            <th class="py-3 px-3">Persentase</th>
                            <th class="py-3 px-3 w-40">Volume</th>
                            <th class="py-3 px-3 text-right">Buka Halaman</th>
                          </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 text-xs">
                          <?php
                            $maxP = !empty($topPages[0]['page_count']) ? (int)$topPages[0]['page_count'] : 1;
                            foreach ($topPages as $pIdx => $p):
                              $pTitle = $p['article_title'] ?: ($p['page_path'] === '/' ? 'Beranda Utama (Homepage)' : $p['page_path']);
                              $pPath = $p['page_path'] ?: '/';
                              $pCount = (int)$p['page_count'];
                              $pPct = $totalVisitsCount > 0 ? round(($pCount / $totalVisitsCount) * 100, 1) : 0;
                              $pBarW = max(4, round(($pCount / $maxP) * 100));
                          ?>
                            <tr class="hover:bg-zinc-50/80 transition">
                              <td class="py-3 px-3 text-zinc-400 font-mono font-bold"><?= $pIdx + 1 ?></td>
                              <td class="py-3 px-3 max-w-md">
                                <a href="<?= htmlspecialchars($pPath) ?>" target="_blank" class="font-bold text-zinc-900 hover:text-[#CC0000] hover:underline line-clamp-1" title="<?= htmlspecialchars($pTitle) ?>">
                                  <?= htmlspecialchars($pTitle) ?>
                                </a>
                                <div class="text-[10px] text-zinc-400 font-mono mt-0.5 truncate"><?= htmlspecialchars($pPath) ?></div>
                              </td>
                              <td class="py-3 px-3 font-black text-zinc-900"><?= number_format($pCount) ?> views</td>
                              <td class="py-3 px-3 font-bold text-zinc-600"><?= $pPct ?>%</td>
                              <td class="py-3 px-3">
                                <div class="w-full bg-zinc-100 h-2 rounded-full overflow-hidden">
                                  <div class="bg-emerald-500 h-full rounded-full" style="width: <?= $pBarW ?>%;"></div>
                                </div>
                              </td>
                              <td class="py-3 px-3 text-right">
                                <a href="<?= htmlspecialchars($pPath) ?>" target="_blank" class="inline-flex items-center gap-1 text-[11px] font-bold text-zinc-600 hover:text-zinc-900 bg-zinc-100 hover:bg-zinc-200 px-2.5 py-1 rounded-lg transition">
                                  <span>Buka Tautan</span>
                                  <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                </a>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>

                <?php elseif ($analyticsView === 'logs'): ?>
                <!-- ============================================================== -->
                <!-- SUBPAGE: DETAIL RIWAYAT LOG KUNJUNGAN REALTIME (LOGS) -->
                <!-- ============================================================== -->
                <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-7 space-y-6">
                  <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-zinc-100">
                    <div>
                      <div class="flex items-center gap-2 mb-1">
                        <a href="?tab=settings&section=analytics&view=overview&country=<?= urlencode($filterCountry) ?>&time=<?= urlencode($filterTime) ?>" class="inline-flex items-center gap-1 text-xs font-bold text-zinc-500 hover:text-zinc-900 bg-zinc-100 hover:bg-zinc-200 px-2.5 py-1 rounded-lg transition">
                          <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                          <span>Kembali ke Ringkasan Analisis</span>
                        </a>
                      </div>
                      <h3 class="font-extrabold text-lg text-zinc-900 tracking-tight flex items-center gap-2">
                        <span>Riwayat Log Kunjungan Detail (Realtime Telemetry)</span>
                        <span class="text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 px-2 py-0.5 rounded-full"><?= count($recentVisits) ?> Log Tercatat</span>
                      </h3>
                      <p class="text-xs text-zinc-500 mt-0.5">Semua entri akses pembaca terlacak secara kronologis, lengkap dengan artikel yang diklik, rujukan, IP, dan perangkat.</p>
                    </div>

                    <div class="flex items-center gap-2">
                      <a href="?tab=settings&section=analytics&view=overview" class="px-3 py-1.5 text-xs font-bold text-zinc-600 bg-zinc-100 hover:bg-zinc-200 rounded-xl transition">Tutup Detail</a>
                    </div>
                  </div>

                  <?php if (empty($recentVisits)): ?>
                    <div class="py-16 text-center text-xs text-zinc-400">Belum ada kunjungan pada filter ini.</div>
                  <?php else: ?>
                    <div class="overflow-x-auto">
                      <table class="w-full text-left border-collapse">
                        <thead>
                          <tr class="border-b border-zinc-200 text-[11px] font-black uppercase tracking-wider text-zinc-400 bg-zinc-50/60">
                            <th class="py-3 px-3">Waktu</th>
                            <th class="py-3 px-3">Negara</th>
                            <th class="py-3 px-3">Halaman / Artikel yang Diklik</th>
                            <th class="py-3 px-3">Perujuk (Referrer)</th>
                            <th class="py-3 px-3">Perangkat</th>
                            <th class="py-3 px-3">Alamat IP</th>
                          </tr>
                        </thead>
                        <tbody class="divide-y divide-zinc-100 text-xs">
                          <?php foreach ($recentVisits as $rv): ?>
                            <tr class="hover:bg-zinc-50/80 transition">
                              <td class="py-3 px-3 text-[11px] text-zinc-500 font-mono whitespace-nowrap">
                                <span class="font-bold text-zinc-800"><?= date('H:i:s', strtotime($rv['created_at'])) ?></span><br>
                                <span class="text-[10px] text-zinc-400"><?= date('d/m/Y', strtotime($rv['created_at'])) ?></span>
                              </td>
                              <td class="py-3 px-3 whitespace-nowrap">
                                <span class="inline-flex items-center gap-1.5">
                                  <a href="?tab=settings&section=analytics&view=logs&country=<?= urlencode($rv['country_code']) ?>&time=<?= urlencode($filterTime) ?>" class="w-6 text-center font-mono text-[10px] font-black bg-zinc-100 hover:bg-[#CC0000] hover:text-white transition text-zinc-700 py-0.5 rounded uppercase" title="Filter negara ini"><?= htmlspecialchars($rv['country_code'] ?: '??') ?></a>
                                  <span class="font-bold text-zinc-800"><?= htmlspecialchars($rv['country_name'] ?: 'Unknown') ?></span>
                                </span>
                              </td>
                              <td class="py-3 px-3 max-w-sm">
                                <a href="<?= htmlspecialchars($rv['page_path'] ?: '/') ?>" target="_blank" class="font-bold text-zinc-900 hover:text-[#CC0000] hover:underline line-clamp-1" title="<?= htmlspecialchars($rv['article_title'] ?: $rv['page_path']) ?>">
                                  <?= htmlspecialchars($rv['article_title'] ?: $rv['page_path']) ?>
                                </a>
                                <div class="text-[10px] text-zinc-400 font-mono truncate"><?= htmlspecialchars($rv['page_path'] ?: '/') ?></div>
                              </td>
                              <td class="py-3 px-3 text-zinc-500 text-[11px] max-w-xs truncate">
                                <?php if (!empty($rv['referrer']) && !str_contains($rv['referrer'], 'goodnewsnusantara') && !str_contains($rv['referrer'], 'gnn.web.id')): ?>
                                  <span class="text-blue-600 font-medium" title="<?= htmlspecialchars($rv['referrer']) ?>"><?= htmlspecialchars(parse_url($rv['referrer'], PHP_URL_HOST) ?: $rv['referrer']) ?></span>
                                <?php else: ?>
                                  <span class="text-zinc-400">Direct / Internal</span>
                                <?php endif; ?>
                              </td>
                              <td class="py-3 px-3 capitalize text-zinc-600 font-medium whitespace-nowrap">
                                <?= htmlspecialchars($rv['device'] ?: 'desktop') ?>
                              </td>
                              <td class="py-3 px-3 font-mono text-zinc-500 text-[11px] whitespace-nowrap">
                                <?= htmlspecialchars(substr($rv['ip_address'], 0, 8) . '***') ?>
                              </td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>

                <?php endif; ?>

              <?php elseif ($settingSection === 'database'): ?>
                <!-- ============================================================== -->
                <!-- SUB-MENU 2: BASIS DATA (BACKUP & RESTORE) -->
                <!-- ============================================================== -->
                <div class="space-y-6">
                  
                  <!-- SECTION 1: CADANGAN DATA (BACKUP) -->
                  <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-8">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 mb-5 border-b border-zinc-100">
                      <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 border border-emerald-100">
                          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                        </div>
                        <div>
                          <h2 class="font-extrabold text-lg text-zinc-900 tracking-tight">Cadangkan Data (Backup)</h2>
                          <p class="text-xs text-zinc-500">Ekspor seluruh artikel, gents (postingan, balasan, repost), pengguna &amp; verifikasi, circle, pesan, dan insight statistik ke berkas aman JSON.</p>
                        </div>
                      </div>
                      <a href="/api/settings.php?action=backup&format=json" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-full shadow-xs transition flex items-center justify-center gap-2 shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>Unduh Cadangan (.JSON)</span>
                      </a>
                    </div>

                    <!-- Backup Stats Summary -->
                    <?php
                      $cntArticles = (int)$db->query("SELECT COUNT(*) FROM articles")->fetchColumn();
                      $cntGallery = (int)$db->query("SELECT COUNT(*) FROM gallery")->fetchColumn();
                      $cntVideos = (int)$db->query("SELECT COUNT(*) FROM videos")->fetchColumn();
                      $cntUsers = (int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn();
                      $cntFeeds = 0; $cntCircles = 0; $cntMessages = 0; $cntVisits = 0;
                      try { $cntFeeds = (int)$db->query("SELECT COUNT(*) FROM feeds")->fetchColumn(); } catch (Exception $e) {}
                      try { $cntCircles = (int)$db->query("SELECT COUNT(*) FROM circles")->fetchColumn(); } catch (Exception $e) {}
                      try {
                          $cntMessages = (int)$db->query("SELECT COUNT(*) FROM direct_messages")->fetchColumn();
                          $chkOldMsg = $db->query("SHOW TABLES LIKE 'messages'")->fetchColumn();
                          if ($chkOldMsg && (int)$db->query("SELECT COUNT(*) FROM messages")->fetchColumn() === 0) {
                              $db->exec("DROP TABLE IF EXISTS messages");
                          }
                      } catch (Exception $e) {}
                      try { $cntVisits = (int)$db->query("SELECT COUNT(*) FROM visits")->fetchColumn(); } catch (Exception $e) {}
                    ?>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
                      <div class="p-3 bg-zinc-50 rounded-xl border border-zinc-100">
                        <div class="text-xs text-zinc-400 font-bold uppercase">Artikel</div>
                        <div class="text-base font-extrabold text-zinc-900 mt-0.5"><?= number_format($cntArticles) ?></div>
                      </div>
                      <div class="p-3 bg-zinc-50 rounded-xl border border-zinc-100">
                        <div class="text-xs text-zinc-400 font-bold uppercase">Gents &amp; Balasan</div>
                        <div class="text-base font-extrabold text-zinc-900 mt-0.5"><?= number_format($cntFeeds) ?></div>
                      </div>
                      <div class="p-3 bg-zinc-50 rounded-xl border border-zinc-100">
                        <div class="text-xs text-zinc-400 font-bold uppercase">Pengguna &amp; Verif</div>
                        <div class="text-base font-extrabold text-zinc-900 mt-0.5"><?= number_format($cntUsers) ?></div>
                      </div>
                      <div class="p-3 bg-zinc-50 rounded-xl border border-zinc-100">
                        <div class="text-xs text-zinc-400 font-bold uppercase">Insight / Visits</div>
                        <div class="text-base font-extrabold text-zinc-900 mt-0.5"><?= number_format($cntVisits) ?></div>
                      </div>
                      <div class="p-3 bg-zinc-50 rounded-xl border border-zinc-100">
                        <div class="text-xs text-zinc-400 font-bold uppercase">Circle</div>
                        <div class="text-base font-extrabold text-zinc-900 mt-0.5"><?= number_format($cntCircles) ?></div>
                      </div>
                      <div class="p-3 bg-zinc-50 rounded-xl border border-zinc-100">
                        <div class="text-xs text-zinc-400 font-bold uppercase">Pesan (DM)</div>
                        <div class="text-base font-extrabold text-zinc-900 mt-0.5"><?= number_format($cntMessages) ?></div>
                      </div>
                      <div class="p-3 bg-zinc-50 rounded-xl border border-zinc-100">
                        <div class="text-xs text-zinc-400 font-bold uppercase">Galeri Foto</div>
                        <div class="text-base font-extrabold text-zinc-900 mt-0.5"><?= number_format($cntGallery) ?></div>
                      </div>
                      <div class="p-3 bg-zinc-50 rounded-xl border border-zinc-100">
                        <div class="text-xs text-zinc-400 font-bold uppercase">Video</div>
                        <div class="text-base font-extrabold text-zinc-900 mt-0.5"><?= number_format($cntVideos) ?></div>
                      </div>
                    </div>
                  </div>

                  <!-- SECTION 2: PEMULIHAN DATA (RESTORE) -->
                  <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-8">
                    <div class="flex items-center gap-3 pb-4 mb-5 border-b border-zinc-100">
                      <div class="w-10 h-10 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0 border border-blue-100">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                      </div>
                      <div>
                        <h2 class="font-extrabold text-lg text-zinc-900 tracking-tight">Pulihkan Data (Restore)</h2>
                        <p class="text-xs text-zinc-500">Unggah berkas cadangan JSON yang pernah Anda unduh sebelumnya untuk memulihkan database.</p>
                      </div>
                    </div>

                    <form method="POST" action="" enctype="multipart/form-data" class="space-y-4" onsubmit="return confirm('Apakah Anda yakin ingin memulihkan data? Pastikan file backup berasal dari sumber yang terpercaya.');">
                      <input type="hidden" name="action" value="restore_data">

                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase tracking-wider mb-1.5">Pilih Berkas Cadangan (.JSON) *</label>
                        <input type="file" name="backup_file" accept=".json,application/json" required class="w-full px-3.5 py-2.5 text-xs bg-zinc-50 border border-zinc-200 rounded-xl focus:bg-white focus:border-blue-600 outline-none file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer">
                      </div>

                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase tracking-wider mb-1.5">Metode Pemulihan</label>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                          <label class="p-3 border border-zinc-200 rounded-xl flex items-start gap-2.5 cursor-pointer hover:border-blue-300 transition">
                            <input type="radio" name="restore_mode" value="merge" checked class="mt-0.5 text-blue-600">
                            <div class="text-xs">
                              <span class="font-bold text-zinc-900 block">Gabungkan (Merge & Update)</span>
                              <span class="text-zinc-500 text-[11px]">Memperbarui data yang cocok dan menambahkan data baru tanpa menghapus data lain yang ada. (Aman)</span>
                            </div>
                          </label>
                          <label class="p-3 border border-red-200 bg-red-50/30 rounded-xl flex items-start gap-2.5 cursor-pointer hover:border-red-300 transition">
                            <input type="radio" name="restore_mode" value="replace" class="mt-0.5 text-red-600">
                            <div class="text-xs">
                              <span class="font-bold text-red-700 block">Ganti Total (Replace All)</span>
                              <span class="text-zinc-500 text-[11px]">Mengosongkan database saat ini dan menggantinya seluruhnya dengan data cadangan. (Hati-hati)</span>
                            </div>
                          </label>
                        </div>
                      </div>

                      <div class="pt-3 flex justify-end">
                        <button type="submit" class="px-6 py-2.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-full shadow-xs transition uppercase tracking-wider">
                          Mulai Pemulihan Data
                        </button>
                      </div>
                    </form>
                  </div>

                </div>

              <?php endif; ?>

            </div>
          <?php elseif ($tab === 'profile'): ?>
            <!-- ============================================================== -->
            <!-- TAB: EDIT PROFIL PENULIS (HALAMAN PENUH / FULL PAGE VIEW) -->
            <!-- ============================================================== -->
            <?php
              // Ambil data profil penulis dari user saat ini
              $authorProfUser = null;
              try {
                  $stAU = $db->prepare("SELECT * FROM users WHERE id = ?");
                  $stAU->execute([$currentUser['id']]);
                  $authorProfUser = $stAU->fetch();
              } catch (Exception $e) {}

              $allProvincesList = [
                'DKI Jakarta', 'Jawa Barat', 'Jawa Tengah', 'DI Yogyakarta', 'Jawa Timur', 'Banten',
                'Bali', 'Nusa Tenggara Barat', 'Nusa Tenggara Timur', 'Aceh', 'Sumatera Utara',
                'Sumatera Barat', 'Riau', 'Kepulauan Riau', 'Jambi', 'Sumatera Selatan',
                'Kepulauan Bangka Belitung', 'Bengkulu', 'Lampung', 'Kalimantan Barat',
                'Kalimantan Tengah', 'Kalimantan Selatan', 'Kalimantan Timur', 'Kalimantan Utara',
                'Sulawesi Utara', 'Gorontalo', 'Sulawesi Tengah', 'Sulawesi Barat',
                'Sulawesi Selatan', 'Sulawesi Tenggara', 'Maluku', 'Maluku Utara',
                'Papua', 'Papua Barat', 'Papua Tengah', 'Papua Pegunungan', 'Papua Selatan', 'Papua Barat Daya'
              ];
            ?>
            <div class="max-w-4xl space-y-6">
              
              <!-- Profile Header Card -->
              <div class="bg-white rounded-2xl sm:rounded-3xl border border-zinc-200/80 shadow-xs p-5 sm:p-8">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 mb-6 border-b border-zinc-100">
                  <div class="flex items-center gap-3">
                    <div class="w-12 h-12 rounded-2xl bg-red-50 text-[#CC0000] flex items-center justify-center font-black border border-red-100 shadow-2xs">
                      <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                    </div>
                    <div>
                      <h2 class="font-extrabold text-lg sm:text-xl text-zinc-900 tracking-tight">Edit Profil Penulis Pers</h2>
                      <p class="text-xs text-zinc-500 mt-0.5">Lengkapi identitas akun, data pribadi, domisili, biografi, serta sosial media Anda.</p>
                    </div>
                  </div>
                  
                  <?php if (!empty($authorProfUser['username'])): ?>
                    <a href="/penulis/<?= urlencode($authorProfUser['username']) ?>" target="_blank" class="px-4 py-2 bg-zinc-100 hover:bg-zinc-200 text-zinc-700 font-bold text-xs rounded-xl transition flex items-center justify-center gap-2 border border-zinc-200 shadow-2xs self-start sm:self-auto">
                      <span>Lihat Halaman Publik (/u/<?= htmlspecialchars($authorProfUser['username']) ?>)</span>
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    </a>
                  <?php endif; ?>
                </div>

                <form method="POST" action="" class="space-y-8">
                  <input type="hidden" name="action" value="update_author_profile">
                  <input type="hidden" name="avatar" id="profAvatarInput" value="<?= htmlspecialchars($authorProfUser['avatar'] ?? '') ?>">
                  <input type="hidden" name="cover_image" id="profCoverInput" value="<?= htmlspecialchars($authorProfUser['cover_image'] ?? '') ?>">

                  <!-- SEKSI 1: INFORMASI AKUN & KARTU PUBLIK -->
                  <div class="space-y-4">
                    <div class="flex items-center gap-2.5 pb-2.5 border-b border-zinc-100">
                      <span class="w-6 h-6 rounded-full bg-red-100 text-[#CC0000] font-black text-xs flex items-center justify-center">1</span>
                      <h3 class="text-xs font-extrabold uppercase tracking-wider text-zinc-800">Informasi Akun &amp; Foto Profil</h3>
                    </div>

                    <!-- Avatar & Cover Upload Preview -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                      <!-- Avatar Upload -->
                      <div class="p-4 bg-zinc-50/80 rounded-2xl border border-zinc-200/80 text-center">
                        <label class="block text-xs font-extrabold uppercase text-zinc-700 mb-2.5">Foto Profil (Avatar)</label>
                        <div class="w-20 h-20 rounded-full mx-auto overflow-hidden bg-white border-2 border-zinc-200 shadow-xs mb-3 flex items-center justify-center">
                          <img id="profAvatarPreview" src="<?= htmlspecialchars($authorProfUser['avatar'] ?: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80') ?>" class="w-full h-full object-cover">
                        </div>
                        <input type="file" id="profAvatarFile" accept="image/*" class="hidden" onchange="handleProfileImageUpload(this, 'profAvatarInput', 'profAvatarPreview')">
                        <button type="button" onclick="document.getElementById('profAvatarFile').click()" class="px-4 py-2 bg-white hover:bg-zinc-100 border border-zinc-200 rounded-xl text-xs font-bold text-zinc-700 shadow-2xs transition">Ubah Foto Profil</button>
                      </div>

                      <!-- Cover Upload -->
                      <div class="p-4 bg-zinc-50/80 rounded-2xl border border-zinc-200/80 text-center">
                        <label class="block text-xs font-extrabold uppercase text-zinc-700 mb-2.5">Foto Sampul (Cover Banner)</label>
                        <div class="w-full h-20 rounded-xl overflow-hidden bg-white border-2 border-zinc-200 shadow-xs mb-3 flex items-center justify-center">
                          <img id="profCoverPreview" src="<?= htmlspecialchars($authorProfUser['cover_image'] ?: 'https://images.unsplash.com/photo-1513624954087-ca7109c0f710?auto=format&fit=crop&w=600&q=80') ?>" class="w-full h-full object-cover">
                        </div>
                        <input type="file" id="profCoverFile" accept="image/*" class="hidden" onchange="handleProfileImageUpload(this, 'profCoverInput', 'profCoverPreview')">
                        <button type="button" onclick="document.getElementById('profCoverFile').click()" class="px-4 py-2 bg-white hover:bg-zinc-100 border border-zinc-200 rounded-xl text-xs font-bold text-zinc-700 shadow-2xs transition">Ubah Foto Sampul</button>
                      </div>
                    </div>

                    <!-- Name, Username, Email -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Nama Lengkap Penulis <span class="text-[#CC0000]">*</span></label>
                        <input type="text" name="name" required value="<?= htmlspecialchars($authorProfUser['name'] ?? '') ?>" placeholder="Nama lengkap penulis" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none font-bold">
                      </div>

                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Username Publik (/u/...) <span class="text-[#CC0000]">*</span></label>
                        <div class="flex items-center border border-zinc-200 rounded-xl overflow-hidden focus-within:border-[#CC0000] bg-white">
                          <span class="px-3 py-2.5 bg-zinc-100 text-zinc-500 font-mono text-xs">/u/</span>
                          <input type="text" name="username" required value="<?= htmlspecialchars($authorProfUser['username'] ?? '') ?>" placeholder="username_unik" class="w-full px-2.5 py-2.5 text-xs outline-none font-mono font-bold">
                        </div>
                      </div>

                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Email Akun <span class="text-[#CC0000]">*</span></label>
                        <input type="email" name="email" required value="<?= htmlspecialchars($authorProfUser['email'] ?? '') ?>" placeholder="nama@email.com" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                      </div>
                    </div>
                  </div>

                  <!-- SEKSI 2: DATA PRIBADI & KONTAK -->
                  <div class="space-y-4">
                    <div class="flex items-center gap-2.5 pb-2.5 border-b border-zinc-100">
                      <span class="w-6 h-6 rounded-full bg-red-100 text-[#CC0000] font-black text-xs flex items-center justify-center">2</span>
                      <h3 class="text-xs font-extrabold uppercase tracking-wider text-zinc-800">Data Pribadi &amp; Kontak</h3>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Nomor WhatsApp Aktif <span class="text-[#CC0000]">*</span></label>
                        <div class="flex items-center border border-zinc-200 rounded-xl overflow-hidden focus-within:border-[#CC0000] bg-white">
                          <span class="px-3 py-2.5 bg-zinc-100 text-zinc-500 text-xs font-bold">WA</span>
                          <input type="tel" name="whatsapp" required value="<?= htmlspecialchars($authorProfUser['whatsapp'] ?? '') ?>" placeholder="08xxxxxxxxxx" class="w-full px-2.5 py-2.5 text-xs outline-none font-semibold">
                        </div>
                        <p class="text-[10px] text-zinc-400 mt-1">Digunakan untuk koordinasi dan konfirmasi karya.</p>
                      </div>

                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Jenis Kelamin <span class="text-[#CC0000]">*</span></label>
                        <select name="gender" class="w-full px-3 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none bg-white font-semibold cursor-pointer">
                          <option value="Laki-laki" <?= (($authorProfUser['gender'] ?? 'Laki-laki') === 'Laki-laki') ? 'selected' : '' ?>>Laki-laki</option>
                          <option value="Perempuan" <?= (($authorProfUser['gender'] ?? '') === 'Perempuan') ? 'selected' : '' ?>>Perempuan</option>
                        </select>
                      </div>

                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Tanggal Lahir <span class="text-[#CC0000]">*</span></label>
                        <input type="date" name="birth_date" value="<?= htmlspecialchars($authorProfUser['birth_date'] ?? '') ?>" class="w-full px-3 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none font-semibold bg-white">
                      </div>
                    </div>
                  </div>

                  <!-- SEKSI 3: DOMISILI / TEMPAT TINGGAL -->
                  <div class="space-y-4">
                    <div class="flex items-center gap-2.5 pb-2.5 border-b border-zinc-100">
                      <span class="w-6 h-6 rounded-full bg-red-100 text-[#CC0000] font-black text-xs flex items-center justify-center">3</span>
                      <h3 class="text-xs font-extrabold uppercase tracking-wider text-zinc-800">Domisili (Tempat Tinggal)</h3>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Negara <span class="text-[#CC0000]">*</span></label>
                        <select name="country" class="w-full px-3 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none bg-white font-semibold cursor-pointer">
                          <?php
                            $selectedCountry = $authorProfUser['country'] ?? 'Indonesia';
                            $countries = ['Indonesia', 'Malaysia', 'Singapura', 'Brunei Darussalam', 'Lainnya'];
                            foreach ($countries as $c):
                          ?>
                            <option value="<?= $c ?>" <?= ($selectedCountry === $c) ? 'selected' : '' ?>><?= $c ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>

                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Provinsi <span class="text-[#CC0000]">*</span></label>
                        <select name="province" class="w-full px-3 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none bg-white font-semibold cursor-pointer">
                          <option value="">Pilih Provinsi</option>
                          <?php
                            $curProv = $authorProfUser['province'] ?? '';
                            foreach ($allProvincesList as $p):
                          ?>
                            <option value="<?= htmlspecialchars($p) ?>" <?= ($curProv === $p) ? 'selected' : '' ?>><?= htmlspecialchars($p) ?></option>
                          <?php endforeach; ?>
                        </select>
                      </div>

                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Kabupaten / Kota <span class="text-[#CC0000]">*</span></label>
                        <input type="text" name="city" value="<?= htmlspecialchars($authorProfUser['city'] ?? '') ?>" placeholder="Contoh: Surabaya, Bandung, Jakarta Selatan" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none font-semibold">
                      </div>
                    </div>

                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Detail Alamat Lengkap <span class="text-[#CC0000]">*</span></label>
                      <textarea name="address" rows="3" placeholder="Nama Jalan, Gedung, RT/RW, Nomor Rumah, Kelurahan, Kecamatan" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none leading-relaxed"><?= htmlspecialchars($authorProfUser['address'] ?? '') ?></textarea>
                    </div>
                  </div>

                  <!-- SEKSI 4: BIOGRAFI & JEJARING SOSIAL -->
                  <div class="space-y-4">
                    <div class="flex items-center gap-2.5 pb-2.5 border-b border-zinc-100">
                      <span class="w-6 h-6 rounded-full bg-red-100 text-[#CC0000] font-black text-xs flex items-center justify-center">4</span>
                      <h3 class="text-xs font-extrabold uppercase tracking-wider text-zinc-800">Biografi &amp; Media Sosial</h3>
                    </div>

                    <!-- Bio -->
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Slogan / Kutipan Bio Singkat</label>
                      <input type="text" name="bio" value="<?= htmlspecialchars($authorProfUser['bio'] ?? '') ?>" placeholder="contoh: Ikhtiar, Sabar dan Tawakal" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
                    </div>

                    <!-- About -->
                    <div>
                      <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Tentang Penulis (Biografi Lengkap)</label>
                      <textarea name="about" rows="4" placeholder="Ceritakan latar belakang, ketertarikan menulis, riwayat karya, dll." class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none leading-relaxed"><?= htmlspecialchars($authorProfUser['about'] ?? '') ?></textarea>
                    </div>

                    <!-- Social Links -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">Instagram</label>
                        <div class="flex items-center border border-zinc-200 rounded-xl overflow-hidden focus-within:border-[#CC0000] bg-white">
                          <span class="px-3 py-2 bg-zinc-100 text-zinc-500 text-xs">@</span>
                          <input type="text" name="instagram" value="<?= htmlspecialchars($authorProfUser['instagram'] ?? '') ?>" placeholder="username_instagram" class="w-full px-2.5 py-2 text-xs outline-none">
                        </div>
                      </div>

                      <div>
                        <label class="block text-xs font-bold text-zinc-700 uppercase mb-1.5">X / Twitter</label>
                        <div class="flex items-center border border-zinc-200 rounded-xl overflow-hidden focus-within:border-[#CC0000] bg-white">
                          <span class="px-3 py-2 bg-zinc-100 text-zinc-500 text-xs">@</span>
                          <input type="text" name="twitter" value="<?= htmlspecialchars($authorProfUser['twitter'] ?? '') ?>" placeholder="username_x" class="w-full px-2.5 py-2 text-xs outline-none">
                        </div>
                      </div>
                    </div>
                  </div>

                  <div class="pt-4 flex items-center justify-end gap-3 border-t border-zinc-100">
                    <a href="?tab=articles" class="px-5 py-2.5 text-xs font-bold text-zinc-600 bg-zinc-100 hover:bg-zinc-200 rounded-xl transition">Batal</a>
                    <button type="submit" class="px-6 py-2.5 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-xs transition uppercase tracking-wider cursor-pointer">Simpan Profil Penulis</button>
                  </div>
                </form>
              </div>

            </div>
          <?php endif; ?>

        </main>
      </div>
    </div>

    <?php if (!empty($isProfileIncomplete)): ?>
    <?php $isGentsHost = stripos($_SERVER['HTTP_HOST'] ?? '', 'gents') !== false; ?>
    <!-- HALAMAN KHUSUS WAJIB LENGKAPI DATA PENDAFTARAN -->
    <div id="modalCompleteProfile" class="fixed inset-0 bg-zinc-50 z-[100] overflow-y-auto py-8 px-4 flex justify-center items-start sm:items-center">
      <div class="bg-white rounded-3xl max-w-xl w-full p-6 sm:p-8 shadow-sm border border-zinc-200 relative my-auto">
        <div class="text-center pb-4 mb-5 border-b border-zinc-100">
          <div class="w-14 h-14 bg-red-50 text-[#CC0000] rounded-2xl flex items-center justify-center mx-auto mb-3 shadow-2xs border border-red-100">
            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
          </div>
          <h3 class="font-extrabold text-xl text-zinc-900 tracking-tight">Lengkapi Data Pendaftaran</h3>
          <p class="text-xs text-zinc-500 mt-1.5 leading-relaxed">Akun Google Anda berhasil terhubung. Mohon lengkapi data profil &amp; identitas kepenulisan Anda sebelum mulai berkarya di <?= $isGentsHost ? 'gents' : 'Good News Nusantara' ?>.</p>
        </div>

        <form method="POST" action="" class="space-y-3.5">
          <input type="hidden" name="action" value="complete_google_profile">

          <div>
            <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Nama Lengkap Penulis *</label>
            <input type="text" name="name" required value="<?= htmlspecialchars($userRecord['name'] ?? $currentUser['name']) ?>" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none font-bold">
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Username</label>
              <input type="text" value="<?= htmlspecialchars($userRecord['username'] ?? $currentUser['username']) ?>" readonly class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl bg-zinc-100 text-zinc-500 outline-none font-mono">
            </div>
            <div>
              <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Email</label>
              <input type="email" value="<?= htmlspecialchars($userRecord['email'] ?? $currentUser['email']) ?>" readonly class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl bg-zinc-100 text-zinc-500 outline-none truncate">
            </div>
          </div>

          <div>
            <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Nomor WhatsApp Aktif *</label>
            <input type="tel" name="whatsapp" required value="<?= htmlspecialchars($userRecord['whatsapp'] ?? '') ?>" placeholder="08xxxxxxxxxx" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
            <p class="text-[10px] text-zinc-400 mt-0.5">Digunakan tim redaksi untuk konfirmasi penerbitan dan informasi karya.</p>
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Jenis Kelamin *</label>
              <select name="gender" class="w-full px-3 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none bg-white cursor-pointer font-bold">
                <option value="Laki-laki" <?= ($userRecord['gender'] ?? '') === 'Laki-laki' ? 'selected' : '' ?>>Laki-laki</option>
                <option value="Perempuan" <?= ($userRecord['gender'] ?? '') === 'Perempuan' ? 'selected' : '' ?>>Perempuan</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Tanggal Lahir *</label>
              <input type="date" name="birth_date" required value="<?= htmlspecialchars($userRecord['birth_date'] ?? '') ?>" class="w-full px-3 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
            </div>
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Provinsi *</label>
              <input type="text" name="province" required value="<?= htmlspecialchars($userRecord['province'] ?? '') ?>" placeholder="Contoh: Jawa Timur" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
            </div>
            <div>
              <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Kota / Kabupaten *</label>
              <input type="text" name="city" required value="<?= htmlspecialchars($userRecord['city'] ?? '') ?>" placeholder="Contoh: Surabaya" class="w-full px-3.5 py-2.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
            </div>
          </div>

          <div>
            <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Alamat Lengkap Domisili *</label>
            <textarea name="address" required rows="2" placeholder="Nama jalan, nomor rumah, RT/RW, kelurahan, kecamatan..." class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none"><?= htmlspecialchars($userRecord['address'] ?? '') ?></textarea>
          </div>

          <div class="pt-3">
            <button type="submit" class="w-full py-3 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-full shadow-md transition uppercase tracking-wider cursor-pointer">
              Simpan &amp; Lanjutkan ke Studio
            </button>
          </div>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <?php
      // Ambil data lengkap pengguna aktif untuk form Edit Profil Penulis
      $authorProfUser = null;
      if ($currentUser) {
          try {
              $stAU = $db->prepare("SELECT * FROM users WHERE id = ?");
              $stAU->execute([$currentUser['id']]);
              $authorProfUser = $stAU->fetch();
          } catch (Exception $e) {}
      }
    ?>
    <!-- MODAL EDIT PROFIL PENULIS (MODEL /u/username GNFI) -->
    <div id="modalAuthorProfile" class="fixed inset-0 bg-black/70 z-[90] flex items-center justify-center p-4 backdrop-blur-xs hidden overflow-y-auto">
      <div class="bg-white rounded-3xl max-w-xl w-full p-6 sm:p-8 shadow-2xl relative my-auto">
        <div class="flex items-center justify-between pb-4 mb-4 border-b border-zinc-100">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-2xl bg-red-50 text-[#CC0000] flex items-center justify-center font-black">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
            </div>
            <div>
              <h3 class="font-extrabold text-base text-zinc-900 tracking-tight">Edit Profil Penulis Publik</h3>
              <p class="text-xs text-zinc-500">Sesuaikan info kartu profil Anda di halaman publik <span class="font-mono text-[#CC0000]">/u/<?= htmlspecialchars($authorProfUser['username'] ?? '') ?></span></p>
            </div>
          </div>
          <button type="button" onclick="closeAuthorProfileModal()" class="w-8 h-8 rounded-full bg-zinc-100 hover:bg-zinc-200 text-zinc-500 flex items-center justify-center text-sm font-bold transition">✕</button>
        </div>

        <form method="POST" action="" class="space-y-4">
          <input type="hidden" name="action" value="update_author_profile">
          <input type="hidden" name="avatar" id="profAvatarInput" value="<?= htmlspecialchars($authorProfUser['avatar'] ?? '') ?>">
          <input type="hidden" name="cover_image" id="profCoverInput" value="<?= htmlspecialchars($authorProfUser['cover_image'] ?? '') ?>">

          <!-- Avatar & Cover Upload Preview -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <!-- Avatar Upload -->
            <div class="p-3 bg-zinc-50 rounded-2xl border border-zinc-200/80 text-center">
              <label class="block text-[11px] font-extrabold uppercase text-zinc-600 mb-2">Foto Profil (Avatar)</label>
              <div class="w-16 h-16 rounded-full mx-auto overflow-hidden bg-white border border-zinc-300 shadow-2xs mb-2 flex items-center justify-center">
                <img id="profAvatarPreview" src="<?= htmlspecialchars($authorProfUser['avatar'] ?: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80') ?>" class="w-full h-full object-cover">
              </div>
              <input type="file" id="profAvatarFile" accept="image/*" class="hidden" onchange="handleProfileImageUpload(this, 'profAvatarInput', 'profAvatarPreview')">
              <button type="button" onclick="document.getElementById('profAvatarFile').click()" class="px-3 py-1 bg-white hover:bg-zinc-100 border border-zinc-200 rounded-lg text-[11px] font-bold text-zinc-700 shadow-2xs transition">Ubah Foto</button>
            </div>

            <!-- Cover Upload -->
            <div class="p-3 bg-zinc-50 rounded-2xl border border-zinc-200/80 text-center">
              <label class="block text-[11px] font-extrabold uppercase text-zinc-600 mb-2">Foto Sampul (Cover)</label>
              <div class="w-full h-16 rounded-xl overflow-hidden bg-white border border-zinc-300 shadow-2xs mb-2 flex items-center justify-center">
                <img id="profCoverPreview" src="<?= htmlspecialchars($authorProfUser['cover_image'] ?: 'https://images.unsplash.com/photo-1513624954087-ca7109c0f710?auto=format&fit=crop&w=600&q=80') ?>" class="w-full h-full object-cover">
              </div>
              <input type="file" id="profCoverFile" accept="image/*" class="hidden" onchange="handleProfileImageUpload(this, 'profCoverInput', 'profCoverPreview')">
              <button type="button" onclick="document.getElementById('profCoverFile').click()" class="px-3 py-1 bg-white hover:bg-zinc-100 border border-zinc-200 rounded-lg text-[11px] font-bold text-zinc-700 shadow-2xs transition">Ubah Sampul</button>
            </div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Nama Tampilan *</label>
              <input type="text" name="name" required value="<?= htmlspecialchars($authorProfUser['name'] ?? '') ?>" class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none font-bold">
            </div>

            <div>
              <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Username Publik (/u/...) *</label>
              <div class="flex items-center border border-zinc-200 rounded-xl overflow-hidden focus-within:border-[#CC0000]">
                <span class="px-2.5 py-2 bg-zinc-100 text-zinc-500 font-mono text-xs">/u/</span>
                <input type="text" name="username" required value="<?= htmlspecialchars($authorProfUser['username'] ?? '') ?>" class="w-full px-2 py-2 text-xs outline-none font-mono font-bold">
              </div>
            </div>
          </div>

          <div>
            <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Slogan / Kutipan Bio Singkat</label>
            <input type="text" name="bio" value="<?= htmlspecialchars($authorProfUser['bio'] ?? '') ?>" placeholder="contoh: Ikhtiar, Sabar dan Tawakal" class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
          </div>

          <div>
            <label class="block text-xs font-bold text-zinc-700 uppercase mb-1">Tentang Penulis (Biografi Lengkap)</label>
            <textarea name="about" rows="3" placeholder="Ceritakan latar belakang, ketertarikan menulis, pengalaman, dll." class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none resize-none"><?= htmlspecialchars($authorProfUser['about'] ?? '') ?></textarea>
          </div>

          <!-- Social Links -->
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-[11px] font-bold text-zinc-700 uppercase mb-1">Instagram (@username)</label>
              <input type="text" name="instagram" value="<?= htmlspecialchars($authorProfUser['instagram'] ?? '') ?>" placeholder="@username" class="w-full px-3 py-1.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
            </div>

            <div>
              <label class="block text-[11px] font-bold text-zinc-700 uppercase mb-1">X / Twitter (@username)</label>
              <input type="text" name="twitter" value="<?= htmlspecialchars($authorProfUser['twitter'] ?? '') ?>" placeholder="@username" class="w-full px-3 py-1.5 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none">
            </div>
          </div>

          <div class="pt-3 flex items-center justify-end gap-2 border-t border-zinc-100">
            <button type="button" onclick="closeAuthorProfileModal()" class="px-4 py-2 text-xs font-bold text-zinc-600 bg-zinc-100 hover:bg-zinc-200 rounded-xl transition">Batal</button>
            <button type="submit" class="px-5 py-2 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-xs transition">Simpan Profil</button>
          </div>
        </form>
      </div>
    </div>

    <script>
      function openAuthorProfileModal() {
        const m = document.getElementById('modalAuthorProfile');
        if (m) m.classList.remove('hidden');
      }

      function closeAuthorProfileModal() {
        const m = document.getElementById('modalAuthorProfile');
        if (m) m.classList.add('hidden');
      }

      async function handleProfileImageUpload(inputEl, targetInputId, previewImgId) {
        if (!inputEl.files || !inputEl.files[0]) return;
        const file = inputEl.files[0];
        try {
          // Kompres otomatis via canvas agar ringan dan jernih
          const res = await compressImageToUnder60KB(file, 60);
          const compressedDataUrl = (res && typeof res === 'object' && res.dataUrl) ? res.dataUrl : (typeof res === 'string' ? res : '');
          if (compressedDataUrl) {
            document.getElementById(targetInputId).value = compressedDataUrl;
            document.getElementById(previewImgId).src = compressedDataUrl;
          }
        } catch (e) {
          alert('Gagal memproses gambar: ' + e);
        }
      }
    </script>

    <script>
      function openMobileSidebar() {
        const sidebar = document.getElementById('sidebar');
        const backdrop = document.getElementById('mobileSidebarBackdrop');
        if (sidebar) {
          sidebar.classList.remove('-translate-x-full');
          sidebar.classList.add('translate-x-0');
        }
        if (backdrop) {
          backdrop.classList.remove('hidden');
        }
      }

      function closeMobileSidebar() {
        const sidebar = document.getElementById('sidebar');
        const backdrop = document.getElementById('mobileSidebarBackdrop');
        if (sidebar) {
          sidebar.classList.add('-translate-x-full');
          sidebar.classList.remove('translate-x-0');
        }
        if (backdrop) {
          backdrop.classList.add('hidden');
        }
      }

      function toggleSidebar(forceState) {
        const sidebar = document.getElementById('sidebar');
        const userCard = document.getElementById('sidebarUserCard');
        const toggleIcon = document.getElementById('sidebarToggleIcon');
        if (!sidebar) return;

        const isCurrentlyCollapsed = sidebar.classList.contains('w-20');
        const shouldCollapse = forceState !== undefined ? forceState : !isCurrentlyCollapsed;

        if (shouldCollapse) {
          sidebar.classList.remove('w-64');
          sidebar.classList.add('w-20');
          sidebar.querySelectorAll('.sidebar-text').forEach(el => el.classList.add('hidden'));
          sidebar.querySelectorAll('nav a').forEach(el => el.classList.add('justify-center', 'px-2'));
          if (userCard) {
            userCard.classList.add('justify-center', 'p-1.5');
            userCard.classList.remove('p-2', 'sm:p-2.5');
          }
          const miniLogo = document.getElementById('sidebarMiniLogo');
          if (miniLogo) miniLogo.classList.remove('hidden');
          if (toggleIcon) toggleIcon.style.transform = 'rotate(180deg)';
          localStorage.setItem('gnn_sidebar_collapsed', 'true');
        } else {
          sidebar.classList.remove('w-20');
          sidebar.classList.add('w-64');
          sidebar.querySelectorAll('.sidebar-text').forEach(el => el.classList.remove('hidden'));
          sidebar.querySelectorAll('nav a').forEach(el => el.classList.remove('justify-center', 'px-2'));
          const miniLogo = document.getElementById('sidebarMiniLogo');
          if (miniLogo) miniLogo.classList.add('hidden');
          if (userCard) {
            userCard.classList.remove('justify-center', 'p-1.5');
            userCard.classList.add('p-2', 'sm:p-2.5');
          }
          if (toggleIcon) toggleIcon.style.transform = 'rotate(0deg)';
          localStorage.setItem('gnn_sidebar_collapsed', 'false');
        }
      }

      // Restore collapsed state on load
      document.addEventListener('DOMContentLoaded', function() {
        if (localStorage.getItem('gnn_sidebar_collapsed') === 'true') {
          toggleSidebar(true);
        }
      });

      // Handle upload in modal add gallery
      function handleModalGalleryUpload(input) {
        if (input.files && input.files[0]) {
          const file = input.files[0];
          const reader = new FileReader();
          reader.onload = function(e) {
            const dataUrl = e.target.result;
            const inputUrl = document.getElementById('inputModalGalleryImageUrl');
            if (inputUrl) inputUrl.value = dataUrl;
            const notice = document.getElementById('galleryModalFileNotice');
            if (notice) notice.textContent = file.name;
          };
          reader.readAsDataURL(file);
        }
      }

      // User Management Modals
      let currentUserForEdit = null;

      function openModalUserInfo(user) {
        if (!user) return;
        currentUserForEdit = user;
        const imgAvatar = document.getElementById('infoAvatar');
        const fallbackAvatar = document.getElementById('infoAvatarFallback');
        if (user.avatar) {
          imgAvatar.src = user.avatar;
          imgAvatar.classList.remove('hidden');
          fallbackAvatar.classList.add('hidden');
        } else {
          fallbackAvatar.textContent = (user.name || 'U').charAt(0).toUpperCase();
          fallbackAvatar.classList.remove('hidden');
          imgAvatar.classList.add('hidden');
        }

        document.getElementById('infoName').textContent = user.name || '-';
        document.getElementById('infoUsername').textContent = '@' + (user.username || '-');
        document.getElementById('infoEmail').textContent = user.email || '-';
        document.getElementById('infoRole').textContent = (user.role || '-').toUpperCase();
        
        const statusEl = document.getElementById('infoStatus');
        const st = (user.status || 'active').toLowerCase();
        if (st === 'active') {
          statusEl.textContent = 'AKTIF';
          statusEl.className = 'px-2.5 py-1 rounded-xl text-[10px] font-bold uppercase bg-emerald-50 text-emerald-700 border border-emerald-200';
        } else if (st === 'inactive') {
          statusEl.textContent = 'NONAKTIF';
          statusEl.className = 'px-2.5 py-1 rounded-xl text-[10px] font-bold uppercase bg-amber-50 text-amber-700 border border-amber-200';
        } else if (st === 'blocked') {
          statusEl.textContent = 'DIBLOKIR';
          statusEl.className = 'px-2.5 py-1 rounded-xl text-[10px] font-bold uppercase bg-rose-50 text-rose-700 border border-rose-200';
        }

        const waEl = document.getElementById('infoWhatsapp');
        const waLink = document.getElementById('infoWaLink');
        waEl.textContent = user.whatsapp || '-';
        if (user.whatsapp && user.whatsapp.trim().length > 5) {
          const cleanWa = user.whatsapp.replace(/\D/g, '');
          const waPhone = cleanWa.startsWith('0') ? '62' + cleanWa.substring(1) : cleanWa;
          waLink.href = 'https://wa.me/' + waPhone;
          waLink.classList.remove('hidden');
        } else {
          waLink.classList.add('hidden');
        }

        document.getElementById('infoGender').textContent = user.gender || '-';
        document.getElementById('infoBirthDate').textContent = user.birth_date || '-';
        
        const locParts = [user.city, user.province, user.country].filter(Boolean);
        document.getElementById('infoLocation').textContent = locParts.length ? locParts.join(', ') : '-';
        document.getElementById('infoAddress').textContent = user.address || '-';
        document.getElementById('infoCreatedAt').textContent = user.created_at || '-';

        const btnEditFromInfo = document.getElementById('btnEditFromInfo');
        if (btnEditFromInfo) {
          btnEditFromInfo.onclick = function() {
            document.getElementById('modalUserInfo').classList.add('hidden');
            openModalUserEdit(currentUserForEdit);
          };
        }

        document.getElementById('modalUserInfo').classList.remove('hidden');
      }

      function openModalUserEdit(user) {
        if (!user) return;
        document.getElementById('editUserId').value = user.id || '';
        document.getElementById('editUserName').value = user.name || '';
        document.getElementById('editUserUsername').value = user.username || '';
        document.getElementById('editUserEmail').value = user.email || '';
        document.getElementById('editUserWhatsapp').value = user.whatsapp || '';
        document.getElementById('editUserRole').value = (user.role || 'sahabat').toLowerCase();
        document.getElementById('editUserStatus').value = (user.status || 'active').toLowerCase();
        document.getElementById('modalUserEdit').classList.remove('hidden');
      }

      function openModalUserReset(user) {
        if (!user) return;
        document.getElementById('resetUserId').value = user.id || '';
        document.getElementById('resetUserDisplayName').textContent = (user.name || '') + ' (@' + (user.username || '') + ')';
        document.getElementById('resetNewPassword').value = '';
        document.getElementById('modalUserResetPassword').classList.remove('hidden');
      }

      function generateRandomPassword() {
        const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789!@#$';
        let pwd = 'GNN';
        for (let i = 0; i < 6; i++) {
          pwd += chars.charAt(Math.floor(Math.random() * chars.length));
        }
        document.getElementById('resetNewPassword').value = pwd;
      }

      function openModalUserDelete(user) {
        if (!user) return;
        document.getElementById('deleteUserId').value = user.id || '';
        document.getElementById('deleteUserNameDisplay').textContent = (user.name || '') + ' (@' + (user.username || '') + ')';
        document.getElementById('modalUserDelete').classList.remove('hidden');
      }
    </script>
  <?php endif; ?>

<script>
    let studioTopicSearchTimer = null;
    function handleStudioKeywordSearch(input) {
      clearTimeout(studioTopicSearchTimer);
      const val = input.value;
      const parts = val.split(',');
      const currentTerm = parts[parts.length - 1].trim();
      const popup = document.getElementById('studioTopicSuggestions');
      if (!popup) return;

      if (!currentTerm || currentTerm.length < 1) {
        popup.classList.add('hidden');
        return;
      }

      studioTopicSearchTimer = setTimeout(async () => {
        try {
          const res = await fetch('/api/topics_hashtags.php?action=search_topics&q=' + encodeURIComponent(currentTerm));
          const topics = await res.json();
          if (topics && topics.length > 0) {
            popup.innerHTML = '<div class="text-[10px] font-bold text-zinc-400 px-2 py-1 uppercase">Topik Tersedia di Database:</div>';
            topics.forEach(tp => {
              const b = document.createElement('button');
              b.type = 'button';
              b.className = 'w-full text-left px-2.5 py-1.5 rounded-xl hover:bg-red-50 text-xs flex items-center justify-between transition cursor-pointer';
              b.innerHTML = '<span class="font-bold text-[#CC0000]">#' + tp.name + '</span><span class="text-[11px] text-zinc-400">' + (tp.post_count || 0) + ' gent • ' + (tp.article_count || 0) + ' artikel</span>';
              b.onclick = () => {
                parts[parts.length - 1] = ' ' + tp.name;
                input.value = parts.join(',').trim() + ', ';
                popup.classList.add('hidden');
                input.focus();
              };
              popup.appendChild(b);
            });
            popup.classList.remove('hidden');
          } else {
            popup.classList.add('hidden');
          }
        } catch (e) {
          popup.classList.add('hidden');
        }
      }, 200);
    }
</script>

<?php if (($tab ?? ($_GET['tab'] ?? '')) === 'cs'): ?>
  <div class="max-w-6xl mx-auto px-4 py-6">
    <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-sm overflow-hidden">
      <div class="px-5 py-4 border-b border-zinc-100 dark:border-zinc-800 flex items-center justify-between">
        <div>
          <h2 class="text-base font-black text-zinc-900 dark:text-white">gents CS — Aduan Layanan Realtime (@gentscs)</h2>
          <p class="text-xs text-zinc-500">Pesan yang dikirim pengguna ke @gentscs muncul otomatis setiap 4 detik.</p>
        </div>
        <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">● Live</span>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-12 min-h-[480px]">
        <div id="csThreadList" class="md:col-span-4 border-r border-zinc-100 dark:border-zinc-800 divide-y divide-zinc-100 dark:divide-zinc-800 overflow-y-auto max-h-[540px]">
          <div class="p-4 text-xs text-zinc-400">Memuat daftar aduan...</div>
        </div>
        <div class="md:col-span-8 flex flex-col justify-between">
          <div id="csChatHeader" class="px-4 py-3 border-b border-zinc-100 dark:border-zinc-800 text-xs font-bold text-zinc-600">Pilih pengguna di sebelah kiri untuk membalas</div>
          <div id="csChatBody" class="flex-1 p-4 space-y-2.5 overflow-y-auto max-h-[420px] bg-zinc-50/50 dark:bg-zinc-950/30"></div>
          <form id="csReplyForm" class="p-3 border-t border-zinc-100 dark:border-zinc-800 flex gap-2" onsubmit="sendCsReply(event)">
            <input type="text" id="csReplyInput" placeholder="Tulis balasan sebagai gents CS..." class="flex-1 px-3.5 py-2 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-xs focus:outline-none">
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#CC0000] hover:bg-[#b00000] text-white text-xs font-bold cursor-pointer">Kirim</button>
          </form>
        </div>
      </div>
    </div>
  </div>
  <script>
    let csActiveUid = '';
    async function loadCsData() {
      try {
        const res = await fetch('/studio/?tab=cs&ajax_cs=1&uid=' + encodeURIComponent(csActiveUid));
        const d = await res.json();
        const tl = document.getElementById('csThreadList');
        if (tl) {
          if (!d.threads || d.threads.length === 0) {
            tl.innerHTML = '<div class="p-4 text-xs text-zinc-400">Belum ada pesan aduan masuk ke @gentscs.</div>';
          } else {
            tl.innerHTML = d.threads.map(t => `
              <button type="button" onclick="csActiveUid='${t.id}';document.getElementById('csChatHeader').textContent='${t.name} (@${t.username})';loadCsData();" class="w-full text-left p-3.5 hover:bg-zinc-50 dark:hover:bg-zinc-800/60 transition ${csActiveUid === t.id ? 'bg-red-50/60 dark:bg-red-950/20' : ''}">
                <div class="text-xs font-bold text-zinc-900 dark:text-white truncate">${t.name || t.username}</div>
                <div class="text-[11px] text-zinc-500 truncate mt-0.5">${t.last_msg || ''}</div>
              </button>
            `).join('');
          }
        }
        const cb = document.getElementById('csChatBody');
        if (cb && csActiveUid) {
          cb.innerHTML = (d.messages || []).map(m => {
            const isCs = (m.sender_id === d.cs_id);
            return `<div class="flex ${isCs ? 'justify-end' : 'justify-start'}">
              <div class="max-w-[75%] px-3.5 py-2 rounded-2xl text-xs ${isCs ? 'bg-[#CC0000] text-white' : 'bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 text-zinc-800 dark:text-zinc-200'}">
                ${m.content}
              </div>
            </div>`;
          }).join('');
          cb.scrollTop = cb.scrollHeight;
        }
      } catch (e) {}
    }
    async function sendCsReply(e) {
      e.preventDefault();
      const inp = document.getElementById('csReplyInput');
      const msg = inp.value.trim();
      if (!csActiveUid || !msg) return;
      const fd = new FormData();
      fd.append('cs_reply_to', csActiveUid);
      fd.append('cs_reply_msg', msg);
      inp.value = '';
      await fetch('/studio/?tab=cs', { method: 'POST', body: fd });
      loadCsData();
    }
    loadCsData();
    setInterval(loadCsData, 4000);
  </script>
<?php endif; ?>
</body>
</html>
