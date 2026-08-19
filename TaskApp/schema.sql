-- ユーザー情報
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,          -- password_hash() で保存
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
)

-- 課題情報
CREATE TABLE IF NOT EXISTS tasks (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,                    -- 誰の課題か（usersと紐付け）
  title VARCHAR(100) NOT NULL,             -- 課題名
  subject VARCHAR(100) NOT NULL,           -- 授業名
  deadline DATE NOT NULL,                  -- 締切日
  work_hours DECIMAL(4,1) NOT NULL DEFAULT 0,  -- 所要時間（合計、時間）
  importance TINYINT NOT NULL DEFAULT 3,   -- 重要度 1〜5
  content TEXT,                            -- 課題内容（textarea、改行あり）
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
)

-- 作業ステップ
CREATE TABLE IF NOT EXISTS task_steps (
  id INT AUTO_INCREMENT PRIMARY KEY,
  task_id INT NOT NULL,                    -- どの課題のステップか
  step_name VARCHAR(100) NOT NULL,         -- 例：資料収集、構成作成
  step_hours DECIMAL(4,1) NOT NULL DEFAULT 0,  -- そのステップの所要時間
  step_order TINYINT NOT NULL DEFAULT 0,   -- 表示順（1,2,3...）
  is_done TINYINT(1) NOT NULL DEFAULT 0,   -- 完了フラグ（0:未完了 1:完了）
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
)