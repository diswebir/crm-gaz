-- Phase 1 customer tables: customers, customer_notes.
-- Target: MySQL 5.7/8.0+ / MariaDB 10.4+ (InnoDB, utf8mb4_unicode_ci)

CREATE TABLE `customers` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_type` ENUM('individual', 'organization') NOT NULL DEFAULT 'individual',
    `full_name` VARCHAR(150) NOT NULL,
    `company_name` VARCHAR(190) NULL,
    `channel` ENUM('in_person', 'online', 'b2b') NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `phone_normalized` VARCHAR(15) NOT NULL,
    `secondary_phone` VARCHAR(20) NULL,
    `national_id` VARCHAR(20) NULL,
    `email` VARCHAR(150) NULL,
    `birth_date` DATE NULL,
    `province` VARCHAR(80) NULL,
    `city` VARCHAR(80) NULL,
    `address` TEXT NULL,
    `postal_code` VARCHAR(15) NULL,
    `default_shipping_method_id` BIGINT UNSIGNED NULL,
    `assigned_to` BIGINT UNSIGNED NOT NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `notes_summary` TEXT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_cust_assigned` (`assigned_to`, `deleted_at`),
    KEY `idx_cust_phone_norm` (`phone_normalized`, `deleted_at`),
    KEY `idx_cust_national_id` (`national_id`, `deleted_at`),
    KEY `idx_cust_channel` (`channel`, `deleted_at`),
    KEY `idx_cust_type` (`customer_type`, `deleted_at`),
    CONSTRAINT `fk_cust_shipping` FOREIGN KEY (`default_shipping_method_id`) REFERENCES `shipping_methods` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_cust_assigned` FOREIGN KEY (`assigned_to`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_cust_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `customer_notes` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_id` BIGINT UNSIGNED NOT NULL,
    `author_user_id` BIGINT UNSIGNED NULL,
    `author_name_snapshot` VARCHAR(150) NOT NULL,
    `body` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_cnote_cust` (`customer_id`, `deleted_at`, `created_at`),
    CONSTRAINT `fk_cnote_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_cnote_author` FOREIGN KEY (`author_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
