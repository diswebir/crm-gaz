-- 0011_jobs.sql — FR-17 bot message queue (Bale-first, Telegram optional) + retry
CREATE TABLE jobs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  type VARCHAR(40) NOT NULL,
  payload JSON NOT NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  max_attempts INT UNSIGNED NOT NULL DEFAULT 5,
  next_attempt_at DATETIME NOT NULL,
  status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  last_error TEXT NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_jobs_due (status, next_attempt_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
