import https from 'https';

function check(label, url) {
  return new Promise((resolve) => {
    https.get(url, (res) => {
      let d = '';
      res.on('data', c => d += c);
      res.on('end', () => {
        const preview = d.substring(0, 300);
        const hasGentsLogo = preview.includes('logogents') || d.includes('logogents');
        const hasGnnLogo = d.includes('HeaderH') || d.includes('HeaderW') || d.includes('NewLogoGNN');
        const hasGentsLink = d.includes('href="/gents"') || d.includes("href='/gents'");
        const hasFeedsLink = d.includes('href="/feeds"') && !d.includes('href="/gents"');
        console.log(`\n${label}:`);
        console.log(`  Status: ${res.statusCode}`);
        console.log(`  Has logogents: ${hasGentsLogo}`);
        console.log(`  Has NewLogoGNN: ${hasGnnLogo}`);
        console.log(`  Has /gents href: ${hasGentsLink}`);
        console.log(`  Still has /feeds href (bad): ${hasFeedsLink}`);
        resolve();
      });
    }).on('error', e => { console.log(`${label}: ERROR - ${e.message}`); resolve(); });
  });
}

async function run() {
  await check('1. /gents (Gents page)', 'https://gents.my.id/gents');
  await check('2. /news (News page)', 'https://gents.my.id/news');
  await check('3. /gents/compose', 'https://gents.my.id/gents/compose');
  
  // Check logo files accessible
  await new Promise(resolve => {
    https.get('https://gents.my.id/logo_gents/logogents_bw.jpg', (res) => {
      console.log('\n4. /logo_gents/logogents_bw.jpg: HTTP', res.statusCode, res.headers['content-type'] || '');
      resolve();
    }).on('error', e => { console.log('4. Logo gents: ERROR -', e.message); resolve(); });
  });
  
  await new Promise(resolve => {
    https.get('https://gents.my.id/NewLogoGNN/HeaderW.jpg', (res) => {
      console.log('5. /NewLogoGNN/HeaderW.jpg: HTTP', res.statusCode, res.headers['content-type'] || '');
      resolve();
    }).on('error', e => { console.log('5. Logo GNN: ERROR -', e.message); resolve(); });
  });
}

run();
