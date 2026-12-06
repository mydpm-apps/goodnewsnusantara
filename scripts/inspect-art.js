import https from 'https';

https.get('https://goodnewsnusantara.my.id/gibran-sampaikan-niat-pengunduran-diri-ke-prabowo-tak-ditolak', res => {
  let d = ''; res.on('data', c=>d+=c);
  res.on('end', () => {
    const start = d.indexOf('prose max-w-none');
    console.log(d.slice(start, start + 2500));
  });
});
