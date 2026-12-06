import fs from 'fs';

let c = fs.readFileSync('public/api/write_article_form.php', 'utf8');

const oldSelectGallery = `function selectGalleryPhoto(url, caption, credit) {
                document.getElementById('artImageInput').value = url;
                document.getElementById('coverPreviewImg').src = url;
                if (caption) document.getElementById('inputCaption').value = caption;
                if (credit) document.getElementById('inputImageCredit').value = credit;`;

const newSelectGallery = `function selectGalleryPhoto(url, caption, credit) {
                document.getElementById('artImageInput').value = url;
                document.getElementById('coverPreviewImg').src = url;
                const capEl = document.getElementById('inputCaption');
                const credEl = document.getElementById('inputImageCredit');
                if (capEl && caption) {
                  capEl.value = caption;
                  capEl.readOnly = false;
                }
                if (credEl) {
                  credEl.value = credit || '';
                  credEl.readOnly = true;
                  credEl.classList.add('bg-zinc-100', 'cursor-not-allowed', 'opacity-80');
                  credEl.title = 'Kredit foto dari galeri otomatis terisi dan tidak dapat diubah';
                }`;

if (!c.includes(oldSelectGallery)) {
  console.error('oldSelectGallery NOT found!');
  process.exit(1);
}
c = c.replace(oldSelectGallery, newSelectGallery);

// Unlock inputImageCredit when uploading a custom file from device
const targetFileUpload = `document.getElementById('coverPreviewImg').src =`;
if (c.includes(targetFileUpload)) {
  // Find the first occurrence (device upload) and unlock credit
  c = c.replace(
    targetFileUpload,
    `const _credUnlock = document.getElementById('inputImageCredit'); if (_credUnlock) { _credUnlock.readOnly = false; _credUnlock.classList.remove('bg-zinc-100', 'cursor-not-allowed', 'opacity-80'); _credUnlock.title = ''; }\n                ` + targetFileUpload
  );
}

fs.writeFileSync('public/api/write_article_form.php', c, 'utf8');
console.log('Updated selectGalleryPhoto in public/api/write_article_form.php');
