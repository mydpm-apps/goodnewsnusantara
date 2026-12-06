import fs from 'fs';

const files = [
  'public/index.php',
  'public/studio/index.php',
  'public/api/config.php'
];

files.forEach(file => {
  if (fs.existsSync(file)) {
    let content = fs.readFileSync(file, 'utf8');
    let original = content;
    content = content.replace(/redaksi@gnn\.web\.id/gi, 'goodnewsnusantaramedia@gmail.com');
    content = content.replace(/admin@gnn\.id/gi, 'goodnewsnusantaramedia@gmail.com');
    content = content.replace(/admin@gnn\.web\.id/gi, 'goodnewsnusantaramedia@gmail.com');
    if (content !== original) {
      fs.writeFileSync(file, content, 'utf8');
      console.log('Updated emails in:', file);
    }
  }
});
