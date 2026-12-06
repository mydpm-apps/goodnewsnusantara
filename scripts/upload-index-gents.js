import https from 'https';
import fs from 'fs';
import path from 'path';

const HOST = 'cpanel.shodns.in';
const USER = 'gents';
const TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

async function uploadFile(targetDir, localFilePath) {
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

  return new Promise((resolve, reject) => {
    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', (chunk) => { data += chunk; });
      res.on('end', () => {
        try {
          const json = JSON.parse(data);
          if (json.status === 1) {
            console.log(`✅ Upload ${fileName} success!`);
            resolve(true);
          } else {
            console.error(`❌ Upload ${fileName} failed:`, json.errors || json);
            resolve(false);
          }
        } catch (e) {
          console.error(`❌ Upload ${fileName} parse error:`, data);
          resolve(false);
        }
      });
    });

    req.on('error', (err) => {
      console.error(`❌ Request error on ${fileName}:`, err);
      reject(err);
    });

    req.write(postDataHeader);
    req.write(fileData);
    req.write(postDataFooter);
    req.end();
  });
}

async function main() {
  await uploadFile('/home/gents/public_html', 'public/index.php');
  console.log('Done uploading index.php to gents.my.id');
}

main();
