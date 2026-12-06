import https from 'https';

const HOST = 'karya.kreasi.org';
const USER = 'goodnews';
const TOKEN = 'GL15BN4U6TRLQKLL987BAHC0WYSS99VB';

// Jalankan PHP script sementara di server via dynamic execution atau fetch update
// Kita bisa buat scripts/run-sql-sync.php, upload ke cPanel, lalu hit via HTTPS, lalu hapus!
import fs from 'fs';
import path from 'path';

async function uploadFile(targetDir, localFilePath) {
  const fileName = path.basename(localFilePath);
  const boundary = '----WebKitFormBoundary' + Math.random().toString(36).substring(2);
  const fileData = fs.readFileSync(localFilePath);

  let postDataHeader = '';
  postDataHeader += `--${boundary}\r\n`;
  postDataHeader += `Content-Disposition: form-data; name="dir"\r\n\r\n${targetDir}\r\n`;
  postDataHeader += `--${boundary}\r\n`;
  postDataHeader += `Content-Disposition: form-data; name="overwrite"\r\n\r\n1\r\n`;
  postDataHeader += `--${boundary}\r\n`;
  postDataHeader += `Content-Disposition: form-data; name="file-0"; filename="${fileName}"\r\n`;
  postDataHeader += `Content-Type: application/octet-stream\r\n\r\n`;

  const postDataFooter = `\r\n--${boundary}--\r\n`;
  const contentLength = Buffer.byteLength(postDataHeader) + fileData.length + Buffer.byteLength(postDataFooter);

  const options = {
    hostname: HOST,
    port: 2083,
    path: '/execute/Fileman/upload_files',
    method: 'POST',
    headers: {
      'Authorization': `cpanel ${USER}:${TOKEN}`,
      'Content-Type': `multipart/form-data; boundary=${boundary}`,
      'Content-Length': contentLength
    },
    rejectUnauthorized: false
  };

  return new Promise((resolve, reject) => {
    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', (chunk) => { data += chunk; });
      res.on('end', () => {
        try {
          const json = JSON.parse(data);
          resolve(json.status === 1);
        } catch (e) { resolve(false); }
      });
    });
    req.write(postDataHeader);
    req.write(fileData);
    req.write(postDataFooter);
    req.end();
  });
}

// Buat script sync MySQL sementara
const syncPhpContent = `<?php
require_once __DIR__ . '/config.php';
$db = getDBConnection();

$stArt = $db->query("SELECT * FROM articles WHERE status = 'publish' ORDER BY created_at DESC");
$articles = $stArt->fetchAll();

$inserted = 0;
foreach ($articles as $art) {
    $stCheck = $db->prepare("SELECT id FROM feeds WHERE article_id = ? LIMIT 1");
    $stCheck->execute([$art['id']]);
    if (!$stCheck->fetch()) {
        $feedId = 'gent-art-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['id']);
        $authorUser = !empty($art['author_email']) ? strtolower(explode('@', $art['author_email'])[0]) : 'redaksi';
        $catClean = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['category'] ?: 'berita'));
        $titleClean = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '-', $art['title'] ?: $art['id']));
        $artUrl = '/' . $catClean . '/' . $titleClean;

        $stIns = $db->prepare("INSERT INTO feeds (id, type, content, topic_name, article_id, article_title, article_image, article_category, article_url, author_id, author, author_username, author_avatar, likes, reposts, reply_count, status, created_at) VALUES (?, 'article', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '[]', '[]', 0, 'active', ?)");
        $stIns->execute([
            $feedId,
            'Mempublikasikan artikel: "' . $art['title'] . '"',
            $art['category'],
            $art['id'],
            $art['title'],
            $art['image'] ?? '',
            $art['category'],
            $artUrl,
            'usr-art-' . $art['id'],
            $art['author'] ?: 'Redaksi GNN',
            $authorUser,
            'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80',
            $art['created_at'] ?: gmdate('Y-m-d H:i:s')
        ]);
        $inserted++;
    }
}

header('Content-Type: application/json');
echo json_encode(["success" => true, "inserted" => $inserted]);
`;

fs.writeFileSync('public/api/sync_art_feeds.php', syncPhpContent);

async function run() {
  await uploadFile('/home/goodnews/public_html/api', 'public/api/sync_art_feeds.php');
  console.log('Uploaded sync script. Calling endpoint...');
  
  https.get('https://goodnewsnusantara.my.id/api/sync_art_feeds.php', (res) => {
    let data = '';
    res.on('data', chunk => data += chunk);
    res.on('end', () => {
      console.log('Sync Response:', data);
    });
  });
}

run();
