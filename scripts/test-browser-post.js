import https from 'https';

function testBrowserPost() {
  return new Promise((resolve) => {
    const postData = JSON.stringify({ content: 'Halo dari browser test' });
    const req = https.request({
      hostname: 'gents.my.id',
      port: 443,
      path: '/api/feeds.php',
      method: 'POST',
      headers: {
        'Host': 'gents.my.id',
        'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'Content-Length': Buffer.byteLength(postData)
      },
      rejectUnauthorized: false
    }, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => resolve({ status: res.statusCode, body: b }));
    });
    req.on('error', (e) => resolve({ error: e.message }));
    req.write(postData);
    req.end();
  });
}

testBrowserPost().then(console.log);
