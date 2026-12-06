import https from 'https';

function triggerInitDb() {
  return new Promise((resolve) => {
    const req = https.request({
      hostname: 'gents.my.id',
      port: 443,
      path: '/gentsight/init-db.php',
      method: 'GET',
      headers: { 'Host': 'gents.my.id' },
      rejectUnauthorized: false
    }, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => resolve({ status: res.statusCode, body: b }));
    });
    req.on('error', (e) => resolve({ error: e.message }));
    req.end();
  });
}

triggerInitDb().then(console.log);
