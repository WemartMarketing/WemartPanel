-- Personalização do painel: cria a tabela de preferências.
-- Não altera nem apaga dados existentes e pode ser executada mais de uma vez.

CREATE TABLE IF NOT EXISTS wsp_settings (
    setting_key VARCHAR(60) NOT NULL,
    setting_value TEXT NOT NULL COMMENT 'JSON',
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
