// scripts/inspect_live_cards.js
import https from 'https';

https.get('https://gents.my.id/feeds', (res) => {
  let data = '';
  res.on('data', chunk => data += chunk);
  res.on('end', () => {
    const regex = /<article class="gent-card[\s\S]*?<\/article>/g;
    let match;
    let count = 0;
    while ((match = regex.exec(data)) !== null && count < 8) {
      count++;
      const card = match[0];
      const authorMatch = card.match(/href="\/profil\/([^"]+)"/);
      const imgMatch = card.match(/<img src="([^"]+)" alt="([^"]+)"/);
      console.log(`Card ${count}: author=${authorMatch ? authorMatch[1] : '?'}, avatar=${imgMatch ? imgMatch[1].substring(0, 60) : '?'}`);
    }
  });
});
