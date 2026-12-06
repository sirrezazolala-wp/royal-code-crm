-- Royal Code CRM: schema v1 (InnoDB, utf8mb4). All datetimes are stored in UTC.
CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(50) NOT NULL,
  display_name VARCHAR(100) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','member') NOT NULL DEFAULT 'member',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  failed_login_count INT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE leads (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(120) NOT NULL,
  business_name VARCHAR(160) NULL,
  mobile VARCHAR(20) NOT NULL,
  instagram_handle VARCHAR(60) NULL,
  instagram_url VARCHAR(255) NULL,
  website_url VARCHAR(255) NULL,
  source VARCHAR(80) NULL,
  preferred_channel VARCHAR(20) NULL,
  preferred_time VARCHAR(120) NULL,
  consent_contact TINYINT(1) NULL,
  requested_at DATETIME NOT NULL,
  owner_id INT UNSIGNED NULL,
  stage TINYINT UNSIGNED NOT NULL,
  stage_changed_at DATETIME NOT NULL,
  next_action VARCHAR(255) NULL,
  next_action_due_at DATETIME NULL,
  consultation_at DATETIME NULL,
  project_started_at DATETIME NULL,
  archived_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_leads_mobile (mobile),
  KEY idx_leads_handle (instagram_handle),
  KEY idx_leads_stage (stage, archived_at),
  KEY idx_leads_due (next_action_due_at),
  KEY idx_leads_consult (consultation_at),
  KEY idx_leads_owner (owner_id),
  CONSTRAINT fk_leads_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE SET NULL,
  CONSTRAINT fk_leads_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- اطلاعات نیازسنجی: یک ردیف برای هر پرونده. مقدار نامعلوم NULL است.
CREATE TABLE lead_needs (
  lead_id INT UNSIGNED NOT NULL,
  business_type TEXT NULL,
  orders_estimate VARCHAR(255) NULL,
  order_management TEXT NULL,
  payment_methods TEXT NULL,
  inventory_management TEXT NULL,
  shipping_methods TEXT NULL,
  current_problems TEXT NULL,
  launch_goal TEXT NULL,
  essential_needs TEXT NULL,
  expectations TEXT NULL,
  budget_toman BIGINT UNSIGNED NULL,
  final_decision_maker VARCHAR(255) NULL,
  future_manager VARCHAR(255) NULL,
  limitations TEXT NULL,
  missing_info TEXT NULL,
  suggested_package_code VARCHAR(30) NULL,
  package_reason TEXT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (lead_id),
  CONSTRAINT fk_needs_lead FOREIGN KEY (lead_id) REFERENCES leads (id) ON DELETE CASCADE,
  CONSTRAINT fk_needs_user FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE interactions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id INT UNSIGNED NOT NULL,
  type VARCHAR(20) NOT NULL,
  channel VARCHAR(20) NULL,
  outcome VARCHAR(20) NULL,
  result VARCHAR(255) NULL,
  summary TEXT NULL,
  next_action VARCHAR(255) NULL,
  next_action_due_at DATETIME NULL,
  occurred_at DATETIME NOT NULL,
  from_stage TINYINT UNSIGNED NULL,
  to_stage TINYINT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_interactions_lead_time (lead_id, occurred_at),
  KEY idx_interactions_time (occurred_at),
  CONSTRAINT fk_interactions_lead FOREIGN KEY (lead_id) REFERENCES leads (id) ON DELETE CASCADE,
  CONSTRAINT fk_interactions_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE proposals (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id INT UNSIGNED NOT NULL,
  status VARCHAR(20) NOT NULL,
  decided_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_proposals_lead (lead_id),
  KEY idx_proposals_status (status),
  CONSTRAINT fk_proposals_lead FOREIGN KEY (lead_id) REFERENCES leads (id) ON DELETE CASCADE,
  CONSTRAINT fk_proposals_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- هر نسخه، عکس فوری قیمت و شرایط است؛ تغییر تعرفه‌ها نسخه‌های قبلی را تغییر نمی‌دهد.
CREATE TABLE proposal_versions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  proposal_id INT UNSIGNED NOT NULL,
  version_no SMALLINT UNSIGNED NOT NULL,
  package_code VARCHAR(30) NOT NULL,
  package_name VARCHAR(60) NOT NULL,
  price_toman BIGINT UNSIGNED NOT NULL,
  delivery_working_days SMALLINT UNSIGNED NOT NULL,
  payment_terms TEXT NOT NULL,
  inclusions TEXT NOT NULL,
  exclusions TEXT NOT NULL,
  dependencies TEXT NOT NULL,
  customer_name VARCHAR(120) NOT NULL,
  business_name VARCHAR(160) NULL,
  mobile VARCHAR(20) NOT NULL,
  problem_summary TEXT NULL,
  goals TEXT NULL,
  package_reason TEXT NULL,
  internal_note TEXT NULL,
  issued_at DATETIME NULL,
  valid_until DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_proposal_versions (proposal_id, version_no),
  CONSTRAINT fk_pv_proposal FOREIGN KEY (proposal_id) REFERENCES proposals (id) ON DELETE CASCADE,
  CONSTRAINT fk_pv_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- جدول تکمیلی: چک‌لیست شروع پروژه باید قابل ممیزی باشد (چه کسی، کی تأیید کرده است).
CREATE TABLE project_start_checks (
  lead_id INT UNSIGNED NOT NULL,
  check_code VARCHAR(40) NOT NULL,
  confirmed_by INT UNSIGNED NULL,
  confirmed_at DATETIME NOT NULL,
  PRIMARY KEY (lead_id, check_code),
  CONSTRAINT fk_psc_lead FOREIGN KEY (lead_id) REFERENCES leads (id) ON DELETE CASCADE,
  CONSTRAINT fk_psc_user FOREIGN KEY (confirmed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
