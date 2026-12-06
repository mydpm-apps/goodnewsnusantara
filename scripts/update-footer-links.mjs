import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

const oldFooterLinks = `<a href="/?page=tentang" class="hover:text-[#CC0000] transition">Tentang Kami</a>
            <a href="/?page=redaksi" class="hover:text-[#CC0000] transition">Redaksi</a>
            <a href="/?page=pedoman" class="hover:text-[#CC0000] transition">Pedoman Media Siber</a>
            <a href="/?page=kontak" class="hover:text-[#CC0000] transition">Karir &amp; Iklan</a>
            <a href="/?page=aturan" class="hover:text-[#CC0000] transition">Disclaimer</a>
            <a href="/?page=privasi" class="hover:text-[#CC0000] transition">Kebijakan Privasi</a>`;

const newFooterLinks = `<a href="/?page=tentang" class="hover:text-[#CC0000] transition">Tentang Kami</a>
            <a href="/?page=pedoman" class="hover:text-[#CC0000] transition">Pedoman Media Siber</a>
            <a href="/?page=privasi" class="hover:text-[#CC0000] transition">Kebijakan Privasi</a>
            <a href="/?page=aturan" class="hover:text-[#CC0000] transition">Ketentuan Layanan</a>
            <a href="/?page=kontak#karir" class="hover:text-[#CC0000] transition">Karir</a>
            <a href="/?page=tentang#kontak" class="hover:text-[#CC0000] transition">Kontak Kami</a>`;

if (!c.includes(oldFooterLinks)) {
  console.error('oldFooterLinks NOT found!');
  process.exit(1);
}
c = c.replace(oldFooterLinks, newFooterLinks);
fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Updated footer quick links in public/index.php');
