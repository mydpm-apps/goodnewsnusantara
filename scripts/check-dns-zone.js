import https from 'https';

const host = 'cpanel.shodns.in';
const user = 'gents';
const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

function fetchDns() {
  return new Promise((resolve) => {
    const req = https.request({
      hostname: host,
      port: 2083,
      path: '/execute/DNS/parse_zone?zone=gents.my.id',
      method: 'GET',
      headers: { 'Authorization': `cpanel ${user}:${token}` },
      rejectUnauthorized: false
    }, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => {
        try {
          resolve(JSON.parse(b));
        } catch (e) {
          resolve(b);
        }
      });
    });
    req.on('error', (e) => resolve({ error: e.message }));
    req.end();
  });
}

fetchDns().then(res => {
  if (res?.data?.zone) {
    const records = res.data.zone.map(r => `${r.record_type} ${r.dname} -> ${r.data?.[0] || ''}`);
    console.log('DNS Zone:', records);
  } else {
    console.log('DNS Response:', res);
  }
});
