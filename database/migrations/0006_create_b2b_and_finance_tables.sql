-- Phase 2 B2B & finance tables: organization_profiles, organization_contacts, installment_plans, installments, checks.
-- Target: MySQL 5.7/8.0+ / MariaDB 10.4+ (InnoDB, utf8mb4_unicode_ci)

CREATE TABLE `organization_profiles` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_id` BIGINT UNSIGNED NOT NULL,
    `national_org_id` VARCHAR(20) NULL,
    `economic_code` VARCHAR(30) NULL,
    `registration_number` VARCHAR(40) NULL,
    `credit_limit` BIGINT NOT NULL DEFAULT 0,
    `custom_discount_percent` DECIMAL(5,2) NOT NULL DEFAULT 0.00,
    `website` VARCHAR(190) NULL,
    `notes` TEXT NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_orgprof_customer` (`customer_id`),
    CONSTRAINT `fk_orgprof_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `organization_contacts` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_id` BIGINT UNSIGNED NOT NULL,
    `full_name` VARCHAR(150) NOT NULL,
    `job_title` VARCHAR(120) NULL,
    `phone` VARCHAR(25) NOT NULL,
    `email` VARCHAR(150) NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_orgcont_customer` (`customer_id`),
    CONSTRAINT `fk_orgcont_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `installment_plans` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_id` BIGINT UNSIGNED NOT NULL,
    `down_payment` BIGINT NOT NULL DEFAULT 0,
    `installment_count` INT NOT NULL,
    `notes` VARCHAR(255) NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_iplan_invoice` (`invoice_id`),
    CONSTRAINT `fk_iplan_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_iplan_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `installments` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `plan_id` BIGINT UNSIGNED NOT NULL,
    `invoice_id` BIGINT UNSIGNED NOT NULL,
    `sequence_no` INT NOT NULL,
    `amount` BIGINT NOT NULL,
    `due_date` DATE NOT NULL,
    `status` ENUM('pending', 'paid', 'overdue', 'cancelled') NOT NULL DEFAULT 'pending',
    `paid_at` DATETIME NULL,
    `notes` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_inst_invoice` (`invoice_id`, `deleted_at`, `sequence_no`),
    KEY `idx_inst_due` (`status`, `due_date`, `deleted_at`),
    CONSTRAINT `fk_inst_plan` FOREIGN KEY (`plan_id`) REFERENCES `installment_plans` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_inst_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `checks` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_id` BIGINT UNSIGNED NOT NULL,
    `customer_id` BIGINT UNSIGNED NOT NULL,
    `check_number` VARCHAR(60) NOT NULL,
    `sayadi_id` VARCHAR(20) NOT NULL,
    `bank_name` VARCHAR(100) NOT NULL,
    `branch_name` VARCHAR(100) NULL,
    `drawer_name` VARCHAR(150) NOT NULL,
    `amount` BIGINT NOT NULL,
    `due_date` DATE NOT NULL,
    `status` ENUM('pending', 'cleared', 'bounced', 'returned') NOT NULL DEFAULT 'pending',
    `image_filename` VARCHAR(120) NULL,
    `notes` VARCHAR(255) NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_chk_invoice` (`invoice_id`, `deleted_at`),
    KEY `idx_chk_sayadi` (`sayadi_id`),
    KEY `idx_chk_status_due` (`status`, `due_date`, `deleted_at`),
    CONSTRAINT `fk_chk_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_chk_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_chk_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
