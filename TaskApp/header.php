<?php
// header.php
// 各画面の先頭で include し、共通のHTML開始部分・CSS読み込み・ナビゲーションを出す
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>課題管理×締切逆算アプリ</title>
<link rel="stylesheet" href="style.css">
</head>
<body>
<header class="site-header">
    <h1 class="site-title">📚 課題管理×締切逆算</h1>
    <?php if (!empty($_SESSION['user_id'])): ?>
        <nav class="site-nav">
            <span class="nav-user"><?= htmlspecialchars($_SESSION['username'], ENT_QUOTES, 'UTF-8') ?> さん</span>
            <a href="dashboard.php">課題一覧</a>
            <a href="task_add.php">新規登録</a>
            <a href="logout.php">ログアウト</a>
        </nav>
    <?php endif; ?>
</header>
<main class="site-main">