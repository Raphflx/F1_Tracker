// Zoom sur le plan du circuit (page détail GP)
// Le plan est dans un <button class="circuit-zoom"> : utilisable au clavier comme à la souris.
// La fenêtre est un <dialog> natif ouvert par showModal() : le navigateur y garde le focus
// (Tab ne peut pas atteindre la page derrière), la ferme avec Échap et rend la page inerte.
document.addEventListener('DOMContentLoaded', function () {
  const trigger = document.querySelector('.circuit-zoom');
  const img = trigger ? trigger.querySelector('img') : null;
  if (!trigger || !img || typeof HTMLDialogElement === 'undefined') return;

  const dialog = document.createElement('dialog');
  dialog.className = 'image-modal';
  dialog.setAttribute('aria-label', img.alt);
  dialog.innerHTML = `
    <div class="image-modal-content">
      <button class="image-modal-close" type="button" aria-label="Fermer le plan">
        <svg class="icon" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M4 4l8 8M12 4l-8 8"/></svg>
      </button>
      <img src="" alt="">
    </div>
  `;
  document.body.appendChild(dialog);

  const modalImg = dialog.querySelector('img');
  const closeBtn = dialog.querySelector('.image-modal-close');

  trigger.addEventListener('click', () => {
    modalImg.src = img.src;
    modalImg.alt = img.alt;
    dialog.showModal();
    closeBtn.focus();
  });

  closeBtn.addEventListener('click', () => dialog.close());

  // Clic sur le fond assombri (hors du contenu) : le clic vise le <dialog> lui-même
  dialog.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });

  // Fermeture (bouton, fond ou Échap) : le focus revient sur le plan
  dialog.addEventListener('close', () => trigger.focus());
});
