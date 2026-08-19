<?php
/**
 * dashboard.php
 * ----------------------------------------
 * ログイン中ユーザーの課題一覧を表示するメイン画面。
 *
 * ・並行作業モード：全課題を横断して締切が近い順に一覧表示
 * ・一個集中モード：1課題を選択し、その課題の作業ステップを
 *                   締切から逆算したスケジュールで表示
 *
 * モードの切り替えは GET パラメータ（?mode=parallel / ?mode=focus&task_id=N）で行う。
 * 「今日どれをやるか」の自動提案は行わない（一覧の見せ方の切り替えのみ）。
 * ----------------------------------------
 */
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';

require_login(); // 未ログインなら login.php へリダイレクト

$user_id = $_SESSION['user_id'];

// ---- モード判定 ----
$mode = ($_GET['mode'] ?? 'parallel') === 'focus' ? 'focus' : 'parallel';

// ---- 並び替え（並行作業モードのみ） ----
$sort = $_GET['sort'] ?? 'deadline'; // deadline or priority
if (!in_array($sort, ['deadline', 'priority'], true)) {
    $sort = 'deadline';
}

// ---- 自分の課題を全件取得 ----
$stmt = $pdo->prepare('SELECT * FROM tasks WHERE user_id = ? ORDER BY deadline ASC');
$stmt->execute([$user_id]);
$tasks = $stmt->fetchAll();

// 優先度スコアを各課題に付与
foreach ($tasks as &$task) {
    $task['priority_score'] = calc_priority($task['deadline'], (int)$task['importance']);
    $task['priority_info']  = priority_label($task['priority_score']);
    $task['start_date']     = calc_start_date($task['deadline'], (float)$task['work_hours']);
}
unset($task);

// 並び替え（重要度順を選んだ場合はスコア降順）
if ($sort === 'priority') {
    usort($tasks, fn($a, $b) => $b['priority_score'] <=> $a['priority_score']);
}

// ---- 一個集中モード用：選択された課題とそのステップを取得 ----
$focus_task = null;
$focus_steps = [];
if ($mode === 'focus') {
    $task_id = (int)($_GET['task_id'] ?? 0);

    foreach ($tasks as $t) {
        if ((int)$t['id'] === $task_id) {
            $focus_task = $t;
            break;
        }
    }

    if ($focus_task) {
        $stmt = $pdo->prepare('SELECT * FROM task_steps WHERE task_id = ? ORDER BY step_order ASC');
        $stmt->execute([$task_id]);
        $steps = $stmt->fetchAll();

        if (!empty($steps)) {
            $focus_steps = calc_step_schedule($focus_task['deadline'], $steps, 1.0);
            // is_done や id もマージして表示に使えるようにする
            foreach ($focus_steps as $i => &$fs) {
                $fs['id'] = $steps[$i]['id'];
                $fs['is_done'] = $steps[$i]['is_done'];
            }
            unset($fs);
        }
    }
}

require __DIR__ . '/header.php';
?>

<h2>課題一覧</h2>

<div class="mode-switch">
    <a href="dashboard.php?mode=parallel" class="btn <?= $mode === 'parallel' ? 'btn-primary' : 'btn-outline' ?>">並行作業モード</a>
    <a href="dashboard.php?mode=focus" class="btn <?= $mode === 'focus' ? 'btn-primary' : 'btn-outline' ?>">一個集中モード</a>
</div>

<?php if (empty($tasks)): ?>

    <p class="empty-message">まだ課題が登録されていません。<a href="task_add.php">新規登録</a>してみましょう。</p>

