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
        try {
          resolve(JSON.parse(data));
        } catch (e) {
          resolve(data);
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

async function run() {
  console.log("=== 1. Uploading API & Helper Files ===");
  await uploadFile('/home/gents/public_html/api', 'public/api/badge_helper.php');
  await uploadFile('/home/gents/public_html/api', 'public/api/verifications.php');
  await uploadFile('/home/gents/public_html/api', 'public/api/setup_verifications_db.php');

  console.log("=== 2. Uploading index.php & studio/index.php ===");
  await uploadFile('/home/gents/public_html', 'public/index.php');
  await uploadFile('/home/gents/public_html/studio', 'public/studio/index.php');

  console.log("=== 3. Executing setup_verifications_db.php on server ===");
  const options = {
    hostname: 'gents.my.id',
    path: '/api/setup_verifications_db.php',
    headers: { 'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)' }
  };
  https.get(options, (res) => {
    let d = '';
    res.on('data', c => d += c);
    res.on('end', () => {
      console.log("Setup DB Status:", res.statusCode);
      console.log("Setup DB Response:", d);
    });
  });
}

run().catch(console.error);
