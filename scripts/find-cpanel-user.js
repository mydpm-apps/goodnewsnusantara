import https from 'https';

const host = 'cpanel.shodns.in';
const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

// Kemungkinan username: goodnews, gnn, admin, shodns, user, root
const possibleUsers = ['goodnews', 'gnn', 'admin', 'shodns', 'goodnewsnusantara'];

function testUser(user) {
  return new Promise((resolve) => {
    const req = https.request({
      hostname: host,
      port: 2083,
      path: '/execute/Variables/get_user_information',
      method: 'GET',
      headers: {
        'Authorization': `cpanel ${user}:${token}`
      },
      rejectUnauthorized: false
    }, (res) => {
      let body = '';
      res.on('data', chunk => body += chunk);
      res.on('end', () => {
        resolve({ user, status: res.statusCode, body: body.slice(0, 200) });
      });
    });

    req.on('error', (e) => resolve({ user, error: e.message }));
    req.end();
  });
}

// Test WHM root token juga jika port 2087
function testWhm() {
  return new Promise((resolve) => {
    const req = https.request({
      hostname: host,
      port: 2087,
      path: '/json-api/version?api.version=1',
      method: 'GET',
      headers: {
        'Authorization': `whm root:${token}`
      },
      rejectUnauthorized: false
    }, (res) => {
      let body = '';
      res.on('data', chunk => body += chunk);
      res.on('end', () => {
        resolve({ port: 2087, status: res.statusCode, body: body.slice(0, 200) });
      });
    });

    req.on('error', (e) => resolve({ port: 2087, error: e.message }));
    req.end();
  });
}

async function run() {
  for (const u of possibleUsers) {
    const r = await testUser(u);
    console.log(`User: ${u} => Status: ${r.status} ${r.status === 200 ? 'SUCCESS!' : ''}`);
    if (r.status === 200) {
      console.log('Response:', r.body);
      return;
    }
  }

  console.log('Testing WHM port 2087...');
  const whm = await testWhm();
  console.log('WHM =>', whm);
}

run();
