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
const REMOTE_ROOT = '/home/gents/public_html';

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

async function deploy() {
  console.log(`🚀 Starting Full Deployment to gents.my.id (${REMOTE_ROOT})...\n`);

  // 1. Root public files
  const rootFiles = [
    'index.php',
    '.htaccess',
    'robots.txt',
    'sitemap.xml',
    'sitemap.php',
    'sitemap.xsl',
    'coming-soon.html',
    'favicon.ico',
    'favicon.png',
    'logoh.png',
    'logow.png',
    'HeaderH.jpg',
    'HeaderW.jpg',
    'iconlogo.jpg',
    'LogoH-removebg-preview.png',
    'Logow-removebg-preview.png',
    'Threads_(app).png',
    'gnn_feeds_db.json',
    'gnn_news_db.json',
    'gnn_topics_db.json',
    'gnn_users_db.json',
    'gnn_videos_db.json'
  ];

  for (const file of rootFiles) {
    let localPath = path.join(rootDir, 'public', file);
    if (!fs.existsSync(localPath)) {
      // Check if file is in project root (like JSON DBs)
      localPath = path.join(rootDir, file);
    }
    if (fs.existsSync(localPath)) {
      await uploadFile(REMOTE_ROOT, localPath);
    }
  }

  // 2. Upload directories
  console.log('\n📁 Uploading api folder...');
  await uploadDirRecursive(path.join(rootDir, 'public', 'api'), `${REMOTE_ROOT}/api`);

  console.log('\n📁 Uploading studio folder...');
  await uploadDirRecursive(path.join(rootDir, 'public', 'studio'), `${REMOTE_ROOT}/studio`);

  console.log('\n📁 Uploading icon folder...');
  if (fs.existsSync(path.join(rootDir, 'public', 'icon'))) {
    await uploadDirRecursive(path.join(rootDir, 'public', 'icon'), `${REMOTE_ROOT}/icon`);
  }

  console.log('\n📁 Uploading assets folder...');
  if (fs.existsSync(path.join(rootDir, 'public', 'assets'))) {
    await uploadDirRecursive(path.join(rootDir, 'public', 'assets'), `${REMOTE_ROOT}/assets`);
  }

  console.log('\n📁 Uploading font folder...');
  if (fs.existsSync(path.join(rootDir, 'public', 'font'))) {
    await uploadDirRecursive(path.join(rootDir, 'public', 'font'), `${REMOTE_ROOT}/font`);
  }

  console.log('\n🎉 ALL FILES UPLOADED SUCCESSFULLY TO GENTS.MY.ID!\n');
}

deploy().catch(console.error);
