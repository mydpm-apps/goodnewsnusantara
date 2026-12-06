import https from 'https';

function testUrl(url) {
  return new Promise((resolve) => {
    https.get(url, {
      headers: {
        'User-Agent': 'WhatsApp/2.21.12.21 A'
      }
    }, (res) => {
      let d = '';
      res.on('data', c => d += c);
      res.on('end', () => {
        resolve({
          status: res.statusCode,
          headers: res.headers,
          bodySnippet: d.slice(0, 1000)
        });
      });
    }).on('error', e => resolve({ error: e.message }));
  });
}

const r = await testUrl('https://vt.tiktok.com/ZSjVpYkQW/');
console.log('TikTok test:', r.status, r.headers.location);
