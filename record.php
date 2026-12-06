<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/lookup.php';
require __DIR__ . '/inc/layout.php';
require_login();

$id = (int)($_GET['id'] ?? 0);
$st = db()->prepare('SELECT * FROM records WHERE id = ?');
$st->execute([$id]);
$r = $st->fetch();
if (!$r) {
    http_response_code(404);
    page_head('Nenalezeno');
    echo '<p>Deska neexistuje. <a href="index.php">Zpět do sbírky</a></p>';
    page_foot();
    exit;
}
$st = db()->prepare('SELECT * FROM tracks WHERE record_id = ? ORDER BY sort_order');
$st->execute([$id]);
$tracks = $st->fetchAll();
$hasPlayable = (bool)array_filter($tracks, fn($t) => $t['spotify_track_id']);

$info = array_filter([
    'Rok'              => $r['year'],
    'Vydavatel'        => $r['label'],
    'Kat. číslo'       => $r['catalog_no'],
    'Formát'           => $r['format'],
    'Země'             => $r['country'],
    'Žánr'             => $r['genre'],
    'Stav média'       => $r['media_condition'],
    'Stav obalu'       => $r['sleeve_condition'],
    'Cena'             => $r['purchase_price'] !== null ? number_format((float)$r['purchase_price'], 2, ',', ' ') . ' Kč' : null,
    'Datum nákupu'     => $r['purchase_date'] ? date('j. n. Y', strtotime($r['purchase_date'])) : null,
]);

page_head($r['artist'] . ' – ' . $r['title']);
?>
<div class="detail">
  <div class="left">
    <div class="cover big">
      <?php if ($r['cover_url']): ?><img src="<?= h($r['cover_url']) ?>" alt=""><?php endif; ?>
      <span class="ph">♫</span>
    </div>
    <div class="actions">
      <a class="btn" href="edit.php?id=<?= $id ?>">Upravit</a>
      <form method="post" action="delete.php" data-confirm="Opravdu smazat tuto desku?" class="inline">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $id ?>">
        <button class="btn danger">Smazat</button>
      </form>
    </div>
  </div>

  <div class="right">
    <h1><?= h($r['title']) ?></h1>
    <h2 class="artist"><?= h($r['artist']) ?></h2>
    <dl class="info">
      <?php foreach ($info as $k => $v): ?><dt><?= h($k) ?></dt><dd><?= h((string)$v) ?></dd><?php endforeach; ?>
    </dl>
    <?php if ($r['notes']): ?><p class="notes"><?= nl2br(h($r['notes'])) ?></p><?php endif; ?>
    <?php if ($r['mbid']): ?><p class="muted"><a href="https://musicbrainz.org/release/<?= h($r['mbid']) ?>" target="_blank" rel="noopener">Vydání na MusicBrainz ↗</a></p><?php endif; ?>
  </div>
</div>

<section class="card">
  <div class="row-between">
    <h2>Skladby</h2>
    <span class="muted" id="sp-state">
      <?php if ($r['spotify_album_id']): ?>
        Propojeno se Spotify · <a href="https://open.spotify.com/album/<?= h($r['spotify_album_id']) ?>" target="_blank" rel="noopener">otevřít album ↗</a>
        · <button class="link" id="sp-unlink">odpojit</button>
      <?php endif; ?>
    </span>
  </div>

  <?php if ($hasPlayable): ?>
  <div id="player-wrap" class="player-wrap">
    <div id="player"></div>
    <p class="muted small">Přehrávač Spotify hraje celé skladby, pokud jste v tomto prohlížeči přihlášeni na open.spotify.com (Premium = bez omezení, Free = Spotify pravidla). Jinak se přehraje 30s ukázka.</p>
  </div>
  <?php endif; ?>

  <?php if ($tracks): ?>
  <table class="tracks view">
    <tbody>
    <?php foreach ($tracks as $t): ?>
      <tr data-track="<?= h((string)$t['spotify_track_id']) ?>" class="<?= $t['spotify_track_id'] ? 'playable' : '' ?>">
        <td class="play"><?= $t['spotify_track_id'] ? '<button class="playbtn" title="Přehrát">▶</button>' : '' ?></td>
        <td class="pos"><?= h((string)$t['position']) ?></td>
        <td><?= h($t['title']) ?></td>
        <td class="dur"><?= h(fmt_duration($t['duration_ms'] ? (int)$t['duration_ms'] : null)) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php else: ?>
    <p class="muted">Seznam skladeb zatím není vyplněn.</p>
  <?php endif; ?>

  <?php if (spotify_configured()): ?>
  <div class="sp-link">
    <button class="btn ghost" id="sp-find"><?= $r['spotify_album_id'] ? 'Změnit album na Spotify' : 'Propojit se Spotify (přehrávání)' ?></button>
    <div id="sp-results" class="results"></div>
  </div>
  <?php else: ?>
    <p class="muted small">Pro přehrávání vyplňte v config.php Spotify client_id a client_secret.</p>
  <?php endif; ?>
</section>

<script type="application/json" id="rec-data"><?= json_encode([
      'id' => $id, 'artist' => $r['artist'], 'title' => $r['title'], 'csrf' => csrf_token(),
      'first' => (function () use ($tracks) { foreach ($tracks as $t) { if ($t['spotify_track_id']) return $t['spotify_track_id']; } return null; })(),
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="assets/record.js"></script>
<?php if ($hasPlayable): ?><script src="https://open.spotify.com/embed/iframe-api/v1" async></script><?php endif; ?>
<?php page_foot();
