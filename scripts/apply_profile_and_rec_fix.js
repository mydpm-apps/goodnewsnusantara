// scripts/apply_profile_and_rec_fix.js
import fs from 'fs';
import path from 'path';
import https from 'https';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const FILE = path.join(__dirname, '..', 'public', 'index.php');

let content = fs.readFileSync(FILE, 'utf8');
let changes = 0;

// --- 1. Perbaiki Query Rekomendasi Akun agar mengecualikan akun yang sedang dilihat/login ---
const oldRecBlock = `        // Fetch recommended users to follow (exclude self & already followed)
        $recommendedUsers = [];
        try {
            $excludeId = $currentUser['id'] ?? 'nobody';
            if ($currentUserId) {
                $stRec = $db->prepare("SELECT u.id, u.name, u.username, u.avatar, u.bio, u.verified_badge,
                    (SELECT COUNT(*) FROM follows WHERE following_id = u.id) as followers_count
                    FROM users u
                    WHERE u.id != ? AND u.status IN ('active','approved','')
                      AND LOWER(u.username) != 'admin'
                      AND u.id NOT IN (SELECT following_id FROM follows WHERE follower_id = ?)
                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8");
                $stRec->execute([$excludeId, $currentUserId]);
            } else {
                $stRec = $db->prepare("SELECT u.id, u.name, u.username, u.avatar, u.bio, u.verified_badge,
                    (SELECT COUNT(*) FROM follows WHERE following_id = u.id) as followers_count
                    FROM users u
                    WHERE u.id != ? AND u.status IN ('active','approved','')
                    AND LOWER(u.username) != 'admin'
                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8");
                $stRec->execute([$excludeId]);
            }
            $recommendedUsers = $stRec->fetchAll();
        } catch (\\Exception $e) {}`;

const newRecBlock = `        // Fetch recommended users to follow (exclude self & already followed)
        $recommendedUsers = [];
        try {
            // Kecualikan diri sendiri (dari session) DAN profil yang sedang dikunjungi saat membuka halaman profil
            $excludeIds = [];
            if (!empty($currentUser['id'])) $excludeIds[] = $currentUser['id'];
            if (!empty($authorData['id']) && !in_array($authorData['id'], $excludeIds)) $excludeIds[] = $authorData['id'];
            if (empty($excludeIds)) $excludeIds[] = 'nobody';

            $excludePlaceholders = implode(',', array_fill(0, count($excludeIds), '?'));

            if ($currentUserId) {
                $stRec = $db->prepare("SELECT u.id, u.name, u.username, u.avatar, u.bio, u.verified_badge,
                    (SELECT COUNT(*) FROM follows WHERE following_id = u.id) as followers_count
                    FROM users u
                    WHERE u.id NOT IN ($excludePlaceholders) AND u.status IN ('active','approved','')
                      AND LOWER(u.username) != 'admin'
                      AND u.id NOT IN (SELECT following_id FROM follows WHERE follower_id = ?)
                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8");
                $params = array_merge($excludeIds, [$currentUserId]);
                $stRec->execute($params);
            } else {
                $stRec = $db->prepare("SELECT u.id, u.name, u.username, u.avatar, u.bio, u.verified_badge,
                    (SELECT COUNT(*) FROM follows WHERE following_id = u.id) as followers_count
                    FROM users u
                    WHERE u.id NOT IN ($excludePlaceholders) AND u.status IN ('active','approved','')
                    AND LOWER(u.username) != 'admin'
                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8");
                $stRec->execute($excludeIds);
            }
            $recommendedUsers = $stRec->fetchAll();
        } catch (\\Exception $e) {}`;

if (content.includes(oldRecBlock)) {
  content = content.replace(oldRecBlock, newRecBlock);
  changes++;
  console.log('[OK] 1. Updated recommended users query to exclude current viewed profile as well');
} else {
  console.log('[WARN] 1. oldRecBlock not matched exactly');
}

// --- 2. Perbaiki fallback rekomendasi akun jika kosong agar tidak menampilkan @fadhilalanshor511 ---
const oldFallback = `                  <!-- Fallback akun populer jika DB kosong -->
                  <div class="flex items-center justify-between gap-2.5">
                    <a href="/profil/fadhilalanshor511" class="flex items-center gap-2.5 min-w-0 group">
                      <img src="data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%20100%20100%22%3E%3Crect%20width%3D%22100%22%20height%3D%22100%22%20fill%3D%22%23cccccc%22%2F%3E%3Ccircle%20cx%3D%2250%22%20cy%3D%2236%22%20r%3D%2218%22%20fill%3D%22%23f5f5f5%22%2F%3E%3Cpath%20d%3D%22M18%2090c0-18%2014-30%2032-30s32%2012%2032%2030z%22%20fill%3D%22%23f5f5f5%22%2F%3E%3C%2Fsvg%3E" alt="Fadhil" class="w-9 h-9 rounded-full object-cover shrink-0">
                      <div class="min-w-0">
                        <p class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:underline truncate">Fadhil Al Anshor</p>
                        <p class="text-[11px] text-zinc-400 truncate">@fadhilalanshor511</p>
                      </div>
                    </a>
                    <button type="button" onclick="showToast('Mengikuti @fadhilalanshor511')" class="shrink-0 px-3 py-1 rounded-full text-[11px] font-black bg-[#CC0000] text-white hover:bg-[#b00000] transition cursor-pointer shadow-2xs">
                      Ikuti
                    </button>
                  </div>`;

