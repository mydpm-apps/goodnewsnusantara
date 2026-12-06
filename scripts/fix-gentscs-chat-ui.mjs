import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

const targetLine = `const nameEl = document.getElementById('dmActiveName');
                if (nameEl) { nameEl.textContent = target.name; nameEl.href = '/profil/' + encodeURIComponent(target.username); }`;

if (!c.includes(targetLine)) {
  console.error('targetLine NOT found!');
  process.exit(1);
}

const enhanced = `const isGentsCs = (String(target.username || '').toLowerCase() === 'gentscs');
                const nameEl = document.getElementById('dmActiveName');
                const userEl = document.getElementById('dmActiveUsername');
                const avEl = document.getElementById('dmActiveAvatar');
                if (nameEl) {
                  if (isGentsCs) {
                    nameEl.innerHTML = 'gents CS <svg class="inline-block w-4 h-4 text-[#CC0000] ml-0.5 -mt-0.5" viewBox="0 0 24 24" fill="currentColor" title="Terverifikasi Resmi"><path d="M12 2l2.9 2.2 3.6-.3.9 3.5 3.1 1.9-1.1 3.4 1.1 3.4-3.1 1.9-.9 3.5-3.6-.3L12 22l-2.9-2.2-3.6.3-.9-3.5-3.1-1.9 1.1-3.4-1.1-3.4 3.1-1.9.9-3.5 3.6.3L12 2zm-1.2 13.2l5.2-5.2-1.4-1.4-3.8 3.8-1.8-1.8-1.4 1.4 3.2 3.2z"/></svg>';
                    nameEl.removeAttribute('href');
                  } else {
                    nameEl.textContent = target.name;
                    nameEl.href = '/profil/' + encodeURIComponent(target.username);
                  }
                }
                if (userEl) {
                  if (isGentsCs) { userEl.classList.add('hidden'); } else { userEl.classList.remove('hidden'); }
                }
                if (avEl) {
                  if (isGentsCs) {
                    avEl.src = '/logo_gents/logogents_bw.jpg';
                    avEl.classList.remove('object-cover');
                    avEl.classList.add('object-contain', 'bg-white', 'p-0.5');
                  } else {
                    avEl.classList.remove('object-contain', 'bg-white', 'p-0.5');
                    avEl.classList.add('object-cover');
                  }
                }`;

c = c.replace(targetLine, enhanced);

// Also update #dmRequestBanner when isGentsCs
const reqTarget = `reqBanner.classList.remove('hidden');`;
if (c.includes(reqTarget)) {
  c = c.replace(
    reqTarget,
    `if (typeof isGentsCs !== 'undefined' && isGentsCs) {
                    reqBanner.innerHTML = '<span class="inline-flex items-center gap-1.5 font-semibold text-emerald-700 dark:text-emerald-400">🛡️ Ini adalah layanan resmi gents platform</span>';
                  }
                  reqBanner.classList.remove('hidden');`
  );
}

fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Successfully updated gents CS chat UI in public/index.php.');
