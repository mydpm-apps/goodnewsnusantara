import https from 'https';

function checkEndpoint(url) {
  return new Promise((resolve) => {
    https.get(url, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => {
        resolve({
          url,
          status: res.statusCode,
          preview: data.substring(0, 200)
        });
      });
    }).on('error', (err) => {
      resolve({ url, error: err.message });
    });
  });
}

async function run() {
  console.log("=== Testing Live Endpoints ===");
  const test1 = await checkEndpoint('https://gents.my.id/api/topics_hashtags.php?action=search_topics&q=');
  console.log("1. search_topics:", test1.status, test1.preview);

  const test2 = await checkEndpoint('https://gents.my.id/api/topics_hashtags.php?action=search_hashtags&q=');
  console.log("2. search_hashtags:", test2.status, test2.preview);

  const test3 = await checkEndpoint('https://gents.my.id/api/topics_hashtags.php?action=search_users&q=gents');
  console.log("3. search_users:", test3.status, test3.preview);

  const test4 = await checkEndpoint('https://gents.my.id/feeds/compose');
  console.log("4. /feeds/compose status:", test4.status, test4.preview.includes('modalGlobalReport') ? 'Has modalGlobalReport' : 'Checked');

  const test5 = await checkEndpoint('https://gents.my.id/studio/?tab=reports');
  console.log("5. Studio reports tab status:", test5.status);
}

run();
