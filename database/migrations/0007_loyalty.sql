-- 0007_loyalty.sql — FR-06 configurable loyalty tiers (computed tier from LTV/orders)
CREATE TABLE loyalty_tiers (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name_fa VARCHAR(60) NOT NULL,
  min_spend BIGINT NOT NULL DEFAULT 0,
  min_orders INT UNSIGNED NOT NULL DEFAULT 0,
  discount_pct DECIMAL(5,2) NULL,
  color VARCHAR(30) NOT NULL DEFAULT 'slate',
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO loyalty_tiers (name_fa, min_spend, min_orders, discount_pct, color, sort_order, created_at) VALUES
('برنزی', 0, 0, NULL, 'amber', 1, NOW()),
('نقره‌ای', 300000000, 3, 2.00, 'slate', 2, NOW()),
('طلایی', 800000000, 8, 4.00, 'saffron', 3, NOW()),
('VIP', 2000000000, 15, 7.00, 'pistachio', 4, NOW());
