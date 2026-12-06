<?php
declare(strict_types=1);

/** HTTP GET/POST přes cURL, vrací dekódované JSON pole. */
function http_json(string $url, array $headers = [], ?array $postForm = null): array
{
    global $CONFIG;
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_USERAGENT      => 'Gramodesky/1.0 ( ' . ($CONFIG['contact'] ?? '') . ' )',
        CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $headers),
    ];
    if ($postForm !== null) {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = http_build_query($postForm);
    }
    curl_setopt_array($ch, $opts);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err  = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('Chyba spojení: ' . $err);
    }
    $data = json_decode($body, true);
    if ($code >= 400 || !is_array($data)) {
        $msg = is_array($data) ? ($data['error']['message'] ?? $data['error'] ?? '') : '';
        throw new RuntimeException("Služba vrátila HTTP $code " . (is_string($msg) ? $msg : ''));
    }
    return $data;
}

/** Cache v DB, aby se šetřily limity MusicBrainz (1 req/s) i Spotify. */
function cached(string $key, int $ttl, callable $fn): array
{
    $k = sha1($key);
    $st = db()->prepare('SELECT payload FROM api_cache WHERE cache_key = ? AND expires_at > NOW()');
    $st->execute([$k]);
    if (($row = $st->fetch()) !== false) {
        return json_decode($row['payload'], true);
    }
    $data = $fn();
    db()->prepare(
        'REPLACE INTO api_cache (cache_key, payload, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ? SECOND))'
    )->execute([$k, json_encode($data, JSON_UNESCAPED_UNICODE), $ttl]);
    if (random_int(1, 50) === 1) {
        db()->exec('DELETE FROM api_cache WHERE expires_at < NOW()');
    }
    return $data;
}

/* ------------------------------ MusicBrainz ------------------------------ */

function mb_get(string $path, array $params): array
{
    $params['fmt'] = 'json';
    return http_json('https://musicbrainz.org/ws/2/' . $path . '?' . http_build_query($params));
}

function lucene_escape(string $s): string
{
    return preg_replace('/([+\-&|!(){}\[\]^"~*?:\\\\\/])/', '\\\\$1', $s);
}

/** Hledání vydání podle interpreta a názvu (nebo volného textu). */
function mb_search(string $artist, string $title): array
{
    $q = [];
    if ($artist !== '') {
        $q[] = 'artist:(' . lucene_escape($artist) . ')';
    }
    if ($title !== '') {
        $q[] = 'release:(' . lucene_escape($title) . ')';
    }
    if (!$q) {
        return [];
    }
    $query = implode(' AND ', $q) . ' AND format:vinyl';   // jen vinyly (LP, 7", 12" …)

    $data = cached('mbsearch|' . $query, 86400, fn() => mb_get('release', ['query' => $query, 'limit' => 25]));

    $out = [];
    foreach ($data['releases'] ?? [] as $r) {
        if (!mb_is_vinyl($r)) {
            continue;
        }
        if (count($out) >= 12) {
            break;
        }
        $formats = [];
        foreach ($r['media'] ?? [] as $m) {
            if (!empty($m['format'])) {
                $formats[] = $m['format'];
            }
        }
        $out[] = [
            'mbid'    => $r['id'],
            'artist'  => mb_credit($r['artist-credit'] ?? []),
            'title'   => $r['title'] ?? '',
            'date'    => $r['date'] ?? '',
            'country' => $r['country'] ?? '',
            'label'   => $r['label-info'][0]['label']['name'] ?? '',
            'format'  => implode(' + ', array_unique($formats)),
            'cover'   => 'https://coverartarchive.org/release/' . $r['id'] . '/front-250',
        ];
    }
    return $out;
}

/** Vydání obsahuje alespoň jedno médium typu vinyl (Vinyl, 12" Vinyl, 7" Vinyl …). */
function mb_is_vinyl(array $release): bool
{
    foreach ($release['media'] ?? [] as $m) {
        if (stripos((string)($m['format'] ?? ''), 'vinyl') !== false) {
            return true;
        }
    }
    return false;
}

function mb_credit(array $credit): string
{
    $s = '';
    foreach ($credit as $c) {
        $s .= ($c['name'] ?? $c['artist']['name'] ?? '') . ($c['joinphrase'] ?? '');
    }
    return trim($s);
}

/** Podrobnosti vydání včetně skladeb. */
function mb_release(string $mbid): array
{
    if (!preg_match('/^[0-9a-f-]{36}$/i', $mbid)) {
        throw new InvalidArgumentException('Neplatné MBID');
    }
    $r = cached('mbrel|' . $mbid, 86400 * 7, fn() => mb_get('release/' . $mbid, [
        'inc' => 'recordings+labels+artist-credits+genres+release-groups',
    ]));

    $tracks = [];
    $order = 0;
    foreach ($r['media'] ?? [] as $m) {
        foreach ($m['tracks'] ?? [] as $t) {
            $tracks[] = [
                'sort_order'  => ++$order,
                'position'    => $t['number'] ?? '',
                'title'       => $t['title'] ?? '',
                'duration_ms' => $t['length'] ?? ($t['recording']['length'] ?? null),
            ];
        }
    }

    $genres = [];
    foreach (array_merge($r['release-group']['genres'] ?? [], $r['genres'] ?? []) as $g) {
        $genres[$g['name']] = true;
    }

    $formats = [];
    foreach ($r['media'] ?? [] as $m) {
        $formats[] = $m['format'] ?? '';
    }
    $fmtCount = count($formats);
    $format = $fmtCount > 0 ? (($fmtCount > 1 ? $fmtCount . '×' : '') . ($formats[0] ?: 'Vinyl')) : '';

    // rok vydání; když chybí, rok prvního vydání desky (release group)
    $year = (int)substr((string)($r['date'] ?? ''), 0, 4);
    if (!$year) {
        $year = (int)substr((string)($r['release-group']['first-release-date'] ?? ''), 0, 4);
    }

    return [
        'mbid'       => $mbid,
        'artist'     => mb_credit($r['artist-credit'] ?? []),
        'title'      => $r['title'] ?? '',
        'year'       => $year ?: null,
        'label'      => $r['label-info'][0]['label']['name'] ?? '',
        'catalog_no' => $r['label-info'][0]['catalog-number'] ?? '',
        'country'    => $r['country'] ?? '',
        'format'     => $format,
        'genre'      => implode(', ', array_slice(array_keys($genres), 0, 5)),
        'cover_url'  => 'https://coverartarchive.org/release/' . $mbid . '/front-500',
        'tracks'     => $tracks,
    ];
}

