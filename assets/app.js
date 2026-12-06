// Společné chování (bez inline skriptů – kvůli Content-Security-Policy)
document.addEventListener('error', (e) => {            // nenačtená obálka -> zobrazí se zástupná ikona
  if (e.target instanceof HTMLImageElement) e.target.remove();
}, true);

document.addEventListener('DOMContentLoaded', () => {  // obrázky, které selhaly před spuštěním skriptu
  document.querySelectorAll('img').forEach((i) => { if (i.complete && i.naturalWidth === 0) i.remove(); });
});

document.addEventListener('change', (e) => {
  if (e.target.matches('select[data-autosubmit]')) e.target.form.submit();
});

document.addEventListener('submit', (e) => {
  const msg = e.target.dataset && e.target.dataset.confirm;
  if (msg && !confirm(msg)) e.preventDefault();
});
