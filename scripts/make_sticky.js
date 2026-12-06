import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

// Target Kolom 1
const col1Target = `<!-- KOLOM 1: SIDEBAR KIRI (DESKTOP: 3/12)          -->
        <!-- ============================================== -->
        <aside class="hidden lg:block lg:col-span-3 space-y-4">
          <div class="sticky top-20 space-y-4">`;

const col1Replace = `<!-- KOLOM 1: SIDEBAR KIRI (DESKTOP: 3/12) - STICKY PATEN -->
        <!-- ============================================== -->
        <aside class="hidden lg:block lg:col-span-3">
          <div class="sticky top-16 h-[calc(100vh-4.5rem)] overflow-y-auto space-y-4 pr-1 pb-10" style="scrollbar-width:none;-ms-overflow-style:none;">`;

// Target Kolom 3
const col3Target = `<!-- KOLOM 3: SIDEBAR KANAN (DESKTOP: 3/12)         -->
        <!-- ============================================== -->
        <aside class="hidden lg:block lg:col-span-3 space-y-4">
          <div class="sticky top-20 space-y-4">`;

const col3Replace = `<!-- KOLOM 3: SIDEBAR KANAN (DESKTOP: 3/12) - STICKY PATEN -->
        <!-- ============================================== -->
        <aside class="hidden lg:block lg:col-span-3">
          <div class="sticky top-16 h-[calc(100vh-4.5rem)] overflow-y-auto space-y-4 pl-1 pb-10" style="scrollbar-width:none;-ms-overflow-style:none;">`;

let ok = true;
if (!code.includes(col1Target)) {
  console.log('Error: col1Target not matched');
  ok = false;
}
if (!code.includes(col3Target)) {
  console.log('Error: col3Target not matched');
  ok = false;
}

if (ok) {
  code = code.replace(col1Target, col1Replace);
  code = code.replace(col3Target, col3Replace);
  fs.writeFileSync('public/index.php', code, 'utf8');
  console.log('SUCCESS: Sidebars Kolom 1 & 3 are now sticky/paten and independent!');
}
