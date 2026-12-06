<?php
header('Content-Type: text/plain');
require_once __DIR__ . '/api/config.php';
$db = getDbConnection();

// 1. Pastikan kolom author_id ada di tabel articles
try {
    $db->exec("ALTER TABLE articles ADD COLUMN author_id VARCHAR(100) DEFAULT NULL AFTER author_email");
    echo "Column author_id added to articles\n";
} catch (Exception $e) {
    echo "Column author_id already exists or: " . $e->getMessage() . "\n";
}

// 2. Hubungkan semua artikel 'Fadhil Al Anshor' atau fadhilalanshor511@gmail.com ke user asli 'usr-g-1795513417' (@fadhilalanshor)
$targetUserId = 'usr-g-1795513417';
$stUpdate = $db->prepare("UPDATE articles SET author_id = ?, author = 'Fadhil Al Anshor', author_email = 'fadhilalanshor511@gmail.com' WHERE LOWER(author) = 'fadhil al anshor' OR LOWER(author_email) LIKE '%fadhil%'");
$stUpdate->execute([$targetUserId]);
echo "Articles updated: " . $stUpdate->rowCount() . "\n";

// 3. Pastikan user dummy yang terbuat (fadhil.anshor779) dihapus / dimerge agar tidak menabrak query
try {
    $stDel = $db->prepare("DELETE FROM users WHERE id = 'usr-2da656253cc1'");
    $stDel->execute();
    echo "Dummy user cleaned up: " . $stDel->rowCount() . "\n";
} catch (Exception $e) {
    echo "Error cleaning dummy user: " . $e->getMessage() . "\n";
}

// 4. Pastikan feeds milik artikel juga menggunakan author_id asli
$stFeedsUpdate = $db->prepare("UPDATE feeds SET author_id = ?, author_username = 'fadhilalanshor', author = 'Fadhil Al Anshor' WHERE author_id LIKE 'usr-art-%' AND (author = 'Fadhil Al Anshor' OR content LIKE '%Fadhil%')");
$stFeedsUpdate->execute([$targetUserId]);
echo "Feeds updated: " . $stFeedsUpdate->rowCount() . "\n";

echo "DB Migration and Sync Completed!\n";