<?php elseif ($mode === 'parallel'): ?>

    <!-- ============ 並行作業モード：全課題を横断表示 ============ -->
    <div class="sort-switch">
        並び替え：
        <a href="dashboard.php?mode=parallel&sort=deadline" class="<?= $sort === 'deadline' ? 'active-sort' : '' ?>">締切が近い順</a>
        ｜
        <a href="dashboard.php?mode=parallel&sort=priority" class="<?= $sort === 'priority' ? 'active-sort' : '' ?>">優先度が高い順</a>
    </div>

    <ul class="task-list">
        <?php foreach ($tasks as $task): ?>
            <li class="task-card">
                <div class="task-card-header">
                    <span class="badge <?= $task['priority_info']['class'] ?>"><?= htmlspecialchars($task['priority_info']['label'], ENT_QUOTES, 'UTF-8') ?></span>
                    <strong><?= htmlspecialchars($task['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                    <span class="task-subject"><?= htmlspecialchars($task['subject'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="task-card-body">
                    <p>締切：<strong><?= htmlspecialchars($task['deadline'], ENT_QUOTES, 'UTF-8') ?></strong>
                       ／ 所要時間：<?= htmlspecialchars($task['work_hours'], ENT_QUOTES, 'UTF-8') ?>時間
                       ／ 重要度：<?= str_repeat('★', (int)$task['importance']) ?></p>
                    <p class="task-start-hint">目安として <strong><?= htmlspecialchars($task['start_date'], ENT_QUOTES, 'UTF-8') ?></strong> までに着手推奨</p>
                    <?php if (!empty($task['content'])): ?>
                        <p class="task-content"><?= nl2br(htmlspecialchars($task['content'], ENT_QUOTES, 'UTF-8')) ?></p>
                    <?php endif; ?>
                </div>
                <div class="task-card-footer">
                    <a href="dashboard.php?mode=focus&task_id=<?= (int)$task['id'] ?>">ステップを見る</a>
                    ｜
                    <a href="task_edit.php?id=<?= (int)$task['id'] ?>">編集</a>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>

<?php else: ?>

    <!-- ============ 一個集中モード：1課題を深掘り表示 ============ -->
    <div class="focus-select">
        <form action="dashboard.php" method="get" class="inline-form">
            <input type="hidden" name="mode" value="focus">
            <label for="task_id">課題を選択：</label>
            <select name="task_id" id="task_id" onchange="this.form.submit()">
                <option value="">-- 選択してください --</option>
                <?php foreach ($tasks as $t): ?>
                    <option value="<?= (int)$t['id'] ?>" <?= (isset($focus_task) && $focus_task && (int)$focus_task['id'] === (int)$t['id']) ? 'selected' : '' ?>>
                        <?= htmlspecialchars($t['subject'] . '：' . $t['title'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </form>
    </div>

    <?php if ($focus_task): ?>
        <div class="task-card focus-card">
            <div class="task-card-header">
                <span class="badge <?= $focus_task['priority_info']['class'] ?>"><?= htmlspecialchars($focus_task['priority_info']['label'], ENT_QUOTES, 'UTF-8') ?></span>
                <strong><?= htmlspecialchars($focus_task['title'], ENT_QUOTES, 'UTF-8') ?></strong>
                <span class="task-subject"><?= htmlspecialchars($focus_task['subject'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <p>締切：<strong><?= htmlspecialchars($focus_task['deadline'], ENT_QUOTES, 'UTF-8') ?></strong></p>

            <?php if (!empty($focus_steps)): ?>
                <h3>作業ステップ（締切から逆算）</h3>
                <ol class="step-list">
                    <?php foreach ($focus_steps as $step): ?>
                        <li class="<?= $step['is_done'] ? 'step-done' : '' ?>">
                            <span class="step-name"><?= htmlspecialchars($step['step_name'], ENT_QUOTES, 'UTF-8') ?></span>
                            （<?= htmlspecialchars($step['step_hours'], ENT_QUOTES, 'UTF-8') ?>時間）
                            ― <strong><?= htmlspecialchars($step['due_date'], ENT_QUOTES, 'UTF-8') ?></strong> までに完了目安
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php else: ?>
                <p class="empty-message">この課題にはまだ作業ステップが登録されていません。<a href="task_edit.php?id=<?= (int)$focus_task['id'] ?>">編集画面</a>から追加できます。</p>
            <?php endif; ?>
        </div>
    <?php elseif (!empty($_GET['task_id'])): ?>
        <p class="empty-message">指定された課題が見つかりませんでした。</p>
    <?php endif; ?>

<?php endif; ?>

<?php require __DIR__ . '/footer.php'; ?>