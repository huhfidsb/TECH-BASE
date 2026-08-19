<?php
/**
 * functions.php
 * ----------------------------------------
 * 複数画面で使い回す自作関数をここにまとめる。
 *
 * メリット：
 * ・dashboard.php や task_add.php など複数の画面で同じロジックを
 *   コピペせずに済む（修正が1箇所で完結する＝保守性UP）
 * ・「優先度の計算方法」「逆算の計算方法」がここを見ればすぐ分かる（視認性UP）
 * ----------------------------------------
 */

/**
 * 締切までの残り日数から優先度スコアを計算する
 *
 * @param string $deadline   締切日 (YYYY-MM-DD)
 * @param int    $importance 重要度 (1〜5)
 * @return int   優先度スコア（大きいほど優先度が高い）
 */
function calc_priority(string $deadline, int $importance): int
{
    $today = new DateTime('today');
    $deadline_date = new DateTime($deadline);
    $diff_days = (int)$today->diff($deadline_date)->format('%r%a'); // 残り日数（過ぎていれば負の数）

    if ($diff_days < 0) {
        // 締切超過は最優先扱い
        return 999;
    }

    // 残り日数が少ないほど、重要度が高いほどスコアが上がる
    // 例：残り3日・重要度5 → スコア高
    $base_score = max(0, 30 - $diff_days); // 残り日数が少ないほど高得点（30日以上先は0）
    return $base_score + ($importance * 5);
}

/**
 * 優先度スコアに応じたラベルとCSSクラス名を返す（表示用）
 *
 * @param int $score calc_priority() の戻り値
 * @return array{label: string, class: string}
 */
function priority_label(int $score): array
{
    if ($score >= 999) {
        return ['label' => '締切超過', 'class' => 'priority-overdue'];
    } elseif ($score >= 40) {
        return ['label' => '急ぎ', 'class' => 'priority-high'];
    } elseif ($score >= 20) {
        return ['label' => 'やや急ぎ', 'class' => 'priority-mid'];
    } else {
        return ['label' => '余裕あり', 'class' => 'priority-low'];
    }
}

/**
 * 締切日と所要時間から「着手すべき日」を逆算する
 *
 * @param string $deadline        締切日 (YYYY-MM-DD)
 * @param float  $work_hours      合計所要時間
 * @param float  $hours_per_day   1日あたりに充てられる作業時間（デフォルト1時間）
 * @return string  着手すべき日 (YYYY-MM-DD)
 */
function calc_start_date(string $deadline, float $work_hours, float $hours_per_day = 1.0): string
{
    if ($hours_per_day <= 0) {
        $hours_per_day = 1.0;
    }
    $days_needed = (int)ceil($work_hours / $hours_per_day);

    $deadline_date = new DateTime($deadline);
    $deadline_date->modify("-{$days_needed} days");

    return $deadline_date->format('Y-m-d');
}

/**
 * 課題の作業ステップ配列から、各ステップの「着手すべき日」を
 * 締切から逆算して一覧で返す（後ろのステップから逆算していく）
 *
 * @param string $deadline 締切日 (YYYY-MM-DD)
 * @param array  $steps    [['step_name' => '本文作成', 'step_hours' => 2.0], ...] 実施順
 * @param float  $hours_per_day 1日あたりの作業時間
 * @return array 各ステップに 'due_date'（そのステップを終えるべき日）を付与した配列
 */
function calc_step_schedule(string $deadline, array $steps, float $hours_per_day = 1.0): array
{
    $cursor = new DateTime($deadline);
    $result = [];

    // 最後のステップ（確認など）から逆順にたどり、締切に一番近いステップから日付を割り当てる
    $reversed = array_reverse($steps);
    foreach ($reversed as $step) {
        $days_needed = max(1, (int)ceil($step['step_hours'] / $hours_per_day));
        $due = clone $cursor;
        $result[] = [
            'step_name'  => $step['step_name'],
            'step_hours' => $step['step_hours'],
            'due_date'   => $due->format('Y-m-d'),
        ];
        $cursor->modify("-{$days_needed} days");
    }

    // 実施順（古い→新しい）に戻す
    return array_reverse($result);
}

/**
 * ログイン済みかどうかをチェックし、未ログインならログイン画面へリダイレクトする
 * （各画面の先頭で require_login(); を呼ぶだけで使える）
 */
function require_login(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['user_id'])) {
        header('Location: login.php');
        exit;
    }
}