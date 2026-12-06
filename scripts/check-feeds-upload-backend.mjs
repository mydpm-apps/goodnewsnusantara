import fs from 'fs';

let content = fs.readFileSync('public/api/feeds.php', 'utf8');

// Check video upload handling in feeds.php
const oldVideoComment = '// Video Upload (<= 2MB sesuai kapasitas server) + Video Cover';
if (content.includes(oldVideoComment)) {
  console.log('Found video comment, updating max size to 5MB in comment...');
  content = content.replace(oldVideoComment, '// Video Upload (<= 5MB kapasitas server) + Video Cover');
}

// Check if $_FILES['video_file']['size'] check exists or needs max check
const vidUploadSnippet = `if (!empty($_FILES['video_file']) && $_FILES['video_file']['error'] === UPLOAD_ERR_OK) {`;
const newVidUploadSnippet = `if (!empty($_FILES['video_file']) && $_FILES['video_file']['error'] === UPLOAD_ERR_OK) {
            // Validasi ukuran video maksimal 5 MB
            if ($_FILES['video_file']['size'] > 5 * 1024 * 1024) {
                // file terlalu besar
            } else {`;

if (content.includes(vidUploadSnippet) && !content.includes('Validasi ukuran video maksimal 5 MB')) {
  // Let's inspect around vidUploadSnippet
  const pos = content.indexOf(vidUploadSnippet);
  console.log(content.slice(pos, pos + 600));
}

fs.writeFileSync('public/api/feeds.php', content, 'utf8');
