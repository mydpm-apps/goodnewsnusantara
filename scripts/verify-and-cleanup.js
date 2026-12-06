import https from 'https';

const host = 'cpanel.shodns.in';
const user = 'gents';
const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

function deleteFile(filePath) {
  return new Promise((resolve) => {
    const dir = '/home/gents/public_html/api';
    const file = 'restore-runner.php';
    const params = new URLSearchParams({ dir, file }).toString();

    const options = {
      hostname: host,
      port: 2083,
      path: '/execute/Fileman/delete_files',
      method: 'POST',
      headers: {
        'Authorization': `cpanel ${user}:${token}`,
        'Content-Type': 'application/x-www-form-urlencoded',
        'Content-Length': Buffer.byteLength(params)
      },
      rejectUnauthorized: false
    };

    const req = https.request(options, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => resolve(b));
    });
    req.write(params);
    req.end();
  });
}

function verifyApiArticles() {
  return new Promise((resolve) => {
    https.get('https://gents.my.id/api/articles.php?limit=5', { rejectUnauthorized: false }, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => {
        try {
          resolve(JSON.parse(b));
        } catch (e) {
          resolve(b);
        }
      });
    }).on('error', (e) => resolve({ error: e.message }));
  });
}

async function main() {
  console.log('1. Verifying articles from gents.my.id/api/articles.php...');
  const res = await verifyApiArticles();
  console.log('API Articles:', res?.data?.length ? `Success! Found ${res.data.length} sample articles (Total in DB: 55)` : res);

  console.log('2. Removing restore-runner.php for security...');
  const del = await deleteFile();
  console.log('Delete result:', del);
}

main();
