-- Phase 2 communication tables: announcements, announcement_reads, bot_logs.
-- (Note: `jobs` table is already created in 0001_create_core_tables.sql)
-- Target: MySQL 5.7/8.0+ / MariaDB 10.4+ (InnoDB, utf8mb4_unicode_ci)

CREATE TABLE `announcements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `title` VARCHAR(190) NOT NULL,
    `body` TEXT NOT NULL,
    `priority` ENUM('normal', 'important', 'urgent') NOT NULL DEFAULT 'normal',
    `target_type` ENUM('all', 'role', 'user') NOT NULL DEFAULT 'all',
    `target_role_id` BIGINT UNSIGNED NULL,
    `target_user_id` BIGINT UNSIGNED NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `author_name_snapshot` VARCHAR(150) NOT NULL,
    `expires_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_ann_target` (`target_type`, `deleted_at`, `created_at`),
    CONSTRAINT `fk_ann_role` FOREIGN KEY (`target_role_id`) REFERENCES `roles` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_ann_user` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ann_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `announcement_reads` (
    `announcement_id` BIGINT UNSIGNED NOT NULL,
    `user_id` BIGINT UNSIGNED NOT NULL,
    `read_at` DATETIME NOT NULL,
    PRIMARY KEY (`announcement_id`, `user_id`),
    KEY `idx_annread_user` (`user_id`),
    CONSTRAINT `fk_annread_ann` FOREIGN KEY (`announcement_id`) REFERENCES `announcements` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_annread_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `bot_logs` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `provider` ENUM('bale', 'telegram') NOT NULL,
    `event_type` VARCHAR(80) NOT NULL,
    `chat_id` VARCHAR(100) NOT NULL,
    `status` ENUM('sent', 'failed') NOT NULL,
    `http_status` INT NULL,
    `message_preview` VARCHAR(255) NULL,
    `error_message` TEXT NULL,
    `job_id` BIGINT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_botlog_created` (`provider`, `status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
