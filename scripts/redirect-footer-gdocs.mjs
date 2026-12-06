import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

const gdocUrl = 'https://docs.google.com/document/d/1vwvsJjUJ0zj2Rqn2FzFoacrxZSR5awTUZvVzR_VjcSk/edit?usp=sharing';

const oldFooterLinks = `<a href="/?page=tentang" class="hover:text-[#CC0000] transition">Tentang Kami</a>
            <a href="/?page=pedoman" class="hover:text-[#CC0000] transition">Pedoman Media Siber</a>
            <a href="/?page=privasi" class="hover:text-[#CC0000] transition">Kebijakan Privasi</a>
            <a href="/?page=aturan" class="hover:text-[#CC0000] transition">Ketentuan Layanan</a>
            <a href="/?page=kontak#karir" class="hover:text-[#CC0000] transition">Karir</a>
            <a href="/?page=tentang#kontak" class="hover:text-[#CC0000] transition">Kontak Kami</a>`;

const newFooterLinks = `<a href="${gdocUrl}" target="_blank" rel="noopener noreferrer" class="hover:text-[#CC0000] transition">Tentang Kami</a>
            <a href="${gdocUrl}" target="_blank" rel="noopener noreferrer" class="hover:text-[#CC0000] transition">Pedoman Media Siber</a>
            <a href="${gdocUrl}" target="_blank" rel="noopener noreferrer" class="hover:text-[#CC0000] transition">Kebijakan Privasi</a>
            <a href="${gdocUrl}" target="_blank" rel="noopener noreferrer" class="hover:text-[#CC0000] transition">Ketentuan Layanan</a>
            <a href="${gdocUrl}" target="_blank" rel="noopener noreferrer" class="hover:text-[#CC0000] transition">Karir</a>
            <a href="${gdocUrl}" target="_blank" rel="noopener noreferrer" class="hover:text-[#CC0000] transition">Kontak Kami</a>`;

if (!c.includes(oldFooterLinks)) {
  console.error('oldFooterLinks NOT found!');
  process.exit(1);
}
c = c.replace(oldFooterLinks, newFooterLinks);
fs.writeFileSync('public/index.php', c, 'utf8');
console.log('Redirected footer links (except Install Aplikasi) to Google Docs.');
