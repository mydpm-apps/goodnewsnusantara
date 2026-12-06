const fs = require('fs');

console.log('--- Updating ArticlesManager.tsx ---');
let content = fs.readFileSync('src/components/studio/ArticlesManager.tsx', 'utf8');

// 1. Cover preview style with objectPosition
content = content.replace(
  'className="w-full h-full object-cover"',
  'className="w-full h-full object-cover" style={{ objectPosition: editingArticle.coverPosition || "center" }}'
);

// 2. ImageCropperModal props & onCropComplete
content = content.replace(
  `          onCropComplete={(croppedUrl, captionVal, creditVal) => {
            setEditingArticle((prev) =>
              prev
                ? {
                    ...prev,
                    image: croppedUrl,
                    caption: captionVal,
                    imageCredit: creditVal,
                  }
                : null
            );
          }}`,
  `          initialPosition={editingArticle.coverPosition || '50% 50%'}
          initialZoom={editingArticle.coverZoom || 1}
          onCropComplete={(fullUrl, captionVal, creditVal, meta) => {
            setEditingArticle((prev) =>
              prev
                ? {
                    ...prev,
                    image: fullUrl,
                    caption: captionVal,
                    imageCredit: creditVal,
                    coverPosition: meta.position,
                    coverZoom: meta.zoom,
                    coverOffsetX: meta.offsetX,
                    coverOffsetY: meta.offsetY,
                  }
                : null
            );
          }}`
);

fs.writeFileSync('src/components/studio/ArticlesManager.tsx', content, 'utf8');
console.log('ArticlesManager.tsx updated');
