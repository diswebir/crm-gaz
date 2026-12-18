-- Phase 1 invoice tables: invoice_sequences, invoices, invoice_items.
-- Target: MySQL 5.7/8.0+ / MariaDB 10.4+ (InnoDB, utf8mb4_unicode_ci)

CREATE TABLE `invoice_sequences` (
    `doc_type` ENUM('invoice', 'proforma') NOT NULL,
    `jalali_year` SMALLINT UNSIGNED NOT NULL,
    `last_number` INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`doc_type`, `jalali_year`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoices` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_number` VARCHAR(40) NOT NULL,
    `doc_type` ENUM('proforma', 'invoice') NOT NULL,
    `status` ENUM('draft', 'finalized', 'cancelled') NOT NULL,
    `payment_status` ENUM('unpaid', 'partial', 'paid') NOT NULL DEFAULT 'unpaid',
    `paid_amount` BIGINT NOT NULL DEFAULT 0,
    `customer_id` BIGINT UNSIGNED NOT NULL,
    `customer_name_snapshot` VARCHAR(190) NOT NULL,
    `customer_type_snapshot` ENUM('individual', 'organization') NOT NULL,
    `customer_phone_snapshot` VARCHAR(20) NOT NULL,
    `salesperson_id` BIGINT UNSIGNED NOT NULL,
    `salesperson_name_snapshot` VARCHAR(150) NOT NULL,
    `created_by` BIGINT UNSIGNED NULL,
    `channel` ENUM('in_person', 'online', 'b2b') NOT NULL,
    `currency_code` VARCHAR(10) NOT NULL DEFAULT 'IRT',
    `subtotal` BIGINT NOT NULL DEFAULT 0,
    `discount_amount` BIGINT NOT NULL DEFAULT 0,
    `tax_percent` DECIMAL(5, 2) NOT NULL DEFAULT 0.00,
    `tax_amount` BIGINT NOT NULL DEFAULT 0,
    `shipping_method_id` BIGINT UNSIGNED NULL,
    `shipping_method_name_snapshot` VARCHAR(120) NULL,
    `shipping_fee` BIGINT NOT NULL DEFAULT 0,
    `tracking_code` VARCHAR(100) NULL,
    `delivery_status` ENUM('pending', 'preparing', 'shipped', 'delivered', 'returned') NOT NULL DEFAULT 'pending',
    `grand_total` BIGINT NOT NULL DEFAULT 0,
    `notes` TEXT NULL,
    `issued_at` DATETIME NOT NULL,
    `finalized_at` DATETIME NULL,
    `cancelled_at` DATETIME NULL,
    `cancel_reason` VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL,
    `updated_at` DATETIME NOT NULL,
    `deleted_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_invoices_number` (`invoice_number`),
    KEY `idx_inv_customer` (`customer_id`, `deleted_at`),
    KEY `idx_inv_salesperson` (`salesperson_id`, `status`, `issued_at`),
    KEY `idx_inv_status` (`doc_type`, `status`, `deleted_at`),
    KEY `idx_inv_issued` (`issued_at`),
    CONSTRAINT `fk_inv_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_inv_salesperson` FOREIGN KEY (`salesperson_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_inv_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_inv_shipping` FOREIGN KEY (`shipping_method_id`) REFERENCES `shipping_methods` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `invoice_items` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_id` BIGINT UNSIGNED NOT NULL,
    `product_id` BIGINT UNSIGNED NULL,
    `product_sku_snapshot` VARCHAR(64) NOT NULL,
    `product_name_snapshot` VARCHAR(190) NOT NULL,
    `product_unit_snapshot` VARCHAR(40) NOT NULL,
    `quantity` INT UNSIGNED NOT NULL,
    `unit_price` BIGINT NOT NULL,
    `discount_amount` BIGINT NOT NULL DEFAULT 0,
    `line_total` BIGINT NOT NULL,
    `sort_order` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_inv_item_invoice` (`invoice_id`),
    KEY `idx_inv_item_product` (`product_id`),
    CONSTRAINT `fk_inv_item_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_inv_item_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