const newFallback = `                  <!-- Fallback akun populer jika DB kosong -->
                  <div class="flex items-center justify-between gap-2.5">
                    <a href="/profil/goodnewsnusantara" class="flex items-center gap-2.5 min-w-0 group">
                      <div class="w-9 h-9 rounded-full bg-[#CC0000] text-white font-black text-xs flex items-center justify-center shrink-0">GNN</div>
                      <div class="min-w-0">
                        <p class="text-xs font-extrabold text-zinc-900 dark:text-zinc-100 group-hover:underline truncate">Good News Nusantara</p>
                        <p class="text-[11px] text-zinc-400 truncate">@goodnewsnusantara</p>
                      </div>
                    </a>
                    <button type="button" onclick="showToast('Mengikuti @goodnewsnusantara')" class="shrink-0 px-3 py-1 rounded-full text-[11px] font-black bg-[#CC0000] text-white hover:bg-[#b00000] transition cursor-pointer shadow-2xs">
                      Ikuti
                    </button>
                  </div>`;

if (content.includes(oldFallback)) {
  content = content.replace(oldFallback, newFallback);
  changes++;
  console.log('[OK] 2. Updated fallback recommended account to @goodnewsnusantara');
} else {
  console.log('[WARN] 2. oldFallback not matched exactly');
}

// --- 3. Perbaiki pencarian profil pengguna agar mendukung alias (fadhilalanshor511 -> fadhilalanshor) ---
const oldProfQuery = `                // Cari pengguna berdasarkan username (case-insensitive) atau id atau nama
                $stU = $db->prepare("SELECT * FROM users WHERE LOWER(username) = LOWER(?) OR id = ? OR LOWER(name) = LOWER(?) LIMIT 1");
                $stU->execute([$authorUserParam, $authorUserParam, $authorUserParam]);`;

const newProfQuery = `                // Cari pengguna berdasarkan username (case-insensitive) atau id atau nama atau alias
                $uParamClean = strtolower(trim($authorUserParam));
                // Alias redirect/mapping jika ada username lama
                $aliasMap = ['fadhilalanshor511' => 'fadhilalanshor'];
                $searchUserParam = $aliasMap[$uParamClean] ?? $authorUserParam;

                $stU = $db->prepare("SELECT * FROM users WHERE LOWER(username) = LOWER(?) OR LOWER(username) = LOWER(?) OR id = ? OR LOWER(name) = LOWER(?) LIMIT 1");
                $stU->execute([$searchUserParam, $authorUserParam, $authorUserParam, $authorUserParam]);`;

if (content.includes(oldProfQuery)) {
  content = content.replace(oldProfQuery, newProfQuery);
  changes++;
  console.log('[OK] 3. Added alias mapping for legacy usernames (fadhilalanshor511 -> fadhilalanshor)');
} else {
  console.log('[WARN] 3. oldProfQuery not matched exactly');
}

fs.writeFileSync(FILE, content, 'utf8');
console.log(`[TOTAL CHANGES] ${changes}`);

// --- Upload to cPanel ---
const HOST = 'cpanel.shodns.in';
const USER = 'gents';
const TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';
const targetDir = '/home/gents/public_html';

function uploadFileNative(targetDir, localFilePath) {
  return new Promise((resolve, reject) => {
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

    const req = https.request(options, (res) => {
      let body = '';
      res.on('data', chunk => body += chunk);
      res.on('end', () => {
        try {
          const parsed = JSON.parse(body);
          if (parsed.status === 1) {
            console.log(`[UPLOAD BERHASIL] ${fileName}`);
            resolve(parsed);
          } else {
            console.error(`[UPLOAD GAGAL] ${fileName}:`, parsed.errors || parsed.messages);
            reject(new Error(JSON.stringify(parsed)));
          }
        } catch (e) {
          console.error(`[PARSE ERROR] ${fileName}:`, body.substring(0, 300));
          reject(e);
        }
      });
    });

    req.on('error', reject);
    req.write(postDataHeader);
    req.write(fileData);
    req.write(postDataFooter);
    req.end();
  });
}

uploadFileNative(targetDir, FILE)
  .then(() => console.log('\n>>> SUKSES: File index.php berhasil di-update dan di-upload ke server!'))
  .catch((e) => console.error('\n>>> ERROR:', e.message));
