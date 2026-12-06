import https from 'https';

const urls = [
  'https://gents.my.id/news',
  'https://gents.my.id/gents',
  'https://gents.my.id/pesan',
  'https://gents.my.id/loker',
  'https://gents.my.id/gentsight',
  'https://gents.my.id/profil/fadhilalanshor'
];

async function checkUrl(url) {
  return new Promise((resolve) => {
    https.get(url, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => {
        const hasH1 = data.includes('id="top-header-mobile"');
        const hasNav = data.includes('id="mobile-bottom-nav"');
        const hasFAB = data.includes('id="mobile-floating-action-button"');
        resolve({ url, status: res.statusCode, hasH1, hasNav, hasFAB });
      });
    }).on('error', (err) => resolve({ url, error: err.message }));
  });
}

const results = await Promise.all(urls.map(checkUrl));
console.table(results);
