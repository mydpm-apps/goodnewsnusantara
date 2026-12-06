import fs from 'fs';

const CPANEL_HOST = 'cpanel.shodns.in';
const CPANEL_PORT = 2083;
const CPANEL_USER = 'gents';
const CPANEL_TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

async function uploadFile(localPath, remoteDir, remoteName) {
  const fileContent = fs.readFileSync(localPath);
  const boundary = '----FormBoundary' + Math.random().toString(36).substring(2);
  const body = Buffer.concat([
    Buffer.from(`--${boundary}\r\nContent-Disposition: form-data; name="dir"\r\n\r\n${remoteDir}\r\n`),
    Buffer.from(`--${boundary}\r\nContent-Disposition: form-data; name="overwrite"\r\n\r\n1\r\n`),
    Buffer.from(`--${boundary}\r\nContent-Disposition: form-data; name="file-1"; filename="${remoteName}"\r\nContent-Type: application/octet-stream\r\n\r\n`),
    fileContent,
    Buffer.from(`\r\n--${boundary}--\r\n`)
  ]);

  const res = await fetch(`https://${CPANEL_HOST}:${CPANEL_PORT}/execute/Fileman/upload_files`, {
    method: 'POST',
    headers: {
      'Authorization': `cpanel ${CPANEL_USER}:${CPANEL_TOKEN}`,
      'Content-Type': `multipart/form-data; boundary=${boundary}`
    },
    body
  });
  const data = await res.json();
  console.log(remoteName, '=>', data.status === 1 ? 'SUCCESS' : JSON.stringify(data));
}

await uploadFile('public/index.php', '/home/gents/public_html', 'index.php');
await uploadFile('public/robots.php', '/home/gents/public_html', 'robots.php');
await uploadFile('public/.htaccess', '/home/gents/public_html', '.htaccess');
