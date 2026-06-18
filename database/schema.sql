CREATE TABLE IF NOT EXISTS zq_leads (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at DATETIME NOT NULL,
    twilio_from VARCHAR(80) NOT NULL DEFAULT '',
    profile_name VARCHAR(191) NOT NULL DEFAULT '',
    wa_id VARCHAR(80) NOT NULL DEFAULT '',
    interest VARCHAR(191) NOT NULL DEFAULT '',
    raw_payload LONGTEXT NULL,
    deleted_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_zq_leads_created_at (created_at),
    KEY idx_zq_leads_deleted_at (deleted_at),
    KEY idx_zq_leads_twilio_from (twilio_from)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS zq_lead_answers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    lead_id BIGINT UNSIGNED NOT NULL,
    field_key VARCHAR(191) NOT NULL,
    label VARCHAR(191) NOT NULL DEFAULT '',
    answer TEXT NULL,
    sort_order INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_zq_lead_answers_lead_field (lead_id, field_key),
    KEY idx_zq_lead_answers_field_key (field_key),
    CONSTRAINT fk_zq_lead_answers_lead
        FOREIGN KEY (lead_id) REFERENCES zq_leads (id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS zq_message_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_at DATETIME NOT NULL,
    template_key VARCHAR(191) NOT NULL DEFAULT '',
    template_sid VARCHAR(191) NOT NULL DEFAULT '',
    recipient VARCHAR(80) NOT NULL DEFAULT '',
    status VARCHAR(40) NOT NULL DEFAULT '',
    detail TEXT NULL,
    PRIMARY KEY (id),
    KEY idx_zq_message_history_created_at (created_at),
    KEY idx_zq_message_history_recipient (recipient),
    KEY idx_zq_message_history_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
