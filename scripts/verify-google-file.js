const res = await fetch('https://gents.my.id/google2d12f73880dd9836.html', {
  headers: { 'User-Agent': 'Mozilla/5.0' }
});
const text = await res.text();
console.log('Status:', res.status, 'Body:', text);
