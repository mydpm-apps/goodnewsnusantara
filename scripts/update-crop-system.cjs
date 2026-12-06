const fs = require('fs');

console.log('--- 1. Updating config.php ---');
let config = fs.readFileSync('public/api/config.php', 'utf8');
if (!config.includes('cover_position')) {
  config = config.replace(
    "'image_credit' => \"VARCHAR(255) DEFAULT ''\",",
    "'image_credit' => \"VARCHAR(255) DEFAULT ''\",\n                    'cover_position' => \"VARCHAR(100) DEFAULT '50% 50%'\",'cover_zoom' => \"FLOAT DEFAULT 1\",'cover_offset_x' => \"FLOAT DEFAULT 0\",'cover_offset_y' => \"FLOAT DEFAULT 0\","
  );
  fs.writeFileSync('public/api/config.php', config, 'utf8');
  console.log('public/api/config.php updated');
}

console.log('--- Done 1 ---');
