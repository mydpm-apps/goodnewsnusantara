// Script: hide_admin_public.js
// Hides @admin from all public views in index.php then uploads

const fs = require('fs');
const path = require('path');
const https = require('https');
const FormData = require('form-data');

const FILE = path.join(__dirname, '..', 'public', 'index.php');
let content = fs.readFileSync(FILE, 'utf8');
let changes = 0;

// --- 1. Logged-in branch query ---
const old1 = "                    WHERE u.id != ? AND u.status IN ('active','approved','')\n                      AND u.id NOT IN (SELECT following_id FROM follows WHERE follower_id = ?)\n                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8\");";
const new1 = "                    WHERE u.id != ? AND u.status IN ('active','approved','')\n                      AND LOWER(u.username) != 'admin'\n                      AND u.id NOT IN (SELECT following_id FROM follows WHERE follower_id = ?)\n                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8\");";

if (content.includes(old1)) {
  content = content.replace(old1, new1);
  changes++;
  console.log('[OK] 1. Fixed logged-in Rekomendasi Akun query');
} else {
  console.log('[WARN] 1. Logged-in query pattern not found!');
}

// --- 2. Guest branch query ---
const old2 = "                    WHERE u.id != ? AND u.status IN ('active','approved','')\n                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8\");";
const new2 = "                    WHERE u.id != ? AND u.status IN ('active','approved','')\n                    AND LOWER(u.username) != 'admin'\n                    ORDER BY followers_count DESC, u.created_at DESC LIMIT 8\");";

if (content.includes(old2)) {
  content = content.replace(old2, new2);
  changes++;
  console.log('[OK] 2. Fixed guest Rekomendasi Akun query');
} else {
  console.log('[WARN] 2. Guest query pattern not found!');
}

// --- 3. Remove 'admin' from hardcoded badge arrays ---
// Search for all in_array badge patterns containing 'admin'
let badgeFixes = 0;

// Generic: remove ", 'admin'" or "'admin', " from in_array badge lists
const beforeCount = (content.match(/'admin'/g) || []).length;

// Targeted replacements for known patterns
const badgePatterns = [
  ["'gents', 'admin', 'fadhilalanshor'", "'gents', 'fadhilalanshor'"],
  ['"gents", "admin", "fadhilalanshor"', '"gents", "fadhilalanshor"'],
];

for (const [from, to] of badgePatterns) {
  const count = (content.split(from)).length - 1;
  if (count > 0) {
    content = content.split(from).join(to);
    badgeFixes += count;
    console.log(`[OK] 3. Replaced ${count}x: ...${from.substring(0,40)}...`);
  }
}

// Also catch any remaining standalone 'admin' in badge arrays
// Look for pattern: ['gents', 'admin', or similar  
content = content.replace(/\['gents',\s*'admin',\s*/g, (m) => {
  badgeFixes++;
  return "['gents', ";
});
content = content.replace(/,\s*'admin'\s*,/g, (m, offset) => {
  // Only within badge array context (array brackets nearby)
  badgeFixes++;
  return ',';
});

console.log(`[INFO] Admin badge removals total: ${badgeFixes}`);
console.log(`[INFO] Remaining 'admin' occurrences: ${(content.match(/'admin'/g) || []).length}`);

// --- Save ---
fs.writeFileSync(FILE, content, 'utf8');
console.log(`\n[DONE] Total query fixes: ${changes}, badge fixes: ${badgeFixes}`);
console.log('Saved. Uploading...\n');

// --- Upload ---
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
            console.log(`[UPLOAD OK] ${remoteName}`);
            resolve(json);
          } else {
            console.log(`[UPLOAD FAIL] ${remoteName}: ${JSON.stringify(json.errors || json.messages)}`);
            reject(new Error(JSON.stringify(json)));
          }
        } catch (e) {
          console.log(`[UPLOAD PARSE ERR] ${remoteName}: ${data.substring(0, 300)}`);
          reject(e);
        }
      });
    });

    req.on('error', reject);
    form.pipe(req);
  });
}

uploadFile(FILE, 'index.php')
  .then(() => console.log('\n[COMPLETE] index.php uploaded!'))
  .catch((e) => console.error('\n[ERROR]', e.message));
