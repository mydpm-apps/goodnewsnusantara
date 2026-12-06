import https from 'https';

https.get('https://gents.my.id/news?nocache=' + Date.now(), {
  headers: {
    'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0.0.0 Safari/537.36',
    'Accept': 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8'
  },
  rejectUnauthorized: false
}, res => {
  let html = '';
  res.on('data', c => html += c);
  res.on('end', () => {
    const matches = [...html.matchAll(/\?category=([^"'&]+)/g)].map(m => decodeURIComponent(m[1]));
    console.log('Categories found in links:', [...new Set(matches)]);
    
    const subMatches = [...html.matchAll(/sub=([^"'&]+)/g)].map(m => decodeURIComponent(m[1]));
    console.log('Subcategories found in links:', [...new Set(subMatches)]);
  });
});
