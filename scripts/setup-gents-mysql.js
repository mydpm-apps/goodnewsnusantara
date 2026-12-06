import https from 'https';

const host = 'cpanel.shodns.in';
const user = 'gents';
const token = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

const dbName = 'gents_database';
const dbUser = 'gents_admin';
// Strong password for MySQL user
const dbPass = 'G3nts_DbSec!2026#Pw';

function cpanelPost(path, params = {}) {
  return new Promise((resolve, reject) => {
    const postData = new URLSearchParams(params).toString();
    const req = https.request({
      hostname: host,
      port: 2083,
      path: path,
      method: 'POST',
      headers: {
        'Authorization': `cpanel ${user}:${token}`,
        'Content-Type': 'application/x-www-form-urlencoded',
        'Content-Length': Buffer.byteLength(postData)
      },
      rejectUnauthorized: false
    }, (res) => {
      let b = '';
      res.on('data', c => b += c);
      res.on('end', () => {
        try {
          resolve(JSON.parse(b));
        } catch (e) {
          resolve({ raw: b });
        }
      });
    });
    req.on('error', reject);
    req.write(postData);
    req.end();
  });
}

async function setupDatabase() {
  console.log(`1. Creating database: ${dbName}...`);
  const resDb = await cpanelPost('/execute/Mysql/create_database', { name: dbName });
  console.log('Result create_database:', JSON.stringify(resDb));

  console.log(`2. Creating user: ${dbUser}...`);
  const resUser = await cpanelPost('/execute/Mysql/create_user', { name: dbUser, password: dbPass });
  console.log('Result create_user:', JSON.stringify(resUser));

  console.log(`3. Granting all privileges to ${dbUser} on ${dbName}...`);
  const resPriv = await cpanelPost('/execute/Mysql/set_privileges_on_database', {
    user: dbUser,
    database: dbName,
    privileges: 'ALL PRIVILEGES'
  });
  console.log('Result set_privileges:', JSON.stringify(resPriv));

  return { dbName, dbUser, dbPass };
}

setupDatabase().catch(console.error);
