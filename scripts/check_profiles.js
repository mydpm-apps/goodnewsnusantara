// scripts/check_profiles.js
import https from 'https';

function checkUrl(url) {
  return new Promise((resolve) => {
    https.get(url, (res) => {
      let data = '';
      res.on('data', c => data += c);
      res.on('end', () => {
        const titleMatch = data.match(/<h1[^>]*>([\s\S]*?)<\/h1>/);
        const userMatch = data.match(/@([a-zA-Z0-9_-]+)/);
        const avatarMatch = data.match(/<img[^>]*class="[^"]*rounded-full[^"]*"[^>]*src="([^"]+)"/);
        console.log(`\nURL: ${url}`);
        console.log(`Status: ${res.statusCode}`);
        console.log(`User: ${userMatch ? userMatch[0] : 'N/A'}`);
        console.log(`Avatar: ${avatarMatch ? avatarMatch[1].substring(0, 80) : 'N/A'}`);
        resolve();
      });
    });
  });
}

async function run() {
  await checkUrl('https://gents.my.id/profil/fadhilalanshor');
  await checkUrl('https://gents.my.id/profil/fadhilalanshor511');
}
run();
