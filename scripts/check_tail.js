import https from 'https';

https.get({
  hostname: 'gents.my.id',
  path: '/feeds',
  headers: { 'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)' }
}, res => {
  let d = '';
  res.on('data', c => d += c);
  res.on('end', () => {
    console.log('Length:', d.length);
    console.log('End snippet:', d.substring(d.length - 2000));
  });
}).on('error', e => console.error(e));
