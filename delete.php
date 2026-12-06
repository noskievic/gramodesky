<?php
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
csrf_check();
db()->prepare('DELETE FROM records WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
flash('Deska byla smazána.');
redirect('index.php');
