import https from 'https';
import fs from 'fs';
import path from 'path';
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

function createDirAPI2(parentPath, folderName) {
  return new Promise((resolve) => {
    const params = new URLSearchParams({
      cpanel_jsonapi_user: USER,
      cpanel_jsonapi_apiversion: '2',
      cpanel_jsonapi_module: 'Fileman',
      cpanel_jsonapi_func: 'mkdir',
      path: parentPath,
      name: folderName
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

    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', (chunk) => { data += chunk; });
      res.on('end', () => {
        try { resolve(JSON.parse(data)); } catch (e) { resolve({ raw: data }); }
      });
    });

    req.on('error', () => resolve(null));
    req.end();
  });
}

function deleteFileAPI2(dir, fileName) {
  return new Promise((resolve) => {
    const params = new URLSearchParams({
      cpanel_jsonapi_user: USER,
      cpanel_jsonapi_apiversion: '2',
      cpanel_jsonapi_module: 'Fileman',
      cpanel_jsonapi_func: 'fileop',
      op: 'unlink',
      sourcefiles: `${dir}/${fileName}`,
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

    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', (chunk) => { data += chunk; });
      res.on('end', () => {
        try { resolve(JSON.parse(data)); } catch (e) { resolve({ raw: data }); }
      });
    });

    req.on('error', () => resolve(null));
    req.end();
  });
}

async function deployPhpNative() {
  console.log('🚀 Deploying Full PHP Native website to cPanel (gnn.web.id)...');

  // 1. Ensure studio folder exists
  await createDirAPI2('/home/goodnews/public_html', 'studio');

  // 2. Upload index.php and core root files
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'public', 'index.php'));
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'public', '.htaccess'));
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'public', 'robots.txt'));
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'public', 'sitemap.xml'));
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'public', 'sitemap.php'));
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'public', 'logoh.png'));
  await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'public', 'logow.png'));

  // Ensure icon directory exists and upload cropped logos
  await createDirAPI2('/home/goodnews/public_html', 'icon');
  await uploadFile('/home/goodnews/public_html/icon', path.join(rootDir, 'public', 'icon', 'logoh.png'));
  await uploadFile('/home/goodnews/public_html/icon', path.join(rootDir, 'public', 'icon', 'logow.png'));

  // Upload new brand assets & icons
  const newAssets = [
    'HeaderH.jpg',
    'HeaderW.jpg',
    'iconlogo.jpg',
    'LogoH-removebg-preview.png',
    'Logow-removebg-preview.png',
    'Threads_(app).png'
  ];
  for (const asset of newAssets) {
    await uploadFile('/home/goodnews/public_html', path.join(rootDir, 'public', asset));
    await uploadFile('/home/goodnews/public_html/icon', path.join(rootDir, 'public', 'icon', asset));
  }

  // 3. Upload studio/index.php
  await uploadFile('/home/goodnews/public_html/studio', path.join(rootDir, 'public', 'studio', 'index.php'));

  // 4. Upload updated api files
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'ddos-guard.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'security.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'config.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'auth.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'gallery.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'news.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'articles.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'videos.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'affiliate-scrape.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'track.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'cover.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'follow.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'notifications.php'));
  await uploadFile('/home/goodnews/public_html/api', path.join(rootDir, 'public', 'api', 'feeds.php'));

  // 5. Delete index.html so index.php is served directly
  console.log('🗑️ Removing old index.html from cPanel to let index.php take over...');
  await deleteFileAPI2('/home/goodnews/public_html', 'index.html');

  console.log('\n🎉 ================================================');
  console.log('🎉 DEPLOY FULL PHP NATIVE SUKSES TOTAL!');
  console.log('🎉 Website sekarang 100% PHP Native & MySQL.');
  console.log('🎉 Domain: https://gnn.web.id/');
  console.log('🎉 Studio: https://gnn.web.id/studio/');
  console.log('🎉 ================================================\n');
}

deployPhpNative().catch(console.error);
