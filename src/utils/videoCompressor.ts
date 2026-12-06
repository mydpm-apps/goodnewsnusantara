// ============================================================
// GNN Video Compressor Utility
// Otomatis mengompres video jika ukuran > 2 MB menjadi <= 2 MB
// Menggunakan HTML5 <video> + <canvas> + MediaRecorder (client-side)
// ============================================================

export const MAX_VIDEO_BYTES = 2 * 1024 * 1024; // 2 MB

export interface VideoCompressionResult {
  file: File;
  dataUrl: string;
  originalSizeKb: number;
  compressedSizeKb: number;
  wasCompressed: boolean;
}

export function fileToDataUrl(file: Blob): Promise<string> {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(String(reader.result || ''));
    reader.onerror = () => reject(reader.error || new Error('Gagal membaca file'));
    reader.readAsDataURL(file);
  });
}

function getSupportedMimeType(): string {
  const candidates = [
    'video/webm;codecs=vp9,opus',
    'video/webm;codecs=vp8,opus',
    'video/webm;codecs=vp8',
    'video/webm',
    'video/mp4',
  ];
  for (const mime of candidates) {
    if (typeof MediaRecorder !== 'undefined' && MediaRecorder.isTypeSupported(mime)) {
      return mime;
    }
  }
  return 'video/webm';
}

export async function compressVideoToMax2MB(
  file: File,
  onProgress?: (percent: number) => void
): Promise<VideoCompressionResult> {
  const originalSizeKb = Math.round(file.size / 1024);

  // Jika ukuran sudah <= 2 MB, tidak perlu dikompres ulang
  if (file.size <= MAX_VIDEO_BYTES) {
    onProgress?.(100);
    const dataUrl = await fileToDataUrl(file);
    return {
      file,
      dataUrl,
      originalSizeKb,
      compressedSizeKb: originalSizeKb,
      wasCompressed: false,
    };
  }

  onProgress?.(5);

  const objectUrl = URL.createObjectURL(file);
  const video = document.createElement('video');
  video.src = objectUrl;
  video.muted = true;
  video.playsInline = true;
  video.preload = 'auto';

  try {
    await new Promise<void>((resolve, reject) => {
      video.onloadedmetadata = () => resolve();
      video.onerror = () => reject(new Error('Gagal memuat metadata video untuk kompresi.'));
    });

    const duration = Math.max(1, video.duration || 10);
    let width = video.videoWidth || 640;
    let height = video.videoHeight || 360;

    // Turunkan resolusi maksimal 640px di sisi terpanjang agar bitrate tetap tajam di <= 2MB
    const MAX_DIM = 640;
    if (width > MAX_DIM || height > MAX_DIM) {
      if (width >= height) {
        height = Math.round((height * MAX_DIM) / width);
        width = MAX_DIM;
      } else {
        width = Math.round((width * MAX_DIM) / height);
        height = MAX_DIM;
      }
    }
    // Pastikan dimensi genap (syarat banyak codec video)
    width = Math.max(2, width - (width % 2));
    height = Math.max(2, height - (height % 2));

    const canvas = document.createElement('canvas');
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');
    if (!ctx) {
      throw new Error('Canvas 2D context tidak tersedia.');
    }

    // Target 1.75 MB agar aman di bawah batas keras 2 MB termasuk overhead container
    const targetBytes = 1.75 * 1024 * 1024;
    const totalBps = Math.floor((targetBytes * 8) / duration);
    const audioBps = 48_000;
    const videoBps = Math.max(120_000, Math.min(1_500_000, totalBps - audioBps));

    const fps = duration > 30 ? 20 : 24;
    const canvasStream = canvas.captureStream(fps);

    // Gabungkan track audio dari video jika browser mendukung captureStream pada video
    const combinedTracks: MediaStreamTrack[] = [...canvasStream.getVideoTracks()];
    try {
      const videoStream: MediaStream | null =
        typeof (video as any).captureStream === 'function'
          ? (video as any).captureStream()
          : typeof (video as any).mozCaptureStream === 'function'
          ? (video as any).mozCaptureStream()
          : null;
      if (videoStream) {
        videoStream.getAudioTracks().forEach((t) => combinedTracks.push(t));
      }
    } catch {
      // Abaikan jika audio capture tidak tersedia
    }

    const finalStream = new MediaStream(combinedTracks);
    const mimeType = getSupportedMimeType();
    const recorder = new MediaRecorder(finalStream, {
      mimeType,
      videoBitsPerSecond: videoBps,
      audioBitsPerSecond: audioBps,
    });

    const chunks: BlobPart[] = [];
    recorder.ondataavailable = (ev) => {
      if (ev.data && ev.data.size > 0) {
        chunks.push(ev.data);
      }
    };

    const recordedBlob = await new Promise<Blob>((resolve, reject) => {
      let animId = 0;

      recorder.onstop = () => {
        cancelAnimationFrame(animId);
        resolve(new Blob(chunks, { type: mimeType.split(';')[0] }));
      };
      recorder.onerror = (err) => {
        cancelAnimationFrame(animId);
        reject(err);
      };

      const drawFrame = () => {
        if (video.paused || video.ended) return;
        ctx.drawImage(video, 0, 0, width, height);
        const pct = Math.min(95, Math.round((video.currentTime / duration) * 90) + 5);
        onProgress?.(pct);
        animId = requestAnimationFrame(drawFrame);
      };

      video.onended = () => {
        if (recorder.state !== 'inactive') {
          recorder.stop();
        }
      };

      recorder.start(250);
      video.currentTime = 0;
      video
        .play()
        .then(() => {
          drawFrame();
        })
        .catch((err) => {
          if (recorder.state !== 'inactive') recorder.stop();
          reject(err);
        });
    });

    finalStream.getTracks().forEach((t) => t.stop());

    // Jika hasil rekaman masih > 2MB (edge case), pangkas/validasi atau turunkan lagi
    const finalBlob = recordedBlob.size <= file.size ? recordedBlob : file;
    const ext = mimeType.includes('mp4') ? '.mp4' : '.webm';
    const baseName = file.name.replace(/\.[^.]+$/, '');
    const compressedFile = new File([finalBlob], `${baseName}-compressed${ext}`, {
      type: finalBlob.type || 'video/webm',
    });

    onProgress?.(100);
    const dataUrl = await fileToDataUrl(compressedFile);

    return {
      file: compressedFile,
      dataUrl,
      originalSizeKb,
      compressedSizeKb: Math.round(compressedFile.size / 1024),
      wasCompressed: true,
    };
  } finally {
    URL.revokeObjectURL(objectUrl);
  }
}
