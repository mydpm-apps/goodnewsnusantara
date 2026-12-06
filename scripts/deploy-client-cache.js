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
    let postDataHeader = `--${boundary}\r\nContent-Disposition: form-data; name="dir"\r\n\r\n${targetDir}\r\n--${boundary}\r\nContent-Disposition: form-data; name="overwrite"\r\n\r\n1\r\n--${boundary}\r\nContent-Disposition: form-data; name="file-0"; filename="${fileName}"\r\nContent-Type: application/octet-stream\r\n\r\n`;
    const postDataFooter = `\r\n--${boundary}--\r\n`;
    const contentLength = Buffer.byteLength(postDataHeader) + fileData.length + Buffer.byteLength(postDataFooter);

    const options = {
      hostname: HOST, port: 2083, path: '/execute/Fileman/upload_files', method: 'POST',
      headers: {
        'Authorization': `cpanel ${USER}:${TOKEN}`,
        'Content-Type': `multipart/form-data; boundary=${boundary}`,
        'Content-Length': contentLength
      },
      rejectUnauthorized: false
    };

    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', c => data += c);
      res.on('end', () => {
        try {
          const p = JSON.parse(data);
          console.log(`  ${p.status===1?'✅':'❌'} ${fileName} -> ${targetDir}`);
          resolve(p);
        } catch { resolve(data); }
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
  console.log("=== Deploying Client-Side Local Cache Architecture ===");
  await uploadFile('/home/gents/public_html', 'public/.htaccess');
  await uploadFile('/home/gents/public_html', 'public/sw.js');
  await uploadFile('/home/gents/public_html/js', 'public/js/local-cache.js');
  await uploadFile('/home/gents/public_html', 'public/index.php');
  console.log("=== ✅ DEPLOYMENT COMPLETED ===");
}
run().catch(console.error);
