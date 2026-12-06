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
      hostname: HOST, port: 2083,
      path: '/execute/Fileman/upload_files',
      method: 'POST',
      headers: {
        'Authorization': `cpanel ${USER}:${TOKEN}`,
        'Content-Type': `multipart/form-data; boundary=${boundary}`,
        'Content-Length': contentLength
      },
      rejectUnauthorized: false, timeout: 60000
    };
    const req = https.request(options, (res) => {
      let d = '';
      res.on('data', c => d += c);
      res.on('end', () => {
        console.log(` Berhasil upload ${fileName}! Status: ${res.statusCode}`);
        resolve(d);
      });
    });
    req.on('error', e => { console.error(`Error ${fileName}:`, e); reject(e); });
    req.write(postDataHeader); req.write(fileData); req.write(postDataFooter); req.end();
  });
}

async function main() {
  try {
    console.log('Mengunggah finance_config.php, gentspay.php, dan studio/index.php...');
    await uploadFile('public_html/api', path.resolve('public/api/finance_config.php'));
    await uploadFile('public_html/api', path.resolve('public/api/gentspay.php'));
    await uploadFile('public_html/includes', path.resolve('public/includes/header1.php'));
    await uploadFile('public_html', path.resolve('public/index.php'));
    await uploadFile('public_html/studio', path.resolve('public/studio/index.php'));
    console.log('\nSelesai upload semua file gentsPay & Studio!');
  } catch(e) {
    console.error('Error:', e);
  }
}

main();
