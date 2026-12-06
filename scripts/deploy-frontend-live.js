import https from 'https';
import fs from 'fs';
import path from 'path';
import { execSync } from 'child_process';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '..');

const HOST = 'karya.kreasi.org';
const USER = 'goodnews';
const TOKEN = 'GL15BN4U6TRLQKLL987BAHC0WYSS99VB';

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
            reject(new Error(`Upload failed: ${data}`));
          }
        } catch (e) {
          resolve({ raw: data });
        }
      });
    });

    req.on('error', reject);
    req.write(postDataHeader);
    req.write(fileData);
    req.write(postDataFooter);
    req.end();
  });
}

function extractZip(sourceZipFileName, destDir) {
  return new Promise((resolve, reject) => {
    const params = new URLSearchParams({
      cpanel_jsonapi_user: USER,
      cpanel_jsonapi_apiversion: '2',
      cpanel_jsonapi_module: 'Fileman',
      cpanel_jsonapi_func: 'fileop',
      op: 'extract',
      sourcefiles: sourceZipFileName,
      destdir: destDir,
      doublecheck: '1'
    }).toString();

    const options = {
      hostname: HOST,
      port: 2083,
      path: `/json-api/cpanel?${params}`,
      method: 'GET',
      headers: {
        'Authorization': `cpanel ${USER}:${TOKEN}`
      },
      rejectUnauthorized: false
    };

    console.log(`📦 Extracting ${sourceZipFileName} to ${destDir}...`);

    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', (chunk) => { data += chunk; });
      res.on('end', () => {
        try {
          const parsed = JSON.parse(data);
          console.log(`✅ Extracted ${sourceZipFileName} successfully!`);
          resolve(parsed);
        } catch (e) {
          resolve({ raw: data });
        }
      });
    });

    req.on('error', reject);
    req.end();
  });
}

async function runDeploy() {
  console.log('🚀 Starting live deploy to cPanel shared hosting (gnn.web.id)...');

  // Zip dist folder
  const zipPath = path.join(rootDir, 'dist_live.zip');
  execSync(`powershell -Command "Compress-Archive -Path dist\\* -DestinationPath dist_live.zip -Force"`, { cwd: rootDir, stdio: 'inherit' });

  // Upload and extract
  await uploadFile('/home/goodnews', zipPath);
  await extractZip('dist_live.zip', '/home/goodnews/public_html');

  // Direct upload of critical root files (.htaccess, robots.txt, sitemap.xml, sitemap.php)
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'dist', '.htaccess'));
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'dist', 'robots.txt'));
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'dist', 'sitemap.xml'));
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'dist', 'sitemap.php'));
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'dist', 'index.html'));

  console.log('\n🎉 Deploy completed successfully!');
}

runDeploy().catch(console.error);
