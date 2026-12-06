<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require_login();

$q      = trim((string)($_GET['q'] ?? ''));
$sorts  = ['artist' => 'artist, year, title', 'title' => 'title', 'year' => 'year, artist', 'added' => 'created_at DESC'];
$sort   = isset($sorts[$_GET['sort'] ?? '']) ? $_GET['sort'] : 'artist';
$page   = max(1, (int)($_GET['p'] ?? 1));
$per    = 48;

// zobrazení (mřížka/seznam) si pamatujeme v cookie
$view = $_GET['view'] ?? $_COOKIE['gview'] ?? 'grid';
$view = $view === 'list' ? 'list' : 'grid';
if (isset($_GET['view'])) {
    setcookie('gview', $view, ['expires' => time() + 86400 * 365, 'path' => '/', 'samesite' => 'Lax', 'httponly' => true, 'secure' => is_https()]);
}

[$where, $args] = record_filter($q);

$st = db()->prepare("SELECT COUNT(*) FROM records $where");
$st->execute($args);
$total = (int)$st->fetchColumn();

$st = db()->prepare("SELECT id, artist, title, year, format, label, genre, cover_url, spotify_album_id FROM records $where ORDER BY {$sorts[$sort]} LIMIT $per OFFSET " . (($page - 1) * $per));
$st->execute($args);
$rows = $st->fetchAll();
$pages = max(1, (int)ceil($total / $per));
$qs = fn(array $o = []) => h(http_build_query(array_merge(['q' => $q, 'sort' => $sort, 'view' => $view], $o)));

page_head('Sbírka');
?>
<form class="toolbar" method="get">
  <input type="hidden" name="view" value="<?= h($view) ?>">
  <input type="search" name="q" value="<?= h($q) ?>" placeholder="Hledat interpreta, album, vydavatele, žánr…">
  <select name="sort" data-autosubmit>
    <option value="artist" <?= $sort === 'artist' ? 'selected' : '' ?>>Podle interpreta</option>
    <option value="title"  <?= $sort === 'title'  ? 'selected' : '' ?>>Podle názvu</option>
    <option value="year"   <?= $sort === 'year'   ? 'selected' : '' ?>>Podle roku</option>
    <option value="added"  <?= $sort === 'added'  ? 'selected' : '' ?>>Naposledy přidané</option>
  </select>
  <button class="btn">Hledat</button>
  <span class="seg" role="group" aria-label="Zobrazení">
    <a class="<?= $view === 'grid' ? 'on' : '' ?>" href="?<?= $qs(['view' => 'grid']) ?>" title="Mřížka">▦ Mřížka</a>
    <a class="<?= $view === 'list' ? 'on' : '' ?>" href="?<?= $qs(['view' => 'list']) ?>" title="Seznam">☰ Seznam</a>
  </span>
  <a class="btn ghost" href="export.php?<?= h(http_build_query(['q' => $q])) ?>" title="Stáhnout CSV<?= $q !== '' ? ' (jen nalezené)' : '' ?>">⭳ CSV</a>
  <span class="muted"><?= $total ?> desek</span>
</form>

<?php if (!$rows): ?>
  <p class="muted">Nic nenalezeno. <a href="edit.php">Přidat první desku</a>.</p>
<?php elseif ($view === 'list'): ?>
<div class="list">
  <?php foreach ($rows as $r): ?>
  <a class="row" href="record.php?id=<?= (int)$r['id'] ?>">
    <span class="cover thumb">
      <?php if ($r['cover_url']): ?><img src="<?= h($r['cover_url']) ?>" loading="lazy" alt=""><?php endif; ?>
      <span class="ph">♫</span>
    </span>
    <span class="main">
      <strong><?= h($r['title']) ?></strong>
      <span><?= h($r['artist']) ?></span>
    </span>
    <span class="meta"><?= h(implode(' · ', array_filter([$r['year'], $r['format'], $r['label']]))) ?></span>
    <?php if ($r['spotify_album_id']): ?><span class="spdot" title="Lze přehrát na Spotify">▶</span><?php endif; ?>
  </a>
  <?php endforeach; ?>
</div>
<?php else: ?>
<div class="grid">
  <?php foreach ($rows as $r): ?>
  <a class="tile" href="record.php?id=<?= (int)$r['id'] ?>">
    <div class="cover">
      <?php if ($r['cover_url']): ?>
        <img src="<?= h($r['cover_url']) ?>" loading="lazy" alt="">
      <?php endif; ?>
      <span class="ph">♫</span>
      <?php if ($r['spotify_album_id']): ?><span class="sp" title="Lze přehrát na Spotify">▶</span><?php endif; ?>
    </div>
    <strong><?= h($r['title']) ?></strong>
    <span><?= h($r['artist']) ?></span>
    <small><?= h(trim(($r['year'] ?: '') . ' ' . ($r['format'] ? '· ' . $r['format'] : ''), ' ·')) ?></small>
  </a>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($pages > 1): ?>
<nav class="pager">
  <?php for ($i = 1; $i <= $pages; $i++): ?>
    <a class="<?= $i === $page ? 'cur' : '' ?>" href="?<?= $qs(['p' => $i]) ?>"><?= $i ?></a>
  <?php endfor; ?>
</nav>
<?php endif;
page_foot();
