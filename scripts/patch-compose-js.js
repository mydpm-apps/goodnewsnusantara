import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

const composeJs = `
    // ==============================================
    // AUTOCOMPLETE HASHTAG, MENTION & COLLABORATOR JS
    // ==============================================
    let currentAutocompleteType = null;
    let currentTriggerIndex = -1;

    function toggleCustomTopic(showCustom = true) {
      const selectBox = document.getElementById('selectTopicContainer');
      const inputBox = document.getElementById('newTopicInputContainer');
      const topicSelect = document.getElementById('composeTopicSelect');
      const newTopicInput = document.getElementById('composeNewTopicName');

      if (showCustom) {
        selectBox.classList.add('hidden');
        inputBox.classList.remove('hidden');
        if (topicSelect) topicSelect.value = '';
        if (newTopicInput) newTopicInput.focus();
      } else {
        inputBox.classList.add('hidden');
        selectBox.classList.remove('hidden');
        if (newTopicInput) newTopicInput.value = '';
      }
    }

    async function handleGentInputAutocomplete(textarea) {
      const val = textarea.value;
      const cursorPos = textarea.selectionStart;
      const popup = document.getElementById('autocompletePopup');
      const list = document.getElementById('autocompleteList');
      if (!popup || !list) return;

      // Cek karakter terakhir sebelum kursor
      const textBeforeCursor = val.substring(0, cursorPos);
      const hashMatch = textBeforeCursor.match(/#([a-zA-Z0-9_]*)$/);
      const mentionMatch = textBeforeCursor.match(/@([a-zA-Z0-9_.-]*)$/);

      if (hashMatch) {
        currentAutocompleteType = 'hashtag';
        currentTriggerIndex = hashMatch.index;
        const q = hashMatch[1];
        await fetchHashtagSuggestions(q);
      } else if (mentionMatch) {
        currentAutocompleteType = 'mention';
        currentTriggerIndex = mentionMatch.index;
        const q = mentionMatch[1];
        await fetchMentionSuggestions(q);
      } else {
        popup.classList.add('hidden');
        currentAutocompleteType = null;
      }
    }

    async function fetchHashtagSuggestions(q) {
      const popup = document.getElementById('autocompletePopup');
      const list = document.getElementById('autocompleteList');
      try {
        const res = await fetch('/api/topics_hashtags.php?action=search_hashtags&q=' + encodeURIComponent(q));
        const tags = await res.json();
        if (tags && tags.length > 0) {
          list.innerHTML = '';
          tags.forEach(t => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'w-full text-left px-3 py-2 rounded-xl hover:bg-orange-50 dark:hover:bg-zinc-800 flex items-center justify-between text-xs transition cursor-pointer';
            btn.innerHTML = \`
              <span class=\"font-bold text-[#E64A19]\">#\${t.name}</span>
              <span class=\"text-[11px] text-zinc-400 font-medium\">\${t.post_count || 0} gent • \${t.article_count || 0} artikel</span>
            \`;
            btn.onclick = () => insertAutocompleteResult('#' + t.name + ' ');
            list.appendChild(btn);
          });
          popup.classList.remove('hidden');
        } else {
          popup.classList.add('hidden');
        }
      } catch (e) {
        popup.classList.add('hidden');
      }
    }

    async function fetchMentionSuggestions(q) {
      const popup = document.getElementById('autocompletePopup');
      const list = document.getElementById('autocompleteList');
      try {
        const res = await fetch('/api/topics_hashtags.php?action=search_users&q=' + encodeURIComponent(q));
        const users = await res.json();
        if (users && users.length > 0) {
          list.innerHTML = '';
          users.forEach(u => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'w-full text-left px-3 py-2 rounded-xl hover:bg-blue-50 dark:hover:bg-zinc-800 flex items-center gap-2.5 text-xs transition cursor-pointer';
            btn.innerHTML = \`
              <img src=\"\${u.avatar || 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80'}\" class=\"w-6 h-6 rounded-full object-cover shrink-0\">
              <div class=\"min-w-0 flex-1 leading-tight\">
                <div class=\"font-bold text-zinc-900 dark:text-white truncate\">\${u.name || u.username}</div>
                <div class=\"text-[11px] text-zinc-400 font-mono\">@\${u.username}</div>
              </div>
            \`;
            btn.onclick = () => insertAutocompleteResult('@' + u.username + ' ');
            list.appendChild(btn);
          });
          popup.classList.remove('hidden');
        } else {
          popup.classList.add('hidden');
        }
      } catch (e) {
        popup.classList.add('hidden');
      }
    }

    function insertAutocompleteResult(text) {
      const textarea = document.getElementById('gentContentInput');
      const popup = document.getElementById('autocompletePopup');
      if (!textarea || currentTriggerIndex < 0) return;

      const val = textarea.value;
      const cursorPos = textarea.selectionStart;
      const prefix = val.substring(0, currentTriggerIndex);
      const suffix = val.substring(cursorPos);

      textarea.value = prefix + text + suffix;
      const newPos = currentTriggerIndex + text.length;
      textarea.setSelectionRange(newPos, newPos);
      textarea.focus();
      if (popup) popup.classList.add('hidden');
      currentAutocompleteType = null;
    }

    let collabSearchTimer = null;
    function searchCollaboratorUsers(q) {
      clearTimeout(collabSearchTimer);
      const container = document.getElementById('collabSearchResults');
      if (!q || q.length < 1) {
        if (container) container.classList.add('hidden');
        return;
      }
      collabSearchTimer = setTimeout(async () => {
        try {
          const res = await fetch('/api/topics_hashtags.php?action=search_users&q=' + encodeURIComponent(q));
          const users = await res.json();
          if (users && users.length > 0) {
            container.innerHTML = '';
            users.forEach(u => {
              const div = document.createElement('div');
              div.className = 'flex items-center justify-between p-2 rounded-xl hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer transition';
              div.innerHTML = \`
                <div class=\"flex items-center gap-2\">
                  <img src=\"\${u.avatar || 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80'}\" class=\"w-7 h-7 rounded-full object-cover\">
                  <div class=\"text-xs leading-none\">
                    <div class=\"font-bold text-zinc-900 dark:text-zinc-100\">\${u.name || u.username}</div>
                    <div class=\"text-[11px] text-zinc-400 mt-0.5\">@\${u.username}</div>
                  </div>
                </div>
                <span class=\"text-[10px] font-bold px-2 py-0.5 rounded bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-400\">Pilih</span>
              \`;
              div.onclick = () => selectCollaborator(u);
              container.appendChild(div);
            });
            container.classList.remove('hidden');
          } else {
            container.classList.add('hidden');
          }
        } catch (e) {
          container.classList.add('hidden');
        }
      }, 250);
    }

    function selectCollaborator(u) {
      document.getElementById('selectedCollaboratorUsername').value = u.username;
      document.getElementById('collabSearchInput').value = u.username;
      document.getElementById('collabSearchResults').classList.add('hidden');
      document.getElementById('btnClearCollab').classList.remove('hidden');

      const badge = document.getElementById('selectedCollabBadge');
      document.getElementById('selectedCollabAvatar').src = u.avatar || 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=200&q=80';
      document.getElementById('selectedCollabName').textContent = u.name || u.username;
      document.getElementById('selectedCollabUser').textContent = ' (@' + u.username + ')';
      badge.classList.remove('hidden');
    }

    function clearSelectedCollaborator() {
      document.getElementById('selectedCollaboratorUsername').value = '';
      document.getElementById('collabSearchInput').value = '';
      document.getElementById('btnClearCollab').classList.add('hidden');
      document.getElementById('selectedCollabBadge').classList.add('hidden');
      document.getElementById('collabSearchResults').classList.add('hidden');
    }
`;

if (!content.includes('function handleGentInputAutocomplete')) {
  content = content.replace('</body>', '<script>' + composeJs + '</script>\n</body>');
  console.log('Appended Autocomplete & Collaborator JS to public/index.php');
}

fs.writeFileSync('public/index.php', content, 'utf8');
