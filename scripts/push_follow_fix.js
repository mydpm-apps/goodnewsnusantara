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

    console.log(`Uploading ${fileName} to ${targetDir}...`);
    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => {
        try {
          const json = JSON.parse(data);
          if (json.errors && json.errors.length > 0) {
            console.error(`  ERROR: ${json.errors.join(', ')}`);
          } else {
            console.log(`  OK: ${fileName} uploaded successfully`);
          }
        } catch(e) {
          console.log(`  Response: ${data.substring(0, 200)}`);
        }
        resolve(data);
      });
    });

    req.on('error', err => {
      console.error(`Error ${fileName}:`, err.message);
      resolve(null);
    });

    req.write(postDataHeader);
    req.write(fileData);
    req.write(postDataFooter);
    req.end();
  });
}

async function run() {
  console.log('=== Uploading follow.php fix ===');
  await uploadFile('/home/gents/public_html/api', 'public/api/follow.php');
  console.log('\nDone! Now testing follow API...');
  
  // Quick test
  await new Promise(r => setTimeout(r, 1500));
  
  await new Promise((resolve) => {
    const req = https.request({
      hostname: 'gents.my.id',
      path: '/api/follow.php?action=check&target_user_id=usr-1',
      method: 'GET',
      headers: { 'User-Agent': 'GNN-Test/1.0' },
      rejectUnauthorized: false
    }, res => {
      let d = '';
      res.on('data', c => d += c);
      res.on('end', () => {
        console.log(`Follow API test (HTTP ${res.statusCode}):`, d.substring(0, 300));
        resolve();
      });
    });
    req.on('error', e => { console.log('Test error:', e.message); resolve(); });
    req.end();
  });
}

run().catch(console.error);
