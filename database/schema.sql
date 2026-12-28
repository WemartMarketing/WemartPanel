-- Wemart Society Painel: estrutura do banco (MySQL 5.7+ / MariaDB 10.3+)
-- Pode ser importado pelo phpMyAdmin. É seguro executar novamente: nada é apagado.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS wsp_accounts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    meta_account_id VARCHAR(32) NOT NULL COMMENT 'Somente dígitos, sem o prefixo act_',
    token_encrypted TEXT NOT NULL COMMENT 'AES-256-GCM; a chave fica fora do banco',
    token_expires_at DATETIME NULL,
    meta_name VARCHAR(190) NULL,
    currency CHAR(3) NOT NULL DEFAULT 'BRL',
    timezone_name VARCHAR(64) NOT NULL DEFAULT 'America/Sao_Paulo',
    status VARCHAR(20) NOT NULL DEFAULT 'connected' COMMENT 'connected, auth_error, permission_error, rate_limited, error',
    last_error VARCHAR(500) NULL,
    last_synced_at DATETIME NULL,
    retry_after DATETIME NULL COMMENT 'Não consultar a Meta automaticamente antes deste horário (UTC)',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_wsp_accounts_meta (meta_account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wsp_classification_settings (
    id TINYINT UNSIGNED NOT NULL,
    blue_max DECIMAL(12,2) NOT NULL,
    green_max DECIMAL(12,2) NOT NULL,
    yellow_max DECIMAL(12,2) NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO wsp_classification_settings (id, blue_max, green_max, yellow_max, updated_at)
VALUES (1, 20.00, 30.00, 50.00, UTC_TIMESTAMP());

CREATE TABLE IF NOT EXISTS wsp_campaign_settings (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_id INT UNSIGNED NOT NULL,
    campaign_id VARCHAR(32) NOT NULL,
    campaign_name VARCHAR(400) NOT NULL DEFAULT '',
    blue_max DECIMAL(12,2) NULL COMMENT 'NULL = usa os limites globais',
    green_max DECIMAL(12,2) NULL,
    yellow_max DECIMAL(12,2) NULL,
    result_type VARCHAR(190) NULL COMMENT 'NULL = detecção automática do tipo de resultado',
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_wsp_campaign (account_id, campaign_id),
    CONSTRAINT fk_wsp_campaign_account FOREIGN KEY (account_id) REFERENCES wsp_accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wsp_metrics_cache (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_id INT UNSIGNED NOT NULL,
    cache_key VARCHAR(100) NOT NULL COMMENT 'Tipo de consulta + período + filtro de status',
    payload MEDIUMTEXT NOT NULL,
    fetched_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_wsp_cache (account_id, cache_key),
    KEY idx_wsp_cache_fetched (fetched_at),
    CONSTRAINT fk_wsp_cache_account FOREIGN KEY (account_id) REFERENCES wsp_accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wsp_sync_log (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    account_id INT UNSIGNED NULL,
    event VARCHAR(40) NOT NULL,
    level VARCHAR(10) NOT NULL,
    error_code VARCHAR(30) NULL,
    message VARCHAR(500) NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_wsp_log_created (created_at),
    KEY idx_wsp_log_account (account_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS wsp_settings (
    setting_key VARCHAR(60) NOT NULL,
    setting_value TEXT NOT NULL COMMENT 'JSON',
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
