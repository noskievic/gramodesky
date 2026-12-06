<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';
require_login();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$fields = ['artist', 'title', 'year', 'label', 'catalog_no', 'format', 'country', 'genre', 'media_condition',
           'sleeve_condition', 'purchase_price', 'purchase_date', 'notes', 'cover_url', 'mbid'];
$conditions = ['', 'M', 'NM', 'VG+', 'VG', 'G+', 'G', 'F', 'P'];
$errors = [];

$rec = array_fill_keys($fields, '');
$tracks = [];
if ($id) {
    $st = db()->prepare('SELECT * FROM records WHERE id = ?');
    $st->execute([$id]);
    $rec = $st->fetch() ?: redirect('index.php');
    $st = db()->prepare('SELECT position, title, duration_ms, spotify_track_id FROM tracks WHERE record_id = ? ORDER BY sort_order');
    $st->execute([$id]);
    $tracks = $st->fetchAll();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($fields as $f) {
        $rec[$f] = trim((string)($_POST[$f] ?? ''));
    }
    $tracks = [];
    foreach ((array)($_POST['t_title'] ?? []) as $i => $tt) {
        $tt = trim((string)$tt);
        if ($tt === '') {
            continue;
        }
        $dur = trim((string)($_POST['t_dur'][$i] ?? ''));
        $ms = null;
        if (preg_match('/^(\d+):(\d{1,2})$/', $dur, $m)) {
            $ms = ((int)$m[1] * 60 + (int)$m[2]) * 1000;
        }
        $tracks[] = [
            'position'         => mb_substr(trim((string)($_POST['t_pos'][$i] ?? '')), 0, 10),
            'title'            => mb_substr($tt, 0, 255),
            'duration_ms'      => $ms,
            'spotify_track_id' => preg_match('/^[A-Za-z0-9]{10,40}$/', (string)($_POST['t_sp'][$i] ?? '')) ? $_POST['t_sp'][$i] : null,
        ];
    }

    if ($rec['artist'] === '') $errors[] = 'Vyplňte interpreta.';
    if ($rec['title'] === '')  $errors[] = 'Vyplňte název alba.';
    if ($rec['year'] !== '' && !preg_match('/^\d{4}$/', $rec['year'])) $errors[] = 'Rok musí mít 4 číslice.';
    if ($rec['purchase_price'] !== '' && !is_numeric(str_replace(',', '.', $rec['purchase_price']))) $errors[] = 'Cena musí být číslo.';
    if ($rec['purchase_date'] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $rec['purchase_date'])) $errors[] = 'Neplatné datum nákupu.';
    if ($rec['mbid'] !== '' && !preg_match('/^[0-9a-f-]{36}$/i', $rec['mbid'])) $rec['mbid'] = '';
    if ($rec['cover_url'] !== '' && !preg_match('#^https?://#i', $rec['cover_url'])) $errors[] = 'Adresa obálky musí začínat http(s)://.';

    if (!$errors) {
        $val = fn($k) => $rec[$k] === '' ? null : $rec[$k];
        $params = [
            $rec['artist'], $rec['title'], $val('year'), $val('label'), $val('catalog_no'), $val('format'), $val('country'),
            $val('genre'), $val('media_condition'), $val('sleeve_condition'),
            $rec['purchase_price'] === '' ? null : str_replace(',', '.', $rec['purchase_price']),
            $val('purchase_date'), $val('notes'), $val('cover_url'), $val('mbid'),
        ];
        $pdo = db();
        $pdo->beginTransaction();
        if ($id) {
            $pdo->prepare('UPDATE records SET artist=?, title=?, year=?, label=?, catalog_no=?, format=?, country=?, genre=?,
                media_condition=?, sleeve_condition=?, purchase_price=?, purchase_date=?, notes=?, cover_url=?, mbid=? WHERE id=?')
                ->execute([...$params, $id]);
            $pdo->prepare('DELETE FROM tracks WHERE record_id = ?')->execute([$id]);
        } else {
            $pdo->prepare('INSERT INTO records (artist, title, year, label, catalog_no, format, country, genre,
                media_condition, sleeve_condition, purchase_price, purchase_date, notes, cover_url, mbid)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($params);
            $id = (int)$pdo->lastInsertId();
        }
        $ins = $pdo->prepare('INSERT INTO tracks (record_id, sort_order, position, title, duration_ms, spotify_track_id) VALUES (?,?,?,?,?,?)');
        foreach ($tracks as $i => $t) {
            $ins->execute([$id, $i + 1, $t['position'] ?: null, $t['title'], $t['duration_ms'], $t['spotify_track_id']]);
        }
        $pdo->commit();
        flash('Uloženo.');
        redirect('record.php?id=' . $id);
    }
}

