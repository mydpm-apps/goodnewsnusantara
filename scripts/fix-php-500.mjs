import fs from 'fs';
let c = fs.readFileSync('public/index.php', 'utf8');

c = c.replace(
  `$pageTitle = "<?=  ? 'Tentang Good News Nusantara' : 'Tentang Gents Platform' ?> | Jadi Tahu Indonesia";`,
  `$pageTitle = (!$isGnnOnly ? 'Tentang Gents Platform | gents' : 'Tentang Good News Nusantara | Jadi Tahu Indonesia');`
);

c = c.replace(
  `elseif ($pageParam === 'tentang') echo '<?=  ? 'Tentang Good News Nusantara' : 'Tentang Gents Platform' ?>';`,
  `elseif ($pageParam === 'tentang') echo (!$isGnnOnly ? 'Tentang Gents Platform' : 'Tentang Good News Nusantara');`
);

fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Fixed both PHP syntax errors in public/index.php');
