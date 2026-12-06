import https from 'https';

const postData = JSON.stringify({
  target_type: 'post',
  target_id: 'test-gent-123',
  target_title: 'Test Pelaporan Otomatis Antigravity',
  target_url: 'https://gents.my.id/feeds',
  reason: 'spam',
  notes: 'Pengujian pengiriman laporan fitur baru'
});

const options = {
  hostname: 'gents.my.id',
  path: '/api/reports.php',
  method: 'POST',
  headers: {
    'Content-Type': 'application/json',
    'Content-Length': Buffer.byteLength(postData),
    'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'
  }
};

const req = https.request(options, (res) => {
  let d = '';
  res.on('data', c => d += c);
  res.on('end', () => {
    console.log("Report Submit Status:", res.statusCode);
    console.log("Report Submit Response:", d);
  });
});

req.on('error', console.error);
req.write(postData);
req.end();
