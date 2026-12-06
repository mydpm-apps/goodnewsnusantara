import https from 'https';

https.get('https://gents.my.id/robots.txt', res => {
  let d = '';
  res.on('data', c => d += c);
  res.on('end', () => console.log('=== robots.txt (' + res.statusCode + ') ===\n' + d));
});

https.get('https://gents.my.id/', res => {
  let d = '';
  res.on('data', c => d += c);
  res.on('end', () => {
    const mDesc = d.match(/<meta name="description"[^>]*>/i);
    const mAuth = d.match(/<meta name="author"[^>]*>/i);
    const mIcon = d.match(/<link rel="icon"[^>]*>/i);
    console.log('=== gents.my.id <head> ===');
    console.log('Desc:', mDesc ? mDesc[0] : 'not found');
    console.log('Author:', mAuth ? mAuth[0] : 'not found');
    console.log('Icon:', mIcon ? mIcon[0] : 'not found');
  });
});
