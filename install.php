<?php
declare(strict_types=1);
// Jednorázová instalace: vytvoří tabulky a prvního uživatele. PO POUŽITÍ TENTO SOUBOR SMAŽTE.
require __DIR__ . '/inc/bootstrap.php';

$msg = '';
$done = false;
try {
    $users = 0;
    try {
        $users = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
    } catch (Throwable) {
        // tabulka ještě neexistuje
    }

    if ($users > 0) {
        $msg = 'Instalace už proběhla. Smažte prosím install.php.';
        $done = true;
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        csrf_check();
        $name = trim((string)($_POST['username'] ?? ''));
        $pass = (string)($_POST['password'] ?? '');
        if ($name === '' || mb_strlen($pass) < 10) {
            $msg = 'Vyplňte jméno a heslo o délce alespoň 10 znaků.';
        } else {
            foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/schema.sql')))) as $sql) {
                db()->exec($sql);
            }
            db()->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)')
                ->execute([$name, password_hash($pass, PASSWORD_DEFAULT)]);
            $msg = 'Hotovo. Nyní SMAŽTE install.php a přihlaste se.';
            $done = true;
        }
    }
} catch (Throwable $e) {
    $msg = 'Chyba: ' . $e->getMessage();
}

require __DIR__ . '/inc/layout.php';
page_head('Instalace');
?>
<form method="post" class="card narrow">
  <h1>Instalace</h1>
  <?php if ($msg): ?><p class="<?= $done ? 'ok' : 'err' ?>"><?= h($msg) ?></p><?php endif; ?>
  <?php if (!$done): ?>
    <?= csrf_field() ?>
    <label>Uživatelské jméno <input name="username" required></label>
    <label>Heslo (min. 10 znaků) <input type="password" name="password" required minlength="10"></label>
    <button class="btn">Vytvořit tabulky a uživatele</button>
  <?php else: ?>
    <a class="btn" href="login.php">Přihlášení</a>
  <?php endif; ?>
</form>
<?php page_foot();
