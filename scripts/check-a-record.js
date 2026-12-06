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
      res.on('end', () => resolve(JSON.parse(b)));
    });
    req.on('error', (e) => resolve({ error: e.message }));
    req.end();
  });
}

fetchDns().then(res => {
  const aRec = res.data.find(r => r.record_type === 'A' && r.dname_raw === 'gents.my.id.');
  if (aRec) {
    const ip = Buffer.from(aRec.data_b64[0], 'base64').toString();
    console.log('A record gents.my.id IP:', ip);
  }
});
