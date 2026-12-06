import { readFileSync, writeFileSync } from 'fs';

const path = 'c:\\Users\\user\\antigravity\\GNN-site\\public\\index.php';
let c = readFileSync(path, 'utf8');

// --- Fix <ul> tier list ---
const ulStart = c.indexOf('<ul class="list-disc list-inside space-y-0.5 text-[11px] text-blue-800 dark:text-blue-300">');
const ulEnd   = c.indexOf('</ul>', ulStart) + '</ul>'.length;
const oldUl   = c.slice(ulStart, ulEnd);

console.log('ul found at char', ulStart);
console.log('old ul snippet:', JSON.stringify(oldUl.slice(0, 120)));

const newUl =
`<ul class="list-disc list-inside space-y-0.5 text-[11px] text-blue-800 dark:text-blue-300">
              <li><strong>&#x2b1c; Clear/Starter:</strong> Min. 10.000 tayangan</li>
              <li><strong>&#x1f49a; Emerald:</strong> Min. 25.000 tayangan</li>
              <li><strong>&#x1fa76; Silver:</strong> Min. 50.000 tayangan</li>
              <li><strong>&#x1f31f; Gold:</strong> Min. 100.000 tayangan</li>
              <li><strong>&#x1f49c; Amethyst:</strong> Min. 250.000 tayangan</li>
              <li><strong>&#x1f499; Sapphire Blue:</strong> Min. 500.000 tayangan</li>
              <li><strong>&#x2764;&#xfe0f; Crimson/Platinum:</strong> Min. 1.000.000 tayangan</li>
            </ul>`;

c = c.slice(0, ulStart) + newUl + c.slice(ulEnd);
console.log('✓ <ul> replaced');

// --- Fix <select> options ---
const selStart = c.indexOf('<option value="silver">Silver (Min. 10rb tayangan)</option>');
const selEnd   = c.indexOf('</select>', selStart);
const oldSel   = c.slice(selStart, selEnd);
console.log('select snippet found at char', selStart);

const newSel =
`<option value="clear">&#x2b1c; Clear/Starter (Min. 10rb tayangan)</option>
            <option value="emerald">&#x1f49a; Emerald (Min. 25rb tayangan)</option>
            <option value="silver">&#x1fa76; Silver (Min. 50rb tayangan)</option>
            <option value="gold">&#x1f31f; Gold (Min. 100rb tayangan)</option>
            <option value="amethyst">&#x1f49c; Amethyst (Min. 250rb tayangan)</option>
            <option value="premium_blue">&#x1f499; Sapphire Blue (Min. 500rb tayangan)</option>
            <option value="platinum_red">&#x2764;&#xfe0f; Crimson/Platinum (Min. 1jt tayangan)</option>
            `;

c = c.slice(0, selStart) + newSel + c.slice(selEnd);
console.log('✓ <select> options replaced');

writeFileSync(path, c, 'utf8');
console.log('Done. File saved.');
