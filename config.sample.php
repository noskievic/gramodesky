<?php
// Zkopírujte jako config.php a vyplňte údaje.
return [
    'db' => [
        'host' => 'localhost',
        'name' => 'databaze',
        'user' => 'uzivatel',
        'pass' => 'heslo',
    ],

    // Přesměrovat HTTP -> HTTPS a zapnout HSTS. Zapněte, jakmile na doméně funguje HTTPS.
    'force_https' => true,

    // Content-Security-Policy. Pokud by něco nefungovalo (přehrávač, obálky), nastavte dočasně false
    // a zkontrolujte konzoli prohlížeče (F12).
    'csp' => true,

    // Kontakt do User-Agent pro MusicBrainz (jejich podmínka použití). Stačí e-mail nebo URL aplikace.
    'contact' => 'vase@adresa.cz',

    // Spotify: https://developer.spotify.com/dashboard -> Create app
    // Redirect URI není pro vyhledávání potřeba. Přehrávání využívá oficiální vložený přehrávač
    // a hraje na účtu, do kterého jste v prohlížeči přihlášeni na open.spotify.com.
    'spotify' => [
        'client_id'     => '',
        'client_secret' => '',
        'market'        => 'CZ',
    ],
];
