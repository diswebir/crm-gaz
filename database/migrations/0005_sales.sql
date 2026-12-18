-- 0005_sales.sql — shipping methods, invoices, invoice items, atomic counters
CREATE TABLE shipping_methods (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  fee BIGINT NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO shipping_methods (name, fee, sort_order, is_active, created_at, updated_at) VALUES
('تحویل حضوری', 0, 1, 1, NOW(), NOW()),
('پیک موتوری', 0, 2, 1, NOW(), NOW()),
('پست پیشتاز', 0, 3, 1, NOW(), NOW()),
('تیپاکس', 0, 4, 1, NOW(), NOW()),
('باربری / ارسال عمده', 0, 5, 1, NOW(), NOW());

CREATE TABLE invoice_counters (
  year SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
  seq INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoices (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  number VARCHAR(40) NOT NULL UNIQUE,
  customer_id INT UNSIGNED NOT NULL,
  salesperson_id INT UNSIGNED NOT NULL,
  channel ENUM('in_person','online','b2b') NOT NULL DEFAULT 'in_person',
  subtotal BIGINT NOT NULL DEFAULT 0,
  discount_type ENUM('percent','amount') NULL,
  discount_value DECIMAL(10,2) NULL,
  discount_amount BIGINT NOT NULL DEFAULT 0,
  shipping_cost BIGINT NOT NULL DEFAULT 0,
  tax_rate DECIMAL(5,2) NOT NULL DEFAULT 10.00,
  tax_amount BIGINT NOT NULL DEFAULT 0,
  grand_total BIGINT NOT NULL DEFAULT 0,
  paid_amount BIGINT NULL,
  payment_status ENUM('paid','partial','unpaid') NOT NULL DEFAULT 'paid',
  shipping_method_id INT UNSIGNED NULL,
  tracking_code VARCHAR(120) NULL,
  delivery_status ENUM('pending','shipped','delivered','returned') NOT NULL DEFAULT 'pending',
  delivered_at DATETIME NULL,
  note VARCHAR(500) NULL,
  status ENUM('active','cancelled') NOT NULL DEFAULT 'active',
  cancelled_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_inv_customer (customer_id),
  INDEX idx_inv_salesperson (salesperson_id, created_at),
  INDEX idx_inv_created (created_at),
  INDEX idx_inv_payment (payment_status),
  INDEX idx_inv_delivery (delivery_status),
  CONSTRAINT fk_inv_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT,
  CONSTRAINT fk_inv_salesperson FOREIGN KEY (salesperson_id) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_inv_shipping FOREIGN KEY (shipping_method_id) REFERENCES shipping_methods(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE invoice_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  invoice_id BIGINT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  name_snapshot VARCHAR(200) NOT NULL,
  price_tier VARCHAR(20) NOT NULL DEFAULT 'retail',
  qty INT NOT NULL,
  unit_price BIGINT NOT NULL,
  line_discount BIGINT NOT NULL DEFAULT 0,
  line_total BIGINT NOT NULL,
  INDEX idx_items_invoice (invoice_id),
  CONSTRAINT fk_items_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
