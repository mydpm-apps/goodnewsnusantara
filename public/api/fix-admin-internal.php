<?php
header('Content-Type: application/json; charset=UTF-8');
require_once __DIR__ . '/config.php';

try {
    $db = getDBConnection();
    
    // Set admin ke none lencana publik & status internal admin
    $stA = $db->prepare("UPDATE users SET verified_badge = 'none' WHERE username = 'admin' OR LOWER(email) = 'admin@gnn.my.id'");
    $stA->execute();

    // Hapus feed dari @admin jika ada feed publik
    $db->prepare("DELETE FROM feeds WHERE LOWER(author_username) = 'admin'")->execute();

    echo json_encode([
        "success" => true,
        "message" => "Akun @admin diset sebagai akun administrator sistem internal (bukan akun publik Gents)."
    ]);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "error" => $e->getMessage()
    ]);
}
