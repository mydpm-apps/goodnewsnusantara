import https from 'https';
import fs from 'fs';
import path from 'path';

const CP_USER = 'gents';
const CP_PASS = 'Fadhil12052003*';
const CP_HOST = 'cpanel.shodns.in';
const CP_PORT = 2083;

const filesToUpload = [
    { local: 'public/index.php', remoteDir: '/home/gents/public_html', name: 'index.php' },
    { local: 'public/api/feeds.php', remoteDir: '/home/gents/public_html/api', name: 'feeds.php' },
    { local: 'public/api/share.php', remoteDir: '/home/gents/public_html/api', name: 'share.php' }
];

async function uploadFile({ local, remoteDir, name }) {
    console.log(`Uploading ${name} to ${remoteDir}...`);
    const content = fs.readFileSync(local);
    const boundary = '----WebKitFormBoundary' + Math.random().toString(36).substring(2);

    const pre = Buffer.from(
        `--${boundary}\r\n` +
        `Content-Disposition: form-data; name="dir"\r\n\r\n${remoteDir}\r\n` +
        `--${boundary}\r\n` +
        `Content-Disposition: form-data; name="file-0"; filename="${name}"\r\n` +
        `Content-Type: application/octet-stream\r\n\r\n`
    );
    const post = Buffer.from(`\r\n--${boundary}--\r\n`);
    const payload = Buffer.concat([pre, content, post]);

    return new Promise((resolve, reject) => {
        const req = https.request({
            hostname: CP_HOST,
            port: CP_PORT,
            path: '/execute/Fileman/upload_files',
            method: 'POST',
            headers: {
                'Authorization': 'Basic ' + Buffer.from(CP_USER + ':' + CP_PASS).toString('base64'),
                'Content-Type': 'multipart/form-data; boundary=' + boundary,
                'Content-Length': payload.length
            },
            rejectUnauthorized: false
        }, (res) => {
            let resData = '';
            res.on('data', chunk => resData += chunk);
            res.on('end', () => {
                try {
                    const json = JSON.parse(resData);
                    if (json.status === 1) {
                        console.log(`  OK: ${name} uploaded successfully`);
                        resolve();
                    } else {
                        console.error(`  FAIL: ${name}:`, json.errors || resData);
                        reject(new Error(resData));
                    }
                } catch(e) {
                    console.error(`  PARSE FAIL: ${name}:`, resData);
                    reject(e);
                }
            });
        });

        req.on('error', reject);
        req.write(payload);
        req.end();
    });
}

async function main() {
    console.log('=== Uploading files to cPanel ===');
    for (const f of filesToUpload) {
        await uploadFile(f);
    }
    console.log('=== All files uploaded successfully! ===');
}

main().catch(err => {
    console.error('Upload Error:', err);
    process.exit(1);
});
