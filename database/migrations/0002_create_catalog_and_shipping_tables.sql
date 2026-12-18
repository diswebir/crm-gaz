-- Phase 1 catalog & shipping tables: shipping_methods, products, inventory_movements.
-- Target: MySQL 5.7/8.0+ / MariaDB 10.4+ (InnoDB, utf8mb4_unicode_ci)

CREATE TABLE `shipping_methods` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `code` VARCHAR(50) NULL,
    `default_fee` BIGINT NOT NULL DEFAULT 0,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_shipping_active` (`is_active`, `deleted_at`, `sort_order`),
    KEY `idx_shipping_code` (`code`, `deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `products` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `sku` VARCHAR(64) NOT NULL,
    `name` VARCHAR(190) NOT NULL,
    `description` TEXT NULL,
    `unit` VARCHAR(40) NOT NULL DEFAULT 'بسته',
    `price_retail` BIGINT NOT NULL DEFAULT 0,
    `price_online` BIGINT NOT NULL DEFAULT 0,
    `price_wholesale` BIGINT NOT NULL DEFAULT 0,
    `stock_qty` INT NOT NULL DEFAULT 0,
    `low_stock_threshold` INT NOT NULL DEFAULT 10,
    `gaz_type` VARCHAR(50) NULL,
    `nut_type` VARCHAR(50) NULL,
    `nut_percentage` TINYINT UNSIGNED NULL,
    `weight_grams` INT UNSIGNED NULL,
    `packaging_type` VARCHAR(60) NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    KEY `idx_products_sku` (`sku`, `deleted_at`),
    KEY `idx_products_active` (`is_active`, `deleted_at`),
    KEY `idx_products_name` (`name`),
    KEY `idx_products_low_stock` (`deleted_at`, `stock_qty`, `low_stock_threshold`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `inventory_movements` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `product_id` BIGINT UNSIGNED NOT NULL,
    `change_qty` INT NOT NULL,
    `qty_before` INT NOT NULL,
    `qty_after` INT NOT NULL,
    `reason` ENUM('initial', 'restock', 'invoice_deduct', 'invoice_cancel', 'damage', 'adjustment', 'import') NOT NULL,
    `reference_type` VARCHAR(50) NULL,
    `reference_id` BIGINT UNSIGNED NULL,
    `note` VARCHAR(255) NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_inv_mov_product` (`product_id`, `created_at`),
    KEY `idx_inv_mov_ref` (`reference_type`, `reference_id`),
    CONSTRAINT `fk_inv_mov_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_inv_mov_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
