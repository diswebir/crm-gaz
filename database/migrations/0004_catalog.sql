-- 0004_catalog.sql — products with gaz-specific attributes + stock ledger
CREATE TABLE products (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  sku VARCHAR(40) NOT NULL UNIQUE,
  barcode VARCHAR(60) NULL,
  name VARCHAR(200) NOT NULL,
  product_type ENUM('loghmeh','ardi','angabini','sugar_free','gift') NOT NULL DEFAULT 'loghmeh',
  nut_type ENUM('pistachio','almond','mixed','none') NOT NULL DEFAULT 'none',
  nut_percent TINYINT UNSIGNED NULL,
  weight_g INT UNSIGNED NULL,
  packaging VARCHAR(120) NULL,
  base_price BIGINT NOT NULL DEFAULT 0,
  price_online BIGINT NOT NULL DEFAULT 0,
  price_wholesale BIGINT NOT NULL DEFAULT 0,
  stock INT NOT NULL DEFAULT 0,
  low_stock_threshold INT NOT NULL DEFAULT 10,
  batch_no VARCHAR(60) NULL,
  expiry_date DATE NULL,
  image VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  deleted_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  CONSTRAINT chk_stock_nonneg CHECK (stock >= 0),
  INDEX idx_products_name (name),
  INDEX idx_products_type (product_type),
  INDEX idx_products_expiry (expiry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE stock_movements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  qty INT NOT NULL,
  type ENUM('purchase','sale','adjustment','cancel_restock') NOT NULL,
  reference_type VARCHAR(40) NULL,
  reference_id VARCHAR(40) NULL,
  note VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_mov_product (product_id, created_at),
  INDEX idx_mov_ref (reference_type, reference_id),
  CONSTRAINT fk_mov_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE RESTRICT,
  CONSTRAINT fk_mov_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
