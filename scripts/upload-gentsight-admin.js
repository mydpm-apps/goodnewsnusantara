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
          const parsed = JSON.parse(data);
          if (parsed.status === 1) {
            console.log(`✅ Upload ${fileName} to ${targetDir} success!`);
            resolve(true);
          } else {
            console.error(`❌ Upload ${fileName} failed:`, parsed.errors || data);
            resolve(false);
          }
        } catch (e) {
          console.error(`❌ Parse error:`, data);
          resolve(false);
        }
      });
    });
    req.on('error', (e) => { console.error(`❌ Request error:`, e); reject(e); });
    req.write(postDataHeader);
    req.write(fileData);
    req.end(postDataFooter);
  });
}

(async () => {
  await uploadFile('/home/gents/public_html/gentsight', 'public/gentsight/.htaccess');
  await uploadFile('/home/gents/public_html/gentsight', 'public/gentsight/index.php');
  await uploadFile('/home/gents/public_html/gentsight', 'public/gentsight/dashboard.php');
  await uploadFile('/home/gents/public_html/gentsight/includes', 'public/gentsight/includes/header.php');
  await uploadFile('/home/gents/public_html/gentsight/includes', 'public/gentsight/includes/footer.php');
  await uploadFile('/home/gents/public_html/gentsight/includes', 'public/gentsight/includes/auth.php');
  await uploadFile('/home/gents/public_html/gentsight/includes', 'public/gentsight/includes/db.php');
  await uploadFile('/home/gents/public_html/gentsight/admin', 'public/gentsight/admin/invoice.php');
  await uploadFile('/home/gents/public_html/gentsight/admin', 'public/gentsight/admin/index.php');
  await uploadFile('/home/gents/public_html/gentsight/admin', 'public/gentsight/admin/proyek-baru.php');
  await uploadFile('/home/gents/public_html/gentsight/admin', 'public/gentsight/admin/proyek-detail.php');
  await uploadFile('/home/gents/public_html/gentsight/admin', 'public/gentsight/admin/users-edit.php');
  await uploadFile('/home/gents/public_html/gentsight/admin', 'public/gentsight/admin/keuangan-dompet-baru.php');
  await uploadFile('/home/gents/public_html/gentsight/admin', 'public/gentsight/admin/keuangan-transaksi-baru.php');
})();
