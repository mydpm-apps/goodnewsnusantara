import https from 'https';
import fs from 'fs';

function fetchOldServer(path) {
  return new Promise((resolve, reject) => {
    https.get(`https://goodnewsnusantara.my.id${path}`, { rejectUnauthorized: false }, (res) => {
      let data = '';
      res.on('data', chunk => data += chunk);
      res.on('end', () => {
        try {
          resolve(JSON.parse(data));
        } catch (e) {
          resolve({ raw: data });
        }
      });
    }).on('error', reject);
  });
}

async function exportData() {
  console.log('Fetching articles from old server...');
  const articlesRes = await fetchOldServer('/api/articles.php?limit=200');
  console.log('Articles count:', Array.isArray(articlesRes) ? articlesRes.length : (articlesRes.data ? articlesRes.data.length : 'not array'));

  console.log('Fetching feeds from old server...');
  const feedsRes = await fetchOldServer('/api/feeds.php?limit=200');
  console.log('Feeds count:', Array.isArray(feedsRes) ? feedsRes.length : (feedsRes.data ? feedsRes.data.length : 'not array'));

  console.log('Fetching news from old server...');
  const newsRes = await fetchOldServer('/api/news.php');
  console.log('News count:', Array.isArray(newsRes) ? newsRes.length : 'not array');

  const exportPayload = {
    articles: Array.isArray(articlesRes) ? articlesRes : (articlesRes.data || []),
    feeds: Array.isArray(feedsRes) ? feedsRes : (feedsRes.data || []),
    news: Array.isArray(newsRes) ? newsRes : []
  };

  fs.writeFileSync('public/old_server_export.json', JSON.stringify(exportPayload, null, 2));
  console.log('Exported data saved to public/old_server_export.json');
}

exportData().catch(console.error);
