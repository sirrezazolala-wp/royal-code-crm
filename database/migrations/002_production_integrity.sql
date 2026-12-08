-- Migration 002: additive operational fields for CRM 0.4.0; no existing customer data is deleted.
ALTER TABLE leads
  MODIFY COLUMN full_name VARCHAR(120) NULL,
  MODIFY COLUMN mobile VARCHAR(20) NULL,
  ADD COLUMN consent_status VARCHAR(20) NOT NULL DEFAULT 'unknown' AFTER consent_contact,
  ADD COLUMN consent_recorded_at DATETIME NULL AFTER consent_status,
  ADD COLUMN consent_channel VARCHAR(20) NULL AFTER consent_recorded_at,
  ADD COLUMN consent_note TEXT NULL AFTER consent_channel,
  ADD COLUMN consent_recorded_by INT UNSIGNED NULL AFTER consent_note,
  ADD COLUMN next_action_source VARCHAR(20) NOT NULL DEFAULT 'manual' AFTER next_action_due_at,
  ADD COLUMN next_action_external TINYINT(1) NOT NULL DEFAULT 0 AFTER next_action_source;

UPDATE leads SET consent_status = CASE
  WHEN consent_contact = 1 THEN 'granted'
  WHEN consent_contact = 0 THEN 'denied'
  ELSE 'unknown'
END;

ALTER TABLE leads
  ADD CONSTRAINT fk_leads_consent_user FOREIGN KEY (consent_recorded_by) REFERENCES users (id) ON DELETE SET NULL;

ALTER TABLE users
  ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER last_login_at;

ALTER TABLE interactions
  ADD COLUMN proposal_version_id INT UNSIGNED NULL AFTER lead_id,
  ADD COLUMN proposal_attempt TINYINT UNSIGNED NULL AFTER proposal_version_id,
  ADD KEY idx_interactions_proposal_version (proposal_version_id),
  ADD CONSTRAINT fk_interactions_proposal_version FOREIGN KEY (proposal_version_id) REFERENCES proposal_versions (id) ON DELETE SET NULL;

ALTER TABLE proposals
  ADD COLUMN accepted_version_id INT UNSIGNED NULL AFTER decided_at,
  ADD CONSTRAINT fk_proposals_accepted_version FOREIGN KEY (accepted_version_id) REFERENCES proposal_versions (id) ON DELETE SET NULL;

ALTER TABLE proposal_versions
  MODIFY COLUMN customer_name VARCHAR(120) NULL,
  MODIFY COLUMN mobile VARCHAR(20) NULL;

UPDATE proposals AS p
SET accepted_version_id = (
  SELECT v.id FROM proposal_versions AS v
  WHERE v.proposal_id = p.id AND v.issued_at IS NOT NULL
  ORDER BY v.version_no DESC LIMIT 1
)
WHERE p.status = 'accepted' AND p.accepted_version_id IS NULL;

CREATE TABLE lead_consent_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id INT UNSIGNED NOT NULL,
  consent_status VARCHAR(20) NOT NULL,
  consent_channel VARCHAR(20) NULL,
  note TEXT NULL,
  recorded_by INT UNSIGNED NULL,
  recorded_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_consent_events_lead_time (lead_id, recorded_at),
  CONSTRAINT fk_consent_events_lead FOREIGN KEY (lead_id) REFERENCES leads (id) ON DELETE CASCADE,
  CONSTRAINT fk_consent_events_user FOREIGN KEY (recorded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE project_start_check_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lead_id INT UNSIGNED NOT NULL,
  check_code VARCHAR(40) NOT NULL,
  is_confirmed TINYINT(1) NOT NULL,
  actor_id INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  occurred_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_start_check_events_lead_time (lead_id, occurred_at),
  CONSTRAINT fk_start_check_events_lead FOREIGN KEY (lead_id) REFERENCES leads (id) ON DELETE CASCADE,
  CONSTRAINT fk_start_check_events_user FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO project_start_check_events (lead_id, check_code, is_confirmed, actor_id, occurred_at)
SELECT lead_id, check_code, 1, confirmed_by, confirmed_at FROM project_start_checks;

CREATE TABLE login_rate_limits (
  key_hash CHAR(64) NOT NULL,
  window_started_at DATETIME NOT NULL,
  attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
  blocked_until DATETIME NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (key_hash),
  KEY idx_login_rate_limits_blocked (blocked_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE company_holidays (
  holiday_date DATE NOT NULL,
  title VARCHAR(120) NOT NULL,
  kind VARCHAR(20) NOT NULL DEFAULT 'company',
  source VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL,
  PRIMARY KEY (holiday_date),
  CONSTRAINT fk_company_holidays_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE calendar_years (
  year SMALLINT UNSIGNED NOT NULL,
  official_holidays_complete TINYINT(1) NOT NULL DEFAULT 0,
  verified_by INT UNSIGNED NULL,
  verified_at DATETIME NULL,
  PRIMARY KEY (year),
  CONSTRAINT fk_calendar_years_user FOREIGN KEY (verified_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
