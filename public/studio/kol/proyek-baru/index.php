<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../../../api/config.php';
$db = getDBConnection();

$currentUser = $_SESSION['gnn_user'] ?? null;
$currentUserRole = strtolower($currentUser['role'] ?? 'sahabat');
if (!$currentUser || $currentUserRole !== 'admin') {
    header('Location: /studio/');
    exit;
}

$err = '';
$invoiceNo = 'PRJ-' . date('Ymd') . '-' . rand(100, 999);

$clientsList = [];
try {
    $clientsList = $db->query("SELECT * FROM clients ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {}

$packagesList = [];
try {
    $packagesList = $db->query("SELECT id, platform, name, ratePerTask, minimal_transaksi FROM kol_packages ORDER BY platform ASC, name ASC")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    try {
        $packagesList = $db->query("SELECT id, platform, name, ratePerTask, 1 as minimal_transaksi FROM kol_packages ORDER BY name ASC")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e2) {}
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'create_kol_invoice') {
    $title = trim($_POST['title'] ?? '');
    $clientName = trim($_POST['client_name'] ?? '');
    $clientContact = trim($_POST['client_contact'] ?? '');
    $paymentMethod = trim($_POST['payment_method'] ?? 'Transfer Bank / gentsPay');
    $dueDate = trim($_POST['due_date'] ?? '');
    $projStatus = trim($_POST['project_status'] ?? 'active');
    $notes = trim($_POST['notes'] ?? '');
    $totalBudget = (float)($_POST['total_budget'] ?? 0);
    $invCode = trim($_POST['invoice_no'] ?? $invoiceNo);

    $itemNames = $_POST['item_name'] ?? [];
    $itemDeadlines = $_POST['item_deadline'] ?? [];
    $itemQtys = $_POST['item_qty'] ?? [];
    $itemRates = $_POST['item_rate'] ?? [];

    $items = [];
    for ($i = 0; $i < count($itemNames); $i++) {
        $nm = trim($itemNames[$i] ?? '');
        if ($nm === '') continue;
        $qty = max(1, (int)($itemQtys[$i] ?? 1));
        $rate = max(0, (float)($itemRates[$i] ?? 0));
        $items[] = [
            'name' => $nm,
            'deadline' => trim($itemDeadlines[$i] ?? ''),
            'qty' => $qty,
            'rate' => $rate,
            'amount' => $qty * $rate
        ];
    }

    if ($title === '' && !empty($items)) {
        $title = 'Proyek KOL - ' . ($clientName ?: $invCode);
    }

    if (empty($items)) {
        $err = 'Minimal satu item pekerjaan proyek wajib diisi.';
    } else {
        try {
            $projId = 'proj-' . time() . '-' . rand(100, 999);
            $descPayload = json_encode([
                'invoice_no' => $invCode,
                'client_name' => $clientName,
                'client_contact' => $clientContact,
                'payment_method' => $paymentMethod,
                'due_date' => $dueDate,
                'notes' => $notes,
                'items' => $items
            ], JSON_UNESCAPED_UNICODE);

            $stmt = $db->prepare("INSERT INTO projects (id, title, description, budget, status, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
            $stmt->execute([$projId, $title, $descPayload, $totalBudget, $projStatus]);

            header('Location: /studio/?tab=kol&msg=' . urlencode("Invoice Proyek KOL ({$invCode}) berhasil disimpan!"));
            exit;
        } catch (Throwable $e) {
            $err = 'Gagal menyimpan proyek KOL: ' . $e->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Buat Proyek KOL - Studio Gents</title>
  <link rel="icon" type="image/png" href="/logo_gents/iconaplikasi%20dan%20favicon.png" />
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    @media print {
      .no-print { display: none !important; }
      body { background: #fff !important; }
      .main-content { margin: 0 !important; padding: 0 !important; }
      .invoice-card { box-shadow: none !important; border: none !important; }
      input, select, textarea { border-color: transparent !important; background: transparent !important; appearance: none !important; }
    }
  </style>
</head>
<body class="bg-[#f4f5f7] text-zinc-800 min-h-screen flex">

  <!-- LEFT SIDEBAR: MENU-MENU STUDIO -->
  <aside class="no-print hidden lg:flex w-60 bg-white border-r border-zinc-200 flex-col justify-between shrink-0 sticky top-0 h-screen overflow-y-auto">
    <div>
      <div class="h-16 px-4 border-b border-zinc-100 flex items-center gap-2.5">
        <img src="/logo_gents/iconaplikasi%20dan%20favicon.png" alt="Gents" class="w-8 h-8 rounded-lg object-cover">
        <span class="font-black text-sm tracking-tight text-zinc-900">Gents Studio</span>
      </div>
      <nav class="p-3 space-y-4 text-xs font-bold">
        <div>
          <div class="px-2.5 pb-1 text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">Konten</div>
          <a href="/studio/?tab=articles" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">Artikel</a>
          <a href="/studio/?tab=series" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">Series</a>
          <a href="/studio/?tab=gallery" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">Galeri Foto</a>
          <a href="/studio/?tab=videos" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">Video</a>
        </div>
        <div>
          <div class="px-2.5 pb-1 text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">Affiliate</div>
          <a href="/studio/?tab=affiliate" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">Link Affiliate</a>
          <a href="/studio/?tab=kol" class="block px-3 py-1.5 rounded-lg bg-red-50 text-[#CC0000] border border-red-100">KOL (Proyek Baru)</a>
        </div>
        <div>
          <div class="px-2.5 pb-1 text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">Keuangan</div>
          <a href="/studio/?tab=finance&sub=gentspay" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">gentsPay</a>
          <a href="/studio/?tab=finance&sub=topup" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">Verifikasi Top Up</a>
          <a href="/studio/?tab=finance&sub=withdraw" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">Verifikasi Tarik Tunai</a>
        </div>
        <div>
          <div class="px-2.5 pb-1 text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">Laporan</div>
          <a href="/studio/?tab=reports" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">Moderasi Konten</a>
          <a href="/studio/?tab=cs" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">CS Gents</a>
        </div>
        <div>
          <div class="px-2.5 pb-1 text-[10px] font-extrabold text-zinc-400 uppercase tracking-widest">Pengguna &amp; Sistem</div>
          <a href="/studio/?tab=users" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">Pengguna</a>
          <a href="/studio/?tab=settings&section=analytics" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">Analisis Kunjungan</a>
          <a href="/studio/?tab=settings&section=database" class="block px-3 py-1.5 rounded-lg text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900">Basis Data</a>
        </div>
      </nav>
    </div>
    <div class="p-3 border-t border-zinc-100 text-[11px] text-zinc-500">
      Login: <strong class="text-zinc-800"><?= htmlspecialchars($currentUser['name'] ?? 'Admin') ?></strong>
    </div>
  </aside>

  <!-- MAIN CONTENT: ODOO-STYLE INVOICE -->
  <main class="main-content flex-1 min-w-0 flex flex-col">
    <!-- Top Sub-Header -->
    <header class="no-print h-14 bg-white border-b border-zinc-200 px-4 sm:px-6 flex items-center justify-between">
      <div class="flex items-center gap-2 text-xs">
        <a href="/studio/?tab=kol" class="px-2.5 py-1 rounded border border-zinc-300 bg-white font-bold text-zinc-700 hover:bg-zinc-50">&larr; Kembali</a>
        <span class="text-zinc-400">/</span>
        <span class="font-bold text-teal-700">Proyek KOL</span>
        <span class="text-zinc-400">/</span>
        <span class="font-mono font-bold text-zinc-700" id="headerInvNo"><?= htmlspecialchars($invoiceNo) ?></span>
      </div>
      <div class="text-xs font-bold text-zinc-400">Odoo-Style Invoice</div>
    </header>

    <div class="p-4 sm:p-6 max-w-5xl w-full mx-auto space-y-4">
      <?php if ($err): ?>
        <div class="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-xl text-xs font-bold">
          <?= htmlspecialchars($err) ?>
        </div>
      <?php endif; ?>

      <form method="POST" class="space-y-3">
        <input type="hidden" name="action" value="create_kol_invoice">
        <input type="hidden" name="total_budget" id="totalBudgetInput" value="0">

        <!-- Action Bar & Status Stepper -->
        <div class="no-print flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-1.5">
            <button type="submit" class="px-4 py-1.5 rounded bg-[#714B67] hover:bg-[#5a3b52] text-white text-xs font-bold shadow-2xs cursor-pointer">Simpan &amp; Terbitkan</button>
            <button type="button" onclick="window.print()" class="px-3.5 py-1.5 rounded bg-zinc-200 hover:bg-zinc-300 text-zinc-800 text-xs font-bold cursor-pointer">Print</button>
            <button type="button" onclick="autoGenOrderId()" class="px-3.5 py-1.5 rounded bg-zinc-200 hover:bg-zinc-300 text-zinc-800 text-xs font-bold cursor-pointer">Auto Generate ID</button>
          </div>
          <div class="flex items-center text-xs font-bold border border-zinc-300 rounded overflow-hidden bg-white">
            <select name="project_status" class="px-3 py-1.5 bg-white text-teal-700 font-bold outline-none cursor-pointer">
              <option value="active">Posted / Aktif</option>
              <option value="draft">Draft</option>
              <option value="completed">Selesai</option>
              <option value="closed">Ditutup</option>
            </select>
          </div>
        </div>

        <!-- Invoice Card -->
        <div class="invoice-card bg-white border border-zinc-200 rounded shadow-xs p-6 sm:p-8 space-y-6">
          <div>
            <div class="text-[11px] font-bold text-zinc-500 uppercase tracking-wider">Proyek KOL Invoice</div>
            <input type="text" name="invoice_no" id="invoiceNoInput" value="<?= htmlspecialchars($invoiceNo) ?>" required class="text-2xl sm:text-3xl font-black text-zinc-900 tracking-tight w-full outline-none border-b border-transparent focus:border-zinc-300 py-0.5 font-mono">
          </div>

          <!-- 2 Columns: Customer & Invoice Meta -->
          <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
            <div class="space-y-2">
              <div class="grid grid-cols-3 items-center gap-2">
                <span class="font-bold text-zinc-600">Pelanggan / Brand *</span>
                <div class="col-span-2">
                  <input type="text" name="client_name" list="clientsDatalist" required placeholder="Glow & Co Beauty" class="w-full px-2 py-1 border-b border-zinc-200 focus:border-teal-600 outline-none font-bold text-teal-800">
                  <datalist id="clientsDatalist">
                    <?php foreach ($clientsList as $cl): ?>
                      <option value="<?= htmlspecialchars($cl['name']) ?>">
                    <?php endforeach; ?>
                  </datalist>
                </div>
              </div>
              <div class="grid grid-cols-3 items-center gap-2">
                <span class="font-bold text-zinc-600">No. WhatsApp</span>
                <input type="text" name="client_contact" placeholder="081122334455" class="col-span-2 px-2 py-1 border-b border-zinc-200 focus:border-teal-600 outline-none text-zinc-800">
              </div>
              <div class="grid grid-cols-3 items-center gap-2">
                <span class="font-bold text-zinc-600">Judul Proyek</span>
                <input type="text" name="title" placeholder="Opsional (otomatis jika kosong)" class="col-span-2 px-2 py-1 border-b border-zinc-200 focus:border-teal-600 outline-none text-zinc-800">
              </div>
            </div>

            <div class="space-y-2">
              <div class="grid grid-cols-3 items-center gap-2">
                <span class="font-bold text-zinc-600">Tanggal Invoice</span>
                <span class="col-span-2 px-2 py-1 text-zinc-800 font-semibold"><?= date('d/m/Y') ?></span>
              </div>
              <div class="grid grid-cols-3 items-center gap-2">
                <span class="font-bold text-zinc-600">Jatuh Tempo</span>
                <input type="date" name="due_date" value="<?= date('Y-m-d', strtotime('+7 days')) ?>" class="col-span-2 px-2 py-1 border-b border-zinc-200 focus:border-teal-600 outline-none text-teal-800 font-semibold">
              </div>
              <div class="grid grid-cols-3 items-center gap-2">
                <span class="font-bold text-zinc-600">Payment</span>
                <input type="text" name="payment_method" value="Transfer Bank / gentsPay" class="col-span-2 px-2 py-1 border-b border-zinc-200 focus:border-teal-600 outline-none text-teal-800 font-semibold">
              </div>
            </div>
          </div>

          <!-- Tabs: Invoice Lines / Info Lainnya -->
          <div>
            <div class="flex border-b border-zinc-200 text-xs font-bold mb-3">
              <button type="button" onclick="switchInvTab('lines')" id="tabBtnLines" class="px-4 py-2 border-t-2 border-x border-zinc-200 rounded-t bg-white text-zinc-900 -mb-px">Invoice Lines</button>
              <button type="button" onclick="switchInvTab('notes')" id="tabBtnNotes" class="px-4 py-2 text-zinc-500 hover:text-zinc-800">Catatan / Brief</button>
            </div>

            <!-- Tab 1: Invoice Lines -->
            <div id="tabPanelLines" class="overflow-x-auto">
              <table class="w-full text-left text-xs">
                <thead>
                  <tr class="border-b border-zinc-300 text-zinc-700 font-bold">
                    <th class="py-2 pr-2">Paket Layanan KOL</th>
                    <th class="py-2 px-2 w-36">Deadline</th>
                    <th class="py-2 px-2 w-20 text-right">Quantity</th>
                    <th class="py-2 px-2 w-32 text-right">Price</th>
                    <th class="py-2 pl-2 w-36 text-right">Amount</th>
                    <th class="py-2 pl-2 w-8 no-print"></th>
                  </tr>
                </thead>
                <tbody id="invoiceItemsBody" class="divide-y divide-zinc-100">
                  <tr class="invoice-row">
                    <td class="py-2 pr-2">
                      <select name="item_name[]" onchange="autoFillPrice(this)" required class="w-full px-2 py-1.5 border border-zinc-200 rounded text-xs font-semibold text-teal-800 bg-white outline-none">
                        <option value="">-- Pilih Paket Proyek KOL --</option>
                        <?php foreach ($packagesList as $pk): ?>
                          <option value="<?= htmlspecialchars($pk['name']) ?>" data-price="<?= (float)$pk['ratePerTask'] ?>" data-min="<?= (int)($pk['minimal_transaksi'] ?? 1) ?>">
                            [<?= htmlspecialchars($pk['platform']) ?>] <?= htmlspecialchars($pk['name']) ?> (Rp <?= number_format((float)$pk['ratePerTask'], 0, ',', '.') ?>)
                          </option>
                        <?php endforeach; ?>
                      </select>
                    </td>
                    <td class="py-2 px-2"><input type="date" name="item_deadline[]" class="w-full px-1.5 py-1 border border-zinc-200 rounded text-xs outline-none"></td>
                    <td class="py-2 px-2"><input type="number" name="item_qty[]" value="1" min="1" oninput="recalcInvoice()" class="qty-input w-full px-1.5 py-1 border border-zinc-200 rounded text-xs text-right outline-none"></td>
                    <td class="py-2 px-2"><input type="number" name="item_rate[]" value="0" min="0" step="1000" oninput="recalcInvoice()" class="rate-input w-full px-1.5 py-1 border border-zinc-200 rounded text-xs text-right outline-none"></td>
                    <td class="py-2 pl-2 text-right font-bold text-zinc-900 row-amount">Rp 0</td>
                    <td class="py-2 pl-2 text-right no-print"><button type="button" onclick="removeInvoiceRow(this)" class="text-rose-600 font-bold cursor-pointer">&times;</button></td>
                  </tr>
                </tbody>
              </table>
              <div class="no-print mt-3">
                <button type="button" onclick="addInvoiceRow()" class="text-xs font-bold text-teal-700 hover:underline cursor-pointer">+ Tambah Baris</button>
              </div>
            </div>

            <!-- Tab 2: Notes -->
            <div id="tabPanelNotes" class="hidden">
              <textarea name="notes" rows="4" placeholder="Tulis catatan atau brief proyek di sini..." class="w-full p-3 border border-zinc-200 rounded text-xs outline-none focus:border-teal-600"></textarea>
            </div>
          </div>

          <!-- Footer Summary -->
          <div class="pt-4 border-t border-zinc-200 flex flex-col sm:flex-row justify-between items-start sm:items-end gap-4 text-xs">
            <div class="text-zinc-500">
              <div>Terbilang: <strong id="terbilangBox" class="text-zinc-800 italic">Nol Rupiah</strong></div>
            </div>
            <div class="w-full sm:w-64 space-y-1.5">
              <div class="flex justify-between text-zinc-600">
                <span>Subtotal:</span>
                <span id="summarySubtotal" class="font-semibold">Rp 0</span>
              </div>
              <div class="flex justify-between text-sm font-black text-zinc-900 pt-1.5 border-t border-zinc-200">
                <span>Total:</span>
                <span id="summaryTotal">Rp 0</span>
              </div>
            </div>
          </div>
        </div>
      </form>
    </div>
  </main>

  <script>
    function switchInvTab(tab) {
      document.getElementById('tabPanelLines').classList.toggle('hidden', tab !== 'lines');
      document.getElementById('tabPanelNotes').classList.toggle('hidden', tab !== 'notes');
      document.getElementById('tabBtnLines').className = tab === 'lines'
        ? 'px-4 py-2 border-t-2 border-x border-zinc-200 rounded-t bg-white text-zinc-900 -mb-px'
        : 'px-4 py-2 text-zinc-500 hover:text-zinc-800';
      document.getElementById('tabBtnNotes').className = tab === 'notes'
        ? 'px-4 py-2 border-t-2 border-x border-zinc-200 rounded-t bg-white text-zinc-900 -mb-px'
        : 'px-4 py-2 text-zinc-500 hover:text-zinc-800';
    }

    function autoGenOrderId() {
      const rnd = Math.floor(100 + Math.random() * 900);
      const d = new Date().toISOString().slice(0, 10).replace(/-/g, '');
      const val = 'PRJ-' + d + '-' + rnd;
      document.getElementById('invoiceNoInput').value = val;
      document.getElementById('headerInvNo').textContent = val;
    }

    function autoFillPrice(selectEl) {
      const opt = selectEl.options ? selectEl.options[selectEl.selectedIndex] : null;
      const row = selectEl.closest('.invoice-row');
      if (opt && opt.dataset.price !== undefined) {
        row.querySelector('.rate-input').value = opt.dataset.price;
        if (opt.dataset.min && parseInt(opt.dataset.min) > 0) {
          row.querySelector('.qty-input').value = opt.dataset.min;
        }
        recalcInvoice();
      }
    }

    function formatRp(num) {
      return 'Rp ' + Number(num || 0).toLocaleString('id-ID');
    }

    function terbilang(angka) {
      angka = Math.floor(Math.abs(angka));
      const huruf = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
      if (angka < 12) return huruf[angka];
      if (angka < 20) return terbilang(angka - 10) + ' Belas';
      if (angka < 100) return terbilang(Math.floor(angka / 10)) + ' Puluh ' + terbilang(angka % 10);
      if (angka < 200) return 'Seratus ' + terbilang(angka - 100);
      if (angka < 1000) return terbilang(Math.floor(angka / 100)) + ' Ratus ' + terbilang(angka % 100);
      if (angka < 2000) return 'Seribu ' + terbilang(angka - 1000);
      if (angka < 1000000) return terbilang(Math.floor(angka / 1000)) + ' Ribu ' + terbilang(angka % 1000);
      if (angka < 1000000000) return terbilang(Math.floor(angka / 1000000)) + ' Juta ' + terbilang(angka % 1000000);
      return terbilang(Math.floor(angka / 1000000000)) + ' Miliar ' + terbilang(angka % 1000000000);
    }

    function recalcInvoice() {
      let total = 0;
      document.querySelectorAll('.invoice-row').forEach(row => {
        const qty = parseFloat(row.querySelector('.qty-input').value) || 0;
        const rate = parseFloat(row.querySelector('.rate-input').value) || 0;
        const sub = qty * rate;
        total += sub;
        row.querySelector('.row-amount').textContent = formatRp(sub);
      });
      document.getElementById('summarySubtotal').textContent = formatRp(total);
      document.getElementById('summaryTotal').textContent = formatRp(total);
      document.getElementById('totalBudgetInput').value = total;
      const tb = total > 0 ? (terbilang(total).replace(/\s+/g, ' ').trim() + ' Rupiah') : 'Nol Rupiah';
      document.getElementById('terbilangBox').textContent = tb;
    }

    function addInvoiceRow() {
      const tbody = document.getElementById('invoiceItemsBody');
      const firstRow = tbody.querySelector('.invoice-row');
      const tr = firstRow.cloneNode(true);
      tr.querySelector('select').selectedIndex = 0;
      tr.querySelector('input[type="date"]').value = '';
      tr.querySelector('.qty-input').value = 1;
      tr.querySelector('.rate-input').value = 0;
      tr.querySelector('.row-amount').textContent = 'Rp 0';
      tbody.appendChild(tr);
      recalcInvoice();
    }

    function removeInvoiceRow(btn) {
      const rows = document.querySelectorAll('.invoice-row');
      if (rows.length <= 1) return;
      btn.closest('tr').remove();
      recalcInvoice();
    }

    recalcInvoice();
  </script>
</body>
</html>
