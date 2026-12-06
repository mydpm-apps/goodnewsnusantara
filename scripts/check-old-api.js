import https from 'https';

function testUrl(url) {
  return new Promise((resolve) => {
    https.get(url, { rejectUnauthorized: false }, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => resolve({ status: res.statusCode, headers: res.headers, body: data.slice(0, 300) }));
    }).on('error', (e) => resolve({ error: e.message }));
  });
}

async function run() {
  console.log('1. test api/articles.php:');
  console.log(await testUrl('https://goodnewsnusantara.my.id/api/articles.php'));
  console.log('2. test gnn.web.id/api/articles.php:');
  console.log(await testUrl('https://gnn.web.id/api/articles.php'));
}

run();
