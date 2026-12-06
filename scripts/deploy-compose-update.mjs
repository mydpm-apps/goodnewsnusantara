import fs from 'fs';
import https from 'https';

const cpanelConfig = {
  host: 'cpanel.shodns.in',
  port: 2083,
  user: 'gents',
  token: '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP',
  docRoot: '/home/gents/public_html'
};

function uploadFile(localPath, remoteDir, remoteFileName) {
  return new Promise((resolve, reject) => {
    const fileContent = fs.readFileSync(localPath);
    const boundary = '----WebKitFormBoundary' + Math.random().toString(36).substring(2);

    let header = `--${boundary}\r\n`;
    header += `Content-Disposition: form-data; name="dir"\r\n\r\n${remoteDir}\r\n`;
    header += `--${boundary}\r\n`;
    header += `Content-Disposition: form-data; name="file-0"; filename="${remoteFileName}"\r\n`;
    header += `Content-Type: application/octet-stream\r\n\r\n`;

    const footer = `\r\n--${boundary}--\r\n`;

    const payload = Buffer.concat([
      Buffer.from(header, 'utf8'),
      fileContent,
      Buffer.from(footer, 'utf8')
    ]);

    const req = https.request({
      hostname: cpanelConfig.host,
      port: cpanelConfig.port,
      path: '/execute/Fileman/upload_files',
      method: 'POST',
      headers: {
        'Authorization': `cpanel ${cpanelConfig.user}:${cpanelConfig.token}`,
        'Content-Type': `multipart/form-data; boundary=${boundary}`,
        'Content-Length': payload.length
      },
      rejectUnauthorized: false
    }, (res) => {
      let data = '';
      res.on('data', (chunk) => data += chunk);
      res.on('end', () => {
        try {
          const parsed = JSON.parse(data);
          if (parsed.status === 1) {
            console.log(`${remoteFileName} => SUCCESS`);
            resolve(parsed);
          } else {
            console.error(`${remoteFileName} => FAILED:`, parsed.errors);
            reject(new Error(JSON.stringify(parsed.errors)));
          }
        } catch (e) {
          console.log(`${remoteFileName} Raw:`, data.slice(0, 300));
          resolve(data);
        }
      });
    });

    req.on('error', reject);
    req.write(payload);
    req.end();
  });
}

async function main() {
  console.log('Uploading updated public/index.php and public/api/feeds.php...');
  await uploadFile('public/index.php', cpanelConfig.docRoot, 'index.php');
  await uploadFile('public/api/feeds.php', `${cpanelConfig.docRoot}/api`, 'feeds.php');
  console.log('Deployment complete!');
}

main().catch(err => {
  console.error('Upload error:', err);
  process.exit(1);
});
