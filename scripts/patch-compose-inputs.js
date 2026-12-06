import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Target compose form:
const targetComposeForm = `            <div class="space-y-2">
              <label class="text-xs font-bold text-zinc-700 dark:text-zinc-300 flex items-center justify-between">
                <span>Isi Gent</span>
                <span class="text-[11px] text-zinc-400 font-normal">Maksimal 1.000 karakter</span>
              </label>
              <textarea name="content" required rows="6" placeholder="Apa kabar baik atau pemikiranmu hari ini?" class="w-full text-sm font-medium rounded-2xl p-4 border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white placeholder-zinc-400 focus:outline-none focus:border-[#E64A19] focus:ring-2 focus:ring-[#E64A19]/20 transition resize-y"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2">
              <div class="space-y-1.5">
                <label class="text-xs font-bold text-zinc-700 dark:text-zinc-300">Pilih Topik (Opsional)</label>
                <select name="topic_id" class="w-full text-xs sm:text-sm py-2.5 px-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300 font-medium focus:outline-none focus:border-[#E64A19]">
                  <option value="">Tanpa Topik</option>
                  <?php foreach ($composeTopics as $tp): ?>
                    <option value="<?= htmlspecialchars($tp['id'] ?? '') ?>">#<?= htmlspecialchars($tp['name'] ?? '') ?></option>
                  <?php endforeach; ?>
                </select>
              </div>`;

