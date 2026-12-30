-- 0008_b2b.sql — FR-13 organizational (B2B) profile fields on customers
ALTER TABLE customers
  ADD COLUMN economic_code VARCHAR(50) NULL AFTER national_id,
  ADD COLUMN registration_no VARCHAR(50) NULL AFTER economic_code,
  ADD COLUMN org_email VARCHAR(150) NULL AFTER registration_no,
  ADD COLUMN contact_persons JSON NULL AFTER shipping_pref,
  ADD COLUMN credit_limit BIGINT NOT NULL DEFAULT 0 AFTER contact_persons;