page_head($id ? 'Upravit desku' : 'Nová deska');
?>
<h1><?= $id ? 'Upravit desku' : 'Nová deska' ?></h1>
<?php foreach ($errors as $e): ?><p class="err"><?= h($e) ?></p><?php endforeach; ?>

<section class="card" id="lookup">
  <h2>Najít podrobnosti</h2>
  <p class="muted">Zadejte interpreta a/nebo název níže a vyberte vydání z databáze MusicBrainz – vyplní se údaje, obálka i seznam skladeb.</p>
  <button type="button" class="btn" id="btn-lookup">Hledat podle interpreta a názvu</button>
  <div id="lookup-results" class="results"></div>
</section>

<form method="post" class="card form" id="rec-form">
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= $id ?>">
  <input type="hidden" name="mbid" value="<?= h($rec['mbid']) ?>">
  <div class="cols">
    <label>Interpret * <input name="artist" value="<?= h($rec['artist']) ?>" required></label>
    <label>Název alba * <input name="title" value="<?= h($rec['title']) ?>" required></label>
    <label>Rok <input name="year" value="<?= h((string)$rec['year']) ?>" inputmode="numeric" maxlength="4"></label>
    <label>Vydavatel <input name="label" value="<?= h($rec['label']) ?>"></label>
    <label>Katalogové číslo <input name="catalog_no" value="<?= h($rec['catalog_no']) ?>"></label>
    <label>Formát <input name="format" value="<?= h($rec['format']) ?>" list="formats" placeholder="LP, 2×LP, 7&quot;, 12&quot;…"></label>
    <label>Země vydání <input name="country" value="<?= h($rec['country']) ?>"></label>
    <label>Žánr <input name="genre" value="<?= h($rec['genre']) ?>"></label>
    <label>Stav média
      <select name="media_condition"><?php foreach ($conditions as $c): ?><option <?= $rec['media_condition'] === $c ? 'selected' : '' ?>><?= h($c) ?></option><?php endforeach; ?></select>
    </label>
    <label>Stav obalu
      <select name="sleeve_condition"><?php foreach ($conditions as $c): ?><option <?= $rec['sleeve_condition'] === $c ? 'selected' : '' ?>><?= h($c) ?></option><?php endforeach; ?></select>
    </label>
    <label>Pořizovací cena <input name="purchase_price" value="<?= h((string)$rec['purchase_price']) ?>" inputmode="decimal"></label>
    <label>Datum nákupu <input type="date" name="purchase_date" value="<?= h((string)$rec['purchase_date']) ?>"></label>
  </div>
  <datalist id="formats"><option>LP</option><option>2×LP</option><option>EP</option><option>Single 7"</option><option>Maxi 12"</option><option>Box set</option></datalist>

  <label>URL obálky <input name="cover_url" value="<?= h($rec['cover_url']) ?>" placeholder="https://…"></label>
  <label>Poznámky <textarea name="notes" rows="3"><?= h($rec['notes']) ?></textarea></label>

  <h2>Skladby</h2>
  <table class="tracks" id="tracks-edit">
    <thead><tr><th>Poz.</th><th>Název</th><th>Délka</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($tracks as $t): ?>
      <tr>
        <td><input name="t_pos[]" value="<?= h($t['position']) ?>" size="4"></td>
        <td><input name="t_title[]" value="<?= h($t['title']) ?>"><input type="hidden" name="t_sp[]" value="<?= h((string)$t['spotify_track_id']) ?>"></td>
        <td><input name="t_dur[]" value="<?= h(fmt_duration($t['duration_ms'] ? (int)$t['duration_ms'] : null)) ?>" size="5" placeholder="m:ss"></td>
        <td><button type="button" class="link rm" title="Odebrat">✕</button></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <button type="button" class="btn ghost" id="add-track">+ Přidat skladbu</button>

  <div class="actions">
    <button class="btn">Uložit</button>
    <a class="btn ghost" href="<?= $id ? 'record.php?id=' . $id : 'index.php' ?>">Zrušit</a>
  </div>
</form>

<script src="assets/edit.js"></script>
<?php page_foot();
