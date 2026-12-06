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
          console.log(`  ${parsed.status === 1 ? '✅' : '❌'} ${fileName}: ${parsed.status === 1 ? 'OK' : JSON.stringify(parsed.errors)}`);
          resolve(parsed);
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
  console.log("=== 1. Uploading Gentsight Includes ===");
  await uploadFile('/home/gents/public_html/gentsight/includes', 'public/gentsight/includes/header.php');
  await uploadFile('/home/gents/public_html/gentsight/includes', 'public/gentsight/includes/footer.php');

  console.log("=== 2. Uploading Gentsight Root Files (No /admin) ===");
  await uploadFile('/home/gents/public_html/gentsight', 'public/gentsight/index.php');
  await uploadFile('/home/gents/public_html/gentsight', 'public/gentsight/proyek-baru.php');
  await uploadFile('/home/gents/public_html/gentsight', 'public/gentsight/proyek-detail.php');
  await uploadFile('/home/gents/public_html/gentsight', 'public/gentsight/keuangan-dompet-baru.php');
  await uploadFile('/home/gents/public_html/gentsight', 'public/gentsight/keuangan-transaksi-baru.php');
  await uploadFile('/home/gents/public_html/gentsight', 'public/gentsight/users-edit.php');

  console.log("=== 3. Uploading Studio Index ===");
  await uploadFile('/home/gents/public_html/studio', 'public/studio/index.php');

  console.log("=== ✅ DEPLOYMENT COMPLETED ===");
}

run().catch(console.error);
