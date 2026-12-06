import https from 'https';

const host = 'karya.kreasi.org';
const user = 'goodnews';
const token = 'GL15BN4U6TRLQKLL987BAHC0WYSS99VB';

function checkOldCpanel() {
  return new Promise((resolve) => {
    const req = https.request({
      hostname: host,
      port: 2083,
      path: '/execute/Variables/get_user_information',
      method: 'GET',
      headers: { 'Authorization': `cpanel ${user}:${token}` },
      rejectUnauthorized: false
    }, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => resolve({ status: res.statusCode, body: b.slice(0, 300) }));
    });
    req.on('error', (e) => resolve({ error: e.message }));
    req.end();
  });
}

checkOldCpanel().then(console.log);
