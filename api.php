<?php
declare(strict_types=1);
// AJAX endpointy: vyhledávání v MusicBrainz a Spotify, propojení desky se Spotify albem.
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/lookup.php';
require_login(true);

$action = (string)($_GET['action'] ?? $_POST['action'] ?? '');

try {
    switch ($action) {
        case 'mb_search':
            json_out(mb_search(trim((string)($_GET['artist'] ?? '')), trim((string)($_GET['title'] ?? ''))));

        case 'mb_release':
            json_out(mb_release((string)($_GET['mbid'] ?? '')));

        case 'sp_search':
            if (!spotify_configured()) {
                json_out(['error' => 'Spotify není nakonfigurováno (client_id / client_secret v config.php).'], 400);
            }
            json_out(spotify_search_albums(trim((string)($_GET['artist'] ?? '')), trim((string)($_GET['title'] ?? ''))));

        case 'sp_link':
            csrf_check();
            if (!spotify_configured()) {
                json_out(['error' => 'Spotify není nakonfigurováno.'], 400);
            }
            $id = (int)($_POST['record_id'] ?? 0);
            $exists = db()->prepare('SELECT 1 FROM records WHERE id = ?');
            $exists->execute([$id]);
            if (!$exists->fetchColumn()) {
                json_out(['error' => 'Deska neexistuje.'], 404);
            }
            json_out(spotify_link_album($id, (string)($_POST['album_id'] ?? '')));

        case 'sp_unlink':
            csrf_check();
            $id = (int)($_POST['record_id'] ?? 0);
            db()->prepare('UPDATE records SET spotify_album_id = NULL WHERE id = ?')->execute([$id]);
            db()->prepare('UPDATE tracks SET spotify_track_id = NULL WHERE record_id = ?')->execute([$id]);
            json_out(['ok' => true]);

        default:
            json_out(['error' => 'Neznámá akce.'], 400);
    }
} catch (InvalidArgumentException $e) {
    json_out(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    json_out(['error' => $e->getMessage()], 502);
}
