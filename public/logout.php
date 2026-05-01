<?php
// logout.php
declare(strict_types=1);
require_once __DIR__ . '/../bootstrap.php';
$auth->destroySession();
redirect('/login.php');
