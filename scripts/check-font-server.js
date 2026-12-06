import { callUAPI } from './check-public-html-files.js';

async function checkFont() {
  const res = await callUAPI('Fileman', 'list_files', { dir: '/home/goodnews/public_html/font' });
  console.log('In /font:', (res.data || []).map(f => f.file));

  const res2 = await callUAPI('Fileman', 'list_files', { dir: '/home/goodnews/public_html/font/Roboto_Serif' });
  console.log('In /font/Roboto_Serif:', (res2.data || []).map(f => f.file));
}

checkFont();
