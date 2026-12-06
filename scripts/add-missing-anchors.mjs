import fs from 'fs';
let c = fs.readFileSync('public/index.php', 'utf8');

if (!c.includes('id="disclaimer"')) {
  c = c.replace(
    'Persetujuan Kontrak:',
    '<span id="disclaimer" class="scroll-mt-24"></span>Persetujuan Kontrak:'
  );
  console.log('Added id="disclaimer"');
}

if (!c.includes('id="karir"')) {
  c = c.replace(
    'Kolaborasi, Iklan, &amp; Karir',
    '<span id="karir" class="scroll-mt-24"></span>Kolaborasi, Iklan, &amp; Karir'
  );
  console.log('Added id="karir"');
}

fs.writeFileSync('public/index.php', c, 'utf8');
