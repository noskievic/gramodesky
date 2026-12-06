(() => {
  const form = document.getElementById('rec-form');
  const csrf = form.querySelector('[name=csrf]').value;
  const out = document.getElementById('lookup-results');
  const tbody = document.querySelector('#tracks-edit tbody');
  const el = (html) => { const t = document.createElement('template'); t.innerHTML = html.trim(); return t.content.firstChild; };
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const fmtMs = (ms) => ms ? Math.floor(ms / 60000) + ':' + String(Math.round(ms / 1000) % 60).padStart(2, '0') : '';

  function addTrack(t = {}) {
    tbody.appendChild(el(`<tr>
      <td><input name="t_pos[]" value="${esc(t.position)}" size="4"></td>
      <td><input name="t_title[]" value="${esc(t.title)}"><input type="hidden" name="t_sp[]" value=""></td>
      <td><input name="t_dur[]" value="${esc(fmtMs(t.duration_ms))}" size="5" placeholder="m:ss"></td>
      <td><button type="button" class="link rm" title="Odebrat">✕</button></td></tr>`));
  }
  document.getElementById('add-track').onclick = () => addTrack();
  tbody.addEventListener('click', e => { if (e.target.classList.contains('rm')) e.target.closest('tr').remove(); });

  async function api(params) {
    const r = await fetch('api.php?' + new URLSearchParams(params), { headers: { 'X-CSRF': csrf } });
    const d = await r.json();
    if (!r.ok) throw new Error(d.error || 'Chyba ' + r.status);
    return d;
  }

  document.getElementById('btn-lookup').onclick = async () => {
    const artist = form.artist.value.trim(), title = form.title.value.trim();
    if (!artist && !title) { out.textContent = 'Vyplňte alespoň interpreta nebo název alba.'; return; }
    out.textContent = 'Hledám…';
    try {
      const list = await api({ action: 'mb_search', artist, title });
      if (!list.length) { out.textContent = 'Nic nenalezeno.'; return; }
      out.innerHTML = '';
      for (const r of list) {
        const item = el(`<button type="button" class="result">
          <img src="${esc(r.cover)}" alt="" loading="lazy">
          <span><strong>${esc(r.title)}</strong><br>${esc(r.artist)}<br>
          <small>${esc([r.date, r.format, r.country, r.label].filter(Boolean).join(' · '))}</small></span></button>`);
        item.onclick = () => pick(r.mbid);
        out.appendChild(item);
      }
    } catch (e) { out.textContent = e.message; }
  };

  async function pick(mbid) {
    out.textContent = 'Načítám podrobnosti…';
    try {
      const d = await api({ action: 'mb_release', mbid });
      const set = (n, v) => { if (v !== null && v !== undefined && v !== '' ) form[n].value = v; };
      ['artist', 'title', 'year', 'label', 'catalog_no', 'country', 'genre', 'format', 'cover_url', 'mbid'].forEach(k => set(k, d[k]));
      if (d.tracks.length && (!tbody.children.length || confirm('Nahradit stávající seznam skladeb?'))) {
        tbody.innerHTML = '';
        d.tracks.forEach(addTrack);
      }
      out.innerHTML = '<span class="ok">Údaje doplněny – zkontrolujte je a uložte.</span>';
    } catch (e) { out.textContent = e.message; }
  }
})();
