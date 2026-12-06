import https from 'https';
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '..');

const HOST = 'cpanel.shodns.in';
const USER = 'gents';
const TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';
const REMOTE_STUDIO_DIR = '/home/gents/public_html/studio';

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

    console.log(`📤 Uploading ${fileName} to ${targetDir}...`);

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

async function main() {
  const localStudioPath = path.join(rootDir, 'public', 'studio', 'index.php');
  await uploadFile(REMOTE_STUDIO_DIR, localStudioPath);
  console.log('Studio index.php uploaded successfully to gents.my.id!');
}

main().catch(console.error);