/* -------------------------------- Spotify -------------------------------- */

function spotify_configured(): bool
{
    global $CONFIG;
    return !empty($CONFIG['spotify']['client_id']) && !empty($CONFIG['spotify']['client_secret']);
}

/** Přístupový token (Client Credentials) – stačí pro vyhledávání a seznam skladeb. */
function spotify_token(): string
{
    global $CONFIG;
    $d = cached('sptoken', 3000, function () use ($CONFIG) {
        $auth = base64_encode($CONFIG['spotify']['client_id'] . ':' . $CONFIG['spotify']['client_secret']);
        return http_json('https://accounts.spotify.com/api/token', ['Authorization: Basic ' . $auth], ['grant_type' => 'client_credentials']);
    });
    return $d['access_token'];
}

function spotify_get(string $path, array $params = []): array
{
    global $CONFIG;
    $params += ['market' => $CONFIG['spotify']['market'] ?? 'CZ'];
    $url = 'https://api.spotify.com/v1/' . $path . '?' . http_build_query($params);
    return http_json($url, ['Authorization: Bearer ' . spotify_token()]);
}

function spotify_search_albums(string $artist, string $title): array
{
    $q = trim(($title !== '' ? 'album:' . $title : '') . ' ' . ($artist !== '' ? 'artist:' . $artist : ''));
    $d = cached('spsearch|' . $q, 86400, fn() => spotify_get('search', ['q' => $q, 'type' => 'album', 'limit' => 8]));
    $out = [];
    foreach ($d['albums']['items'] ?? [] as $a) {
        $out[] = [
            'id'     => $a['id'],
            'title'  => $a['name'],
            'artist' => implode(', ', array_column($a['artists'], 'name')),
            'year'   => (int)substr($a['release_date'] ?? '', 0, 4),
            'tracks' => $a['total_tracks'] ?? null,
            'cover'  => $a['images'][1]['url'] ?? ($a['images'][0]['url'] ?? ''),
        ];
    }
    return $out;
}

function spotify_album_tracks(string $albumId): array
{
    if (!preg_match('/^[A-Za-z0-9]{10,40}$/', $albumId)) {
        throw new InvalidArgumentException('Neplatné ID alba');
    }
    $d = cached('spalbum|' . $albumId, 86400 * 7, function () use ($albumId) {
        $items = [];
        $offset = 0;
        do {
            $page = spotify_get("albums/$albumId/tracks", ['limit' => 50, 'offset' => $offset]);
            $items = array_merge($items, $page['items'] ?? []);
            $offset += 50;
        } while (!empty($page['next']) && $offset < 300);
        return $items;
    });
    return array_map(fn($t) => [
        'id'          => $t['id'],
        'title'       => $t['name'],
        'duration_ms' => $t['duration_ms'] ?? null,
    ], $d);
}

function norm_title(string $s): string
{
    $s = mb_strtolower($s);
    $s = preg_replace('/\s*[\(\[].*?[\)\]]/u', '', $s);        // závorky: (Remastered) apod.
    $s = preg_replace('/\s+-\s+.*$/u', '', $s);                // " - 2011 Remaster"
    return preg_replace('/[^\p{L}\p{N}]+/u', '', $s) ?? '';
}

/**
 * Přiřadí spotify_track_id k vlastním skladbám podle názvu; skladby, které
 * u desky chybí (nebo deska žádné nemá), doplní ze Spotify.
 */
function spotify_link_album(int $recordId, string $albumId): array
{
    $sp = spotify_album_tracks($albumId);
    $pdo = db();
    $own = $pdo->prepare('SELECT id, title FROM tracks WHERE record_id = ? ORDER BY sort_order');
    $own->execute([$recordId]);
    $own = $own->fetchAll();

    $pdo->beginTransaction();
    try {
        $matched = 0;
        if (!$own) {
            $ins = $pdo->prepare('INSERT INTO tracks (record_id, sort_order, title, duration_ms, spotify_track_id) VALUES (?,?,?,?,?)');
            foreach ($sp as $i => $t) {
                $ins->execute([$recordId, $i + 1, $t['title'], $t['duration_ms'], $t['id']]);
            }
            $matched = count($sp);
        } else {
            $pool = [];
            foreach ($sp as $t) {
                $pool[norm_title($t['title'])][] = $t;
            }
            $upd = $pdo->prepare('UPDATE tracks SET spotify_track_id = ? WHERE id = ?');
            foreach ($own as $o) {
                $k = norm_title($o['title']);
                if ($k !== '' && !empty($pool[$k])) {
                    $t = array_shift($pool[$k]);
                    $upd->execute([$t['id'], $o['id']]);
                    $matched++;
                }
            }
        }
        $pdo->prepare('UPDATE records SET spotify_album_id = ? WHERE id = ?')->execute([$albumId, $recordId]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    return ['matched' => $matched, 'spotify_total' => count($sp), 'own_total' => count($own)];
}
