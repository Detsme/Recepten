// Ask before destructive actions (buttons with data-zeker="question").
document.addEventListener('click', (e) => {
  const knop = e.target.closest('[data-zeker]');
  if (knop && !confirm(knop.dataset.zeker)) e.preventDefault();
});
