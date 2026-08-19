<?php
/**
 * index.php
 * ----------------------------------------
 * アクセス時の振り分け用。
 * ログイン済みなら dashboard.php へ、未ログインなら login.php へ。
 * ----------------------------------------
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
} else {
    header('Location: login.php');
}
exit;