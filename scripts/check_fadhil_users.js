// scripts/check_fadhil_users.js
import https from 'https';

const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';
const phpCode = `<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json');
try {
    $db = getDBConnection();
    // Cek semua pengguna di tabel users yang bernama atau username fadhil
    $st = $db->query("SELECT id, name, username, email, role, status FROM users WHERE LOWER(name) LIKE '%fadhil%' OR LOWER(username) LIKE '%fadhil%' OR LOWER(email) LIKE '%fadhil%'");
    $users = $st->fetchAll(PDO::FETCH_ASSOC);

    // Cek follow relations
    $follows = [];
    foreach ($users as $u) {
        $stF = $db->prepare("SELECT * FROM follows WHERE follower_id = ? OR following_id = ?");
        $stF->execute([$u['id'], $u['id']]);
        $follows[$u['username']] = $stF->fetchAll(PDO::FETCH_ASSOC);
    }

    echo json_encode(['users' => $users, 'follows' => $follows], JSON_PRETTY_PRINT);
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
        res2.on('end', () => console.log('Query Result:\n', d2));
      });
    }, 500);
  });
});
req.write(body);
req.end();
