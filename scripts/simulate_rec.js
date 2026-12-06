// scripts/simulate_rec.js
import https from 'https';

const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';
const phpCode = `<?php
require_once __DIR__ . '/config.php';
header('Content-Type: application/json');
try {
    $db = getDBConnection();
    // 1. Logged in simulation (fadhilalanshor)
    $st1 = $db->prepare("SELECT u.id, u.name, u.username, u.avatar, u.bio, u.verified_badge,
        (SELECT COUNT(*) FROM follows WHERE following_id = u.id) as followers_count
        FROM users u
        WHERE u.id != ? AND u.status IN ('active','approved','')
          AND LOWER(u.username) != 'admin'
          AND u.id NOT IN (SELECT following_id FROM follows WHERE follower_id = ?)
        ORDER BY followers_count DESC, u.created_at DESC LIMIT 8");
    $st1->execute(['usr-g-1795513417', 'usr-g-1795513417']);
    $recLoggedIn = $st1->fetchAll(PDO::FETCH_ASSOC);

    // 2. Guest simulation
    $st2 = $db->prepare("SELECT u.id, u.name, u.username, u.avatar, u.bio, u.verified_badge,
        (SELECT COUNT(*) FROM follows WHERE following_id = u.id) as followers_count
        FROM users u
        WHERE u.id != 'nobody' AND u.status IN ('active','approved','')
        AND LOWER(u.username) != 'admin'
        ORDER BY followers_count DESC, u.created_at DESC LIMIT 8");
    $st2->execute();
    $recGuest = $st2->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'logged_in_count' => count($recLoggedIn),
        'logged_in_users' => array_map(function($x) { return $x['username']; }, $recLoggedIn),
        'guest_count' => count($recGuest),
        'guest_users' => array_map(function($x) { return $x['username']; }, $recGuest),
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
        res2.on('end', () => console.log('Simulation Result:\n', d2));
      });
    }, 500);
  });
});
req.write(body);
req.end();
