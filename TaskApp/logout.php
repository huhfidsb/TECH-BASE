<?php
/**
 * logout.php
 * ----------------------------------------
 * SESSIONを破棄してログアウトさせる。
 * ----------------------------------------
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$_SESSION = [];
session_destroy();

header('Location: login.php');
exit;