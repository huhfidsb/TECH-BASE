<?php
/**
 * register.php
 * ----------------------------------------
 * 新規ユーザー登録画面。
 * POSTで送られたユーザー名・パスワードを受け取り、
 * パスワードは password_hash() でハッシュ化してDBに保存する。
 * ----------------------------------------
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// すでにログイン済みならダッシュボードへ
if (!empty($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $password_confirm = $_POST['password_confirm'] ?? '';

    // ---- バリデーション ----
    if ($username === '') {
        $errors[] = 'ユーザー名を入力してください。';
    } elseif (mb_strlen($username) > 50) {
        $errors[] = 'ユーザー名は50文字以内で入力してください。';
    }

    if ($password === '') {
        $errors[] = 'パスワードを入力してください。';
    } elseif (mb_strlen($password) < 8) {
        $errors[] = 'パスワードは8文字以上で入力してください。';
    }

    if ($password !== $password_confirm) {
        $errors[] = 'パスワードが一致しません。';
    }

    // ---- ユーザー名の重複チェック ----
    if (empty($errors)) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
        $stmt->execute([$username]);
        if ($stmt->fetch()) {
            $errors[] = 'そのユーザー名はすでに使用されています。';
        }
    }

    // ---- 登録処理 ----
    if (empty($errors)) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);

        $stmt = $pdo->prepare('INSERT INTO users (username, password) VALUES (?, ?)');
        $stmt->execute([$username, $hashed]);

        // 登録直後に自動ログインさせる
        $_SESSION['user_id'] = (int)$pdo->lastInsertId();
        $_SESSION['username'] = $username;

        header('Location: dashboard.php');
        exit;
    }
}

require __DIR__ . '/header.php';
?>

<h2>ユーザー登録</h2>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form action="register.php" method="post" class="form-box">
    <label for="username">ユーザー名</label>
    <input type="text" id="username" name="username" value="<?= htmlspecialchars($username ?? '', ENT_QUOTES, 'UTF-8') ?>" required>

    <label for="password">パスワード（8文字以上）</label>
    <input type="password" id="password" name="password" required>

    <label for="password_confirm">パスワード（確認用）</label>
    <input type="password" id="password_confirm" name="password_confirm" required>

    <button type="submit" class="btn btn-primary">登録する</button>
</form>

<p>すでにアカウントをお持ちの方は <a href="login.php">ログイン</a></p>

<?php require __DIR__ . '/footer.php'; ?>