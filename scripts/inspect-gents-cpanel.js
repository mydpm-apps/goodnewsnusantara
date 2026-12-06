import https from 'https';

const host = 'cpanel.shodns.in';
const user = 'gents';
const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

function api(path) {
  return new Promise((resolve) => {
    const req = https.request({
      hostname: host,
      port: 2083,
      path: path,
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

async function check() {
  const dbs = await api('/execute/Mysql/list_databases');
  console.log('Databases:', JSON.stringify(dbs, null, 2));

  const files = await api('/execute/Fileman/list_files?dir=/home/gents/public_html');
  console.log('Files in public_html:', files?.data?.map(f => f.file) || files);
}

check();
