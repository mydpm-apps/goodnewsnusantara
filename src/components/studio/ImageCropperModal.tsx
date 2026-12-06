import React, { useState, useRef, useEffect } from 'react';
import { Crop, Check, X, ZoomIn, ZoomOut, RotateCcw, Image as ImageIcon, Tag, UserCheck, Move } from 'lucide-react';

export type AspectRatioType = '16:9' | '5:4' | '9:16' | '1:1';

interface ImageCropperModalProps {
  isOpen: boolean;
  imageUrl: string;
  initialCaption?: string;
  initialCredit?: string;
  initialPosition?: string; // e.g. "50% 50%"
  initialZoom?: number;
  onClose: () => void;
  onCropComplete: (
    fullImageUrl: string,
    caption: string,
    credit: string,
    cropMeta: { position: string; zoom: number; offsetX: number; offsetY: number }
  ) => void;
  initialAspect?: AspectRatioType;
}

export const ImageCropperModal: React.FC<ImageCropperModalProps> = ({
  isOpen,
  imageUrl,
  initialCaption = '',
  initialCredit = '',
  initialPosition = '50% 50%',
  initialZoom = 1,
  onClose,
  onCropComplete,
  initialAspect = '16:9',
}) => {
  const [aspect, setAspect] = useState<AspectRatioType>(initialAspect);
  const [zoom, setZoom] = useState<number>(initialZoom || 1);
  const [pan, setPan] = useState<{ x: number; y: number }>({ x: 0, y: 0 });
  const [isDragging, setIsDragging] = useState<boolean>(false);
  const [dragStart, setDragStart] = useState<{ x: number; y: number }>({ x: 0, y: 0 });
  const [imgLoaded, setImgLoaded] = useState<boolean>(false);
  const [caption, setCaption] = useState<string>(initialCaption);
  const [credit, setCredit] = useState<string>(initialCredit);

  const containerRef = useRef<HTMLDivElement>(null);
  const frameRef = useRef<HTMLDivElement>(null);
  const imageRef = useRef<HTMLImageElement>(null);

  // Ratio numeric value
  const getRatioValue = (aspectType: AspectRatioType): number => {
    switch (aspectType) {
      case '16:9':
        return 16 / 9;
      case '5:4':
        return 5 / 4;
      case '9:16':
        return 9 / 16;
      case '1:1':
        return 1;
      default:
        return 16 / 9;
    }
  };

  // Reset state when modal opens
  useEffect(() => {
    if (isOpen) {
      setAspect(initialAspect || '16:9');
      setZoom(Math.max(1, initialZoom || 1));
      setPan({ x: 0, y: 0 });
      setCaption(initialCaption);
      setCredit(initialCredit);
      setImgLoaded(true);
    }
  }, [isOpen, imageUrl, initialAspect, initialCaption, initialCredit, initialZoom]);

  if (!isOpen || !imageUrl) return null;

  // Boundary clamp: image can never leave the crop frame or expose empty space
  const clampPan = (newX: number, newY: number, curZoom: number) => {
    const frame = frameRef.current;
    const img = imageRef.current;
    if (!frame || !img || !img.naturalWidth || !img.naturalHeight) {
      return { x: newX, y: newY };
    }

    const frameRect = frame.getBoundingClientRect();
    const frameW = frameRect.width;
    const frameH = frameRect.height;

    // Minimum scale required so image covers the frame completely without borders
    const scaleCover = Math.max(frameW / img.naturalWidth, frameH / img.naturalHeight);
    const effectiveScale = scaleCover * curZoom;

    const renderedW = img.naturalWidth * effectiveScale;
    const renderedH = img.naturalHeight * effectiveScale;

    // Max allowed offset from center
    const maxPanX = Math.max(0, (renderedW - frameW) / 2);
    const maxPanY = Math.max(0, (renderedH - frameH) / 2);

    const clampedX = Math.min(maxPanX, Math.max(-maxPanX, newX));
    const clampedY = Math.min(maxPanY, Math.max(-maxPanY, newY));

    return { x: clampedX, y: clampedY };
  };

  const handleMouseDown = (e: React.MouseEvent) => {
    e.preventDefault();
    setIsDragging(true);
    setDragStart({ x: e.clientX - pan.x, y: e.clientY - pan.y });
  };

  const handleMouseMove = (e: React.MouseEvent) => {
    if (!isDragging) return;
    const rawX = e.clientX - dragStart.x;
    const rawY = e.clientY - dragStart.y;
    const clamped = clampPan(rawX, rawY, zoom);
    setPan(clamped);
  };

  const handleMouseUp = () => {
    setIsDragging(false);
  };

  const handleTouchStart = (e: React.TouchEvent) => {
    if (e.touches.length === 1) {
      setIsDragging(true);
      setDragStart({
        x: e.touches[0].clientX - pan.x,
        y: e.touches[0].clientY - pan.y,
      });
    }
  };

  const handleTouchMove = (e: React.TouchEvent) => {
    if (!isDragging || e.touches.length !== 1) return;
    const rawX = e.touches[0].clientX - dragStart.x;
    const rawY = e.touches[0].clientY - dragStart.y;
    const clamped = clampPan(rawX, rawY, zoom);
    setPan(clamped);
  };

  const handleZoomChange = (newZoom: number) => {
    const safeZoom = Math.max(1, newZoom);
    setZoom(safeZoom);
    setPan((prev) => clampPan(prev.x, prev.y, safeZoom));
  };

  const handleReset = () => {
    setZoom(1);
    setPan({ x: 0, y: 0 });
  };

  const handleSave = () => {
    // Calculate CSS object-position percentage based on pan offset
    const frame = frameRef.current;
    const img = imageRef.current;
    let posStr = '50% 50%';

    if (frame && img && img.naturalWidth && img.naturalHeight) {
      const frameRect = frame.getBoundingClientRect();
      const scaleCover = Math.max(frameRect.width / img.naturalWidth, frameRect.height / img.naturalHeight);
      const effectiveScale = scaleCover * zoom;
      const renderedW = img.naturalWidth * effectiveScale;
      const renderedH = img.naturalHeight * effectiveScale;

      const maxPanX = Math.max(1, (renderedW - frameRect.width) / 2);
      const maxPanY = Math.max(1, (renderedH - frameRect.height) / 2);

      // Percentage from 0% (left/top) to 100% (right/bottom)
      const percentX = Math.round(50 - (pan.x / maxPanX) * 50);
      const percentY = Math.round(50 - (pan.y / maxPanY) * 50);

      posStr = `${Math.min(100, Math.max(0, percentX))}% ${Math.min(100, Math.max(0, percentY))}%`;
    }

    onCropComplete(imageUrl, caption, credit, {
      position: posStr,
      zoom,
      offsetX: pan.x,
      offsetY: pan.y,
    });
    onClose();
  };

  const ratio = getRatioValue(aspect);

  return (
    <div className="fixed inset-0 z-[100] flex items-center justify-center p-2 sm:p-4 bg-black/80 backdrop-blur-xs overflow-y-auto">
      <div className="bg-white rounded-3xl max-w-xl w-full overflow-hidden shadow-2xl flex flex-col max-h-[95vh]">
        {/* Header Modal */}
        <div className="px-5 py-3 border-b border-zinc-200 flex items-center justify-between bg-zinc-50 shrink-0">
          <div className="flex items-center gap-2.5">
            <div className="w-8 h-8 rounded-xl bg-red-50 text-red-600 flex items-center justify-center font-bold">
              <Crop className="w-4 h-4" />
            </div>
            <div>
              <h3 className="text-sm font-extrabold text-zinc-900 leading-tight">Pengaturan Posisi & Crop Foto Cover</h3>
              <p className="text-[11px] text-zinc-500 font-medium">Foto asli tetap full di database, posisi terpotong rapi di cover</p>
            </div>
          </div>
          <button
            type="button"
            onClick={onClose}
            className="p-1.5 rounded-xl text-zinc-400 hover:text-zinc-700 hover:bg-zinc-200 transition cursor-pointer"
          >
            <X className="w-4 h-4" />
          </button>
        </div>

        {/* Aspect Ratio Selector Pills */}
        <div className="px-4 py-2 bg-zinc-100 border-b border-zinc-200 flex flex-wrap items-center justify-center gap-2 shrink-0">
          <span className="text-[10px] font-extrabold text-zinc-500 uppercase tracking-wider mr-1">Rasio Frame:</span>
          {(['16:9', '5:4', '1:1', '9:16'] as AspectRatioType[]).map((r) => (
            <button
              key={r}
              type="button"
              onClick={() => {
                setAspect(r);
                handleReset();
              }}
              className={`px-3 py-1 rounded-xl text-xs font-bold transition flex items-center gap-1 cursor-pointer ${
                aspect === r
                  ? 'bg-red-600 text-white shadow-xs ring-2 ring-red-300'
                  : 'bg-white text-zinc-700 hover:bg-zinc-200 border border-zinc-200'
              }`}
            >
              <span>{r}</span>
              {r === '16:9' && <span className="text-[10px] opacity-80">(Standar Web)</span>}
            </button>
          ))}
        </div>

        {/* Interactive Viewport Area */}
        <div
          ref={containerRef}
          className="relative bg-zinc-950 h-[260px] sm:h-[300px] shrink-0 overflow-hidden select-none flex items-center justify-center p-4"
        >
          {/* Active Frame with Overflow Hidden to guarantee proper boundary */}
          <div
            ref={frameRef}
            onMouseDown={handleMouseDown}
            onMouseMove={handleMouseMove}
            onMouseUp={handleMouseUp}
            onMouseLeave={handleMouseUp}
            onTouchStart={handleTouchStart}
            onTouchMove={handleTouchMove}
            onTouchEnd={handleMouseUp}
            style={{
              aspectRatio: `${ratio}`,
              maxHeight: '100%',
              maxWidth: '100%',
            }}
            className="relative w-full h-full rounded-2xl overflow-hidden border-2 border-white/80 shadow-[0_0_0_9999px_rgba(0,0,0,0.7)] cursor-grab active:cursor-grabbing flex items-center justify-center select-none"
          >
            {/* The Image inside frame */}
            <img
              ref={imageRef}
              src={imageUrl}
              alt="Crop"
              onLoad={() => {
                setImgLoaded(true);
                setPan((prev) => clampPan(prev.x, prev.y, zoom));
              }}
              crossOrigin="anonymous"
              style={{
                transform: `translate(${pan.x}px, ${pan.y}px) scale(${zoom})`,
                minWidth: '100%',
                minHeight: '100%',
                objectFit: 'cover',
                pointerEvents: 'none',
                transition: isDragging ? 'none' : 'transform 0.1s ease-out',
              }}
              className="select-none max-w-none max-h-none"
            />

            {/* Rule-of-Thirds Grid */}
            <div className="absolute inset-0 grid grid-cols-3 grid-rows-3 pointer-events-none">
              <div className="border-r border-b border-white/20"></div>
              <div className="border-r border-b border-white/20"></div>
              <div className="border-b border-white/20"></div>
              <div className="border-r border-b border-white/20"></div>
              <div className="border-r border-b border-white/20"></div>
              <div className="border-b border-white/20"></div>
              <div className="border-r border-white/20"></div>
              <div className="border-r border-white/20"></div>
              <div></div>
            </div>

            {/* Corner Markers */}
            <div className="absolute top-2 left-2 w-3.5 h-3.5 border-t-2 border-l-2 border-red-500 pointer-events-none" />
            <div className="absolute top-2 right-2 w-3.5 h-3.5 border-t-2 border-r-2 border-red-500 pointer-events-none" />
            <div className="absolute bottom-2 left-2 w-3.5 h-3.5 border-b-2 border-l-2 border-red-500 pointer-events-none" />
            <div className="absolute bottom-2 right-2 w-3.5 h-3.5 border-b-2 border-r-2 border-red-500 pointer-events-none" />

            {/* Helper Drag Overlay Hint */}
            <div className="absolute bottom-2 left-1/2 -translate-x-1/2 bg-black/60 backdrop-blur-xs text-white text-[10px] font-bold px-2.5 py-1 rounded-full flex items-center gap-1.5 pointer-events-none shadow-md">
              <Move className="w-3 h-3 text-red-400" /> Geser foto untuk menentukan fokus
            </div>
          </div>
        </div>

        {/* Zoom Controls Bar */}
        <div className="px-4 py-2 bg-zinc-900 border-t border-zinc-800 flex items-center justify-between gap-3 shrink-0 text-white">
          <div className="flex items-center gap-2 flex-1">
            <ZoomOut className="w-4 h-4 text-zinc-400" />
            <input
              type="range"
              min="1"
              max="3"
              step="0.05"
              value={zoom}
              onChange={(e) => handleZoomChange(parseFloat(e.target.value))}
              className="w-full accent-red-600 cursor-pointer h-1.5"
            />
            <ZoomIn className="w-4 h-4 text-zinc-400" />
            <span className="text-xs font-mono font-bold text-zinc-300 w-12 text-right">
              {Math.round(zoom * 100)}%
            </span>
          </div>

          <button
            type="button"
            onClick={handleReset}
            className="px-2.5 py-1 rounded-lg text-xs font-bold text-zinc-300 bg-zinc-800 hover:bg-zinc-700 transition flex items-center gap-1 cursor-pointer"
            title="Reset Posisi & Zoom"
          >
            <RotateCcw className="w-3.5 h-3.5" /> Reset
          </button>
        </div>

        {/* Form Inputs: Caption & Kredit Foto */}
        <div className="p-4 bg-zinc-50 border-t border-zinc-200 grid grid-cols-1 sm:grid-cols-2 gap-3 shrink-0">
          <div className="space-y-1">
            <label className="text-[11px] font-extrabold uppercase tracking-wider text-zinc-700 flex items-center gap-1">
              <Tag className="w-3.5 h-3.5 text-red-600" /> Nama / Judul Foto (Caption)
            </label>
            <input
              type="text"
              placeholder="Contoh: Pemandangan Gunung Bromo pagi hari"
              value={caption}
              onChange={(e) => setCaption(e.target.value)}
              className="w-full bg-white border border-zinc-300 rounded-xl px-3 py-2 text-xs text-zinc-900 font-medium focus:border-red-600 focus:outline-none transition shadow-2xs"
            />
          </div>

          <div className="space-y-1">
            <label className="text-[11px] font-extrabold uppercase tracking-wider text-zinc-700 flex items-center gap-1">
              <UserCheck className="w-3.5 h-3.5 text-red-600" /> Kredit Foto (Fotografer / Sumber)
            </label>
            <input
              type="text"
              placeholder="Contoh: Foto: Antara / Tim Redaksi GNN"
              value={credit}
              onChange={(e) => setCredit(e.target.value)}
              className="w-full bg-white border border-zinc-300 rounded-xl px-3 py-2 text-xs text-zinc-900 font-medium focus:border-red-600 focus:outline-none transition shadow-2xs"
            />
          </div>
        </div>

        {/* Footer Actions */}
        <div className="px-5 py-3 bg-white border-t border-zinc-200 flex items-center justify-between gap-2 shrink-0">
          <span className="text-[11px] text-zinc-500 font-medium">
            * File asli tetap utuh 100%, posisi potong otomatis disimpan.
          </span>

          <div className="flex items-center gap-2 shrink-0">
            <button
              type="button"
              onClick={onClose}
              className="px-4 py-2 rounded-xl text-xs font-bold text-zinc-600 bg-zinc-100 hover:bg-zinc-200 transition cursor-pointer"
            >
              Batal
            </button>
            <button
              type="button"
              onClick={handleSave}
              className="px-5 py-2 rounded-xl text-xs font-extrabold text-white bg-red-600 hover:bg-red-700 shadow-md transition flex items-center gap-1.5 cursor-pointer"
            >
              <Check className="w-4 h-4" /> Terapkan Penyesuaian
            </button>
          </div>
        </div>
      </div>
    </div>
  );
};
