<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';

if (session_status() === PHP_SESSION_NONE) session_start();
$currentUser = $_SESSION['gnn_user'] ?? null;
if (!$currentUser || empty($currentUser['id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'message' => 'Silakan login terlebih dahulu.']);
    exit;
}

$db = getDBConnection();
if (!$db) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Koneksi database gagal.']);
    exit;
}

$userId = $currentUser['id'];
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

if ($action === 'toggle' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $enabled = !empty($raw['enabled']) ? 1 : 0;
    $lat = isset($raw['lat']) && is_numeric($raw['lat']) ? floatval($raw['lat']) : null;
    $lng = isset($raw['lng']) && is_numeric($raw['lng']) ? floatval($raw['lng']) : null;

    if ($enabled && ($lat === null || $lng === null || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180)) {
        echo json_encode(['ok' => false, 'message' => 'Koordinat lokasi tidak valid.']);
        exit;
    }

    if ($enabled) {
        $st = $db->prepare("UPDATE users SET share_location = 1, location_lat = ?, location_lng = ?, location_updated_at = NOW() WHERE id = ?");
        $st->execute([$lat, $lng, $userId]);
    } else {
        $st = $db->prepare("UPDATE users SET share_location = 0, location_lat = NULL, location_lng = NULL, location_updated_at = NULL WHERE id = ?");
        $st->execute([$userId]);
    }

    echo json_encode(['ok' => true, 'enabled' => (bool)$enabled]);
    exit;
}

// GET list
$radius = max(1, min(200, intval($_GET['radius'] ?? 25)));
$stMe = $db->prepare("SELECT share_location, location_lat, location_lng FROM users WHERE id = ? LIMIT 1");
$stMe->execute([$userId]);
$me = $stMe->fetch();

if (!$me || empty($me['share_location']) || $me['location_lat'] === null || $me['location_lng'] === null) {
    echo json_encode(['ok' => true, 'enabled' => false, 'users' => []]);
    exit;
}

$myLat = floatval($me['location_lat']);
$myLng = floatval($me['location_lng']);

$sql = "SELECT id, name, username, avatar, verified_badge,
        (6371 * ACOS(
            LEAST(1, GREATEST(-1,
                COS(RADIANS(?)) * COS(RADIANS(location_lat)) * COS(RADIANS(location_lng) - RADIANS(?))
                + SIN(RADIANS(?)) * SIN(RADIANS(location_lat))
            ))
        )) AS distance_km
        FROM users
        WHERE id != ?
          AND share_location = 1
          AND location_lat IS NOT NULL
          AND location_lng IS NOT NULL
        HAVING distance_km <= ?
        ORDER BY distance_km ASC
        LIMIT 40";

$stList = $db->prepare($sql);
$stList->execute([$myLat, $myLng, $myLat, $userId, $radius]);
$rows = $stList->fetchAll() ?: [];

$out = [];
foreach ($rows as $r) {
    $dist = floatval($r['distance_km']);
    $distLabel = $dist < 1 ? '< 1 km' : (number_format($dist, 1, '.', '') . ' km');
    $out[] = [
        'id' => $r['id'],
        'name' => $r['name'] ?: $r['username'],
        'username' => $r['username'],
        'avatar' => !empty($r['avatar']) ? getSafeUserAvatar($r['avatar']) : '',
        'verified_badge' => $r['verified_badge'] ?? 'none',
        'distance_km' => round($dist, 1),
        'distance_label' => $distLabel
    ];
}

echo json_encode(['ok' => true, 'enabled' => true, 'radius' => $radius, 'users' => $out]);
