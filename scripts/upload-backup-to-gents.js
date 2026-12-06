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

    console.log(`📤 Uploading ${fileName} (${(fileData.length / 1024 / 1024).toFixed(2)} MB)...`);

    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', (chunk) => { data += chunk; });
      res.on('end', () => {
        try {
          const parsed = JSON.parse(data);
          if (parsed.status === 1 || (parsed.data && parsed.data.succeeded > 0)) {
            console.log(`✅ Upload ${fileName} success!`);
            resolve(parsed);
          } else {
            console.error(`❌ Upload ${fileName} error:`, data);
            resolve({ error: data });
          }
        } catch (e) {
          resolve({ raw: data });
        }
      });
    });

    req.on('error', (err) => {
      console.error(`❌ Network error on ${fileName}:`, err.message);
      resolve({ error: err.message });
    });

    req.write(postDataHeader);
    req.write(fileData);
    req.write(postDataFooter);
    req.end();
  });
}

async function run() {
  const backupSource = 'C:\\Backups GNN - gents\\gnn-backup-20261115-121726.json';
  const restoreJsonDest = path.join('c:\\Users\\user\\antigravity\\GNN-site\\public\\api', 'gnn-backup-restore.json');
  
  // Copy to temp restore name
  fs.copyFileSync(backupSource, restoreJsonDest);

  console.log('1. Uploading updated public/api/config.php...');
  await uploadFile('/home/gents/public_html/api', 'c:\\Users\\user\\antigravity\\GNN-site\\public\\api\\config.php');

  console.log('2. Uploading public/api/restore-runner.php...');
  await uploadFile('/home/gents/public_html/api', 'c:\\Users\\user\\antigravity\\GNN-site\\public\\api\\restore-runner.php');

  console.log('3. Uploading backup file (8 MB) directly to /home/gents/public_html/api...');
  await uploadFile('/home/gents/public_html/api', restoreJsonDest);

  console.log('All files uploaded. Ready to execute restore on server!');
}

run().catch(console.error);
