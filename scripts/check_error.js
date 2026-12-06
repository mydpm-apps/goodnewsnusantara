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
    if (res.statusCode >= 400) {
      console.log('Error snippet:', d.substring(0, 1500));
      // find fatal error or notice
      const err = d.match(/<b>Fatal error<\/b>:.*?(<br|$)/i) || d.match(/Fatal error:.*?\n/i);
      console.log('Found error:', err ? err[0] : 'None in regex');
    }
  });
}).on('error', e => console.error(e));
