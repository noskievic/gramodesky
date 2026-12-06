(() => {
  const REC = JSON.parse(document.getElementById('rec-data').textContent);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const rows = [...document.querySelectorAll('tr.playable')];
  const host = document.getElementById('player');
  let controller = null, fallback = null, pending = null, current = null, wantPlay = false, hintTimer = null;

  const hint = document.createElement('p');
  hint.className = 'muted small';
  if (host) host.after(hint);
  const say = (msg) => { hint.textContent = msg || ''; };
  const embedUrl = (id) => 'https://open.spotify.com/embed/track/' + id;

  function mark(id) {
    current = id;
    rows.forEach(r => r.classList.toggle('now', r.dataset.track === id));
  }

  function next() {
    const i = rows.findIndex(r => r.dataset.track === current);
    if (rows[i + 1]) play(rows[i + 1].dataset.track);
  }

  function play(id) {
    mark(id);
    if (fallback) {                       // záložní přehrávač: skladbu načteme, spustí ji uživatel
      fallback.src = embedUrl(id);
      say('Skladba je načtená – stiskněte ▶ v přehrávači.');
      return;
    }
    if (!controller) { pending = id; say('Načítám přehrávač Spotify…'); return; }
    wantPlay = true;
    controller.loadUri('spotify:track:' + id);
    controller.play();                    // Spotify to ignoruje, dokud se skladba nenačte; zopakuje se v události "ready"
    clearTimeout(hintTimer);
    hintTimer = setTimeout(() => say('Pokud skladba nehraje, stiskněte ▶ přímo v přehrávači (prohlížeč zablokoval automatické spuštění).'), 2500);
  }

  // Záloha: obyčejný vložený přehrávač bez API (kdyby se skript nenačetl – blokovač, CSP, výpadek)
  function makeFallback() {
    if (controller || fallback || !host || !REC.first) return;
    fallback = document.createElement('iframe');
    fallback.src = embedUrl(pending || REC.first);
    fallback.width = '100%';
    fallback.height = '152';
    fallback.style.border = '0';
    fallback.allow = 'autoplay; clipboard-write; encrypted-media; fullscreen; picture-in-picture';
    host.replaceChildren(fallback);
    say(pending ? 'Skladba je načtená – stiskněte ▶ v přehrávači.' : '');
  }
  const apiScript = document.querySelector('script[src*="iframe-api"]');
  if (apiScript) apiScript.addEventListener('error', makeFallback);
  setTimeout(makeFallback, 6000);

  // Oficiální Spotify iFrame API (volá se po načtení skriptu)
  window.onSpotifyIframeApiReady = (IFrameAPI) => {
    if (!host || !REC.first || fallback) return;
    IFrameAPI.createController(host, { uri: 'spotify:track:' + (pending || REC.first), width: '100%', height: 152 }, (c) => {
      controller = c;
      c.addListener('ready', () => { if (wantPlay) c.play(); });
      c.addListener('playback_update', (e) => {
        const d = e.data;
        if (!d) return;
        if (!d.isPaused) {                // hraje -> vše v pořádku
          wantPlay = false;
          clearTimeout(hintTimer);
          say('');
        } else if (d.duration && d.position >= d.duration - 500 && current) {
          next();                         // dohráno -> další skladba na desce
        }
      });
      if (pending) { const id = pending; pending = null; play(id); }
    });
  };

  rows.forEach(r => r.querySelector('.playbtn').addEventListener('click', () => play(r.dataset.track)));

  /* ---------------------- propojení se Spotify ---------------------- */
  const find = document.getElementById('sp-find');
  const out = document.getElementById('sp-results');
  const el = (html) => { const t = document.createElement('template'); t.innerHTML = html.trim(); return t.content.firstChild; };

  if (find) find.onclick = async () => {
    out.textContent = 'Hledám na Spotify…';
    try {
      const r = await fetch('api.php?' + new URLSearchParams({ action: 'sp_search', artist: REC.artist, title: REC.title }));
      const list = await r.json();
      if (!r.ok) throw new Error(list.error);
      if (!list.length) { out.textContent = 'Na Spotify nic nenalezeno.'; return; }
      out.innerHTML = '';
      list.forEach(a => {
        const b = el(`<button type="button" class="result">
          <img src="${esc(a.cover)}" alt="" loading="lazy">
          <span><strong>${esc(a.title)}</strong><br>${esc(a.artist)}<br><small>${esc(a.year || '')} · ${esc(a.tracks || '?')} skladeb</small></span></button>`);
        b.onclick = () => link(a.id);
        out.appendChild(b);
      });
    } catch (e) { out.textContent = e.message; }
  };

  async function post(data) {
    const body = new URLSearchParams({ ...data, record_id: REC.id, csrf: REC.csrf });
    const r = await fetch('api.php', { method: 'POST', body });
    const d = await r.json();
    if (!r.ok) throw new Error(d.error || 'Chyba');
    return d;
  }

  async function link(albumId) {
    out.textContent = 'Propojuji skladby…';
    try {
      const d = await post({ action: 'sp_link', album_id: albumId });
      out.textContent = `Hotovo: přiřazeno ${d.matched} z ${d.own_total || d.spotify_total} skladeb.`;
      setTimeout(() => location.reload(), 900);
    } catch (e) { out.textContent = e.message; }
  }

  const unlink = document.getElementById('sp-unlink');
  if (unlink) unlink.onclick = async () => {
    if (!confirm('Odpojit desku od Spotify?')) return;
    await post({ action: 'sp_unlink' });
    location.reload();
  };
})();
