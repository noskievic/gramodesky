<?php
declare(strict_types=1);

function page_head(string $title, string $bodyClass = ''): void
{
    $flash = flash();
    ?><!DOCTYPE html>
<html lang="cs">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($title) ?> · Gramodesky</title>
<link rel="icon" href="favicon.svg" type="image/svg+xml">
<link rel="icon" href="favicon.ico" sizes="48x48">
<link rel="apple-touch-icon" href="apple-touch-icon.png">
<link rel="stylesheet" href="assets/style.css">
<script src="assets/app.js"></script>
</head>
<body class="<?= h($bodyClass) ?>">
<header class="top">
  <a class="brand" href="index.php">● Gramodesky</a>
  <?php if (!empty($_SESSION['uid'])): ?>
  <nav>
    <a href="index.php">Sbírka</a>
    <a href="edit.php">+ Přidat desku</a>
    <form method="post" action="logout.php" class="inline"><?= csrf_field() ?><button class="link">Odhlásit</button></form>
  </nav>
  <?php endif; ?>
</header>
<main>
<?php if ($flash): ?><div class="flash"><?= h($flash) ?></div><?php endif;
}

function page_foot(): void
{
    echo "</main>\n</body>\n</html>";
}
