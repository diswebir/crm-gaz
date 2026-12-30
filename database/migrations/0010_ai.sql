-- 0010_ai.sql — FR-09 cached AI analysis reports (FR-05 BYOK)
CREATE TABLE ai_reports (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  scope ENUM('overall','rep') NOT NULL DEFAULT 'overall',
  scope_id INT UNSIGNED NULL,
  params JSON NULL,
  content MEDIUMTEXT NOT NULL,
  model VARCHAR(80) NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_ai_scope (scope, scope_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
