// Upload debug script and check DB structure
const https = require('https');
const fs = require('fs');
const path = require('path');
const CPANEL_HOST = 'cpanel.shodns.in';
const CPANEL_USER = 'gents';
const CPANEL_TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';
const REMOTE_ROOT = '/home/gents/public_html';

function cpanelRequest(endpoint, params) {
    return new Promise((resolve, reject) => {
        const query = new URLSearchParams(params).toString();
        const options = {
            hostname: CPANEL_HOST,
            port: 2083,
            path: `/execute/${endpoint}?${query}`,
            method: 'GET',
            headers: {
                'Authorization': `cpanel ${CPANEL_USER}:${CPANEL_TOKEN}`
            },
            rejectUnauthorized: false
        };
        const req = https.request(options, res => {
            let data = '';
            res.on('data', chunk => data += chunk);
            res.on('end', () => {
                try { resolve(JSON.parse(data)); }
                catch(e) { resolve({ raw: data }); }
            });
        });
        req.on('error', reject);
        req.end();
    });
}

async function uploadFile(remotePath, localPath) {
    const content = fs.readFileSync(localPath, 'utf8');
    const b64 = Buffer.from(content).toString('base64');
    const result = await cpanelRequest('Fileman/save_file_content', {
        dir: path.dirname(remotePath),
        filename: path.basename(remotePath),
        content: b64,
        encoding: 'base64'
    });
    console.log(`Upload ${path.basename(localPath)}:`, result.status || result.errors || 'ok');
    return result;
}

async function fetchUrl(urlPath) {
    return new Promise((resolve) => {
        https.get({
            hostname: 'gents.my.id',
            path: urlPath,
            headers: { 'User-Agent': 'GNN-Debug/1.0' }
        }, res => {
            let d = '';
            res.on('data', c => d += c);
            res.on('end', () => resolve(d));
        }).on('error', e => resolve('ERR: ' + e.message));
    });
}

async function deleteFile(remotePath) {
    const result = await cpanelRequest('Fileman/delete_files', {
        'files-0': remotePath
    });
    console.log('Delete:', result.status || result.errors || 'ok');
}

async function main() {
    console.log('=== Uploading debug script ===');
    await uploadFile(`${REMOTE_ROOT}/debug_follow.php`, 'public/debug_follow.php');
    
    console.log('\n=== Fetching debug info ===');
    await new Promise(r => setTimeout(r, 1500));
    const info = await fetchUrl('/debug_follow.php');
    console.log('DB Info:');
    console.log(info);
    
    console.log('\n=== Deleting debug script ===');
    await deleteFile(`${REMOTE_ROOT}/debug_follow.php`);
    
    // Also delete local
    fs.unlinkSync('public/debug_follow.php');
    console.log('Done!');
}

main().catch(console.error);
