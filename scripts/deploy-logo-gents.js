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

    console.log(`📤 Uploading ${fileName} -> ${targetDir}...`);
    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', (chunk) => { data += chunk; });
      res.on('end', () => {
        try {
          const parsed = JSON.parse(data);
          const ok = parsed.status === 1;
          console.log(`  ${ok ? '✅' : '❌'} ${fileName}: ${ok ? 'OK' : JSON.stringify(parsed.errors)}`);
          resolve(parsed);
        } catch (e) {
          console.log(`  ⚠️  ${fileName}: ${data.substring(0, 100)}`);
          resolve(data);
        }
      });
    });

    req.on('error', (e) => { console.error('  ❌ Error:', e.message); reject(e); });
    req.write(postDataHeader);
    req.write(fileData);
    req.write(postDataFooter);
    req.end();
  });
}

async function mkDir(dirPath) {
  return new Promise((resolve) => {
    const postBody = `homedir=%2Fhome%2Fgents&path=${encodeURIComponent(dirPath)}&perms=0755`;
    const options = {
      hostname: HOST,
      port: 2083,
      path: '/execute/Fileman/mkdir',
      method: 'POST',
      headers: {
        'Authorization': `cpanel ${USER}:${TOKEN}`,
        'Content-Type': 'application/x-www-form-urlencoded',
        'Content-Length': Buffer.byteLength(postBody)
      },
      rejectUnauthorized: false
    };
    const req = https.request(options, (res) => {
      let d = '';
      res.on('data', c => d += c);
      res.on('end', () => {
        try {
          const r = JSON.parse(d);
          console.log(`📁 mkdir ${dirPath}: ${r.status === 1 ? 'OK' : d.substring(0, 80)}`);
        } catch { console.log(`📁 mkdir ${dirPath}: done`); }
        resolve();
      });
    });
    req.on('error', () => resolve());
    req.write(postBody);
    req.end();
  });
}

async function run() {
  // Create logo directories on server
  console.log('\n=== 1. Creating Logo Directories ===');
  await mkDir('/public_html/NewLogoGNN');
  await mkDir('/public_html/logo_gents');

  // Upload GNN logo files
  console.log('\n=== 2. Uploading GNN Logos (NewLogoGNN) ===');
  await uploadFile('/home/gents/public_html/NewLogoGNN', 'public/NewLogoGNN/HeaderH.jpg');
  await uploadFile('/home/gents/public_html/NewLogoGNN', 'public/NewLogoGNN/HeaderW.jpg');

  // Upload Gents logo files
  console.log('\n=== 3. Uploading Gents Logos (logo_gents) ===');
  await uploadFile('/home/gents/public_html/logo_gents', 'public/logo_gents/logogents_bh.jpg');
  await uploadFile('/home/gents/public_html/logo_gents', 'public/logo_gents/logogents_bw.jpg');

  // Upload updated index.php
  console.log('\n=== 4. Deploying Updated index.php ===');
  await uploadFile('/home/gents/public_html', 'public/index.php');

  console.log('\n=== ✅ DEPLOYMENT SELESAI ===');
}

run().catch(console.error);
