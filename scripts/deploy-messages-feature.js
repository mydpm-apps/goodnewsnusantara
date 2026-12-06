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
      rejectUnauthorized: false,
      timeout: 60000
    };

    console.log(`Mengunggah ${fileName} ke ${targetDir}...`);
    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => {
        try {
          const json = JSON.parse(data);
          if (json.status === 1) {
            console.log(` Berhasil mengunggah ${fileName}!`);
            resolve(json);
          } else {
            console.error(` Gagal mengunggah ${fileName}:`, json.errors || data);
            reject(new Error(JSON.stringify(json.errors)));
          }
        } catch(e) {
          console.log(` Respons upload ${fileName}:`, data.substring(0, 200));
          resolve(data);
        }
      });
    });

    req.on('error', (err) => {
      console.error(` Error upload ${fileName}:`, err);
      reject(err);
    });

    req.write(postDataHeader);
    req.write(fileData);
    req.write(postDataFooter);
    req.end();
  });
}

async function main() {
  try {
    // 1. Upload api/config.php
    await uploadFile('public_html/api', path.resolve('public/api/config.php'));

    // 2. Upload api/messages.php
    await uploadFile('public_html/api', path.resolve('public/api/messages.php'));

    // 3. Upload index.php
    await uploadFile('public_html', path.resolve('public/index.php'));

    console.log('\n Selesai mendistribusikan seluruh pembaruan fitur Message ke server live gents.my.id!');
  } catch(err) {
    console.error('Terjadi error saat deployment:', err);
  }
}

main();
