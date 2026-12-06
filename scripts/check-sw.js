const CPANEL_HOST = 'cpanel.shodns.in';
const CPANEL_PORT = 2083;
const CPANEL_USER = 'gents';
const CPANEL_TOKEN = '0KAQ5SD2NSQACASMG3JSE738S0HVJCWP';

async function main() {
  const res = await fetch(`https://${CPANEL_HOST}:${CPANEL_PORT}/execute/Fileman/list_files?dir=/home/gents/public_html`, {
    headers: { 'Authorization': `cpanel ${CPANEL_USER}:${CPANEL_TOKEN}` }
  });
  const data = await res.json();
  const files = (data.data || []).map(f => f.file);
  console.log('Is sw.js in public_html?', files.includes('sw.js'));
  console.log('Total files in public_html:', files.length);
  const swFile = (data.data || []).find(f => f.file === 'sw.js');
  console.log('sw.js details:', swFile);
}
main();
