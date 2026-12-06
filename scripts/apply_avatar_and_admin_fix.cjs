// scripts/apply_avatar_and_admin_fix.cjs
// 1. Sinkronisasi foto profil author gent (gunakan avatar live dari tabel users jika f.author_avatar kosong/stale)
// 2. Query feedsList: ambil u.avatar AS live_author_avatar dan u.name AS live_author_name
// 3. Render avatar gent card dengan getSafeUserAvatar(live_author_avatar || author_avatar)
// 4. Sembunyikan @admin dari Rekomendasi Akun (query + fallback list)
// 5. Upload index.php ke cPanel

const fs = require('fs');
const path = require('path');
const https = require('https');
const FormData = require('form-data');

const FILE = path.join(__dirname, '..', 'public', 'index.php');
let content = fs.readFileSync(FILE, 'utf8');
let changeCount = 0;

// --- 1. Update SELECT di feedsList untuk mengambil live avatar & name dari users ---
const oldSelect = `                SELECT
                    f.*,
                    u.verified_badge,
                    COALESCE(a.views, f.views, 0) AS display_views,
                    COALESCE(f.share_count, a.share_count, 0) AS display_shares,
                    a.image                        AS article_image,
                    a.likes                        AS article_likes_count,
                    CONCAT('/', LOWER(REPLACE(COALESCE(f.article_category, a.category, 'berita'),' ','-')), '/',
                           LOWER(REPLACE(REPLACE(COALESCE(f.article_title, a.title,''),' ','-'),'/','_'))) AS article_url,
                    COALESCE((
                        SELECT SUM(views) FROM articles 
                        WHERE (LOWER(author_email) = LOWER(u.email) OR LOWER(author) = LOWER(u.name))
                          AND (status = 'publish' OR status IS NULL OR status = '')
                    ), 0) + COALESCE((
                        SELECT SUM(views) FROM feeds 
                        WHERE (author_id = u.id OR LOWER(author_username) = LOWER(u.username))
                          AND (status = 'active' OR status IS NULL)
                    ), 0) AS author_account_views
                FROM feeds f`;

const newSelect = `                SELECT
                    f.*,
                    u.verified_badge,
                    u.avatar                       AS live_author_avatar,
                    u.name                         AS live_author_name,
                    COALESCE(a.views, f.views, 0) AS display_views,
                    COALESCE(f.share_count, a.share_count, 0) AS display_shares,
                    a.image                        AS article_image,
                    a.likes                        AS article_likes_count,
                    CONCAT('/', LOWER(REPLACE(COALESCE(f.article_category, a.category, 'berita'),' ','-')), '/',
                           LOWER(REPLACE(REPLACE(COALESCE(f.article_title, a.title,''),' ','-'),'/','_'))) AS article_url,
                    COALESCE((
                        SELECT SUM(views) FROM articles 
                        WHERE (LOWER(author_email) = LOWER(u.email) OR LOWER(author) = LOWER(u.name))
                          AND (status = 'publish' OR status IS NULL OR status = '')
                    ), 0) + COALESCE((
                        SELECT SUM(views) FROM feeds 
                        WHERE (author_id = u.id OR LOWER(author_username) = LOWER(u.username))
                          AND (status = 'active' OR status IS NULL)
                    ), 0) AS author_account_views
                FROM feeds f`;

if (content.includes(oldSelect)) {
  content = content.replace(oldSelect, newSelect);
  changeCount++;
  console.log('[OK] 1. Updated feedsList query to include live_author_avatar and live_author_name');
} else {
  console.log('[WARN] 1. oldSelect pattern not found exactly, trying relaxed regex...');
  const selRegex = /SELECT\s+f\.\*,\s+u\.verified_badge,([\s\S]*?)FROM feeds f/;
  if (selRegex.test(content)) {
    content = content.replace(selRegex, `SELECT\n                    f.*,\n                    u.verified_badge,\n                    u.avatar                       AS live_author_avatar,\n                    u.name                         AS live_author_name,$1FROM feeds f`);
    changeCount++;
    console.log('[OK] 1. Updated feedsList query (regex)');
  }
}

// --- 2. Update sinkronisasi avatar & name pada gent card loop ---
const oldAuthorDef = `                  $fAuthor = $fItem['author'] ?? 'Sahabat GNN';
                  $fUser = $fItem['author_username'] ?? 'sahabat';`;
const newAuthorDef = `                  $fAuthor = !empty($fItem['live_author_name']) ? $fItem['live_author_name'] : ($fItem['author'] ?? 'Sahabat GNN');
                  $fUser = $fItem['author_username'] ?? 'sahabat';`;

