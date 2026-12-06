import https from 'https';
import fs from 'fs';
import path from 'path';

const HOST = 'cpanel.shodns.in';
const USER = 'gents';
const TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

function uploadFile(targetDir, localFilePath) {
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

    console.log(`Uploading ${fileName} -> ${targetDir}...`);
    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', (chunk) => { data += chunk; });
      res.on('end', () => {
        try { resolve(JSON.parse(data)); } catch { resolve(data); }
      });
    });

    req.on('error', reject);
    req.write(postDataHeader);
    req.write(fileData);
    req.write(postDataFooter);
    req.end();
  });
}

async function run() {
  console.log("=== 1. Uploading users_2000.tsv & seed_2000_users.php ===");
  await uploadFile('/home/gents/public_html/api', 'public/api/users_2000.tsv');
  await uploadFile('/home/gents/public_html/api', 'public/api/seed_2000_users.php');

  console.log("=== 2. Executing seed_2000_users.php on live server ===");
  const options = {
    hostname: 'gents.my.id',
    path: '/api/seed_2000_users.php',
    headers: { 'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)' }
  };

  await new Promise((resolve) => {
    https.get(options, (res) => {
      let d = '';
      res.on('data', c => d += c);
      res.on('end', () => {
        console.log("Status:", res.statusCode);
        console.log("Response:", d);
        resolve();
      });
    }).on('error', (e) => {
      console.error("Error:", e.message);
      resolve();
    });
  });

  // Kunci script seeder setelah selesai
  console.log("=== 3. Locking seed_2000_users.php ===");
  fs.writeFileSync('public/api/seed_2000_users.php', "<?php\nhttp_response_code(403);\nexit('Access Denied');\n");
  await uploadFile('/home/gents/public_html/api', 'public/api/seed_2000_users.php');
  console.log("Done!");
}

run().catch(console.error);
