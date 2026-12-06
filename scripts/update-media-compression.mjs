import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Update photo compression target from 400KB to 100KB
content = content.replace(
  'function compressGentImageLocal(file, targetMaxKb = 400)',
  'function compressGentImageLocal(file, targetMaxKb = 100)'
);
content = content.replace(
  'const dataUrl = await compressGentImageLocal(file, 400);',
  'const dataUrl = await compressGentImageLocal(file, 100);'
);

// Also allow quality to go down to 0.25 if needed to hit <= 100KB
content = content.replace(
  'while (sizeKb > targetMaxKb && quality > 0.35)',
  'while (sizeKb > targetMaxKb && quality > 0.2)'
);

// 2. Update handleComposeVideoSelect to support compressing videos > 5MB
const oldVideoCheck = `const MAX_VIDEO_BYTES = 5 * 1024 * 1024; // 5 MB
                if (file.size > MAX_VIDEO_BYTES) {
                  alert('Ukuran video melebihi batas maksimal 5 MB. Silakan pilih berkas video yang lebih kecil.');
                  input.value = '';
                  return;
                }`;

const newVideoCheck = `const MAX_VIDEO_BYTES = 5 * 1024 * 1024; // 5 MB
                if (file.size > MAX_VIDEO_BYTES) {
                  const sizeMb = (file.size / (1024 * 1024)).toFixed(1);
                  if (confirm(\`Ukuran video Anda \${sizeMb} MB (melebihi batas 5 MB). Apakah Anda ingin mengompres video ini secara otomatis agar bisa diunggah?\`)) {
                    compressComposeVideo(file, input);
                  } else {
                    input.value = '';
                  }
                  return;
                }`;

if (!content.includes(oldVideoCheck)) {
  console.error('oldVideoCheck NOT found!');
  process.exit(1);
}
content = content.replace(oldVideoCheck, newVideoCheck);

// Add compressComposeVideo function right before handleComposeVideoSelect
const compressVideoFn = `
              async function compressComposeVideo(file, inputEl) {
                const wrap = document.getElementById('composeVideoPreviewWrap');
                const info = document.getElementById('composeVideoDurationInfo');
                if (wrap) wrap.classList.remove('hidden');
                if (info) info.textContent = 'Mengompres video... Mohon tunggu (jangan tutup halaman).';

                try {
                  const url = URL.createObjectURL(file);
                  const tempVid = document.createElement('video');
                  tempVid.src = url;
                  tempVid.muted = false;
                  tempVid.playsInline = true;

                  await new Promise((res, rej) => {
                    tempVid.onloadedmetadata = res;
                    tempVid.onerror = () => rej(new Error('Gagal membaca metadata video'));
                  });

                  const duration = Math.min(tempVid.duration || 60, 60);
                  // Target bitrate ~ 4.2 MB / duration
                  const targetBitsPerSec = Math.max(250000, Math.min(1200000, Math.floor((4.2 * 8 * 1024 * 1024) / Math.max(duration, 1))));

                  const canvas = document.createElement('canvas');
                  const maxW = 720;
                  let w = tempVid.videoWidth || 640;
                  let h = tempVid.videoHeight || 360;
                  if (w > maxW) {
                    h = Math.round((h * maxW) / w);
                    w = maxW;
                  }
                  canvas.width = w;
                  canvas.height = h;
                  const ctx = canvas.getContext('2d');

                  const stream = canvas.captureStream(24);
                  // Try to capture audio if available
                  try {
                    const audioCtx = new (window.AudioContext || window.webkitAudioContext)();
                    const src = audioCtx.createMediaElementSource(tempVid);
                    const dest = audioCtx.createMediaStreamDestination();
                    src.connect(dest);
                    dest.stream.getAudioTracks().forEach(t => stream.addTrack(t));
                  } catch (eAud) {}

                  const mimeType = MediaRecorder.isTypeSupported('video/webm;codecs=vp8,opus')
                    ? 'video/webm;codecs=vp8,opus'
                    : (MediaRecorder.isTypeSupported('video/webm') ? 'video/webm' : 'video/mp4');

                  const recorder = new MediaRecorder(stream, {
                    mimeType,
                    videoBitsPerSecond: targetBitsPerSec
                  });

                  const chunks = [];
                  recorder.ondataavailable = (e) => { if (e.data && e.data.size > 0) chunks.push(e.data); };

                  const donePromise = new Promise((resolve) => {
                    recorder.onstop = () => {
                      const blob = new Blob(chunks, { type: mimeType.split(';')[0] });
                      resolve(blob);
                    };
                  });

                  recorder.start(500);
                  tempVid.currentTime = 0;
                  await tempVid.play();

                  let rafId;
                  const drawFrame = () => {
                    if (tempVid.paused || tempVid.ended || tempVid.currentTime >= duration) {
                      if (!tempVid.paused) tempVid.pause();
                      if (recorder.state === 'recording') recorder.stop();
                      cancelAnimationFrame(rafId);
                      return;
                    }
                    ctx.drawImage(tempVid, 0, 0, w, h);
                    if (info) {
                      const pct = Math.min(100, Math.round((tempVid.currentTime / duration) * 100));
                      info.textContent = \`Mengompres video: \${pct}%...\`;
                    }
                    rafId = requestAnimationFrame(drawFrame);
                  };
                  drawFrame();

                  const compressedBlob = await donePromise;
                  URL.revokeObjectURL(url);

                  if (compressedBlob.size > 5 * 1024 * 1024) {
                    alert('Hasil kompresi masih melebihi 5 MB. Silakan gunakan video berdurasi lebih pendek.');
                    clearComposeVideo();
                    return;
                  }

                  const ext = mimeType.includes('mp4') ? 'mp4' : 'webm';
                  const compressedFile = new File([compressedBlob], \`compressed_\${Date.now()}.\${ext}\`, { type: compressedBlob.type });
                  const dt = new DataTransfer();
                  dt.items.add(compressedFile);
                  inputEl.files = dt.files;

                  // Trigger normal preview & trim setup
                  handleComposeVideoSelect(inputEl);
                } catch (err) {
                  console.error('Video compression error:', err);
                  alert('Browser tidak mendukung kompresi otomatis untuk format video ini. Silakan kompres manual ke <= 5 MB.');
                  clearComposeVideo();
                }
              }

              function handleComposeVideoSelect(input) {`;

content = content.replace('function handleComposeVideoSelect(input) {', compressVideoFn);

fs.writeFileSync('public/index.php', content, 'utf8');
console.log('Updated photo compression (100KB) and video compression (>5MB) in public/index.php');
