-- ============================================================================
-- SIM KLINIK - CLOUD PAYMENT SERVICE DATABASE SCHEMA (MYSQL)
-- Target DB : MySQL 8.0.21+ (InnoDB)
-- PRD       : SIM Klinik v0.1 (31 Desember 2026)
-- Scope     : Cloud payment intent, webhook, deduplication, dan sync ACK.
-- ID format : CHAR(36) ASCII; UUID dibuat oleh aplikasi Laravel (HasUuids).
-- Database ini terpisah dari database operasional lokal.
-- ============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;

CREATE TABLE cloud_clinics (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_code         VARCHAR(50) NOT NULL UNIQUE,
    display_name        VARCHAR(180) NOT NULL,
    merchant_reference  VARCHAR(180),
    is_active           TINYINT(1) NOT NULL DEFAULT TRUE,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

-- Client untuk autentikasi server lokal ke cloud. Simpan hash key, bukan API key asli.
CREATE TABLE service_clients (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    client_name         VARCHAR(120) NOT NULL,
    api_key_hash        VARCHAR(255) NOT NULL UNIQUE,
    allowed_scopes      JSON NOT NULL DEFAULT (JSON_ARRAY('payments:register', 'payments:sync', 'payments:ack')),
    is_active           TINYINT(1) NOT NULL DEFAULT TRUE,
    expires_at          DATETIME(6),
    last_used_at        DATETIME(6),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_service_clients_clinic_id FOREIGN KEY (clinic_id) REFERENCES cloud_clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE cloud_payment_intents (
    id                          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id                   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    local_invoice_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    local_invoice_number        VARCHAR(60) NOT NULL,
    order_id                    VARCHAR(180) NOT NULL,
    provider                    VARCHAR(80) NOT NULL,
    provider_transaction_id     VARCHAR(180),
    amount                      DECIMAL(18,2) NOT NULL CHECK (amount > 0),
    currency                    CHAR(3) NOT NULL DEFAULT 'IDR',
    payment_status              VARCHAR(25) NOT NULL DEFAULT 'pending'
                                CHECK (payment_status IN ('pending', 'paid', 'failed', 'expired', 'cancelled', 'needs_review')),
    sync_status                 VARCHAR(20) NOT NULL DEFAULT 'pending'
                                CHECK (sync_status IN ('pending', 'processing', 'synced', 'failed', 'needs_review')),
    provider_payment_reference  JSON NOT NULL DEFAULT (JSON_OBJECT()),
    checkout_url                TEXT,
    qr_payload                  TEXT,
    expires_at                  DATETIME(6),
    paid_at                     DATETIME(6),
    last_event_received_at      DATETIME(6),
    last_synced_at              DATETIME(6),
    created_at                  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at                  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, order_id),
    UNIQUE (id, clinic_id),
    CONSTRAINT fk_cloud_payment_intents_clinic_id FOREIGN KEY (clinic_id) REFERENCES cloud_clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE UNIQUE INDEX cloud_payment_provider_txn_unique ON cloud_payment_intents (provider, provider_transaction_id);
CREATE INDEX cloud_payment_pending_sync_idx ON cloud_payment_intents (clinic_id, sync_status, created_at);
CREATE INDEX cloud_payment_invoice_idx ON cloud_payment_intents (clinic_id, local_invoice_id);

-- Event webhook disimpan durable sebelum endpoint mengembalikan respons sukses
-- sesuai ketentuan teknis provider. Event ID provider harus unik.
CREATE TABLE webhook_events (
    id                      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id               CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    payment_intent_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    provider                VARCHAR(80) NOT NULL,
    provider_event_id       VARCHAR(180) NOT NULL,
    event_type              VARCHAR(120) NOT NULL,
    provider_transaction_id VARCHAR(180),
    signature_verified      TINYINT(1) NOT NULL DEFAULT FALSE,
    verification_method     VARCHAR(80),
    payload_hash            CHAR(64) NOT NULL,
    payload_redacted        JSON NOT NULL DEFAULT (JSON_OBJECT()),
    raw_payload_ciphertext  LONGBLOB,
    processing_status       VARCHAR(20) NOT NULL DEFAULT 'received'
                            CHECK (processing_status IN ('received', 'verified', 'processed', 'ignored', 'failed', 'needs_review')),
    received_at             DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    processed_at            DATETIME(6),
    error_code              VARCHAR(100),
    error_message           TEXT,
    UNIQUE (provider, provider_event_id),
    CONSTRAINT fk_webhook_events_clinic_id FOREIGN KEY (clinic_id) REFERENCES cloud_clinics (id),
    CONSTRAINT fk_webhook_events_payment_intent_id FOREIGN KEY (payment_intent_id) REFERENCES cloud_payment_intents (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX webhook_events_status_idx ON webhook_events (processing_status, received_at);
CREATE INDEX webhook_events_intent_idx ON webhook_events (payment_intent_id, received_at DESC);

CREATE TABLE payment_sync_attempts (
    id                      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    payment_intent_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    attempt_number          INTEGER NOT NULL CHECK (attempt_number > 0),
    request_id              VARCHAR(180),
    status                  VARCHAR(20) NOT NULL CHECK (status IN ('started', 'succeeded', 'failed')),
    started_at              DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    finished_at             DATETIME(6),
    error_code              VARCHAR(100),
    error_message           TEXT,
    response_metadata       JSON NOT NULL DEFAULT (JSON_OBJECT()),
    UNIQUE (payment_intent_id, attempt_number),
    CONSTRAINT fk_payment_sync_attempts_payment_intent_id FOREIGN KEY (payment_intent_id) REFERENCES cloud_payment_intents (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX payment_sync_attempts_intent_idx ON payment_sync_attempts (payment_intent_id, started_at DESC);

CREATE TABLE sync_acknowledgements (
    id                      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id               CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payment_intent_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    local_payment_id        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    local_payment_number    VARCHAR(60) NOT NULL,
    acknowledged_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    acknowledgement_key     VARCHAR(180) NOT NULL,
    response_metadata       JSON NOT NULL DEFAULT (JSON_OBJECT()),
    UNIQUE (clinic_id, acknowledgement_key),
    UNIQUE (payment_intent_id),
    CONSTRAINT fk_sync_acknowledgements_clinic_id FOREIGN KEY (clinic_id) REFERENCES cloud_clinics (id),
    CONSTRAINT fk_sync_acknowledgements_payment_intent_id FOREIGN KEY (payment_intent_id) REFERENCES cloud_payment_intents (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE cloud_audit_logs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    actor_type          VARCHAR(20) NOT NULL CHECK (actor_type IN ('service_client', 'system', 'operator')),
    actor_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    action              VARCHAR(120) NOT NULL,
    entity_type         VARCHAR(100),
    entity_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    metadata            JSON NOT NULL DEFAULT (JSON_OBJECT()),
    ip_address          VARCHAR(45),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_cloud_audit_logs_clinic_id FOREIGN KEY (clinic_id) REFERENCES cloud_clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX cloud_audit_entity_idx ON cloud_audit_logs (clinic_id, entity_type, entity_id, created_at DESC);

CREATE TABLE cloud_health_logs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    component           VARCHAR(80) NOT NULL,
    status              VARCHAR(20) NOT NULL CHECK (status IN ('healthy', 'degraded', 'unhealthy')),
    response_time_ms    INTEGER CHECK (response_time_ms IS NULL OR response_time_ms >= 0),
    details             JSON NOT NULL DEFAULT (JSON_OBJECT()),
    checked_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX cloud_health_component_idx ON cloud_health_logs (component, checked_at DESC);

-- SECURITY / PROCESSING NOTES:
-- 1. Validate webhook signature against the exact raw request body before trusting it.
-- 2. Persist event + idempotency key before returning success to the provider.
-- 3. Enforce unique(provider, provider_event_id) and provider transaction mapping.
-- 4. Never trust browser redirect/callback as proof of paid status.
-- 5. Verify amount, currency, merchant, order_id, provider status and transaction ID.
-- 6. Expose pending/successfully verified payments to local via authenticated API.
-- 7. Cloud marks sync_status='synced' only after an authenticated local ACK.
-- 8. Raw payload may contain personal data; encrypt, minimize, and apply retention policy.
-- 9. API key must be stored as a secure hash; rotate and scope service credentials.
-- 10. Never store medical records or unnecessary patient data in this database.

-- ============================================================================
-- MYSQL / CLOUD IMPLEMENTATION NOTES
-- ============================================================================
-- 1. UUID CHAR(36) dibuat oleh Laravel/service client; tidak ada UUID default.
-- 2. DATETIME(6) menggunakan UTC berdasarkan konvensi aplikasi.
-- 3. allowed_scopes disimpan sebagai JSON array, bukan PostgreSQL TEXT[].
-- 4. Webhook harus diverifikasi signature-nya dari raw request body; simpan
--    payload terenkripsi/minimal dan terapkan retensi.
-- 5. Persist event sebelum mengembalikan HTTP success ke payment provider.
-- 6. Jangan menandai sync_status='synced' sebelum local server memberi ACK
--    terautentikasi. Jangan percaya redirect browser sebagai bukti pembayaran.
-- 7. Jangan simpan rekam medis atau data pasien yang tidak diperlukan di cloud.
-- 8. Jalankan pada database staging kosong terlebih dahulu.
