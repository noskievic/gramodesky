<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/layout.php';

$error = '';
const MAX_FAILS = 5;       // neúspěšných pokusů z jedné IP ...
const WINDOW_MIN = 15;     // ... za tuto dobu = dočasné zablokování

$ip = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);   // záměrně ne X-Forwarded-For (lze podvrhnout)
db()->exec('CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL,
  KEY idx_ip (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    db()->exec('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');

    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL ' . WINDOW_MIN . ' MINUTE)');
    $st->execute([$ip]);
    if ((int)$st->fetchColumn() >= MAX_FAILS) {
        $error = 'Příliš mnoho neúspěšných pokusů. Zkuste to znovu za ' . WINDOW_MIN . ' minut.';
    } else {
        $st = db()->prepare('SELECT id, password_hash FROM users WHERE username = ?');
        $st->execute([trim((string)($_POST['username'] ?? ''))]);
        $u = $st->fetch();
        // vždy ověřit hash (i pro neexistující uživatele), aby odpověď neprozradila platné jméno časováním
        $hash = $u['password_hash'] ?? password_hash(bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        if (password_verify((string)($_POST['password'] ?? ''), $hash) && $u) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            db()->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
            redirect('index.php');
        }
        db()->prepare('INSERT INTO login_attempts (ip, attempted_at) VALUES (?, NOW())')->execute([$ip]);
        $error = 'Nesprávné jméno nebo heslo.';
    }
}

page_head('Přihlášení', 'login');
?>
<form method="post" class="card narrow">
  <h1>Přihlášení</h1>
  <?php if ($error): ?><p class="err"><?= h($error) ?></p><?php endif; ?>
  <?= csrf_field() ?>
  <label>Jméno <input name="username" autocomplete="username" required autofocus></label>
  <label>Heslo <input type="password" name="password" autocomplete="current-password" required></label>
  <button class="btn">Přihlásit</button>
</form>
<?php page_foot();
