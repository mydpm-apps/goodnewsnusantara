<?php
header('Content-Type: application/json; charset=UTF-8');
require_once __DIR__ . '/config.php';

try {
    $db = getDBConnection();

    // 1. Tambah kolom verified_badge pada tabel users jika belum ada
    $cols = $db->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('verified_badge', $cols)) {
        $db->exec("ALTER TABLE users ADD COLUMN verified_badge VARCHAR(50) DEFAULT 'none' AFTER role");
    }

    // 2. Buat tabel verifications jika belum ada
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

    // 3. Set badge platinum_red untuk akun-akun yang diminta user:
    // @gents @fadhilalanshor @fadhilalanshor511 @goodnewsnusantara @infognextindonesia / gnextindonesia @yoikijatim @lumajangtalks @abcagency
    $platinumAccounts = [
        'gents',
        'fadhilalanshor',
        'fadhilalanshor511',
        'goodnewsnusantara',
        'infognextindonesia',
        'yoikijatim',
        'lumajangtalks',
        'abcagency'
    ];

    $inPlaceholders = implode(',', array_fill(0, count($platinumAccounts), '?'));
    $stPlatinum = $db->prepare("UPDATE users SET verified_badge = 'platinum_red' WHERE username IN ($inPlaceholders)");
    $stPlatinum->execute($platinumAccounts);
    $rowsUpdated = $stPlatinum->rowCount();

    // Pastikan admin utama juga terverifikasi platinum_red
    $db->exec("UPDATE users SET verified_badge = 'platinum_red' WHERE username = 'admin' OR LOWER(email) = 'admin@gnn.my.id'");

    // Fetch verified users to verify
    $stV = $db->query("SELECT id, username, name, email, role, verified_badge, created_at FROM users WHERE verified_badge != 'none' AND verified_badge IS NOT NULL");
    $verifiedUsers = $stV->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        "success" => true,
        "message" => "Database schema updated & Platinum Red badges assigned successfully.",
        "platinumUpdated" => $rowsUpdated,
        "verifiedUsers" => $verifiedUsers
    ], JSON_PRETTY_PRINT);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "error" => $e->getMessage()
    ]);
}
