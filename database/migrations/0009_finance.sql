-- 0009_finance.sql — FR-14 installment plans + Sayadi checks
CREATE TABLE installment_plans (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  invoice_id BIGINT UNSIGNED NULL,
  down_payment BIGINT NOT NULL DEFAULT 0,
  installment_count INT UNSIGNED NOT NULL,
  total_amount BIGINT NOT NULL DEFAULT 0,
  note VARCHAR(500) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_plan_customer (customer_id),
  INDEX idx_plan_invoice (invoice_id),
  CONSTRAINT fk_plan_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_plan_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE installments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NOT NULL,
  seq INT UNSIGNED NOT NULL,
  amount BIGINT NOT NULL,
  due_date DATE NOT NULL,
  status ENUM('pending','paid','overdue') NOT NULL DEFAULT 'pending',
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_inst_plan (plan_id, seq),
  INDEX idx_inst_due (due_date, status),
  CONSTRAINT fk_inst_plan FOREIGN KEY (plan_id) REFERENCES installment_plans(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE checks (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  invoice_id BIGINT UNSIGNED NULL,
  sayadi_id VARCHAR(16) NULL,
  serial VARCHAR(30) NULL,
  bank VARCHAR(60) NULL,
  branch VARCHAR(60) NULL,
  amount BIGINT NOT NULL,
  issuer VARCHAR(150) NULL,
  due_date DATE NOT NULL,
  status ENUM('pending','cleared','bounced','returned') NOT NULL DEFAULT 'pending',
  image VARCHAR(255) NULL,
  note VARCHAR(500) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_checks_customer (customer_id),
  INDEX idx_checks_due (due_date, status),
  INDEX idx_checks_sayadi (sayadi_id),
  CONSTRAINT fk_checks_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_checks_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
