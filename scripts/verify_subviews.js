import https from 'https';

function checkUrl(url, label) {
  return new Promise((resolve) => {
    https.get(url, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => {
        console.log(`[${label}] Status: ${res.statusCode}, Has Sidebar Trending: ${data.includes('Trending di Gents')}, Has Kolom 1 Menu: ${data.includes('Buat Post')}`);
        resolve();
      });
    }).on('error', (e) => {
      console.log(`[${label}] Error: ${e.message}`);
      resolve();
    });
  });
}

async function verifyAll() {
  await checkUrl('https://gents.my.id/feeds', 'Gents Feeds Timeline');
  await checkUrl('https://gents.my.id/feeds/compose', 'Tulis Gent (Kolom 2)');
  await checkUrl('https://gents.my.id/tulis', 'Tulis Artikel (Kolom 2)');
  await checkUrl('https://gents.my.id/notifikasi', 'Notifikasi (Kolom 2)');
  await checkUrl('https://gents.my.id/gents/circle', 'Circle Komunitas (Kolom 2)');
}

verifyAll();
