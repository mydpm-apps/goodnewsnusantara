import https from 'https';

function triggerImport() {
  return new Promise((resolve) => {
    https.get('https://gents.my.id/api/import-data.php', { rejectUnauthorized: false }, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => {
        try {
          resolve({ status: res.statusCode, json: JSON.parse(data) });
        } catch (e) {
          resolve({ status: res.statusCode, raw: data });
        }
      });
    }).on('error', (e) => resolve({ error: e.message }));
  });
}

function testHomepage() {
  return new Promise((resolve) => {
    https.get('https://gents.my.id/', { rejectUnauthorized: false }, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => resolve({ status: res.statusCode, length: data.length, titleMatch: data.match(/<title>(.*?)<\/title>/i) }));
    }).on('error', (e) => resolve({ error: e.message }));
  });
}

function testFeeds() {
  return new Promise((resolve) => {
    https.get('https://gents.my.id/api/feeds.php', { rejectUnauthorized: false }, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => {
        try {
          resolve({ status: res.statusCode, json: JSON.parse(data) });
        } catch (e) {
          resolve({ status: res.statusCode, raw: data.slice(0, 200) });
        }
      });
    }).on('error', (e) => resolve({ error: e.message }));
  });
}

async function run() {
  console.log('1. Triggering data import on gents.my.id...');
  const imp = await triggerImport();
  console.log('Import result:', JSON.stringify(imp, null, 2));

  console.log('\n2. Testing homepage gents.my.id...');
  const home = await testHomepage();
  console.log('Homepage result:', home);

  console.log('\n3. Testing API feeds...');
  const f = await testFeeds();
  console.log('Feeds result:', f.json?.length ? `Success with ${f.json.length} items` : f);
}

run();
