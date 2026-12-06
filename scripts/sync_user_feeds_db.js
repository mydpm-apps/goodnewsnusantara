// scripts/sync_user_feeds_db.js
import https from 'https';

const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';
const phpCode = `<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json');
try {
    $db = getDBConnection();
    
    // 1. Ambil avatar akun asli dari tabel users
    $stU = $db->query("SELECT id, username, avatar FROM users WHERE id = 'usr-g-1795513417' OR LOWER(username) = 'fadhilalanshor'");
    $uRow = $stU->fetch(PDO::FETCH_ASSOC);

    $realUsername = $uRow['username'] ?? 'fadhilalanshor';
    $realAvatar = $uRow['avatar'] ?? '';

    // 2. Update seluruh feed milik fadhilalanshor511 agar menggunakan author_username 'fadhilalanshor' dan avatar akun terbaru
    $st1 = $db->prepare("UPDATE feeds SET author_username = ?, author_id = 'usr-g-1795513417', author_avatar = ? WHERE author_id = 'usr-g-1795513417' OR LOWER(author_username) IN ('fadhilalanshor', 'fadhilalanshor511')");
    $st1->execute([$realUsername, $realAvatar]);
    $affected = $st1->rowCount();

    echo json_encode([
        'success' => true,
        'affected_feeds' => $affected,
        'real_username' => $realUsername,
        'avatar_length' => strlen($realAvatar)
    ], JSON_PRETTY_PRINT);
} catch (Exception $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
`;

const body = 'dir=' + encodeURIComponent('/home/gents/public_html/api') + 
             '&file=' + encodeURIComponent('test_db.php') + 
             '&content=' + encodeURIComponent(phpCode);

const options = {
  hostname: 'cpanel.shodns.in',
  port: 2083,
  path: '/execute/Fileman/save_file_content',
  method: 'POST',
  headers: {
    'Authorization': 'cpanel gents:' + token,
    'Content-Type': 'application/x-www-form-urlencoded'
  },
  rejectUnauthorized: false
};

const req = https.request(options, (res) => {
  let d = '';
  res.on('data', c => d += c);
  res.on('end', () => {
    setTimeout(() => {
      https.get('https://gents.my.id/api/test_db.php', (res2) => {
        let d2 = '';
        res2.on('data', c2 => d2 += c2);
        res2.on('end', () => console.log('Sync Result:\n', d2));
      });
    }, 500);
  });
});
req.write(body);
req.end();
