import https from 'https';

const testUrls = [
  { name: 'News (Semua H1, H2, H3 Tampil)', url: 'https://gents.my.id/news' },
  { name: 'Gents (H1 Tampil, H2 & H3 Tersembunyi)', url: 'https://gents.my.id/feeds' },
  { name: 'Loker (H1 Tampil, H2 & H3 Tersembunyi, Coming Soon)', url: 'https://gents.my.id/loker' }
];

function fetchPage(url) {
  return new Promise((resolve) => {
    https.get(url, { rejectUnauthorized: false }, (res) => {
      let body = '';
      res.on('data', chunk => body += chunk);
      res.on('end', () => resolve({ status: res.statusCode, body }));
    }).on('error', err => resolve({ error: err.message }));
  });
}

async function verify() {
  for (const t of testUrls) {
    const res = await fetchPage(t.url);
    if (res.error) {
      console.log(`❌ ${t.name}: ${res.error}`);
      continue;
    }

    const hasH1 = res.body.includes('Logo GNN') || res.body.includes('Good News Nusantara') || res.body.includes('News') && res.body.includes('Gents') && res.body.includes('Loker');
    const hasH2 = res.body.includes('Semua Berita') && res.body.includes('Nasional') && res.body.includes('Daerah');
    const hasH3 = res.body.includes('BREAKING NEWS') && res.body.includes('animate-marquee');
    const hasLokerContent = res.body.includes('Loker is coming soon') && res.body.includes('Explore News') && res.body.includes('Go to Gents');

    console.log(`=== ${t.name} ===`);
    console.log(`URL: ${t.url}`);
    console.log(`HTTP Status: ${res.status}`);
    console.log(`H1 (Nav Utama News/Gents/Loker): ${hasH1}`);
    console.log(`H2 (Kategori Berita Dinamis): ${hasH2}`);
    console.log(`H3 (Breaking News Ticker): ${hasH3}`);
    if (t.url.includes('loker')) {
      console.log(`Loker Coming Soon Box: ${hasLokerContent}`);
    }
    console.log('');
  }
}

verify();
