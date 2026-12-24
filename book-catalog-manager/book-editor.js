/* WordPress media library integration for Book Catalog Manager. */
(() => {
  'use strict';
  const choose = document.getElementById('hg-bcm-cover-select');
  const remove = document.getElementById('hg-bcm-cover-remove');
  const field = document.getElementById('hg-bcm-cover-id');
  const preview = document.getElementById('hg-bcm-cover-preview');
  const message = document.getElementById('hg-bcm-cover-message');
  if (!field || !preview) return;
  if (remove) remove.addEventListener('click',() => {
    field.value='0';
    preview.replaceChildren();
    if(message) message.textContent='Cover image removed. Save the book to keep this change.';
  });
  if (!choose || !window.wp || !window.wp.media) return;
  let frame;
  choose.addEventListener('click',() => {
    if (!frame) {
      frame=window.wp.media({title:'Choose a book cover',button:{text:'Use as cover'},library:{type:'image'},multiple:false});
      frame.on('select',() => {
        const selected=frame.state().get('selection').first();
        if (!selected) return;
        const attachment=selected.toJSON();
        if (attachment.type!=='image' || !Number.isInteger(Number(attachment.id)) || Number(attachment.id)<1) return;
        field.value=String(attachment.id);
        preview.replaceChildren();
        const url=attachment.sizes?.medium?.url || attachment.url;
        try {
          const parsed=new URL(url, window.location.href);
          if (parsed.protocol==='https:' || parsed.protocol==='http:') {
            const img=document.createElement('img');
            img.src=parsed.href; img.alt='Selected book cover'; img.style.maxWidth='180px'; img.style.height='auto';
            preview.appendChild(img);
          }
        } catch (_) {}
        if(message) message.textContent='Cover image selected. Save the book to keep this change.';
      });
    }
    frame.open();
  });
})();
