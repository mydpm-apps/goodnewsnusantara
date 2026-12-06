import https from 'https';

const urls = [
  'https://gents.my.id/profil/fadhilalanshor511?tab=posts',
  'https://gents.my.id/profil/fadhilalanshor511?tab=replies',
  'https://gents.my.id/profil/fadhilalanshor511?tab=reposts',
  'https://gents.my.id/profil/fadhilalanshor511?tab=articles',
  'https://gents.my.id/profil/fadhilalanshor511?tab=media'
];

function checkUrl(url) {
  return new Promise((resolve) => {
    https.get(url, { rejectUnauthorized: false }, (res) => {
      let body = '';
      res.on('data', chunk => body += chunk);
      res.on('end', () => {
        resolve({
          url,
          status: res.statusCode,
          hasMediaModal: body.includes('modalProfileMediaViewer'),
          hasBadge: body.includes('viewBox="0 0 24 24"'),
          tabSelected: body.includes('border-[#E64A19]') || body.includes('border-[#CC0000]')
        });
      });
    }).on('error', (err) => {
      resolve({ url, error: err.message });
    });
  });
}

async function run() {
  for (const u of urls) {
    const res = await checkUrl(u);
    console.log(JSON.stringify(res, null, 2));
  }
}

run();
