<?php
/**
 * login.php
 * ----------------------------------------
 * ログイン画面。
 * POSTで送られたユーザー名・パスワードを検証し、
 * 一致すれば SESSION にユーザー情報を保存してログイン状態にする。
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

    if ($username === '' || $password === '') {
        $errors[] = 'ユーザー名とパスワードを入力してください。';
    } else {
        $stmt = $pdo->prepare('SELECT id, username, password FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        // password_verify() でハッシュと突き合わせる（平文同士の比較は絶対にしない）
        if ($user && password_verify($password, $user['password'])) {
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['username'] = $user['username'];

            header('Location: dashboard.php');
            exit;
        } else {
            // ユーザー名・パスワードのどちらが誤りかは教えない（セキュリティ上の配慮）
            $errors[] = 'ユーザー名またはパスワードが正しくありません。';
        }
    }
}

require __DIR__ . '/header.php';
?>

<h2>ログイン</h2>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form action="login.php" method="post" class="form-box">
    <label for="username">ユーザー名</label>
    <input type="text" id="username" name="username" value="<?= htmlspecialchars($username ?? '', ENT_QUOTES, 'UTF-8') ?>" required>

    <label for="password">パスワード</label>
    <input type="password" id="password" name="password" required>

    <button type="submit" class="btn btn-primary">ログイン</button>
</form>

<p>アカウントをお持ちでない方は <a href="register.php">新規登録</a></p>

<?php require __DIR__ . '/footer.php'; ?>