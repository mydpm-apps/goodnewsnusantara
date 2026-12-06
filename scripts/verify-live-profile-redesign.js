import https from 'https';

async function testUrl(url) {
  return new Promise((resolve, reject) => {
    https.get(url, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => {
        resolve({ status: res.statusCode, data });
      });
    }).on('error', reject);
  });
}

async function run() {
  const urlPage1 = 'https://gents.my.id/profil/fadhilalanshor?tab=articles&page=1';
  console.log('Testing:', urlPage1);
  const res1 = await testUrl(urlPage1);
  console.log('Page 1 Status:', res1.status);
  console.log('Contains 2-column grid md:grid-cols-2:', res1.data.includes('md:grid-cols-2'));
  console.log('Contains Tombol Sebelumnya:', res1.data.includes('Sebelumnya'));
  console.log('Contains Tombol Selanjutnya:', res1.data.includes('Selanjutnya'));
  
  // Count articles rendered in page 1
  const matches1 = res1.data.match(/Baca Berita/g);
  console.log('Number of "Baca Berita" cards in Page 1:', matches1 ? matches1.length : 0);

  const urlPage2 = 'https://gents.my.id/profil/fadhilalanshor?tab=articles&page=2';
  console.log('\nTesting:', urlPage2);
  const res2 = await testUrl(urlPage2);
  console.log('Page 2 Status:', res2.status);
  const matches2 = res2.data.match(/Baca Berita/g);
  console.log('Number of "Baca Berita" cards in Page 2:', matches2 ? matches2.length : 0);
  console.log('Page 2 has active Sebelumnya button:', res2.data.includes('page=1'));
  console.log('Page 2 has active Selanjutnya button:', res2.data.includes('page=3'));
}

run().catch(console.error);