const replacementComposeForm = `            <div class="space-y-2 relative">
              <label class="text-xs font-bold text-zinc-700 dark:text-zinc-300 flex items-center justify-between">
                <span>Isi Gent</span>
                <span class="text-[11px] text-zinc-400 font-normal">Ketik # untuk tagar atau @ untuk mention &bull; Maks 1.000 karakter</span>
              </label>
              <textarea id="gentContentInput" name="content" required rows="6" placeholder="Apa kabar baik atau pemikiranmu hari ini? Ketik # untuk tagar atau @ untuk mention..." class="w-full text-sm font-medium rounded-2xl p-4 border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white placeholder-zinc-400 focus:outline-none focus:border-[#E64A19] focus:ring-2 focus:ring-[#E64A19]/20 transition resize-y" oninput="handleGentInputAutocomplete(this)"></textarea>

              <!-- Live Floating Dropdown Popover untuk #Hashtag dan @Mention -->
              <div id="autocompletePopup" class="hidden absolute z-50 left-4 right-4 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-2xl shadow-xl overflow-hidden max-h-52 overflow-y-auto">
                <div id="autocompleteList" class="p-1.5 space-y-0.5"></div>
              </div>
            </div>

            <!-- Single Topic Selection & Buat Topik Baru (1 Postingan Hanya 1 Topik) -->
            <div class="p-4 rounded-2xl bg-zinc-50 dark:bg-zinc-800/40 border border-zinc-200/80 dark:border-zinc-800 space-y-2.5">
              <div class="flex items-center justify-between">
                <label class="text-xs font-bold text-zinc-800 dark:text-zinc-200 flex items-center gap-1.5">
                  <span class="text-base text-[#E64A19]">#</span>
                  <span>Topik Postingan (1 Postingan Hanya 1 Topik)</span>
                </label>
                <button type="button" onclick="toggleCustomTopic()" id="btnToggleCustomTopic" class="text-[11px] font-bold text-[#E64A19] hover:underline flex items-center gap-1">
                  <span>+ Buat Topik Baru</span>
                </button>
              </div>

              <div id="selectTopicContainer">
                <select name="topic_id" id="composeTopicSelect" class="w-full text-xs sm:text-sm py-2.5 px-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-800 dark:text-zinc-200 font-medium focus:outline-none focus:border-[#E64A19]">
                  <option value="">-- Pilih 1 Topik (Opsional) --</option>
                  <?php foreach ($composeTopics as $tp): ?>
                    <option value="<?= htmlspecialchars($tp['id'] ?? '') ?>">#<?= htmlspecialchars($tp['name'] ?? '') ?> (<?= intval($tp['post_count'] ?? 0) ?> gent)</option>
                  <?php endforeach; ?>
                </select>
              </div>

              <!-- Input Buat Topik Baru On-the-Fly jika belum ada di database -->
              <div id="newTopicInputContainer" class="hidden space-y-1">
                <div class="flex items-center gap-2">
                  <div class="relative flex-1">
                    <span class="absolute left-3 top-2.5 text-zinc-400 font-bold">#</span>
                    <input type="text" name="new_topic_name" id="composeNewTopicName" placeholder="nama-topik-baru" class="w-full pl-7 pr-3 py-2 text-xs sm:text-sm rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-900 dark:text-white font-medium focus:outline-none focus:border-[#E64A19]">
                  </div>
                  <button type="button" onclick="toggleCustomTopic(false)" class="px-3 py-2 rounded-xl text-xs font-bold text-zinc-500 hover:bg-zinc-200 dark:hover:bg-zinc-700">
                    Batal
                  </button>
                </div>
                <p class="text-[10px] text-zinc-400">Topik baru akan langsung ditambahkan ke database topik sistem.</p>
              </div>
            </div>

            <!-- Opsi Kolaborator (Bagikan Postingan Bersama) -->
            <div class="p-4 rounded-2xl bg-zinc-50 dark:bg-zinc-800/40 border border-zinc-200/80 dark:border-zinc-800 space-y-2.5">
              <div class="flex items-center justify-between">
                <label class="text-xs font-bold text-zinc-800 dark:text-zinc-200 flex items-center gap-1.5">
                  <svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                  <span>Kolaborator (Postingan Bersama)</span>
                </label>
                <span class="text-[10px] text-zinc-400">Opsional &bull; Muncul di profil kedua akun</span>
              </div>

              <div class="relative">
                <div class="flex items-center gap-2">
                  <div class="relative flex-1">
                    <span class="absolute left-3 top-2.5 text-zinc-400 font-bold">@</span>
                    <input type="text" id="collabSearchInput" placeholder="Cari username sahabat untuk diajak kolaborasi..." class="w-full pl-7 pr-3 py-2.5 text-xs sm:text-sm rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-900 dark:text-white font-medium focus:outline-none focus:border-indigo-500" oninput="searchCollaboratorUsers(this.value)">
                  </div>
                  <input type="hidden" name="collaborator_username" id="selectedCollaboratorUsername" value="">
                  <button type="button" id="btnClearCollab" onclick="clearSelectedCollaborator()" class="hidden px-2.5 py-2 rounded-xl text-xs font-bold text-rose-500 hover:bg-rose-50 dark:hover:bg-rose-950/30">
                    Hapus
                  </button>
                </div>

                <!-- Selected Collaborator Tag -->
                <div id="selectedCollabBadge" class="hidden mt-2 p-2 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 flex items-center justify-between">
                  <div class="flex items-center gap-2">
                    <img id="selectedCollabAvatar" src="" class="w-6 h-6 rounded-full object-cover">
                    <div class="text-xs">
                      <span id="selectedCollabName" class="font-bold text-zinc-800 dark:text-zinc-200"></span>
                      <span id="selectedCollabUser" class="text-zinc-500"></span>
                    </div>
                  </div>
                  <span class="text-[10px] font-bold text-indigo-600 dark:text-indigo-400">Co-Author Aktif</span>
                </div>

                <!-- Live User Search Results Dropdown -->
                <div id="collabSearchResults" class="hidden absolute z-30 left-0 right-0 mt-1 bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-xl shadow-xl max-h-48 overflow-y-auto p-1 space-y-0.5"></div>
              </div>
            </div>

            <div class="grid grid-cols-1 gap-4 pt-1">
              <div class="space-y-1.5">`;

if (content.includes(targetComposeForm)) {
  content = content.replace(targetComposeForm, replacementComposeForm);
  console.log('Patched /feeds/compose form successfully!');
} else {
  console.log('targetComposeForm not matched precisely, trying alternative slice');
}

fs.writeFileSync('public/index.php', content, 'utf8');
