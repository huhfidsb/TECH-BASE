<?php
/**
 * task_edit.php
 * ----------------------------------------
 * 課題の編集・削除画面。
 * ・GET ?id=N でアクセスすると、既存の課題内容とステップをフォームに読み込む
 * ・「更新する」ボタン（action=update）で内容を上書き保存
 *   ステップは一旦全削除してから、フォームの内容で再登録する（シンプルな置き換え方式）
 * ・「削除する」ボタン（action=delete）で課題自体を削除
 *   task_steps は tasks への外部キーに ON DELETE CASCADE を設定済みのため、
 *   tasks を削除すれば紐づく task_steps も自動的に削除される
 *
 * どちらの処理も、必ず「ログイン中ユーザー自身の課題かどうか」を確認してから行う
 * （他人の課題を編集・削除できてしまわないようにするための必須チェック）
 * ----------------------------------------
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

require_login();

$user_id = $_SESSION['user_id'];
$errors = [];

// ---- 対象タスクのID確定（GETまたはPOSTどちらから来ても対応） ----
$task_id = (int)($_GET['id'] ?? $_POST['task_id'] ?? 0);

if ($task_id <= 0) {
    header('Location: dashboard.php');
    exit;
}

// ---- 所有者チェック：自分の課題以外は操作させない ----
$stmt = $pdo->prepare('SELECT * FROM tasks WHERE id = ? AND user_id = ?');
$stmt->execute([$task_id, $user_id]);
$task = $stmt->fetch();

if (!$task) {
    // 他人の課題、または存在しないIDの場合は一覧へ戻す
    header('Location: dashboard.php');
    exit;
}

// ---- POST処理（更新 or 削除） ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'delete') {
        // ---- 削除 ----
        $stmt = $pdo->prepare('DELETE FROM tasks WHERE id = ? AND user_id = ?');
        $stmt->execute([$task_id, $user_id]);

        header('Location: dashboard.php');
        exit;
    }

    if ($action === 'update') {
        // ---- 更新 ----
        $title      = trim($_POST['title'] ?? '');
        $subject    = trim($_POST['subject'] ?? '');
        $deadline   = trim($_POST['deadline'] ?? '');
        $work_hours = trim($_POST['work_hours'] ?? '');
        $importance = (int)($_POST['importance'] ?? 3);
        $content    = trim($_POST['content'] ?? '');

        $step_names_post = $_POST['step_name'] ?? [];
        $step_hours_post = $_POST['step_hours'] ?? [];

        if ($title === '') {
            $errors[] = '課題名を入力してください。';
        }
        if ($subject === '') {
            $errors[] = '授業名を入力してください。';
        }
        if ($deadline === '' || !DateTime::createFromFormat('Y-m-d', $deadline)) {
            $errors[] = '締切日を正しく入力してください。';
        }
        if ($work_hours === '' || !is_numeric($work_hours) || (float)$work_hours < 0) {
            $errors[] = '所要時間は0以上の数値で入力してください。';
        }
        if ($importance < 1 || $importance > 5) {
            $errors[] = '重要度は1〜5の範囲で選択してください。';
        }

        $steps_to_insert = [];
        foreach ($step_names_post as $i => $name) {
            $name = trim($name);
            $hours = trim($step_hours_post[$i] ?? '');
            if ($name === '') {
                continue;
            }
            if ($hours === '' || !is_numeric($hours) || (float)$hours < 0) {
                $errors[] = "ステップ「{$name}」の所要時間を正しく入力してください。";
                continue;
            }
            $steps_to_insert[] = ['step_name' => $name, 'step_hours' => (float)$hours];
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    'UPDATE tasks
                     SET title = ?, subject = ?, deadline = ?, work_hours = ?, importance = ?, content = ?
                     WHERE id = ? AND user_id = ?'
                );
                $stmt->execute([
                    $title, $subject, $deadline, $work_hours, $importance,
                    $content !== '' ? $content : null,
                    $task_id, $user_id,
                ]);

                // ステップは一旦全削除してから登録し直す（シンプルな置き換え方式）
                $stmt = $pdo->prepare('DELETE FROM task_steps WHERE task_id = ?');
                $stmt->execute([$task_id]);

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
                $errors[] = '更新中にエラーが発生しました。時間をおいて再度お試しください。';
            }
        }

        // エラー時は入力値をそのまま再表示するため、$task を上書きしておく
        $task['title']      = $title;
        $task['subject']    = $subject;
        $task['deadline']   = $deadline;
        $task['work_hours'] = $work_hours;
        $task['importance'] = $importance;
        $task['content']    = $content;

        $steps_form = [];
        foreach ($step_names_post as $i => $name) {
            $steps_form[] = ['step_name' => $name, 'step_hours' => $step_hours_post[$i] ?? ''];
        }
    }
}

// ---- ステップの初期表示（POST失敗以外はDBから取得） ----
if (!isset($steps_form)) {
    $stmt = $pdo->prepare('SELECT * FROM task_steps WHERE task_id = ? ORDER BY step_order ASC');
    $stmt->execute([$task_id]);
    $steps_db = $stmt->fetchAll();

    $steps_form = [];
    foreach ($steps_db as $s) {
        $steps_form[] = ['step_name' => $s['step_name'], 'step_hours' => $s['step_hours']];
    }
    if (empty($steps_form)) {
        $steps_form[] = ['step_name' => '', 'step_hours' => ''];
    }
}

require __DIR__ . '/header.php';
?>

<h2>課題の編集</h2>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error">
        <ul>
            <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<form action="task_edit.php?id=<?= (int)$task_id ?>" method="post" class="form-box form-box-wide">
    <input type="hidden" name="action" value="update">
    <input type="hidden" name="task_id" value="<?= (int)$task_id ?>">

    <label for="title">課題名</label>
    <input type="text" id="title" name="title" value="<?= htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8') ?>" required>

    <label for="subject">授業名</label>
    <input type="text" id="subject" name="subject" value="<?= htmlspecialchars($task['subject'], ENT_QUOTES, 'UTF-8') ?>" required>

    <label for="deadline">締切日</label>
    <input type="date" id="deadline" name="deadline" value="<?= htmlspecialchars($task['deadline'], ENT_QUOTES, 'UTF-8') ?>" required>

    <label for="work_hours">所要時間（合計・時間）</label>
    <input type="number" id="work_hours" name="work_hours" step="0.5" min="0" value="<?= htmlspecialchars($task['work_hours'], ENT_QUOTES, 'UTF-8') ?>" required>

    <label for="importance">重要度</label>
    <select id="importance" name="importance">
        <?php for ($i = 5; $i >= 1; $i--): ?>
            <option value="<?= $i ?>" <?= (int)$task['importance'] === $i ? 'selected' : '' ?>><?= str_repeat('★', $i) ?>（<?= $i ?>）</option>
        <?php endfor; ?>
    </select>

    <label for="content">課題内容（メモ）</label>
    <textarea id="content" name="content"><?= htmlspecialchars($task['content'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>

    <hr>

    <label>作業ステップ</label>
    <div id="step-rows">
        <?php foreach ($steps_form as $step): ?>
            <div class="step-row">
                <input type="text" name="step_name[]" placeholder="ステップ名" value="<?= htmlspecialchars($step['step_name'], ENT_QUOTES, 'UTF-8') ?>">
                <input type="number" name="step_hours[]" step="0.5" min="0" placeholder="時間" value="<?= htmlspecialchars($step['step_hours'], ENT_QUOTES, 'UTF-8') ?>">
                <button type="button" class="btn-remove-step" onclick="this.parentElement.remove()">×</button>
            </div>
        <?php endforeach; ?>
    </div>
    <button type="button" id="add-step-btn" class="btn btn-outline btn-small">＋ ステップを追加</button>

    <button type="submit" class="btn btn-primary">更新する</button>
</form>

<form action="task_edit.php?id=<?= (int)$task_id ?>" method="post" class="delete-form"
      onsubmit="return confirm('この課題を削除します。よろしいですか？（作業ステップも全て削除されます）');">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="task_id" value="<?= (int)$task_id ?>">
    <button type="submit" class="btn btn-danger">この課題を削除する</button>
    <!-- ※ .btn .btn-danger を併用し、共通ボタンスタイル＋危険操作用の配色を適用 -->
</form>

<script>
document.getElementById('add-step-btn').addEventListener('click', function () {
    const container = document.getElementById('step-rows');
    const row = document.createElement('div');
    row.className = 'step-row';
    row.innerHTML =
        '<input type="text" name="step_name[]" placeholder="ステップ名">' +
        '<input type="number" name="step_hours[]" step="0.5" min="0" placeholder="時間">' +
        '<button type="button" class="btn-remove-step" onclick="this.parentElement.remove()">×</button>';
    container.appendChild(row);
});
</script>

<?php require __DIR__ . '/footer.php'; ?>