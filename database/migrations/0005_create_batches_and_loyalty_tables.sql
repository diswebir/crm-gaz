-- Phase 2 tables: product_batches, loyalty_tiers, customer_tags, customer_tag_links, customer_followups.
-- Target: MySQL 5.7/8.0+ / MariaDB 10.4+ (InnoDB, utf8mb4_unicode_ci)

CREATE TABLE `product_batches` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `product_id` BIGINT UNSIGNED NOT NULL,
    `batch_code` VARCHAR(80) NOT NULL,
    `produced_date` DATE NULL,
    `expiry_date` DATE NOT NULL,
    `initial_qty` INT NOT NULL DEFAULT 0,
    `remaining_qty` INT NOT NULL DEFAULT 0,
    `notes` VARCHAR(255) NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_pbatch_prod` (`product_id`, `deleted_at`, `expiry_date`),
    KEY `idx_pbatch_expiry` (`expiry_date`, `remaining_qty`, `deleted_at`),
    CONSTRAINT `fk_pbatch_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_pbatch_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `loyalty_tiers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(60) NOT NULL,
    `name_fa` VARCHAR(100) NOT NULL,
    `color_hex` VARCHAR(20) NOT NULL DEFAULT '#64748b',
    `min_spend` BIGINT NOT NULL DEFAULT 0,
    `min_orders` INT NOT NULL DEFAULT 0,
    `discount_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `priority` INT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_ltier_slug` (`slug`),
    KEY `idx_ltier_priority` (`is_active`, `priority`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `customer_tags` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `slug` VARCHAR(60) NOT NULL,
    `name_fa` VARCHAR(100) NOT NULL,
    `color_hex` VARCHAR(20) NOT NULL DEFAULT '#059669',
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_ctag_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `customer_tag_links` (
    `customer_id` BIGINT UNSIGNED NOT NULL,
    `tag_id` BIGINT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`customer_id`, `tag_id`),
    KEY `idx_ctlink_tag` (`tag_id`),
    CONSTRAINT `fk_ctlink_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ctlink_tag` FOREIGN KEY (`tag_id`) REFERENCES `customer_tags` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `customer_followups` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_id` BIGINT UNSIGNED NOT NULL,
    `assigned_to` BIGINT UNSIGNED NOT NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `followup_type` ENUM('call', 'meeting', 'message', 'other') NOT NULL DEFAULT 'call',
    `title` VARCHAR(190) NOT NULL,
    `notes` TEXT NULL,
    `due_at` DATETIME NOT NULL,
    `status` ENUM('pending', 'done', 'cancelled') NOT NULL DEFAULT 'pending',
    `outcome` TEXT NULL,
    `completed_at` DATETIME NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_cfup_assigned_status` (`assigned_to`, `status`, `due_at`, `deleted_at`),
    KEY `idx_cfup_customer` (`customer_id`, `deleted_at`, `due_at`),
    CONSTRAINT `fk_cfup_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cfup_assigned` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cfup_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `customers` ADD COLUMN `loyalty_tier_id` BIGINT UNSIGNED NULL AFTER `assigned_to`;
ALTER TABLE `customers` ADD KEY `idx_cust_loyalty` (`loyalty_tier_id`);
