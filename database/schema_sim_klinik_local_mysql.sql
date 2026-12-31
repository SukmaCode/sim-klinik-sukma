-- ============================================================================
-- SIM KLINIK - LOCAL DATABASE SCHEMA (MYSQL)
-- Target DB : MySQL 8.0.21+ (InnoDB)
-- PRD       : SIM Klinik v0.1 (31 Desember 2026)
-- Scope     : Database utama pada server lokal klinik.
-- ID format : CHAR(36) ASCII; UUID dibuat oleh aplikasi Laravel (HasUuids).
--
-- Jalankan pada database kosong. DDL MySQL melakukan implicit commit, jadi
-- file ini tidak dibungkus BEGIN/COMMIT. Buat backup sebelum perubahan schema.
-- ============================================================================

SET NAMES utf8mb4 COLLATE utf8mb4_0900_as_ci;

CREATE TABLE clinics (
    id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_code     VARCHAR(50) NOT NULL UNIQUE,
    name            VARCHAR(180) NOT NULL,
    legal_name      VARCHAR(220),
    address         TEXT,
    phone           VARCHAR(40),
    email           VARCHAR(180),
    timezone        VARCHAR(80) NOT NULL DEFAULT 'Asia/Jakarta',
    currency        CHAR(3) NOT NULL DEFAULT 'IDR',
    is_active       TINYINT(1) NOT NULL DEFAULT TRUE,
    created_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE users (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    name                VARCHAR(180) NOT NULL,
    email               VARCHAR(180),
    username            VARCHAR(80),
    password            VARCHAR(255) NOT NULL,
    phone               VARCHAR(40),
    status              VARCHAR(20) NOT NULL DEFAULT 'active'
                        CHECK (status IN ('active', 'inactive', 'suspended')),
    email_verified_at   DATETIME(6),
    last_login_at       DATETIME(6),
    remember_token      VARCHAR(100),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT users_clinic_id_id_unique UNIQUE (clinic_id, id),
    CONSTRAINT fk_users_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE UNIQUE INDEX users_clinic_email_unique ON users (clinic_id, email);
CREATE UNIQUE INDEX users_clinic_username_unique ON users (clinic_id, username);

CREATE TABLE roles (
    id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    name            VARCHAR(100) NOT NULL,
    slug            VARCHAR(100) NOT NULL,
    description     TEXT,
    is_system       TINYINT(1) NOT NULL DEFAULT FALSE,
    created_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, slug),
    UNIQUE (clinic_id, id),
    CONSTRAINT fk_roles_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE permissions (
    id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    name            VARCHAR(150) NOT NULL UNIQUE,
    module          VARCHAR(80) NOT NULL,
    description     TEXT,
    created_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE user_roles (
    id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    role_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    assigned_by     CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    assigned_at     DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE (user_id, role_id),
    FOREIGN KEY (clinic_id, user_id) REFERENCES users(clinic_id, id),
    FOREIGN KEY (clinic_id, role_id) REFERENCES roles(clinic_id, id),
    CONSTRAINT fk_user_roles_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_user_roles_assigned_by FOREIGN KEY (assigned_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE role_permissions (
    role_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    permission_id   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    granted_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_role_permissions_role_id FOREIGN KEY (role_id) REFERENCES roles (id),
    CONSTRAINT fk_role_permissions_permission_id FOREIGN KEY (permission_id) REFERENCES permissions (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

-- --------------------------------------------------------------------------
-- 2. PATIENTS AND PATIENT ADMINISTRATIVE DATA
-- --------------------------------------------------------------------------
CREATE TABLE patients (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    patient_number      VARCHAR(50) NOT NULL,
    full_name           VARCHAR(180) NOT NULL,
    preferred_name      VARCHAR(120),
    sex                 VARCHAR(20) CHECK (sex IN ('male', 'female', 'unknown', 'not_recorded')),
    date_of_birth       DATE,
    place_of_birth      VARCHAR(120),
    marital_status      VARCHAR(30),
    occupation          VARCHAR(120),
    blood_type          VARCHAR(5),
    address             TEXT,
    city                VARCHAR(100),
    province            VARCHAR(100),
    postal_code         VARCHAR(20),
    status              VARCHAR(20) NOT NULL DEFAULT 'active'
                        CHECK (status IN ('active', 'inactive', 'deceased')),
    notes               TEXT,
    created_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    updated_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, patient_number),
    UNIQUE (clinic_id, id),
    CONSTRAINT fk_patients_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_patients_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT fk_patients_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX patients_clinic_name_idx ON patients (clinic_id, full_name);
CREATE INDEX patients_clinic_created_idx ON patients (clinic_id, created_at DESC);

-- identifier_hash sebaiknya berupa HMAC dari nilai identifier, bukan hash biasa.
-- identifier_value_encrypted dapat berisi ciphertext hasil enkripsi application layer.
CREATE TABLE patient_identifiers (
    id                          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id                   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    patient_id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    identifier_type             VARCHAR(40) NOT NULL,
    identifier_hash             VARCHAR(128) NOT NULL,
    identifier_value_encrypted  TEXT,
    is_primary                  TINYINT(1) NOT NULL DEFAULT FALSE,
    verified_at                 DATETIME(6),
    created_at                  DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (clinic_id, patient_id) REFERENCES patients(clinic_id, id),
    UNIQUE (clinic_id, identifier_type, identifier_hash),
    CONSTRAINT fk_patient_identifiers_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE patient_contacts (
    id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    patient_id      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    contact_type    VARCHAR(30) NOT NULL CHECK (contact_type IN ('phone', 'email', 'emergency_contact', 'other')),
    contact_name    VARCHAR(180),
    contact_value   TEXT NOT NULL,
    relationship    VARCHAR(80),
    is_primary      TINYINT(1) NOT NULL DEFAULT FALSE,
    created_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    FOREIGN KEY (clinic_id, patient_id) REFERENCES patients(clinic_id, id),
    CONSTRAINT fk_patient_contacts_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX patient_contacts_patient_idx ON patient_contacts (patient_id);

CREATE TABLE patient_allergies (
    id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    patient_id      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    allergen        VARCHAR(180) NOT NULL,
    reaction        TEXT,
    severity        VARCHAR(20) CHECK (severity IN ('mild', 'moderate', 'severe', 'unknown')),
    notes           TEXT,
    recorded_by     CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    recorded_at     DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    is_active       TINYINT(1) NOT NULL DEFAULT TRUE,
    FOREIGN KEY (clinic_id, patient_id) REFERENCES patients(clinic_id, id),
    CONSTRAINT fk_patient_allergies_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_patient_allergies_recorded_by FOREIGN KEY (recorded_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

-- --------------------------------------------------------------------------
-- 3. PRACTITIONERS, SERVICES, DOCTOR SCHEDULES, APPOINTMENTS
-- --------------------------------------------------------------------------
CREATE TABLE practitioners (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id             CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    practitioner_type   VARCHAR(30) NOT NULL
                        CHECK (practitioner_type IN ('doctor', 'nurse', 'pharmacist', 'laboratory', 'other')),
    license_number      VARCHAR(100),
    specialty           VARCHAR(120),
    is_active           TINYINT(1) NOT NULL DEFAULT TRUE,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, id),
    CONSTRAINT fk_practitioners_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_practitioners_user_id FOREIGN KEY (user_id) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE service_catalog (
    id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    service_code    VARCHAR(60) NOT NULL,
    name            VARCHAR(180) NOT NULL,
    category        VARCHAR(80),
    description     TEXT,
    default_price   DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (default_price >= 0),
    is_billable     TINYINT(1) NOT NULL DEFAULT TRUE,
    is_active       TINYINT(1) NOT NULL DEFAULT TRUE,
    created_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, service_code),
    UNIQUE (clinic_id, id),
    CONSTRAINT fk_service_catalog_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE doctor_schedules (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    practitioner_id     CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    day_of_week         SMALLINT NOT NULL CHECK (day_of_week BETWEEN 0 AND 6),
    start_time          TIME NOT NULL,
    end_time            TIME NOT NULL,
    slot_duration_min   SMALLINT CHECK (slot_duration_min > 0),
    quota               INTEGER CHECK (quota IS NULL OR quota > 0),
    effective_from      DATE,
    effective_until     DATE,
    is_active           TINYINT(1) NOT NULL DEFAULT TRUE,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CHECK (end_time > start_time),
    CHECK (effective_until IS NULL OR effective_from IS NULL OR effective_until >= effective_from),
    CONSTRAINT fk_doctor_schedules_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_doctor_schedules_practitioner_id FOREIGN KEY (practitioner_id) REFERENCES practitioners (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX doctor_schedules_practitioner_idx ON doctor_schedules (practitioner_id, day_of_week, is_active);

CREATE TABLE schedule_exceptions (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    practitioner_id     CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    exception_date      DATE NOT NULL,
    exception_type      VARCHAR(20) NOT NULL CHECK (exception_type IN ('unavailable', 'custom_hours')),
    start_time          TIME,
    end_time            TIME,
    reason              TEXT,
    created_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CHECK ((exception_type = 'unavailable') OR (start_time IS NOT NULL AND end_time IS NOT NULL AND end_time > start_time)),
    CONSTRAINT fk_schedule_exceptions_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_schedule_exceptions_practitioner_id FOREIGN KEY (practitioner_id) REFERENCES practitioners (id),
    CONSTRAINT fk_schedule_exceptions_created_by FOREIGN KEY (created_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE appointments (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    appointment_number  VARCHAR(50) NOT NULL,
    patient_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    practitioner_id     CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    service_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    scheduled_at        DATETIME(6) NOT NULL,
    duration_min        SMALLINT CHECK (duration_min IS NULL OR duration_min > 0),
    status              VARCHAR(25) NOT NULL DEFAULT 'booked'
                        CHECK (status IN ('booked', 'confirmed', 'arrived', 'completed', 'cancelled', 'no_show')),
    booking_source      VARCHAR(20) NOT NULL DEFAULT 'walk_in'
                        CHECK (booking_source IN ('online', 'phone', 'walk_in', 'staff')),
    notes               TEXT,
    created_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    cancelled_by        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    cancelled_at        DATETIME(6),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, appointment_number),
    FOREIGN KEY (clinic_id, patient_id) REFERENCES patients(clinic_id, id),
    CONSTRAINT fk_appointments_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_appointments_practitioner_id FOREIGN KEY (practitioner_id) REFERENCES practitioners (id),
    CONSTRAINT fk_appointments_service_id FOREIGN KEY (service_id) REFERENCES service_catalog (id),
    CONSTRAINT fk_appointments_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT fk_appointments_cancelled_by FOREIGN KEY (cancelled_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX appointments_schedule_idx ON appointments (clinic_id, scheduled_at, status);
CREATE INDEX appointments_patient_idx ON appointments (patient_id, scheduled_at DESC);

-- --------------------------------------------------------------------------
-- 4. VISITS, SERVICES, AND QUEUES
-- --------------------------------------------------------------------------
CREATE TABLE visits (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    visit_number        VARCHAR(50) NOT NULL,
    patient_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    appointment_id      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    primary_practitioner_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    visit_type          VARCHAR(20) NOT NULL DEFAULT 'outpatient'
                        CHECK (visit_type IN ('outpatient', 'inpatient', 'other')),
    registration_type   VARCHAR(20) NOT NULL DEFAULT 'walk_in'
                        CHECK (registration_type IN ('appointment', 'walk_in')),
    payment_guarantee   VARCHAR(30),
    chief_complaint     TEXT,
    status              VARCHAR(30) NOT NULL DEFAULT 'registered'
                        CHECK (status IN ('draft', 'registered', 'waiting', 'in_service', 'follow_up_required', 'ready_to_close', 'completed', 'cancelled', 'no_show', 'referred')),
    registered_at       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    started_at          DATETIME(6),
    completed_at        DATETIME(6),
    cancelled_at        DATETIME(6),
    created_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    updated_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, visit_number),
    FOREIGN KEY (clinic_id, patient_id) REFERENCES patients(clinic_id, id),
    CONSTRAINT fk_visits_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_visits_appointment_id FOREIGN KEY (appointment_id) REFERENCES appointments (id),
    CONSTRAINT fk_visits_primary_practitioner_id FOREIGN KEY (primary_practitioner_id) REFERENCES practitioners (id),
    CONSTRAINT fk_visits_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT fk_visits_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX visits_patient_idx ON visits (patient_id, registered_at DESC);
CREATE INDEX visits_clinic_status_idx ON visits (clinic_id, status, registered_at DESC);

CREATE TABLE visit_services (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    visit_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    service_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    performed_by        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    quantity            DECIMAL(12,3) NOT NULL DEFAULT 1 CHECK (quantity > 0),
    unit_price          DECIMAL(18,2) NOT NULL CHECK (unit_price >= 0),
    discount_amount     DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (discount_amount >= 0),
    line_total          DECIMAL(18,2) NOT NULL CHECK (line_total >= 0),
    status              VARCHAR(20) NOT NULL DEFAULT 'ordered'
                        CHECK (status IN ('ordered', 'in_progress', 'completed', 'cancelled')),
    performed_at        DATETIME(6),
    notes               TEXT,
    created_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_visit_services_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_visit_services_visit_id FOREIGN KEY (visit_id) REFERENCES visits (id),
    CONSTRAINT fk_visit_services_service_id FOREIGN KEY (service_id) REFERENCES service_catalog (id),
    CONSTRAINT fk_visit_services_performed_by FOREIGN KEY (performed_by) REFERENCES practitioners (id),
    CONSTRAINT fk_visit_services_created_by FOREIGN KEY (created_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX visit_services_visit_idx ON visit_services (visit_id, status);

CREATE TABLE queue_types (
    id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    code            VARCHAR(30) NOT NULL,
    name            VARCHAR(100) NOT NULL,
    service_area    VARCHAR(60) NOT NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT TRUE,
    created_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, code),
    UNIQUE (clinic_id, id),
    CONSTRAINT fk_queue_types_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE queue_entries (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    queue_type_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    visit_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    queue_date          DATE NOT NULL,
    queue_number        INTEGER NOT NULL CHECK (queue_number > 0),
    display_number      VARCHAR(30) NOT NULL,
    priority_level      SMALLINT NOT NULL DEFAULT 0 CHECK (priority_level >= 0),
    status              VARCHAR(20) NOT NULL DEFAULT 'waiting'
                        CHECK (status IN ('waiting', 'called', 'serving', 'completed', 'skipped', 'cancelled')),
    called_at           DATETIME(6),
    serving_at          DATETIME(6),
    completed_at        DATETIME(6),
    created_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, queue_type_id, queue_date, queue_number),
    UNIQUE (visit_id, queue_type_id),
    CONSTRAINT fk_queue_entries_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_queue_entries_queue_type_id FOREIGN KEY (queue_type_id) REFERENCES queue_types (id),
    CONSTRAINT fk_queue_entries_visit_id FOREIGN KEY (visit_id) REFERENCES visits (id),
    CONSTRAINT fk_queue_entries_created_by FOREIGN KEY (created_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX queue_entries_display_idx ON queue_entries (clinic_id, queue_type_id, queue_date, status, priority_level DESC, queue_number);

CREATE TABLE queue_calls (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    queue_entry_id      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    called_by           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    call_type           VARCHAR(20) NOT NULL CHECK (call_type IN ('call', 'recall', 'skip', 'start', 'complete', 'cancel', 'priority_change')),
    previous_status    VARCHAR(20),
    new_status         VARCHAR(20),
    notes               TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_queue_calls_queue_entry_id FOREIGN KEY (queue_entry_id) REFERENCES queue_entries (id),
    CONSTRAINT fk_queue_calls_called_by FOREIGN KEY (called_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX queue_calls_entry_idx ON queue_calls (queue_entry_id, created_at DESC);

-- --------------------------------------------------------------------------
-- 5. ELECTRONIC MEDICAL RECORDS (RME)
-- --------------------------------------------------------------------------
CREATE TABLE medical_records (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    visit_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    patient_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    record_type         VARCHAR(30) NOT NULL
                        CHECK (record_type IN ('nursing_assessment', 'doctor_note', 'procedure_note', 'discharge_note', 'other')),
    author_user_id      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    signed_by           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    subjective          TEXT,
    objective           TEXT,
    assessment          TEXT,
    plan                TEXT,
    notes               TEXT,
    structured_data     JSON NOT NULL DEFAULT (JSON_OBJECT()),
    status              VARCHAR(15) NOT NULL DEFAULT 'draft'
                        CHECK (status IN ('draft', 'signed', 'voided')),
    recorded_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    signed_at           DATETIME(6),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CHECK ((status <> 'signed') OR (signed_by IS NOT NULL AND signed_at IS NOT NULL)),
    CONSTRAINT fk_medical_records_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_medical_records_visit_id FOREIGN KEY (visit_id) REFERENCES visits (id),
    CONSTRAINT fk_medical_records_patient_id FOREIGN KEY (patient_id) REFERENCES patients (id),
    CONSTRAINT fk_medical_records_author_user_id FOREIGN KEY (author_user_id) REFERENCES users (id),
    CONSTRAINT fk_medical_records_signed_by FOREIGN KEY (signed_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX medical_records_visit_idx ON medical_records (visit_id, recorded_at);
CREATE INDEX medical_records_patient_idx ON medical_records (patient_id, recorded_at DESC);

-- Amendments append-only: jangan overwrite catatan yang sudah disahkan.
CREATE TABLE medical_record_amendments (
    id                      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    medical_record_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    version_number          INTEGER NOT NULL CHECK (version_number > 1),
    reason                  TEXT NOT NULL,
    previous_content        JSON NOT NULL,
    amended_content         JSON NOT NULL,
    amended_by              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    reviewed_by             CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    amended_at              DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE (medical_record_id, version_number),
    CONSTRAINT fk_medical_record_amendments_medical_record_id FOREIGN KEY (medical_record_id) REFERENCES medical_records (id),
    CONSTRAINT fk_medical_record_amendments_amended_by FOREIGN KEY (amended_by) REFERENCES users (id),
    CONSTRAINT fk_medical_record_amendments_reviewed_by FOREIGN KEY (reviewed_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE vital_signs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    visit_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    patient_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    recorded_by         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    measured_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    systolic_mmhg       DECIMAL(6,2) CHECK (systolic_mmhg IS NULL OR systolic_mmhg > 0),
    diastolic_mmhg      DECIMAL(6,2) CHECK (diastolic_mmhg IS NULL OR diastolic_mmhg > 0),
    heart_rate_bpm      DECIMAL(6,2) CHECK (heart_rate_bpm IS NULL OR heart_rate_bpm > 0),
    respiratory_rate    DECIMAL(6,2) CHECK (respiratory_rate IS NULL OR respiratory_rate > 0),
    temperature_c       DECIMAL(5,2),
    oxygen_saturation   DECIMAL(5,2) CHECK (oxygen_saturation IS NULL OR oxygen_saturation BETWEEN 0 AND 100),
    weight_kg           DECIMAL(7,3) CHECK (weight_kg IS NULL OR weight_kg > 0),
    height_cm           DECIMAL(7,2) CHECK (height_cm IS NULL OR height_cm > 0),
    bmi                 DECIMAL(6,2),
    pain_scale          SMALLINT CHECK (pain_scale IS NULL OR pain_scale BETWEEN 0 AND 10),
    notes               TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_vital_signs_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_vital_signs_visit_id FOREIGN KEY (visit_id) REFERENCES visits (id),
    CONSTRAINT fk_vital_signs_patient_id FOREIGN KEY (patient_id) REFERENCES patients (id),
    CONSTRAINT fk_vital_signs_recorded_by FOREIGN KEY (recorded_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX vital_signs_visit_idx ON vital_signs (visit_id, measured_at DESC);

CREATE TABLE diagnoses (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    visit_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medical_record_id   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    diagnosis_code      VARCHAR(40),
    coding_system       VARCHAR(40),
    diagnosis_name      VARCHAR(220) NOT NULL,
    diagnosis_type      VARCHAR(20) NOT NULL DEFAULT 'secondary'
                        CHECK (diagnosis_type IN ('primary', 'secondary', 'working')),
    notes               TEXT,
    recorded_by         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    recorded_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_diagnoses_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_diagnoses_visit_id FOREIGN KEY (visit_id) REFERENCES visits (id),
    CONSTRAINT fk_diagnoses_medical_record_id FOREIGN KEY (medical_record_id) REFERENCES medical_records (id),
    CONSTRAINT fk_diagnoses_recorded_by FOREIGN KEY (recorded_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX diagnoses_visit_idx ON diagnoses (visit_id, diagnosis_type);

CREATE TABLE clinical_actions (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    visit_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medical_record_id   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    action_code         VARCHAR(50),
    action_name         VARCHAR(220) NOT NULL,
    performed_by        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    performed_at        DATETIME(6),
    notes               TEXT,
    created_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_clinical_actions_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_clinical_actions_visit_id FOREIGN KEY (visit_id) REFERENCES visits (id),
    CONSTRAINT fk_clinical_actions_medical_record_id FOREIGN KEY (medical_record_id) REFERENCES medical_records (id),
    CONSTRAINT fk_clinical_actions_performed_by FOREIGN KEY (performed_by) REFERENCES practitioners (id),
    CONSTRAINT fk_clinical_actions_created_by FOREIGN KEY (created_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

-- --------------------------------------------------------------------------
-- 6. LABORATORY
-- --------------------------------------------------------------------------
CREATE TABLE lab_tests (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    test_code           VARCHAR(60) NOT NULL,
    name                VARCHAR(180) NOT NULL,
    specimen_type       VARCHAR(100),
    default_unit        VARCHAR(40),
    reference_range     VARCHAR(180),
    default_price       DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (default_price >= 0),
    is_active           TINYINT(1) NOT NULL DEFAULT TRUE,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, test_code),
    UNIQUE (clinic_id, id),
    CONSTRAINT fk_lab_tests_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE lab_orders (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    visit_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    patient_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    order_number        VARCHAR(60) NOT NULL,
    ordered_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status              VARCHAR(25) NOT NULL DEFAULT 'ordered'
                        CHECK (status IN ('ordered', 'sample_collected', 'processing', 'validated', 'cancelled', 'rejected', 'needs_recollection')),
    priority            VARCHAR(15) NOT NULL DEFAULT 'routine'
                        CHECK (priority IN ('routine', 'urgent')),
    ordered_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    completed_at        DATETIME(6),
    notes               TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, order_number),
    CONSTRAINT fk_lab_orders_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_lab_orders_visit_id FOREIGN KEY (visit_id) REFERENCES visits (id),
    CONSTRAINT fk_lab_orders_patient_id FOREIGN KEY (patient_id) REFERENCES patients (id),
    CONSTRAINT fk_lab_orders_ordered_by FOREIGN KEY (ordered_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX lab_orders_status_idx ON lab_orders (clinic_id, status, ordered_at);

CREATE TABLE lab_samples (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    lab_order_id        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sample_code         VARCHAR(60) NOT NULL,
    specimen_type       VARCHAR(100) NOT NULL,
    status              VARCHAR(25) NOT NULL DEFAULT 'pending'
                        CHECK (status IN ('pending', 'collected', 'received', 'rejected', 'processing', 'completed', 'needs_recollection')),
    collected_by        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    collected_at        DATETIME(6),
    received_by         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    received_at         DATETIME(6),
    rejection_reason    TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, sample_code),
    CONSTRAINT fk_lab_samples_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_lab_samples_lab_order_id FOREIGN KEY (lab_order_id) REFERENCES lab_orders (id),
    CONSTRAINT fk_lab_samples_collected_by FOREIGN KEY (collected_by) REFERENCES users (id),
    CONSTRAINT fk_lab_samples_received_by FOREIGN KEY (received_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE lab_order_items (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    lab_order_id        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    lab_test_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    sample_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    test_name_snapshot  VARCHAR(180) NOT NULL,
    price_snapshot      DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (price_snapshot >= 0),
    status              VARCHAR(25) NOT NULL DEFAULT 'ordered'
                        CHECK (status IN ('ordered', 'sample_collected', 'processing', 'validated', 'cancelled', 'rejected', 'needs_recollection')),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_lab_order_items_lab_order_id FOREIGN KEY (lab_order_id) REFERENCES lab_orders (id),
    CONSTRAINT fk_lab_order_items_lab_test_id FOREIGN KEY (lab_test_id) REFERENCES lab_tests (id),
    CONSTRAINT fk_lab_order_items_sample_id FOREIGN KEY (sample_id) REFERENCES lab_samples (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE lab_results (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    lab_order_item_id   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    result_text         TEXT,
    result_numeric      DECIMAL(18,6),
    result_unit         VARCHAR(40),
    reference_min       DECIMAL(18,6),
    reference_max       DECIMAL(18,6),
    qualitative_flag    VARCHAR(30),
    interpretation      TEXT,
    status              VARCHAR(15) NOT NULL DEFAULT 'draft'
                        CHECK (status IN ('draft', 'validated', 'corrected')),
    entered_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    validated_by        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    entered_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    validated_at        DATETIME(6),
    CHECK (reference_min IS NULL OR reference_max IS NULL OR reference_max >= reference_min),
    CHECK ((status = 'draft') OR (validated_by IS NOT NULL AND validated_at IS NOT NULL)),
    CONSTRAINT fk_lab_results_lab_order_item_id FOREIGN KEY (lab_order_item_id) REFERENCES lab_order_items (id),
    CONSTRAINT fk_lab_results_entered_by FOREIGN KEY (entered_by) REFERENCES users (id),
    CONSTRAINT fk_lab_results_validated_by FOREIGN KEY (validated_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE lab_result_versions (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    lab_result_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    version_number      INTEGER NOT NULL CHECK (version_number > 1),
    previous_result     JSON NOT NULL,
    corrected_result    JSON NOT NULL,
    correction_reason   TEXT NOT NULL,
    corrected_by        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    corrected_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE (lab_result_id, version_number),
    CONSTRAINT fk_lab_result_versions_lab_result_id FOREIGN KEY (lab_result_id) REFERENCES lab_results (id),
    CONSTRAINT fk_lab_result_versions_corrected_by FOREIGN KEY (corrected_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

-- --------------------------------------------------------------------------
-- 7. PHARMACY, MEDICINES, AND INVENTORY
-- --------------------------------------------------------------------------
CREATE TABLE units (
    id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    unit_code       VARCHAR(30) NOT NULL,
    unit_name       VARCHAR(80) NOT NULL,
    is_active       TINYINT(1) NOT NULL DEFAULT TRUE,
    UNIQUE (clinic_id, unit_code),
    UNIQUE (clinic_id, id),
    CONSTRAINT fk_units_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE medicines (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medicine_code       VARCHAR(60) NOT NULL,
    name                VARCHAR(180) NOT NULL,
    generic_name        VARCHAR(180),
    brand_name          VARCHAR(180),
    dosage_form         VARCHAR(80),
    strength            VARCHAR(80),
    base_unit_id        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    minimum_stock       DECIMAL(14,3) NOT NULL DEFAULT 0 CHECK (minimum_stock >= 0),
    is_prescription     TINYINT(1) NOT NULL DEFAULT FALSE,
    is_active           TINYINT(1) NOT NULL DEFAULT TRUE,
    notes               TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, medicine_code),
    UNIQUE (clinic_id, id),
    CONSTRAINT fk_medicines_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_medicines_base_unit_id FOREIGN KEY (base_unit_id) REFERENCES units (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX medicines_name_idx ON medicines (clinic_id, name);

CREATE TABLE medicine_units (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    medicine_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    unit_id             CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    conversion_factor   DECIMAL(14,4) NOT NULL CHECK (conversion_factor > 0),
    is_dispensing_unit  TINYINT(1) NOT NULL DEFAULT FALSE,
    UNIQUE (medicine_id, unit_id),
    CONSTRAINT fk_medicine_units_medicine_id FOREIGN KEY (medicine_id) REFERENCES medicines (id),
    CONSTRAINT fk_medicine_units_unit_id FOREIGN KEY (unit_id) REFERENCES units (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE suppliers (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    supplier_code       VARCHAR(60) NOT NULL,
    name                VARCHAR(180) NOT NULL,
    contact_name        VARCHAR(180),
    phone               VARCHAR(40),
    email               VARCHAR(180),
    address             TEXT,
    is_active           TINYINT(1) NOT NULL DEFAULT TRUE,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, supplier_code),
    UNIQUE (clinic_id, id),
    CONSTRAINT fk_suppliers_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE purchase_orders (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    purchase_order_no   VARCHAR(60) NOT NULL,
    supplier_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status              VARCHAR(20) NOT NULL DEFAULT 'draft'
                        CHECK (status IN ('draft', 'submitted', 'partially_received', 'received', 'cancelled')),
    ordered_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    expected_at         DATE,
    subtotal            DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (subtotal >= 0),
    notes               TEXT,
    created_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    approved_by         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, purchase_order_no),
    CONSTRAINT fk_purchase_orders_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_purchase_orders_supplier_id FOREIGN KEY (supplier_id) REFERENCES suppliers (id),
    CONSTRAINT fk_purchase_orders_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT fk_purchase_orders_approved_by FOREIGN KEY (approved_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE purchase_order_items (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    purchase_order_id   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medicine_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    unit_id             CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    quantity_ordered    DECIMAL(14,3) NOT NULL CHECK (quantity_ordered > 0),
    unit_cost           DECIMAL(18,2) NOT NULL CHECK (unit_cost >= 0),
    quantity_received   DECIMAL(14,3) NOT NULL DEFAULT 0 CHECK (quantity_received >= 0),
    line_total          DECIMAL(18,2) NOT NULL CHECK (line_total >= 0),
    CHECK (quantity_received <= quantity_ordered),
    CONSTRAINT fk_purchase_order_items_purchase_order_id FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id),
    CONSTRAINT fk_purchase_order_items_medicine_id FOREIGN KEY (medicine_id) REFERENCES medicines (id),
    CONSTRAINT fk_purchase_order_items_unit_id FOREIGN KEY (unit_id) REFERENCES units (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE medicine_batches (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medicine_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    batch_number        VARCHAR(100) NOT NULL,
    expiry_date         DATE,
    received_date       DATE NOT NULL DEFAULT (CURRENT_DATE),
    supplier_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    unit_cost           DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (unit_cost >= 0),
    on_hand_quantity    DECIMAL(14,3) NOT NULL DEFAULT 0 CHECK (on_hand_quantity >= 0),
    reserved_quantity   DECIMAL(14,3) NOT NULL DEFAULT 0 CHECK (reserved_quantity >= 0),
    status              VARCHAR(20) NOT NULL DEFAULT 'available'
                        CHECK (status IN ('available', 'quarantined', 'expired', 'depleted', 'recalled')),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, medicine_id, batch_number),
    CHECK (reserved_quantity <= on_hand_quantity),
    CONSTRAINT fk_medicine_batches_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_medicine_batches_medicine_id FOREIGN KEY (medicine_id) REFERENCES medicines (id),
    CONSTRAINT fk_medicine_batches_supplier_id FOREIGN KEY (supplier_id) REFERENCES suppliers (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX medicine_batches_fefo_idx ON medicine_batches (clinic_id, medicine_id, expiry_date, received_date);

CREATE TABLE goods_receipts (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    receipt_number      VARCHAR(60) NOT NULL,
    purchase_order_id   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    supplier_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    received_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    status              VARCHAR(20) NOT NULL DEFAULT 'received'
                        CHECK (status IN ('draft', 'received', 'cancelled')),
    notes               TEXT,
    received_by         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, receipt_number),
    CONSTRAINT fk_goods_receipts_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_goods_receipts_purchase_order_id FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders (id),
    CONSTRAINT fk_goods_receipts_supplier_id FOREIGN KEY (supplier_id) REFERENCES suppliers (id),
    CONSTRAINT fk_goods_receipts_received_by FOREIGN KEY (received_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE goods_receipt_items (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    goods_receipt_id    CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    purchase_order_item_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    medicine_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medicine_batch_id   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    unit_id             CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    quantity_received   DECIMAL(14,3) NOT NULL CHECK (quantity_received > 0),
    unit_cost            DECIMAL(18,2) NOT NULL CHECK (unit_cost >= 0),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_goods_receipt_items_goods_receipt_id FOREIGN KEY (goods_receipt_id) REFERENCES goods_receipts (id),
    CONSTRAINT fk_goods_receipt_items_purchase_order_item_id FOREIGN KEY (purchase_order_item_id) REFERENCES purchase_order_items (id),
    CONSTRAINT fk_goods_receipt_items_medicine_id FOREIGN KEY (medicine_id) REFERENCES medicines (id),
    CONSTRAINT fk_goods_receipt_items_medicine_batch_id FOREIGN KEY (medicine_batch_id) REFERENCES medicine_batches (id),
    CONSTRAINT fk_goods_receipt_items_unit_id FOREIGN KEY (unit_id) REFERENCES units (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE stock_movements (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medicine_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medicine_batch_id   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    movement_type       VARCHAR(30) NOT NULL
                        CHECK (movement_type IN ('opening', 'purchase_receipt', 'dispensing', 'return_in', 'return_out', 'adjustment_in', 'adjustment_out', 'expired', 'damaged', 'stock_opname')),
    quantity_delta      DECIMAL(14,3) NOT NULL CHECK (quantity_delta <> 0),
    quantity_after      DECIMAL(14,3) CHECK (quantity_after IS NULL OR quantity_after >= 0),
    source_type         VARCHAR(60),
    source_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    reason              TEXT,
    performed_by        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    occurred_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_stock_movements_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_stock_movements_medicine_id FOREIGN KEY (medicine_id) REFERENCES medicines (id),
    CONSTRAINT fk_stock_movements_medicine_batch_id FOREIGN KEY (medicine_batch_id) REFERENCES medicine_batches (id),
    CONSTRAINT fk_stock_movements_performed_by FOREIGN KEY (performed_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX stock_movements_batch_idx ON stock_movements (medicine_batch_id, occurred_at DESC);
CREATE INDEX stock_movements_medicine_idx ON stock_movements (clinic_id, medicine_id, occurred_at DESC);

CREATE TABLE stock_opnames (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    opname_number       VARCHAR(60) NOT NULL,
    status              VARCHAR(20) NOT NULL DEFAULT 'draft'
                        CHECK (status IN ('draft', 'counting', 'pending_approval', 'approved', 'cancelled')),
    counted_at          DATETIME(6),
    counted_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    approved_by         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    approved_at         DATETIME(6),
    notes               TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, opname_number),
    CONSTRAINT fk_stock_opnames_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_stock_opnames_counted_by FOREIGN KEY (counted_by) REFERENCES users (id),
    CONSTRAINT fk_stock_opnames_approved_by FOREIGN KEY (approved_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE stock_opname_items (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    stock_opname_id     CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medicine_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medicine_batch_id   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    system_quantity     DECIMAL(14,3) NOT NULL CHECK (system_quantity >= 0),
    counted_quantity    DECIMAL(14,3) NOT NULL CHECK (counted_quantity >= 0),
    variance_quantity   DECIMAL(14,3) GENERATED ALWAYS AS (counted_quantity - system_quantity) STORED,
    notes               TEXT,
    UNIQUE (stock_opname_id, medicine_batch_id),
    CONSTRAINT fk_stock_opname_items_stock_opname_id FOREIGN KEY (stock_opname_id) REFERENCES stock_opnames (id),
    CONSTRAINT fk_stock_opname_items_medicine_id FOREIGN KEY (medicine_id) REFERENCES medicines (id),
    CONSTRAINT fk_stock_opname_items_medicine_batch_id FOREIGN KEY (medicine_batch_id) REFERENCES medicine_batches (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE prescriptions (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    visit_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    patient_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    prescription_number VARCHAR(60) NOT NULL,
    prescribed_by       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status              VARCHAR(25) NOT NULL DEFAULT 'created'
                        CHECK (status IN ('created', 'queued', 'processing', 'partially_dispensed', 'dispensed', 'cancelled')),
    prescribed_at       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    notes               TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, prescription_number),
    CONSTRAINT fk_prescriptions_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_prescriptions_visit_id FOREIGN KEY (visit_id) REFERENCES visits (id),
    CONSTRAINT fk_prescriptions_patient_id FOREIGN KEY (patient_id) REFERENCES patients (id),
    CONSTRAINT fk_prescriptions_prescribed_by FOREIGN KEY (prescribed_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE prescription_items (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    prescription_id     CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medicine_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    quantity_prescribed DECIMAL(14,3) NOT NULL CHECK (quantity_prescribed > 0),
    unit_id             CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    dosage              VARCHAR(180),
    frequency           VARCHAR(180),
    duration            VARCHAR(100),
    instructions        TEXT,
    quantity_dispensed  DECIMAL(14,3) NOT NULL DEFAULT 0 CHECK (quantity_dispensed >= 0),
    status              VARCHAR(25) NOT NULL DEFAULT 'pending'
                        CHECK (status IN ('pending', 'partially_dispensed', 'dispensed', 'unavailable', 'cancelled')),
    CHECK (quantity_dispensed <= quantity_prescribed),
    CONSTRAINT fk_prescription_items_prescription_id FOREIGN KEY (prescription_id) REFERENCES prescriptions (id),
    CONSTRAINT fk_prescription_items_medicine_id FOREIGN KEY (medicine_id) REFERENCES medicines (id),
    CONSTRAINT fk_prescription_items_unit_id FOREIGN KEY (unit_id) REFERENCES units (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE dispensings (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    prescription_id     CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    dispensing_number   VARCHAR(60) NOT NULL,
    status              VARCHAR(20) NOT NULL DEFAULT 'processing'
                        CHECK (status IN ('processing', 'partially_dispensed', 'dispensed', 'cancelled')),
    dispensed_by        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    dispensed_at        DATETIME(6),
    notes               TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, dispensing_number),
    CONSTRAINT fk_dispensings_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_dispensings_prescription_id FOREIGN KEY (prescription_id) REFERENCES prescriptions (id),
    CONSTRAINT fk_dispensings_dispensed_by FOREIGN KEY (dispensed_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE dispensing_items (
    id                      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    dispensing_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    prescription_item_id    CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medicine_id             CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medicine_batch_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    unit_id                 CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    quantity_dispensed      DECIMAL(14,3) NOT NULL CHECK (quantity_dispensed > 0),
    unit_price_snapshot     DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (unit_price_snapshot >= 0),
    created_at              DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_dispensing_items_dispensing_id FOREIGN KEY (dispensing_id) REFERENCES dispensings (id),
    CONSTRAINT fk_dispensing_items_prescription_item_id FOREIGN KEY (prescription_item_id) REFERENCES prescription_items (id),
    CONSTRAINT fk_dispensing_items_medicine_id FOREIGN KEY (medicine_id) REFERENCES medicines (id),
    CONSTRAINT fk_dispensing_items_medicine_batch_id FOREIGN KEY (medicine_batch_id) REFERENCES medicine_batches (id),
    CONSTRAINT fk_dispensing_items_unit_id FOREIGN KEY (unit_id) REFERENCES units (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

-- --------------------------------------------------------------------------
-- 8. BILLING, CASHIER, PAYMENTS, REFUNDS, RECEIPTS
-- --------------------------------------------------------------------------
CREATE TABLE payment_methods (
    id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    code            VARCHAR(30) NOT NULL,
    name            VARCHAR(80) NOT NULL,
    method_type     VARCHAR(30) NOT NULL CHECK (method_type IN ('cash', 'bank_transfer', 'qris', 'card', 'other')),
    requires_gateway TINYINT(1) NOT NULL DEFAULT FALSE,
    is_active       TINYINT(1) NOT NULL DEFAULT TRUE,
    created_at      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, code),
    UNIQUE (clinic_id, id),
    CONSTRAINT fk_payment_methods_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE cashier_shifts (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    shift_number        VARCHAR(60) NOT NULL,
    cashier_user_id     CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status              VARCHAR(15) NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'closed', 'reviewed')),
    open_cashier_user_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin GENERATED ALWAYS AS (CASE WHEN status = 'open' THEN cashier_user_id ELSE NULL END) STORED,
    opened_at           DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    opening_cash        DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (opening_cash >= 0),
    closed_at           DATETIME(6),
    expected_cash       DECIMAL(18,2) CHECK (expected_cash IS NULL OR expected_cash >= 0),
    actual_cash         DECIMAL(18,2) CHECK (actual_cash IS NULL OR actual_cash >= 0),
    cash_difference     DECIMAL(18,2),
    closing_notes       TEXT,
    reviewed_by         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    reviewed_at         DATETIME(6),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, shift_number),
    CHECK ((status = 'open') OR closed_at IS NOT NULL),
    CONSTRAINT fk_cashier_shifts_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_cashier_shifts_cashier_user_id FOREIGN KEY (cashier_user_id) REFERENCES users (id),
    CONSTRAINT fk_cashier_shifts_reviewed_by FOREIGN KEY (reviewed_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX cashier_shifts_user_idx ON cashier_shifts (cashier_user_id, opened_at DESC);
CREATE UNIQUE INDEX cashier_one_open_shift_per_user ON cashier_shifts (clinic_id, open_cashier_user_id);

CREATE TABLE invoices (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    invoice_number      VARCHAR(60) NOT NULL,
    visit_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    patient_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    status              VARCHAR(20) NOT NULL DEFAULT 'draft'
                        CHECK (status IN ('draft', 'open', 'partially_paid', 'paid', 'void', 'cancelled', 'overdue')),
    currency            CHAR(3) NOT NULL DEFAULT 'IDR',
    subtotal            DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (subtotal >= 0),
    discount_amount     DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (discount_amount >= 0),
    tax_amount          DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (tax_amount >= 0),
    rounding_amount     DECIMAL(18,2) NOT NULL DEFAULT 0,
    total_amount        DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (total_amount >= 0),
    amount_paid         DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (amount_paid >= 0),
    balance_due         DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (balance_due >= 0),
    issued_at           DATETIME(6),
    due_at              DATETIME(6),
    created_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    voided_by           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    voided_at           DATETIME(6),
    void_reason         TEXT,
    notes               TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, invoice_number),
    CHECK (amount_paid <= total_amount OR status IN ('void', 'cancelled')),
    CONSTRAINT fk_invoices_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_invoices_visit_id FOREIGN KEY (visit_id) REFERENCES visits (id),
    CONSTRAINT fk_invoices_patient_id FOREIGN KEY (patient_id) REFERENCES patients (id),
    CONSTRAINT fk_invoices_created_by FOREIGN KEY (created_by) REFERENCES users (id),
    CONSTRAINT fk_invoices_voided_by FOREIGN KEY (voided_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX invoices_patient_idx ON invoices (patient_id, created_at DESC);
CREATE INDEX invoices_status_idx ON invoices (clinic_id, status, created_at DESC);

CREATE TABLE invoice_items (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    invoice_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    item_type           VARCHAR(30) NOT NULL CHECK (item_type IN ('service', 'medicine', 'lab', 'room', 'other')),
    source_type         VARCHAR(60),
    source_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    service_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    item_code_snapshot  VARCHAR(60),
    description_snapshot VARCHAR(220) NOT NULL,
    quantity            DECIMAL(14,3) NOT NULL CHECK (quantity > 0),
    unit_name_snapshot  VARCHAR(80),
    unit_price          DECIMAL(18,2) NOT NULL CHECK (unit_price >= 0),
    discount_amount     DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (discount_amount >= 0),
    tax_amount          DECIMAL(18,2) NOT NULL DEFAULT 0 CHECK (tax_amount >= 0),
    line_total          DECIMAL(18,2) NOT NULL CHECK (line_total >= 0),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_invoice_items_invoice_id FOREIGN KEY (invoice_id) REFERENCES invoices (id),
    CONSTRAINT fk_invoice_items_service_id FOREIGN KEY (service_id) REFERENCES service_catalog (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX invoice_items_invoice_idx ON invoice_items (invoice_id);

CREATE TABLE payments (
    id                      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id               CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    invoice_id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payment_method_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    cashier_shift_id        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    payment_number          VARCHAR(60) NOT NULL,
    provider                VARCHAR(80),
    provider_transaction_id VARCHAR(180),
    idempotency_key         VARCHAR(180),
    amount                  DECIMAL(18,2) NOT NULL CHECK (amount > 0),
    currency                CHAR(3) NOT NULL DEFAULT 'IDR',
    status                  VARCHAR(25) NOT NULL DEFAULT 'pending'
                            CHECK (status IN ('pending', 'paid', 'failed', 'expired', 'cancelled', 'partially_refunded', 'refunded', 'needs_review')),
    paid_at                 DATETIME(6),
    processed_by            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    provider_payload        JSON NOT NULL DEFAULT (JSON_OBJECT()),
    notes                   TEXT,
    created_at              DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at              DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, payment_number),
    CONSTRAINT fk_payments_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_payments_invoice_id FOREIGN KEY (invoice_id) REFERENCES invoices (id),
    CONSTRAINT fk_payments_payment_method_id FOREIGN KEY (payment_method_id) REFERENCES payment_methods (id),
    CONSTRAINT fk_payments_cashier_shift_id FOREIGN KEY (cashier_shift_id) REFERENCES cashier_shifts (id),
    CONSTRAINT fk_payments_processed_by FOREIGN KEY (processed_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE UNIQUE INDEX payments_provider_transaction_unique ON payments (provider, provider_transaction_id);
CREATE UNIQUE INDEX payments_idempotency_key_unique ON payments (clinic_id, idempotency_key);
CREATE INDEX payments_invoice_idx ON payments (invoice_id, created_at DESC);
CREATE INDEX payments_status_idx ON payments (clinic_id, status, created_at DESC);

CREATE TABLE refunds (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payment_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    refund_number       VARCHAR(60) NOT NULL,
    provider_refund_id  VARCHAR(180),
    amount              DECIMAL(18,2) NOT NULL CHECK (amount > 0),
    status              VARCHAR(20) NOT NULL DEFAULT 'pending'
                        CHECK (status IN ('pending', 'processing', 'succeeded', 'failed', 'cancelled')),
    reason              TEXT NOT NULL,
    requested_by        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    approved_by         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    processed_at        DATETIME(6),
    provider_response   JSON NOT NULL DEFAULT (JSON_OBJECT()),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, refund_number),
    CONSTRAINT fk_refunds_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_refunds_payment_id FOREIGN KEY (payment_id) REFERENCES payments (id),
    CONSTRAINT fk_refunds_requested_by FOREIGN KEY (requested_by) REFERENCES users (id),
    CONSTRAINT fk_refunds_approved_by FOREIGN KEY (approved_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX refunds_payment_idx ON refunds (payment_id, created_at DESC);

CREATE TABLE receipts (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    payment_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    receipt_number      VARCHAR(60) NOT NULL,
    receipt_path        TEXT,
    generated_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    generated_by        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    UNIQUE (clinic_id, receipt_number),
    CONSTRAINT fk_receipts_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_receipts_payment_id FOREIGN KEY (payment_id) REFERENCES payments (id),
    CONSTRAINT fk_receipts_generated_by FOREIGN KEY (generated_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE receipt_print_logs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    receipt_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    printed_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    printer_name        VARCHAR(120),
    print_type          VARCHAR(20) NOT NULL DEFAULT 'original' CHECK (print_type IN ('original', 'reprint')),
    printed_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    notes               TEXT,
    CONSTRAINT fk_receipt_print_logs_receipt_id FOREIGN KEY (receipt_id) REFERENCES receipts (id),
    CONSTRAINT fk_receipt_print_logs_printed_by FOREIGN KEY (printed_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE cash_transactions (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    cashier_shift_id    CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    transaction_type    VARCHAR(20) NOT NULL CHECK (transaction_type IN ('cash_in', 'cash_out')),
    amount              DECIMAL(18,2) NOT NULL CHECK (amount > 0),
    reason              TEXT NOT NULL,
    reference_type      VARCHAR(60),
    reference_id        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    recorded_by         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    approved_by         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_cash_transactions_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_cash_transactions_cashier_shift_id FOREIGN KEY (cashier_shift_id) REFERENCES cashier_shifts (id),
    CONSTRAINT fk_cash_transactions_recorded_by FOREIGN KEY (recorded_by) REFERENCES users (id),
    CONSTRAINT fk_cash_transactions_approved_by FOREIGN KEY (approved_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX cash_transactions_shift_idx ON cash_transactions (cashier_shift_id, created_at);

-- Payment intent di lokal adalah salinan/permintaan yang menghubungkan invoice lokal
-- dengan layanan cloud. Event webhook mentah disimpan di database cloud, bukan di sini.
CREATE TABLE payment_intents (
    id                      CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id               CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    invoice_id              CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    cloud_payment_intent_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    provider                VARCHAR(80) NOT NULL,
    order_id                VARCHAR(180) NOT NULL,
    amount                  DECIMAL(18,2) NOT NULL CHECK (amount > 0),
    currency                CHAR(3) NOT NULL DEFAULT 'IDR',
    provider_transaction_id VARCHAR(180),
    payment_status          VARCHAR(25) NOT NULL DEFAULT 'pending'
                            CHECK (payment_status IN ('pending', 'paid', 'failed', 'expired', 'cancelled', 'needs_review')),
    sync_status             VARCHAR(20) NOT NULL DEFAULT 'pending'
                            CHECK (sync_status IN ('pending', 'processing', 'synced', 'failed', 'needs_review')),
    expires_at              DATETIME(6),
    paid_at                 DATETIME(6),
    last_synced_at          DATETIME(6),
    provider_reference      JSON NOT NULL DEFAULT (JSON_OBJECT()),
    created_at              DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at              DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, order_id),
    UNIQUE (cloud_payment_intent_id),
    CONSTRAINT fk_payment_intents_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_payment_intents_invoice_id FOREIGN KEY (invoice_id) REFERENCES invoices (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX payment_intents_sync_idx ON payment_intents (sync_status, created_at);

-- Tautkan pembayaran lokal yang terbentuk dari sebuah payment intent.
-- Satu intent hanya boleh menghasilkan satu payment record lokal.
ALTER TABLE payments
    ADD COLUMN payment_intent_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ADD CONSTRAINT fk_payments_payment_intent_id FOREIGN KEY (payment_intent_id) REFERENCES payment_intents (id);

CREATE UNIQUE INDEX payments_one_record_per_intent ON payments (payment_intent_id);

CREATE TABLE payment_sync_logs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    payment_intent_id   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    direction           VARCHAR(15) NOT NULL CHECK (direction IN ('cloud_to_local', 'local_to_cloud')),
    event_reference     VARCHAR(180),
    status              VARCHAR(20) NOT NULL CHECK (status IN ('started', 'succeeded', 'failed', 'needs_review')),
    request_id          VARCHAR(180),
    error_code          VARCHAR(100),
    error_message       TEXT,
    started_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    finished_at         DATETIME(6),
    CONSTRAINT fk_payment_sync_logs_payment_intent_id FOREIGN KEY (payment_intent_id) REFERENCES payment_intents (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX payment_sync_logs_intent_idx ON payment_sync_logs (payment_intent_id, started_at DESC);

CREATE TABLE payment_sync_attempts (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    payment_sync_log_id CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    attempt_number      INTEGER NOT NULL CHECK (attempt_number > 0),
    attempted_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    result              VARCHAR(20) NOT NULL CHECK (result IN ('succeeded', 'failed')),
    error_message       TEXT,
    UNIQUE (payment_sync_log_id, attempt_number),
    CONSTRAINT fk_payment_sync_attempts_payment_sync_log_id FOREIGN KEY (payment_sync_log_id) REFERENCES payment_sync_logs (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

-- --------------------------------------------------------------------------
-- 9. DOCUMENT MANAGEMENT
-- --------------------------------------------------------------------------
CREATE TABLE patient_documents (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    patient_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    visit_id            CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    document_type       VARCHAR(60) NOT NULL,
    original_filename   VARCHAR(255) NOT NULL,
    storage_disk        VARCHAR(80) NOT NULL DEFAULT 'private',
    file_path           TEXT NOT NULL,
    mime_type           VARCHAR(120) NOT NULL,
    file_size_bytes     BIGINT NOT NULL CHECK (file_size_bytes >= 0),
    sha256_hash         CHAR(64),
    uploaded_by         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    uploaded_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    deleted_at          DATETIME(6),
    notes               TEXT,
    CONSTRAINT fk_patient_documents_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_patient_documents_patient_id FOREIGN KEY (patient_id) REFERENCES patients (id),
    CONSTRAINT fk_patient_documents_visit_id FOREIGN KEY (visit_id) REFERENCES visits (id),
    CONSTRAINT fk_patient_documents_uploaded_by FOREIGN KEY (uploaded_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX patient_documents_patient_idx ON patient_documents (patient_id, uploaded_at DESC);

CREATE TABLE document_access_logs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    document_id         CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id             CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    action              VARCHAR(20) NOT NULL CHECK (action IN ('view', 'download', 'upload', 'delete', 'restore')),
    ip_address          VARCHAR(45),
    user_agent          TEXT,
    accessed_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_document_access_logs_document_id FOREIGN KEY (document_id) REFERENCES patient_documents (id),
    CONSTRAINT fk_document_access_logs_user_id FOREIGN KEY (user_id) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX document_access_logs_document_idx ON document_access_logs (document_id, accessed_at DESC);

-- --------------------------------------------------------------------------
-- 10. AUDIT AND ACCESS LOGS
-- --------------------------------------------------------------------------
CREATE TABLE activity_logs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    actor_user_id       CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    actor_type          VARCHAR(30) NOT NULL DEFAULT 'user'
                        CHECK (actor_type IN ('user', 'service', 'system')),
    action              VARCHAR(120) NOT NULL,
    module              VARCHAR(80) NOT NULL,
    record_type         VARCHAR(100),
    record_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    old_values          JSON,
    new_values          JSON,
    reason              TEXT,
    ip_address          VARCHAR(45),
    user_agent          TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_activity_logs_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_activity_logs_actor_user_id FOREIGN KEY (actor_user_id) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX activity_logs_record_idx ON activity_logs (clinic_id, record_type, record_id, created_at DESC);
CREATE INDEX activity_logs_actor_idx ON activity_logs (clinic_id, actor_user_id, created_at DESC);

CREATE TABLE access_logs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id             CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    accessed_module     VARCHAR(100) NOT NULL,
    action              VARCHAR(80) NOT NULL,
    record_type         VARCHAR(100),
    record_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    access_granted      TINYINT(1) NOT NULL,
    denial_reason       TEXT,
    ip_address          VARCHAR(45),
    user_agent          TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_access_logs_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_access_logs_user_id FOREIGN KEY (user_id) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX access_logs_record_idx ON access_logs (clinic_id, record_type, record_id, created_at DESC);

CREATE TABLE medical_record_access_logs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    medical_record_id   CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    patient_id          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    user_id             CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    action              VARCHAR(20) NOT NULL CHECK (action IN ('view', 'create', 'sign', 'amend', 'export', 'print')),
    purpose             VARCHAR(180),
    access_granted      TINYINT(1) NOT NULL DEFAULT TRUE,
    ip_address          VARCHAR(45),
    accessed_at         DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_medical_record_access_logs_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_medical_record_access_logs_medical_record_id FOREIGN KEY (medical_record_id) REFERENCES medical_records (id),
    CONSTRAINT fk_medical_record_access_logs_patient_id FOREIGN KEY (patient_id) REFERENCES patients (id),
    CONSTRAINT fk_medical_record_access_logs_user_id FOREIGN KEY (user_id) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX medical_record_access_record_idx ON medical_record_access_logs (medical_record_id, accessed_at DESC);
CREATE INDEX medical_record_access_patient_idx ON medical_record_access_logs (patient_id, accessed_at DESC);

-- --------------------------------------------------------------------------
-- 11. INTEGRATION, OUTBOX, SYSTEM SETTINGS, OPERATIONS
-- --------------------------------------------------------------------------
CREATE TABLE integration_configs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    provider            VARCHAR(80) NOT NULL,
    environment         VARCHAR(20) NOT NULL DEFAULT 'sandbox' CHECK (environment IN ('sandbox', 'production')),
    is_enabled          TINYINT(1) NOT NULL DEFAULT FALSE,
    credential_ref      TEXT,
    settings            JSON NOT NULL DEFAULT (JSON_OBJECT()),
    last_verified_at    DATETIME(6),
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, provider, environment),
    CONSTRAINT fk_integration_configs_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE integration_logs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    provider            VARCHAR(80) NOT NULL,
    direction           VARCHAR(15) NOT NULL CHECK (direction IN ('inbound', 'outbound')),
    operation           VARCHAR(120) NOT NULL,
    external_reference  VARCHAR(180),
    status              VARCHAR(20) NOT NULL CHECK (status IN ('started', 'succeeded', 'failed', 'retrying')),
    request_id          VARCHAR(180),
    response_code       VARCHAR(40),
    error_message       TEXT,
    request_metadata    JSON NOT NULL DEFAULT (JSON_OBJECT()),
    response_metadata   JSON NOT NULL DEFAULT (JSON_OBJECT()),
    started_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    finished_at         DATETIME(6),
    CONSTRAINT fk_integration_logs_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX integration_logs_provider_idx ON integration_logs (clinic_id, provider, started_at DESC);

CREATE TABLE outbox_events (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    event_key           VARCHAR(180) NOT NULL,
    aggregate_type      VARCHAR(100) NOT NULL,
    aggregate_id        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    event_type          VARCHAR(120) NOT NULL,
    payload             JSON NOT NULL,
    status              VARCHAR(20) NOT NULL DEFAULT 'pending'
                        CHECK (status IN ('pending', 'processing', 'published', 'failed', 'needs_review')),
    attempts            INTEGER NOT NULL DEFAULT 0 CHECK (attempts >= 0),
    available_at        DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    published_at        DATETIME(6),
    last_error          TEXT,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, event_key),
    CONSTRAINT fk_outbox_events_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX outbox_events_pending_idx ON outbox_events (status, available_at, created_at);

CREATE TABLE system_settings (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    setting_key         VARCHAR(150) NOT NULL,
    setting_value       JSON NOT NULL,
    description         TEXT,
    updated_by          CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    created_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    updated_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
    UNIQUE (clinic_id, setting_key),
    CONSTRAINT fk_system_settings_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_system_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE backup_logs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    backup_type         VARCHAR(30) NOT NULL CHECK (backup_type IN ('database', 'files', 'full')),
    storage_location    TEXT NOT NULL,
    status              VARCHAR(20) NOT NULL CHECK (status IN ('started', 'succeeded', 'failed', 'verified')),
    size_bytes          BIGINT CHECK (size_bytes IS NULL OR size_bytes >= 0),
    checksum            VARCHAR(128),
    started_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    finished_at         DATETIME(6),
    verified_at         DATETIME(6),
    error_message       TEXT,
    triggered_by        CHAR(36) CHARACTER SET ascii COLLATE ascii_bin,
    CONSTRAINT fk_backup_logs_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id),
    CONSTRAINT fk_backup_logs_triggered_by FOREIGN KEY (triggered_by) REFERENCES users (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;

CREATE TABLE health_check_logs (
    id                  CHAR(36) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    clinic_id           CHAR(36) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    component           VARCHAR(80) NOT NULL,
    status              VARCHAR(20) NOT NULL CHECK (status IN ('healthy', 'degraded', 'unhealthy')),
    response_time_ms    INTEGER CHECK (response_time_ms IS NULL OR response_time_ms >= 0),
    details             JSON NOT NULL DEFAULT (JSON_OBJECT()),
    checked_at          DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_health_check_logs_clinic_id FOREIGN KEY (clinic_id) REFERENCES clinics (id)) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_0900_as_ci;
CREATE INDEX health_check_component_idx ON health_check_logs (clinic_id, component, checked_at DESC);

-- --------------------------------------------------------------------------
-- 13. STARTER PAYMENT METHODS
-- --------------------------------------------------------------------------
-- Jalankan ulang seed secara aman: unique clinic_id + code menjaga duplikasi.
-- Setelah clinic dibuat, masukkan payment method untuk clinic tersebut.
-- Contoh:
-- INSERT INTO payment_methods (clinic_id, code, name, method_type, requires_gateway)
-- VALUES
-- ('<CLINIC_UUID>', 'CASH', 'Tunai', 'cash', FALSE),
-- ('<CLINIC_UUID>', 'TRANSFER', 'Transfer Bank', 'bank_transfer', FALSE),
-- ('<CLINIC_UUID>', 'QRIS', 'QRIS', 'qris', TRUE)
-- Untuk MySQL gunakan INSERT ... ON DUPLICATE KEY UPDATE atau seeder idempoten Laravel.

-- ============================================================================
-- IMPLEMENTATION NOTES (MUST BE ENFORCED IN APPLICATION SERVICES)
-- ============================================================================
-- A. Inventory:
--    Saat membuat stock_movement, lock medicine_batches dengan SELECT ... FOR UPDATE,
--    validasi on_hand_quantity, insert ledger entry, lalu update balance dalam satu
--    database transaction. Jangan update saldo tanpa stock_movement.
--
-- B. Payment:
--    Dalam satu transaction, insert payment idempoten dan update invoices.amount_paid,
--    balance_due, serta status. Kunci invoice dengan SELECT ... FOR UPDATE.
--    Jangan menghapus payment yang telah berhasil; gunakan refunds/void workflow.
--
-- C. RME:
--    Setelah medical_records.status='signed', jangan edit isi catatan. Koreksi dibuat
--    pada medical_record_amendments dan akses/perubahan dicatat.
--
-- D. Webhook:
--    Webhook mentah dan verifikasi provider disimpan di DATABASE CLOUD, bukan database
--    lokal. Gunakan schema file cloud terpisah.
--
-- E. Clinic scoping:
--    Setiap query data harus dibatasi clinic_id dan diuji agar tidak terjadi cross-clinic
--    access. Foreign key lintas clinic dapat diperketat lagi pada implementasi.
--
-- F. Financial accounting:
--    Schema ini mencakup billing, kasir, pembayaran, dan refund dasar; belum merupakan
--    double-entry accounting/general ledger penuh.

-- ============================================================================
-- 12. IMMUTABILITY GUARDS (MYSQL TRIGGERS)
-- ============================================================================
DELIMITER $$

CREATE TRIGGER medical_records_signed_before_update
BEFORE UPDATE ON medical_records
FOR EACH ROW
BEGIN
    IF OLD.status = 'signed' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Signed medical records are immutable; create an amendment instead.';
    END IF;
END$$

CREATE TRIGGER medical_records_signed_before_delete
BEFORE DELETE ON medical_records
FOR EACH ROW
BEGIN
    IF OLD.status = 'signed' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Signed medical records are immutable; create an amendment instead.';
    END IF;
END$$

CREATE TRIGGER medical_record_amendments_no_update
BEFORE UPDATE ON medical_record_amendments
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; UPDATE is not permitted.';
END$$

CREATE TRIGGER medical_record_amendments_no_delete
BEFORE DELETE ON medical_record_amendments
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; DELETE is not permitted.';
END$$

CREATE TRIGGER lab_result_versions_no_update
BEFORE UPDATE ON lab_result_versions
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; UPDATE is not permitted.';
END$$

CREATE TRIGGER lab_result_versions_no_delete
BEFORE DELETE ON lab_result_versions
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; DELETE is not permitted.';
END$$

CREATE TRIGGER stock_movements_no_update
BEFORE UPDATE ON stock_movements
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; UPDATE is not permitted.';
END$$

CREATE TRIGGER stock_movements_no_delete
BEFORE DELETE ON stock_movements
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; DELETE is not permitted.';
END$$

CREATE TRIGGER queue_calls_no_update
BEFORE UPDATE ON queue_calls
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; UPDATE is not permitted.';
END$$

CREATE TRIGGER queue_calls_no_delete
BEFORE DELETE ON queue_calls
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; DELETE is not permitted.';
END$$

CREATE TRIGGER receipt_print_logs_no_update
BEFORE UPDATE ON receipt_print_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; UPDATE is not permitted.';
END$$

CREATE TRIGGER receipt_print_logs_no_delete
BEFORE DELETE ON receipt_print_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; DELETE is not permitted.';
END$$

CREATE TRIGGER document_access_logs_no_update
BEFORE UPDATE ON document_access_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; UPDATE is not permitted.';
END$$

CREATE TRIGGER document_access_logs_no_delete
BEFORE DELETE ON document_access_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; DELETE is not permitted.';
END$$

CREATE TRIGGER activity_logs_no_update
BEFORE UPDATE ON activity_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; UPDATE is not permitted.';
END$$

CREATE TRIGGER activity_logs_no_delete
BEFORE DELETE ON activity_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; DELETE is not permitted.';
END$$

CREATE TRIGGER access_logs_no_update
BEFORE UPDATE ON access_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; UPDATE is not permitted.';
END$$

CREATE TRIGGER access_logs_no_delete
BEFORE DELETE ON access_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; DELETE is not permitted.';
END$$

CREATE TRIGGER medical_record_access_logs_no_update
BEFORE UPDATE ON medical_record_access_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; UPDATE is not permitted.';
END$$

CREATE TRIGGER medical_record_access_logs_no_delete
BEFORE DELETE ON medical_record_access_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; DELETE is not permitted.';
END$$

CREATE TRIGGER health_check_logs_no_update
BEFORE UPDATE ON health_check_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; UPDATE is not permitted.';
END$$

CREATE TRIGGER health_check_logs_no_delete
BEFORE DELETE ON health_check_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; DELETE is not permitted.';
END$$

DELIMITER ;

-- ============================================================================
-- MYSQL / LARAVEL IMPLEMENTATION NOTES
-- ============================================================================
-- 1. UUID: seluruh CHAR(36) primary/foreign keys harus dibuat oleh Laravel,
--    misalnya dengan Illuminate\Database\Eloquent\Concerns\HasUuids.
-- 2. DATETIME(6) disimpan sebagai UTC; atur timezone aplikasi/database secara
--    konsisten. MySQL DATETIME tidak menyimpan timezone.
-- 3. JSON adalah pengganti JSONB; allowed_scopes disimpan sebagai JSON array.
-- 4. MySQL 8.0.16+ menegakkan CHECK constraints.
-- 5. updated_at menggunakan ON UPDATE CURRENT_TIMESTAMP(6).
-- 6. Index parsial PostgreSQL diubah menjadi index biasa / unique nullable.
--    Untuk cashier, generated column open_cashier_user_id menjaga satu shift
--    terbuka per kasir per klinik.
-- 7. Aturan klinis, transisi workflow, refund kumulatif, tenant scoping, dan
--    integritas stok/pembayaran tetap wajib diterapkan di Laravel Services.
-- 8. Jangan simpan data sensitif/secret mentah; enkripsi di application layer.
-- 9. Jalankan pada database staging kosong terlebih dahulu.
