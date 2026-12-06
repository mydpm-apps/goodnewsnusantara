import https from 'https';

https.get({
  hostname: 'gents.my.id',
  path: '/feeds',
  headers: { 'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)' }
}, res => {
  let d = '';
  res.on('data', c => d += c);
  res.on('end', () => {
    console.log('HTTP Status:', res.statusCode);
    console.log('Has gent-card:', d.includes('gent-card'));
    console.log('Has gent-views:', d.includes('gent-views'));
    const matches = d.match(/class="gent-views[^"]*"[^>]*>.*?<\/span>/g);
    console.log('Views elements:', matches);
  });
}).on('error', e => console.error(e));
