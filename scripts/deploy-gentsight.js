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

    console.log(`📤 Uploading ${fileName}...`);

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

function createDir(dirPath) {
  return new Promise((resolve) => {
    const parentDir = path.dirname(dirPath).replace(/\\/g, '/');
    const dirName = path.basename(dirPath);

    const params = new URLSearchParams({
      dir: parentDir,
      name: dirName
    }).toString();

    const options = {
      hostname: HOST,
      port: 2083,
      path: '/execute/Fileman/create_folder',
      method: 'POST',
      headers: {
        'Authorization': `cpanel ${USER}:${TOKEN}`,
        'Content-Type': 'application/x-www-form-urlencoded',
        'Content-Length': Buffer.byteLength(params)
      },
      rejectUnauthorized: false
    };

    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', c => data += c);
      res.on('end', () => resolve(data));
    });
    req.on('error', resolve);
    req.write(params);
    req.end();
  });
}

async function uploadDirRecursive(localDir, remoteDir) {
  await createDir(remoteDir);
  const items = fs.readdirSync(localDir);

  for (const item of items) {
    const localPath = path.join(localDir, item);
    const stat = fs.statSync(localPath);

    if (stat.isDirectory()) {
      await uploadDirRecursive(localPath, `${remoteDir}/${item}`);
    } else {
      await uploadFile(remoteDir, localPath);
    }
  }
}

async function main() {
  console.log('🚀 Deploying gentsight module to /home/gents/public_html/gentsight...');
  await uploadDirRecursive('public/gentsight', '/home/gents/public_html/gentsight');

  console.log('\n🚀 Uploading updated public/studio/index.php...');
  await uploadFile('/home/gents/public_html/studio', 'public/studio/index.php');

  console.log('\n🎉 GENTSIGHT MODULE & STUDIO DEPLOYED SUCCESSFULLY!');
}

main().catch(console.error);
