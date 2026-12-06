import https from 'https';

function checkUrl(path) {
  return new Promise((resolve) => {
    const req = https.request({
      hostname: 'gents.my.id',
      port: 443,
      path: path,
      method: 'GET',
      headers: { 'Host': 'gents.my.id' },
      rejectUnauthorized: false
    }, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => resolve({
        path,
        status: res.statusCode,
        location: res.headers.location || null,
        title: b.match(/<title>(.*?)<\/title>/i)?.[1] || null,
        snippet: b.slice(0, 150).replace(/\s+/g, ' ')
      }));
    });
    req.on('error', (e) => resolve({ path, error: e.message }));
    req.end();
  });
}

async function verifyAll() {
  console.log('1. Checking /gentsight/login.php:');
  console.log(await checkUrl('/gentsight/login.php'));

  console.log('\n2. Checking /gentsight/admin/index.php:');
  console.log(await checkUrl('/gentsight/admin/index.php'));

  console.log('\n3. Checking /studio/?tab=settings&section=gentsight:');
  console.log(await checkUrl('/studio/?tab=settings&section=gentsight'));
}

verifyAll();
