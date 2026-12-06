import re

path = r'c:\Users\user\antigravity\GNN-site\public\index.php'
with open(path, 'r', encoding='utf-8') as f:
    content = f.read()

# Replace the <ul> tier list in the modal
old_ul = (
    '<ul class="list-disc list-inside space-y-0.5 text-[11px] text-blue-800 dark:text-blue-300">\n'
    '              <li><strong>Silver:</strong> Min. 10.000 tayangan</li>\n'
    '              <li><strong>Gold:</strong> Min. 50.000 tayangan</li>\n'
    '              <li><strong>Premium Blue:</strong> Min. 100.000 tayangan</li>\n'
    '              <li><strong>Platinum Red:</strong> Min. 250.000 tayangan</li>\n'
    '            </ul>'
)
new_ul = (
    '<ul class="list-disc list-inside space-y-0.5 text-[11px] text-blue-800 dark:text-blue-300">\n'
    '              <li><strong>&#x2b1c; Clear/Starter:</strong> Min. 10.000 tayangan</li>\n'
    '              <li><strong>&#x1f49a; Emerald:</strong> Min. 25.000 tayangan</li>\n'
    '              <li><strong>&#x1fa76; Silver:</strong> Min. 50.000 tayangan</li>\n'
    '              <li><strong>&#x1f31f; Gold:</strong> Min. 100.000 tayangan</li>\n'
    '              <li><strong>&#x1f49c; Amethyst:</strong> Min. 250.000 tayangan</li>\n'
    '              <li><strong>&#x1f499; Sapphire Blue:</strong> Min. 500.000 tayangan</li>\n'
    '              <li><strong>&#x2764;&#xfe0f; Crimson/Platinum:</strong> Min. 1.000.000 tayangan</li>\n'
    '            </ul>'
)

# Replace the <select> options
old_select = (
    '            <option value="silver">Silver (Min. 10rb tayangan)</option>\n'
    '            <option value="gold">Gold (Min. 50rb tayangan)</option>\n'
    '            <option value="premium_blue">Premium Blue (Min. 100rb tayangan)</option>\n'
    '            <option value="platinum_red">Platinum Red (Min. 250rb tayangan)</option>'
)
new_select = (
    '            <option value="clear">&#x2b1c; Clear/Starter (Min. 10rb tayangan)</option>\n'
    '            <option value="emerald">&#x1f49a; Emerald (Min. 25rb tayangan)</option>\n'
    '            <option value="silver">&#x1fa76; Silver (Min. 50rb tayangan)</option>\n'
    '            <option value="gold">&#x1f31f; Gold (Min. 100rb tayangan)</option>\n'
    '            <option value="amethyst">&#x1f49c; Amethyst (Min. 250rb tayangan)</option>\n'
    '            <option value="premium_blue">&#x1f499; Sapphire Blue (Min. 500rb tayangan)</option>\n'
    '            <option value="platinum_red">&#x2764;&#xfe0f; Crimson/Platinum (Min. 1jt tayangan)</option>'
)

if old_ul in content:
    content = content.replace(old_ul, new_ul, 1)
    print('✓ Replaced tier <ul>')
else:
    print('✗ ul NOT FOUND — checking raw snippet...')
    idx = content.find('list-disc list-inside space-y-0.5')
    print(f'  Found at char {idx}')
    print(repr(content[idx-50:idx+500]))

if old_select in content:
    content = content.replace(old_select, new_select, 1)
    print('✓ Replaced tier <select>')
else:
    print('✗ select NOT FOUND')
    idx = content.find('value="silver"')
    print(repr(content[max(0,idx-20):idx+200]))

with open(path, 'w', encoding='utf-8') as f:
    f.write(content)

print('Done.')