if (content.includes(oldAuthorDef)) {
  content = content.replace(oldAuthorDef, newAuthorDef);
  changeCount++;
  console.log('[OK] 2. Updated fAuthor fallback to live_author_name');
}

const oldAvatarDef = `$fAvatar = !empty($fItem['author_avatar']) ? $fItem['author_avatar'] : 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80';`;
const newAvatarDef = `$rawAvatar = !empty($fItem['live_author_avatar']) ? $fItem['live_author_avatar'] : (!empty($fItem['author_avatar']) ? $fItem['author_avatar'] : '');
                  $fAvatar = !empty(getSafeUserAvatar($rawAvatar)) ? getSafeUserAvatar($rawAvatar) : 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80';`;

if (content.includes(oldAvatarDef)) {
  content = content.replace(oldAvatarDef, newAvatarDef);
  changeCount++;
  console.log('[OK] 3. Updated fAvatar to prioritize live_author_avatar with getSafeUserAvatar');
} else {
  console.log('[WARN] 3. oldAvatarDef not found, looking for alternative...');
}

// --- 3. Sembunyikan @admin dari query Rekomendasi Akun ---
const oldRecLoggedIn = `WHERE u.id != ? AND u.status IN ('active','approved','')
                      AND u.id NOT IN (SELECT following_id FROM follows WHERE follower_id = ?)`;
const newRecLoggedIn = `WHERE u.id != ? AND u.status IN ('active','approved','')
                      AND LOWER(u.username) != 'admin'
                      AND u.id NOT IN (SELECT following_id FROM follows WHERE follower_id = ?)`;

if (content.includes(oldRecLoggedIn)) {
  content = content.replace(oldRecLoggedIn, newRecLoggedIn);
  changeCount++;
  console.log('[OK] 4. Excluded @admin from logged-in recommendation query');
}

const oldRecGuest = `WHERE u.id != ? AND u.status IN ('active','approved','')
                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8`;
const newRecGuest = `WHERE u.id != ? AND u.status IN ('active','approved','')
                    AND LOWER(u.username) != 'admin'
                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8`;

if (content.includes(oldRecGuest)) {
  content = content.replace(oldRecGuest, newRecGuest);
  changeCount++;
  console.log('[OK] 5. Excluded @admin from guest recommendation query');
}

// --- 4. Hapus 'admin' dari fallback list badge verifikasi di rekomendasi akun ---
const oldBadgeRec = `in_array(strtolower($recHandle), ['gents', 'admin', 'fadhilalanshor',`;
const newBadgeRec = `in_array(strtolower($recHandle), ['gents', 'fadhilalanshor',`;

if (content.includes(oldBadgeRec)) {
  content = content.replace(oldBadgeRec, newBadgeRec);
  changeCount++;
  console.log('[OK] 6. Removed admin from recHandle verified badge array');
}

// Simpan file
fs.writeFileSync(FILE, content, 'utf8');
console.log(`\n[SELESAI] Total modifikasi yang diterapkan: ${changeCount}`);

// --- Upload ke Server cPanel ---
console.log('\nMemulai proses upload index.php ke cPanel...');
const CPANEL_HOST = 'cpanel.shodns.in';
const CPANEL_PORT = 2083;
const CPANEL_USER = 'gents';
const CPANEL_TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';
const REMOTE_DIR = '/home/gents/public_html';

function uploadFile(localPath, remoteName) {
  return new Promise((resolve, reject) => {
    const form = new FormData();
    form.append('dir', REMOTE_DIR);
    form.append('file-1', fs.createReadStream(localPath), { filename: remoteName });

    const options = {
      hostname: CPANEL_HOST,
      port: CPANEL_PORT,
      path: '/execute/Fileman/upload_files',
      method: 'POST',
      headers: {
        ...form.getHeaders(),
        Authorization: `cpanel ${CPANEL_USER}:${CPANEL_TOKEN}`,
      },
      rejectUnauthorized: false,
    };

    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', (c) => data += c);
      res.on('end', () => {
        try {
          const json = JSON.parse(data);
          if (json.status === 1) {
            console.log(`[UPLOAD BERHASIL] ${remoteName}`);
            resolve(json);
          } else {
            console.log(`[UPLOAD GAGAL] ${remoteName}:`, json.errors || json.messages);
            reject(new Error(JSON.stringify(json)));
          }
        } catch (e) {
          console.log(`[PARSE ERROR] ${remoteName}:`, data.substring(0, 300));
          reject(e);
        }
      });
    });

    req.on('error', reject);
    form.pipe(req);
  });
}

uploadFile(FILE, 'index.php')
  .then(() => console.log('\n>>> SUKSES: File index.php berhasil di-update dan di-upload ke server!'))
  .catch((e) => console.error('\n>>> ERROR:', e.message));
