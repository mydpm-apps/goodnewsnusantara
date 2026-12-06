import fs from 'fs';
const content = fs.readFileSync('public/index.php', 'utf8');

// Also check quick modal (modalGentQuick) and feeds/compose alternative view to make sure they also benefit
const quickInput = document => {
  // Let's check handleQuickGentImageSelect
};

const idxQuick = content.indexOf('function handleQuickGentImageSelect');
console.log('handleQuickGentImageSelect at:', idxQuick);
if (idxQuick !== -1) {
  console.log(content.slice(idxQuick, idxQuick + 800));
}
