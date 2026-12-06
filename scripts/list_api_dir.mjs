import https from 'https';

const CPANEL_HOST = 'cpanel.shodns.in';
const CPANEL_PORT = 2083;
const CPANEL_USER = 'gents';
const CPANEL_TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

// List the /home/gents/public_html/api directory to verify path
function listDir(dir) {
  return new Promise((resolve, reject) => {
    const options = {
      hostname: CPANEL_HOST,
      port: CPANEL_PORT,
      path: `/execute/Fileman/list?dir=${encodeURIComponent(dir)}&include_mime=0`,
      method: 'GET',
      headers: { 'Authorization': `cpanel ${CPANEL_USER}:${CPANEL_TOKEN}` },
      rejectUnauthorized: false,
    };
    const req = https.request(options, (res) => {
      let data = '';
      res.on('data', c => data += c);
      res.on('end', () => {
        try {
          const j = JSON.parse(data);
          if (j.data) {
            console.log('Files in', dir + ':');
            j.data.forEach(f => console.log(' ', f.file));
          } else {
            console.log(data.slice(0, 500));
          }
          resolve();
        } catch(e) { console.log(data.slice(0,300)); reject(e); }
      });
    });
    req.on('error', reject);
    req.end();
  });
}

await listDir('/home/gents/public_html/api');
