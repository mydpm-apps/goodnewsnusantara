import https from 'https';

function testPostFeeds() {
  return new Promise((resolve) => {
    const postData = JSON.stringify({ content: 'Halo dunia' });
    const req = https.request({
      hostname: 'gents.my.id',
      port: 443,
      path: '/api/feeds.php',
      method: 'POST',
      headers: {
        'Host': 'gents.my.id',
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

testPostFeeds().then(console.log);
