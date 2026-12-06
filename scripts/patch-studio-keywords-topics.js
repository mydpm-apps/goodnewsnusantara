import fs from 'fs';

let content = fs.readFileSync('public/studio/index.php', 'utf8');

// Target di input keywords
const targetKeywordsInput = `<input type="text" name="keywords" id="articleKeywordsInput" value="<?= htmlspecialchars($editArticle['keywords'] ?? 'kabar baik, indonesia, inovasi nusantara') ?>" placeholder="Contoh: gibran, ijazah gibran, gibran mundur, wapres gibran" class="w-full px-4 py-2.5 text-xs font-semibold border border-zinc-200 rounded-2xl focus:border-[#CC0000] outline-none">`;

const replacementKeywordsInput = `<div class="relative">
                    <input type="text" name="keywords" id="articleKeywordsInput" value="<?= htmlspecialchars($editArticle['keywords'] ?? 'kabar baik, indonesia, inovasi nusantara') ?>" placeholder="Contoh: kabar baik, indonesia, inovasi nusantara" class="w-full px-4 py-2.5 text-xs font-semibold border border-zinc-200 rounded-2xl focus:border-[#CC0000] outline-none" oninput="handleStudioKeywordSearch(this)">
                    <!-- Popover Saran Topik dari Database Topik -->
                    <div id="studioTopicSuggestions" class="hidden absolute z-30 left-0 right-0 mt-1 bg-white border border-zinc-200 rounded-2xl shadow-xl p-2 space-y-1 max-h-48 overflow-y-auto"></div>
                  </div>`;

if (content.includes(targetKeywordsInput)) {
  content = content.replace(targetKeywordsInput, replacementKeywordsInput);
  console.log('Added Topic Autocomplete to Studio keywords input!');
}

const studioKeywordJs = `
    let studioTopicSearchTimer = null;
    function handleStudioKeywordSearch(input) {
      clearTimeout(studioTopicSearchTimer);
      const val = input.value;
      const parts = val.split(',');
      const currentTerm = parts[parts.length - 1].trim();
      const popup = document.getElementById('studioTopicSuggestions');
      if (!popup) return;

      if (!currentTerm || currentTerm.length < 1) {
        popup.classList.add('hidden');
        return;
      }

      studioTopicSearchTimer = setTimeout(async () => {
        try {
          const res = await fetch('/api/topics_hashtags.php?action=search_topics&q=' + encodeURIComponent(currentTerm));
          const topics = await res.json();
          if (topics && topics.length > 0) {
            popup.innerHTML = '<div class=\"text-[10px] font-bold text-zinc-400 px-2 py-1 uppercase\">Topik Tersedia di Database:</div>';
            topics.forEach(tp => {
              const b = document.createElement('button');
              b.type = 'button';
              b.className = 'w-full text-left px-2.5 py-1.5 rounded-xl hover:bg-red-50 text-xs flex items-center justify-between transition cursor-pointer';
              b.innerHTML = '<span class=\"font-bold text-[#CC0000]\">#' + tp.name + '</span><span class=\"text-[11px] text-zinc-400\">' + (tp.post_count || 0) + ' gent • ' + (tp.article_count || 0) + ' artikel</span>';
              b.onclick = () => {
                parts[parts.length - 1] = ' ' + tp.name;
                input.value = parts.join(',').trim() + ', ';
                popup.classList.add('hidden');
                input.focus();
              };
              popup.appendChild(b);
            });
            popup.classList.remove('hidden');
          } else {
            popup.classList.add('hidden');
          }
        } catch (e) {
          popup.classList.add('hidden');
        }
      }, 200);
    }
`;

if (!content.includes('function handleStudioKeywordSearch')) {
  content = content.replace('</body>', '<script>' + studioKeywordJs + '</script>\n</body>');
  console.log('Appended handleStudioKeywordSearch JS to Studio!');
}

fs.writeFileSync('public/studio/index.php', content, 'utf8');
