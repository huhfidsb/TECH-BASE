<?php
/**
 * task_add.php
 * ----------------------------------------
 * 課題の新規登録画面。
 * ・課題本体（title, subject, deadline, work_hours, importance, content）を tasks に登録
 * ・作業ステップ（step_name[], step_hours[]）を task_steps に複数行登録
 * ・tasks への INSERT と task_steps への INSERT はトランザクションでまとめて実行
 * ----------------------------------------
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$user_id = $_SESSION['user_id'];
$errors = [];

// フォーム再表示用のデフォルト値（GET時は空、POST失敗時は入力値を保持）
$form = [
    'title'      => '',
    'subject'    => '',
    'deadline'   => '',
    'work_hours' => '',
    'importance' => 3,
    'content'    => '',
];
// ステップ初期表示：4行分（資料収集・構成作成・本文作成・確認をプレースホルダとして提示）
$step_names_default  = ['資料収集', '構成作成', '本文作成', '確認'];
$steps_form = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['title']      = trim($_POST['title'] ?? '');
    $form['subject']    = trim($_POST['subject'] ?? '');
    $form['deadline']   = trim($_POST['deadline'] ?? '');
    $form['work_hours'] = trim($_POST['work_hours'] ?? '');
    $form['importance'] = (int)($_POST['importance'] ?? 3);
    $form['content']    = trim($_POST['content'] ?? '');

    $step_names_post  = $_POST['step_name'] ?? [];
    $step_hours_post  = $_POST['step_hours'] ?? [];

    // ---- バリデーション ----
    if ($form['title'] === '') {
        $errors[] = '課題名を入力してください。';
    }
    if ($form['subject'] === '') {
        $errors[] = '授業名を入力してください。';
    }
    if ($form['deadline'] === '' || !DateTime::createFromFormat('Y-m-d', $form['deadline'])) {
        $errors[] = '締切日を正しく入力してください。';
    }
    if ($form['work_hours'] === '' || !is_numeric($form['work_hours']) || (float)$form['work_hours'] < 0) {
        $errors[] = '所要時間は0以上の数値で入力してください。';
    }
    if ($form['importance'] < 1 || $form['importance'] > 5) {
        $errors[] = '重要度は1〜5の範囲で選択してください。';
    }

    // ---- ステップの整形（空行は除外） ----
    $steps_to_insert = [];
    foreach ($step_names_post as $i => $name) {
        $name = trim($name);
        $hours = trim($step_hours_post[$i] ?? '');
        if ($name === '') {
            continue; // 名前が空の行は無視
        }
        if ($hours === '' || !is_numeric($hours) || (float)$hours < 0) {
            $errors[] = "ステップ「{$name}」の所要時間を正しく入力してください。";
            continue;
        }
        $steps_to_insert[] = ['step_name' => $name, 'step_hours' => (float)$hours];
        $steps_form[] = ['step_name' => $name, 'step_hours' => $hours];
    }

    // ---- 登録処理 ----
    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO tasks (user_id, title, subject, deadline, work_hours, importance, content)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $user_id,
                $form['title'],
                $form['subject'],
                $form['deadline'],
                $form['work_hours'],
                $form['importance'],
                $form['content'] !== '' ? $form['content'] : null,
            ]);

            $task_id = (int)$pdo->lastInsertId();

            if (!empty($steps_to_insert)) {
                $stmt_step = $pdo->prepare(
                    'INSERT INTO task_steps (task_id, step_name, step_hours, step_order) VALUES (?, ?, ?, ?)'
                );
                foreach ($steps_to_insert as $order => $step) {
                    $stmt_step->execute([$task_id, $step['step_name'], $step['step_hours'], $order + 1]);
                }
            }

            $pdo->commit();

            header('Location: dashboard.php');
            exit;
        } catch (Exception $e) {
            $pdo->rollBack();
            $errors[] = '登録中にエラーが発生しました。時間をおいて再度お試しください。';
        }
    }
}

// 初期表示（GET、またはPOST失敗でステップが空の場合）はデフォルトの4行を表示
if (empty($steps_form)) {
    foreach ($step_names_default as $name) {
        $steps_form[] = ['step_name' => $name, 'step_hours' => ''];
    }
}

require __DIR__ . '/header.php';
?>

<h2>課題の新規登録</h2>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form action="task_add.php" method="post" class="form-box form-box-wide">
    <label for="title">課題名</label>
    <input type="text" id="title" name="title" value="<?= htmlspecialchars($form['title'], ENT_QUOTES, 'UTF-8') ?>" required>

    <label for="subject">授業名</label>
    <input type="text" id="subject" name="subject" value="<?= htmlspecialchars($form['subject'], ENT_QUOTES, 'UTF-8') ?>" required>

    <label for="deadline">締切日</label>
    <input type="date" id="deadline" name="deadline" value="<?= htmlspecialchars($form['deadline'], ENT_QUOTES, 'UTF-8') ?>" required>

    <label for="work_hours">所要時間（合計・時間）</label>
    <input type="number" id="work_hours" name="work_hours" step="0.5" min="0" value="<?= htmlspecialchars($form['work_hours'], ENT_QUOTES, 'UTF-8') ?>" required>

    <label for="importance">重要度</label>
    <select id="importance" name="importance">
        <?php for ($i = 5; $i >= 1; $i--): ?>
            <option value="<?= $i ?>" <?= $form['importance'] === $i ? 'selected' : '' ?>><?= str_repeat('★', $i) ?>（<?= $i ?>）</option>
        <?php endfor; ?>
    </select>

    <label for="content">課題内容（メモ）</label>
    <textarea id="content" name="content" placeholder="課題の詳細や参考URL、条件などを自由に入力できます"><?= htmlspecialchars($form['content'], ENT_QUOTES, 'UTF-8') ?></textarea>

    <hr>

    <label>作業ステップ（任意・締切から逆算して表示されます）</label>
    <div id="step-rows">
        <?php foreach ($steps_form as $step): ?>
            <div class="step-row">
                <input type="text" name="step_name[]" placeholder="ステップ名（例：資料収集）" value="<?= htmlspecialchars($step['step_name'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="number" name="step_hours[]" step="0.5" min="0" placeholder="時間" value="<?= htmlspecialchars($step['step_hours'], ENT_QUOTES, 'UTF-8') ?>">
                <button type="button" class="btn-remove-step" onclick="this.parentElement.remove()">×</button>
            </div>
        <?php endforeach; ?>
    </div>
    <button type="button" id="add-step-btn" class="btn btn-outline btn-small">＋ ステップを追加</button>

    <button type="submit" class="btn btn-primary">登録する</button>
</form>

<script>
document.getElementById('add-step-btn').addEventListener('click', function () {
    const container = document.getElementById('step-rows');
    const row = document.createElement('div');
    row.className = 'step-row';
    row.innerHTML =
        '<input type="text" name="step_name[]" placeholder="ステップ名（例：確認）">' +
        '<input type="number" name="step_hours[]" step="0.5" min="0" placeholder="時間">' +
        '<button type="button" class="btn-remove-step" onclick="this.parentElement.remove()">×</button>';
    container.appendChild(row);
});
</script>

<?php require __DIR__ . '/footer.php'; ?>