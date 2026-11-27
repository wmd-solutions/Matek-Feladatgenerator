-- =============================================================================
-- Fájl: database/schema.sql
-- Funkció: Hibrid adatbázis séma (SQLite 3 WAL és MariaDB / MySQL utf8mb4).
--          A DatabaseManager automatikusan végrehajtja és dialektushoz igazítja.
-- =============================================================================

CREATE TABLE IF NOT EXISTS app_settings (
    setting_key VARCHAR(100) NOT NULL PRIMARY KEY,
    setting_value TEXT NOT NULL,
    updated_at VARCHAR(32) NOT NULL
);

CREATE TABLE IF NOT EXISTS ai_jobs (
    id VARCHAR(36) NOT NULL PRIMARY KEY,
    worksheet_id VARCHAR(64) NOT NULL,
    status VARCHAR(24) NOT NULL DEFAULT 'pending',
    progress INT NOT NULL DEFAULT 0,
    total_pages INT NOT NULL DEFAULT 1,
    completed_pages INT NOT NULL DEFAULT 0,
    current_model VARCHAR(80) DEFAULT NULL,
    model_attempt_idx INT NOT NULL DEFAULT 0,
    status_message VARCHAR(255) NOT NULL DEFAULT '',
    params_json TEXT NOT NULL,
    pages_json LONGTEXT DEFAULT NULL,
    used_models_json TEXT DEFAULT NULL,
    error_message TEXT DEFAULT NULL,
    worker_token VARCHAR(64) NOT NULL,
    locked_until BIGINT NOT NULL DEFAULT 0,
    heartbeat_at BIGINT NOT NULL DEFAULT 0,
    created_at VARCHAR(32) NOT NULL,
    updated_at VARCHAR(32) NOT NULL
);

CREATE INDEX idx_ai_jobs_status_created ON ai_jobs (status, created_at);

CREATE TABLE IF NOT EXISTS saved_worksheets (
    id VARCHAR(36) NOT NULL PRIMARY KEY,
    client_token VARCHAR(64) NOT NULL,
    worksheet_id VARCHAR(64) NOT NULL,
    worksheet_title VARCHAR(150) NOT NULL,
    category VARCHAR(100) NOT NULL,
    page_count INT NOT NULL DEFAULT 1,
    params_json TEXT NOT NULL,
    pages_html_json LONGTEXT NOT NULL,
    created_at VARCHAR(32) NOT NULL
);

CREATE INDEX idx_saved_ws_client_created ON saved_worksheets (client_token, created_at);

CREATE TABLE IF NOT EXISTS progress_profiles (
    client_token VARCHAR(64) NOT NULL PRIMARY KEY,
    points INT NOT NULL DEFAULT 0,
    streaks INT NOT NULL DEFAULT 0,
    completed_count INT NOT NULL DEFAULT 0,
    updated_at VARCHAR(32) NOT NULL
);

CREATE TABLE IF NOT EXISTS activity_logs (
    id VARCHAR(36) NOT NULL PRIMARY KEY,
    client_token VARCHAR(64) NOT NULL,
    worksheet_id VARCHAR(64) NOT NULL,
    worksheet_title VARCHAR(150) NOT NULL,
    points_awarded INT NOT NULL DEFAULT 0,
    error_count INT NOT NULL DEFAULT 0,
    cheated INT NOT NULL DEFAULT 0,
    created_at VARCHAR(32) NOT NULL
);

CREATE INDEX idx_activity_client_created ON activity_logs (client_token, created_at);