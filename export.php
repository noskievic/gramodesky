<?php
declare(strict_types=1);
// Export sbírky do CSV (UTF-8 s BOM, oddělovač „;“ – otevře se správně v českém Excelu).
require __DIR__ . '/inc/bootstrap.php';
require_login();

[$where, $args] = record_filter(trim((string)($_GET['q'] ?? '')));

$st = db()->prepare("SELECT r.*, (SELECT GROUP_CONCAT(CONCAT_WS(' ', t.position, t.title) ORDER BY t.sort_order SEPARATOR ' | ')
                                  FROM tracks t WHERE t.record_id = r.id) AS track_list
                     FROM records r $where ORDER BY artist, year, title");
$st->execute($args);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="gramodesky-' . date('Y-m-d') . '.csv"');

// ochrana proti vzorcům v tabulkovém procesoru (=, +, -, @ na začátku buňky)
$safe = static function ($v): string {
    $v = (string)($v ?? '');
    return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
};

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF");
fputcsv($out, ['Interpret', 'Album', 'Rok', 'Vydavatel', 'Kat. číslo', 'Formát', 'Země', 'Žánr', 'Stav média',
               'Stav obalu', 'Cena', 'Datum nákupu', 'Poznámky', 'Skladby', 'MusicBrainz', 'Spotify'], ';', '"', '');
while ($r = $st->fetch()) {
    fputcsv($out, array_map($safe, [
        $r['artist'], $r['title'], $r['year'], $r['label'], $r['catalog_no'], $r['format'], $r['country'], $r['genre'],
        $r['media_condition'], $r['sleeve_condition'],
        $r['purchase_price'] !== null ? str_replace('.', ',', $r['purchase_price']) : '',
        $r['purchase_date'], $r['notes'], $r['track_list'],
        $r['mbid'] ? 'https://musicbrainz.org/release/' . $r['mbid'] : '',
        $r['spotify_album_id'] ? 'https://open.spotify.com/album/' . $r['spotify_album_id'] : '',
    ]), ';', '"', '');
}
fclose($out);
