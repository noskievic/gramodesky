# Gramodesky – evidence gramofonových desek

PHP 8.4 + MariaDB 10.5, bez Composeru a bez build kroku – stačí nahrát soubory přes FTP.

## Nasazení

1. Nahrajte celý obsah složky na hosting (do kořene webu nebo podsložky).
2. Zkopírujte `config.sample.php` → `config.php` a vyplňte údaje k databázi a kontakt (e-mail).
3. Otevřete `https://vase-domena/install.php`, zvolte jméno a heslo (min. 10 znaků) – vytvoří se tabulky.
4. **Smažte `install.php`** a přihlaste se.
5. Pokud hosting podporuje HTTPS, odkomentujte přesměrování v `.htaccess`.

Požadavky: rozšíření `pdo_mysql`, `curl`, `mbstring` (na běžných hostinzích standardně jsou).

## Spotify (přehrávání)

1. https://developer.spotify.com/dashboard → *Create app* (Web API).
2. `Client ID` a `Client secret` vložte do `config.php`.
3. U desky klikněte **Propojit se Spotify** → vyberte album. Skladby se spárují podle názvu
   (nebo se doplní, pokud deska žádné nemá) a u každé se objeví ▶.

Přehrávání používá oficiální vložený přehrávač Spotify: hraje na účtu, do kterého jste v tomtéž prohlížeči
přihlášeni na open.spotify.com (celé skladby), jinak jen 30s ukázky. Po výběru skladby ▶ je nutné ji případně
spustit ještě tlačítkem v přehrávači (prohlížeč blokuje automatické spuštění). Aplikace nepotřebuje žádné
přihlašovací údaje ke Spotify účtu.

## Vyhledání podrobností

Ve formuláři zadejte interpreta a název a klikněte **Hledat** – použije se MusicBrainz
(bez klíče) a Cover Art Archive pro obálky. Vyplní se vydavatel, katalogové číslo, rok, země,
žánr, formát, obálka a seznam skladeb s pozicemi (A1, B2…). Odpovědi se cachují v DB.

## Soubory

- `index.php` seznam + hledání, `record.php` detail + přehrávač, `edit.php` přidání/úprava
- `api.php` AJAX (MusicBrainz, Spotify), `inc/lookup.php` integrace
- `schema.sql` struktura DB (importuje ji i `install.php`)
