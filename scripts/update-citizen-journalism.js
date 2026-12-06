import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

const oldBlock = `            <?php
              $citizenJournalismList = array_values(array_filter($allArticles ?? [], function($a) {
                  $c = strtolower($a['category'] ?? '');
                  $sc = strtolower($a['sub_category'] ?? '');
                  $t = strtolower($a['title'] ?? '');
                  return str_contains($c, 'citizen') || str_contains($sc, 'citizen') || str_contains($c, 'jurnalisme warga') || str_contains($sc, 'jurnalisme warga');
              }));
              if (count($citizenJournalismList) < 4) {
                  $citizenJournalismList = array_slice($otherArticles ?? ($allArticles ?? []), 12, 4);
              } else {
                  $citizenJournalismList = array_slice($citizenJournalismList, 0, 4);
              }
            ?>`;

const newBlock = `            <?php
              $verifiedAuthorKeys = ['gents', 'fadhil al anshor', 'fadhilalanshor', 'gnext indonesia', 'good news nusantara', 'redaksi'];
              try {
                  $stVer = $db->query("SELECT name, username, email FROM users WHERE verified_badge IS NOT NULL AND verified_badge != '' AND LOWER(verified_badge) != 'none'");
                  if ($stVer) {
                      foreach ($stVer->fetchAll() as $vr) {
                          if (!empty($vr['name'])) $verifiedAuthorKeys[] = strtolower(trim($vr['name']));
                          if (!empty($vr['username'])) $verifiedAuthorKeys[] = strtolower(trim($vr['username']));
                          if (!empty($vr['email'])) $verifiedAuthorKeys[] = strtolower(trim($vr['email']));
                      }
                  }
              } catch (Exception $e) {}
              $verifiedAuthorKeys = array_unique($verifiedAuthorKeys);

              $citizenJournalismList = array_values(array_filter($allArticles ?? [], function($a) use ($verifiedAuthorKeys) {
                  $aName = strtolower(trim($a['author'] ?? ''));
                  $aEmail = strtolower(trim($a['author_email'] ?? ''));
                  if ($aName === '' && $aEmail === '') return false;
                  if (in_array($aName, $verifiedAuthorKeys, true)) return false;
                  if ($aEmail !== '' && in_array($aEmail, $verifiedAuthorKeys, true)) return false;
                  return true;
              }));
              $citizenJournalismList = array_slice($citizenJournalismList, 0, 4);
            ?>`;

if (!content.includes(oldBlock)) {
  console.error('❌ Old Citizen Journalism block not found!');
  process.exit(1);
}

content = content.replace(oldBlock, newBlock);
fs.writeFileSync('public/index.php', content, 'utf8');
console.log('✅ Updated Citizen Journalism filter to unverified accounts only!');
