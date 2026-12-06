<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);
header('Content-Type: text/plain');
require_once __DIR__ . '/api/config.php';
$db = getDbConnection();
$art = $db->query("SELECT * FROM articles WHERE id = 'gnn-1795602140'")->fetch(PDO::FETCH_ASSOC);

$authorName = trim($art['author'] ?: 'Redaksi GNN');
$authorEmail = trim($art['author_email'] ?? '');
$authorProfileUrl = '/profil/' . slugify($authorName);
$authorAvatar = '';
$artAuthorBadge = 'none';

echo "authorName: " . $authorName . "\n";
echo "authorEmail: " . $authorEmail . "\n";

try {
    $stCheckAuthor = $db->prepare("SELECT username, avatar, verified_badge FROM users WHERE LOWER(email) = LOWER(?) OR LOWER(name) = LOWER(?) LIMIT 1");
    $stCheckAuthor->execute([$authorEmail, $authorName]);
    $authRow = $stCheckAuthor->fetch(PDO::FETCH_ASSOC);
    echo "authRow: ";
    print_r($authRow);
    if ($authRow) {
        if (!empty($authRow['username'])) {
            $authorProfileUrl = '/profil/' . urlencode($authRow['username']);
        }
        if (!empty($authRow['avatar'])) {
            $authorAvatar = $authRow['avatar'];
        }
        $artAuthorBadge = $authRow['verified_badge'] ?? 'none';
    }
} catch (Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}

echo "Final authorProfileUrl: " . $authorProfileUrl . "\n";
echo "Final artAuthorBadge: " . $artAuthorBadge . "\n";
