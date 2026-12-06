import { readFileSync } from 'fs';
import https from 'https';

const CPANEL_HOST = 'cpanel.shodns.in';
const CPANEL_PORT = 2083;
const CPANEL_USER = 'gents';
const CPANEL_TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

function uploadFile(localPath, remoteDir, remoteFilename) {
  return new Promise((resolve, reject) => {
    const fileContent = readFileSync(localPath);
    const boundary = '----GNNBoundary' + Date.now().toString(16);

    const parts = [
      Buffer.from(`--${boundary}\r\nContent-Disposition: form-data; name="file-1"; filename="${remoteFilename}"\r\nContent-Type: application/octet-stream\r\n\r\n`),
      fileContent,
      Buffer.from(`\r\n--${boundary}--\r\n`)
    ];
    const body = Buffer.concat(parts);

    console.log(`Uploading ${remoteFilename} (${fileContent.length} bytes) to dir: ${remoteDir}`);

    const options = {
      hostname: CPANEL_HOST,
      port: CPANEL_PORT,
      path: `/execute/Fileman/upload_files?dir=${encodeURIComponent(remoteDir)}&allow_overwrite=1`,
      method: 'POST',
      headers: {
        'Authorization': `cpanel ${CPANEL_USER}:${CPANEL_TOKEN}`,
        'Content-Type': `multipart/form-data; boundary=${boundary}`,
        'Content-Length': body.length,
      },
      rejectUnauthorized: false,
    };

    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => {
        console.log('Raw response:', data.slice(0, 600));
        try {
          const json = JSON.parse(data);
          if (json.status === 1) { resolve(json); }
          else { reject(new Error(JSON.stringify(json))); }
        } catch(e) { reject(e); }
      });
    });
    req.on('error', reject);
    req.write(body);
    req.end();
  });
}

// Upload badge_helper.php first
await uploadFile(
  'c:\\Users\\user\\antigravity\\GNN-site\\public\\api\\badge_helper.php',
  '/home/gents/public_html/api',
  'badge_helper.php'
);
console.log('badge_helper.php done!');
