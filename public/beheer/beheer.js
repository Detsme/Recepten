// Ask before destructive actions (buttons with data-zeker="question").
document.addEventListener('click', (e) => {
  const knop = e.target.closest('[data-zeker]');
  if (knop && !confirm(knop.dataset.zeker)) e.preventDefault();
});

// Search box above a list: data-filter="selector of the items".
document.addEventListener('input', (e) => {
  const veld = e.target.closest('[data-filter]');
  if (!veld) return;
  const zoek = veld.value.trim().toLowerCase();
  document.querySelectorAll(veld.dataset.filter).forEach((el) => {
    el.hidden = !el.textContent.toLowerCase().includes(zoek);
  });
});
