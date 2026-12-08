-- MySQL 8 / MariaDB schema for a fresh M-CARE install.
-- Import into an empty database only. Back up existing data before migration.
-- M-CARE Database Schema
CREATE TABLE tbl_system_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    system_name VARCHAR(100) DEFAULT 'M-CARE',
    system_email VARCHAR(100),
    system_contact VARCHAR(20),
    system_address VARCHAR(200),
    system_logo VARCHAR(100) DEFAULT 'logo.png'
);
INSERT INTO tbl_system_settings (system_name, system_email, system_contact, system_address) VALUES ('M-CARE', 'admin@mcare.rw', '+250700000000', 'Kigali, Rwanda');

CREATE TABLE tbl_roles (
    role_id INT AUTO_INCREMENT PRIMARY KEY,
    role_name VARCHAR(50) NOT NULL
);
INSERT INTO tbl_roles (role_id, role_name) VALUES (1,'Administrator'),(2,'Healthcare Professional'),(3,'Community Health Worker'),(4,'Supervisor'),(5,'Pregnant/postpartum woman');

CREATE TABLE tbl_users (
    u_id INT AUTO_INCREMENT PRIMARY KEY,
    f_name VARCHAR(50) NOT NULL,
    l_name VARCHAR(50) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    phone VARCHAR(20),
    usn VARCHAR(50) UNIQUE NOT NULL,
    pwd VARCHAR(255) NOT NULL,
    log_role INT NOT NULL DEFAULT 3,
    preferred_language VARCHAR(10) NOT NULL DEFAULT 'en',
    facility_id INT,
    mother_id INT UNIQUE,
    is_active SMALLINT DEFAULT 1,
    log_status SMALLINT DEFAULT 1,
    last_logged_in TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (log_role) REFERENCES tbl_roles(role_id)
);

CREATE TABLE tbl_password_updates (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    password_updated SMALLINT DEFAULT 0,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES tbl_users(u_id)
);

CREATE TABLE tbl_user_session (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sess_id VARCHAR(64),
    username VARCHAR(100),
    ip VARCHAR(45),
    time_login TIMESTAMP,
    time_logout TIMESTAMP,
    status VARCHAR(5) DEFAULT 'ON'
);

CREATE TABLE mcare_mobile_sessions (
    session_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_mcare_mobile_sessions_user (user_id),
    INDEX idx_mcare_mobile_sessions_expiry (expires_at),
    CONSTRAINT fk_mcare_mobile_sessions_user
        FOREIGN KEY (user_id) REFERENCES tbl_users(u_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tbl_facilities (
    facility_id INT AUTO_INCREMENT PRIMARY KEY,
    facility_name VARCHAR(100) NOT NULL,
    facility_type VARCHAR(50),
    district VARCHAR(50),
    sector VARCHAR(50),
    contact VARCHAR(20),
    is_active SMALLINT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE tbl_mothers (
    mother_id INT AUTO_INCREMENT PRIMARY KEY,
    national_id VARCHAR(20),
    f_name VARCHAR(50) NOT NULL,
    l_name VARCHAR(50) NOT NULL,
    dob DATE,
    phone VARCHAR(20),
    emergency_contact_name VARCHAR(100),
    emergency_contact_phone VARCHAR(20),
    pregnancy_test_result VARCHAR(30),
    address VARCHAR(200),
    district VARCHAR(50),
    sector VARCHAR(50),
    cell VARCHAR(50),
    village VARCHAR(50),
    education_level VARCHAR(50),
    preferred_language VARCHAR(10) DEFAULT 'rw',
    consent_given SMALLINT DEFAULT 0,
    consent_at TIMESTAMP,
    chw_id INT,
    facility_id INT,
    is_active SMALLINT DEFAULT 1,
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (chw_id) REFERENCES tbl_users(u_id),
    FOREIGN KEY (facility_id) REFERENCES tbl_facilities(facility_id),
    FOREIGN KEY (created_by) REFERENCES tbl_users(u_id)
);

ALTER TABLE tbl_users
    ADD CONSTRAINT fk_user_mother FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id);

CREATE TABLE tbl_pregnancies (
    pregnancy_id INT AUTO_INCREMENT PRIMARY KEY,
    mother_id INT NOT NULL,
    lmp DATE,
    edd DATE,
    dating_source VARCHAR(30) DEFAULT 'lmp',
    dating_confidence VARCHAR(20) DEFAULT 'unknown',
    ultrasound_edd DATE,
    gravida INT DEFAULT 1,
    parity INT DEFAULT 0,
    pregnancy_status VARCHAR(20) DEFAULT 'active',
    confirmed_by INT,
    confirmed_at TIMESTAMP,
    confirmation_method VARCHAR(80),
    pregnancy_test_result VARCHAR(30),
    pregnancy_test_date DATE,
    delivery_date DATE,
    postpartum_followup_date DATE,
    prev_miscarriages SMALLINT DEFAULT 0,
    prev_abortions SMALLINT DEFAULT 0,
    prev_ectopic SMALLINT DEFAULT 0,
    prev_stillbirths SMALLINT DEFAULT 0,
    prev_neonatal_death SMALLINT DEFAULT 0,
    prev_caesarean SMALLINT DEFAULT 0,
    obstetric_flags TEXT,
    obstetric_verified_by INT,
    obstetric_verified_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id),
    FOREIGN KEY (confirmed_by) REFERENCES tbl_users(u_id),
    FOREIGN KEY (obstetric_verified_by) REFERENCES tbl_users(u_id)
);

CREATE TABLE tbl_pregnancy_delivery_history (
    delivery_history_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    mother_id INT NOT NULL,
    pregnancy_id INT,
    delivery_sequence INT NOT NULL DEFAULT 1,
    delivery_method VARCHAR(60) NOT NULL DEFAULT 'unknown',
    pregnancy_outcome VARCHAR(60) NOT NULL DEFAULT 'unknown',
    gestational_age_cat VARCHAR(30) DEFAULT 'unknown',
    num_babies SMALLINT DEFAULT 1,
    complications TEXT,
    notes TEXT,
    recorded_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id),
    FOREIGN KEY (pregnancy_id) REFERENCES tbl_pregnancies(pregnancy_id),
    FOREIGN KEY (recorded_by) REFERENCES tbl_users(u_id),
    INDEX idx_delivery_history_mother (mother_id),
    INDEX idx_delivery_history_pregnancy (pregnancy_id)
);

CREATE TABLE tbl_anc_visits (
    anc_id INT AUTO_INCREMENT PRIMARY KEY,
    pregnancy_id INT NOT NULL,
    mother_id INT NOT NULL,
    visit_number INT DEFAULT 1,
    visit_date DATE NOT NULL,
    gestational_age_weeks INT,
    gestational_age_days INT,
    weight DECIMAL(5,2),
    bp_systolic INT,
    bp_diastolic INT,
    fundal_height DECIMAL(5,2),
    fetal_heart_rate INT,
    hemoglobin DECIMAL(4,2),
    urine_protein VARCHAR(10),
    urine_glucose VARCHAR(10),
    hiv_status VARCHAR(20),
    syphilis_status VARCHAR(20),
    height_cm DECIMAL(5,2),
    temperature_c DECIMAL(4,1),
    respiratory_rate INT,
    pulse INT,
    oxygen_saturation DECIMAL(4,1),
    estimated_baby_weight_grams INT,
    blood_group VARCHAR(10),
    rhesus_factor VARCHAR(20),
    hepatitis_b_status VARCHAR(20),
    malaria_status VARCHAR(20),
    sickle_cell_status VARCHAR(30),
    ultrasound_summary TEXT,
    investigation_source VARCHAR(100),
    other_tests TEXT,
    tetanus_dose VARCHAR(20),
    iron_folic_given SMALLINT DEFAULT 0,
    itn_given SMALLINT DEFAULT 0,
    next_visit_date DATE,
    notes TEXT,
    recorded_by INT,
    facility_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pregnancy_id) REFERENCES tbl_pregnancies(pregnancy_id),
    FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id),
    FOREIGN KEY (recorded_by) REFERENCES tbl_users(u_id)
);

CREATE TABLE tbl_maternal_history (
    history_id INT AUTO_INCREMENT PRIMARY KEY,
    mother_id INT NOT NULL,
    pregnancy_id INT,
    previous_preeclampsia SMALLINT DEFAULT 0,
    chronic_hypertension SMALLINT DEFAULT 0,
    diabetes SMALLINT DEFAULT 0,
    kidney_disease SMALLINT DEFAULT 0,
    multiple_pregnancy SMALLINT DEFAULT 0,
    previous_stillbirth SMALLINT DEFAULT 0,
    previous_severe_complication SMALLINT DEFAULT 0,
    medical_history TEXT,
    obstetric_history TEXT,
    previous_pregnancies TEXT,
    living_children VARCHAR(30),
    pregnancy_outcomes TEXT,
    previous_delivery_mode VARCHAR(100),
    last_birth_date DATE,
    birth_spacing VARCHAR(100),
    current_symptoms TEXT,
    complications TEXT,
    conditions TEXT,
    surgical_history TEXT,
    family_history TEXT,
    mental_health_history TEXT,
    medications TEXT,
    allergies TEXT,
    risk_factors TEXT,
    priority_findings TEXT,
    missing_assessments TEXT,
    follow_up TEXT,
    care_plan TEXT,
    care_team_message TEXT,
    recorded_by INT NOT NULL,
    reviewed_by INT,
    reviewed_at TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id),
    FOREIGN KEY (pregnancy_id) REFERENCES tbl_pregnancies(pregnancy_id),
    FOREIGN KEY (recorded_by) REFERENCES tbl_users(u_id),
    FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id)
);

CREATE TABLE tbl_symptoms (
    symptom_id INT AUTO_INCREMENT PRIMARY KEY,
    symptom_name VARCHAR(100) NOT NULL,
    symptom_name_rw VARCHAR(120),
    symptom_category VARCHAR(50),
    severity_weight INT DEFAULT 1,
    is_active SMALLINT DEFAULT 1
);
INSERT INTO tbl_symptoms (symptom_name, symptom_category, severity_weight) VALUES
('Severe headache','Neurological',3),('Blurred vision','Neurological',3),('Swelling of face/hands/feet','Cardiovascular',2),
('Vaginal bleeding','Obstetric',3),('Severe abdominal pain','Obstetric',3),('Reduced fetal movement','Obstetric',2),
('Fever','Infection',2),('Difficulty breathing','Respiratory',3),('Convulsions','Neurological',3),
('Vomiting','Gastrointestinal',1),('Dizziness','Neurological',2),('Chest pain','Cardiovascular',3),
('Leaking fluid','Obstetric',2),('Painful urination','Infection',1),('Fatigue','General',1);

UPDATE tbl_symptoms SET symptom_name_rw=CASE symptom_name
    WHEN 'Severe headache' THEN 'Umutwe uribwa cyane'
    WHEN 'Blurred vision' THEN 'Kutabona neza'
    WHEN 'Swelling of face/hands/feet' THEN 'Kubyimba mu maso, mu ntoki cyangwa mu birenge'
    WHEN 'Vaginal bleeding' THEN 'Kuva amaraso mu gitsina'
    WHEN 'Severe abdominal pain' THEN 'Ububabare bukabije mu nda'
    WHEN 'Reduced fetal movement' THEN 'Kugabanuka kw’ingendo z’umwana uri mu nda'
    WHEN 'Fever' THEN 'Umuriro'
    WHEN 'Difficulty breathing' THEN 'Guhumeka bigoranye'
    WHEN 'Convulsions' THEN 'Gufatwa n’igicuri'
    WHEN 'Vomiting' THEN 'Kuruka'
    WHEN 'Dizziness' THEN 'Kuzungera'
    WHEN 'Chest pain' THEN 'Kubabara mu gatuza'
    WHEN 'Leaking fluid' THEN 'Amazi ava mu nda ibyara'
    WHEN 'Painful urination' THEN 'Kubabara igihe cyo kwihagarika'
    WHEN 'Fatigue' THEN 'Umunaniro'
    ELSE symptom_name_rw END;

CREATE TABLE tbl_symptom_reports (
    report_id INT AUTO_INCREMENT PRIMARY KEY,
    mother_id INT NOT NULL,
    pregnancy_id INT,
    reported_by INT,
    report_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    symptoms_json TEXT,
    onset_at TIMESTAMP,
    severity VARCHAR(20),
    symptom_pattern VARCHAR(30),
    worsening SMALLINT DEFAULT 0,
    already_sought_care SMALLINT DEFAULT 0,
    reported_temperature DECIMAL(4,1),
    reported_systolic INT,
    reported_diastolic INT,
    reference_code VARCHAR(24) UNIQUE,
    voice_recording VARCHAR(200),
    additional_notes TEXT,
    alert_generated SMALLINT DEFAULT 0,
    status VARCHAR(20) DEFAULT 'pending',
    FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id),
    FOREIGN KEY (pregnancy_id) REFERENCES tbl_pregnancies(pregnancy_id)
);

CREATE TABLE tbl_alerts (
    alert_id INT AUTO_INCREMENT PRIMARY KEY,
    report_id INT,
    mother_id INT NOT NULL,
    pregnancy_id INT,
    alert_level VARCHAR(20) NOT NULL,
    alert_message TEXT,
    assigned_to INT,
    facility_id INT,
    acknowledged_by INT,
    acknowledged_at TIMESTAMP,
    escalated_to INT,
    escalated_at TIMESTAMP,
    status VARCHAR(20) DEFAULT 'open',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (report_id) REFERENCES tbl_symptom_reports(report_id),
    FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id),
    FOREIGN KEY (assigned_to) REFERENCES tbl_users(u_id),
    FOREIGN KEY (facility_id) REFERENCES tbl_facilities(facility_id),
    FOREIGN KEY (acknowledged_by) REFERENCES tbl_users(u_id)
);

CREATE TABLE tbl_referrals (
    referral_id INT AUTO_INCREMENT PRIMARY KEY,
    mother_id INT NOT NULL,
    alert_id INT,
    referred_by INT NOT NULL,
    referred_to_facility INT,
    referral_reason TEXT,
    referral_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    transport_arranged SMALLINT DEFAULT 0,
    transport_notes VARCHAR(200),
    arrival_confirmed SMALLINT DEFAULT 0,
    arrival_date TIMESTAMP,
    outcome VARCHAR(50),
    outcome_notes TEXT,
    status VARCHAR(20) DEFAULT 'pending',
    FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id),
    FOREIGN KEY (referred_by) REFERENCES tbl_users(u_id),
    FOREIGN KEY (referred_to_facility) REFERENCES tbl_facilities(facility_id)
);

CREATE TABLE tbl_chw_visits (
    visit_id INT AUTO_INCREMENT PRIMARY KEY,
    mother_id INT NOT NULL,
    chw_id INT NOT NULL,
    alert_id INT,
    visit_date DATE NOT NULL,
    visit_type VARCHAR(50),
    contact_method VARCHAR(30),
    contact_result VARCHAR(30),
    visit_notes TEXT,
    mother_condition VARCHAR(50),
    action_taken TEXT,
    next_visit_date DATE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id),
    FOREIGN KEY (chw_id) REFERENCES tbl_users(u_id)
);

CREATE TABLE tbl_messages (
    message_id INT AUTO_INCREMENT PRIMARY KEY,
    sender_id INT NOT NULL,
    receiver_id INT NOT NULL,
    mother_id INT,
    subject VARCHAR(200),
    message_body TEXT NOT NULL,
    is_read SMALLINT DEFAULT 0,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (sender_id) REFERENCES tbl_users(u_id),
    FOREIGN KEY (receiver_id) REFERENCES tbl_users(u_id)
);

CREATE TABLE tbl_mcare_chat_conversations (
    conversation_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    mother_id INT NOT NULL,
    user_id INT NOT NULL,
    language VARCHAR(10) NOT NULL DEFAULT 'rw',
    status VARCHAR(50) NOT NULL DEFAULT 'active',
    conversation_state JSON NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id),
    FOREIGN KEY (user_id) REFERENCES tbl_users(u_id)
);

CREATE TABLE tbl_mcare_chat_turns (
    turn_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    conversation_id BIGINT  NOT NULL,
    speaker VARCHAR(50) NOT NULL,
    original_text TEXT NOT NULL,
    normalized_text TEXT NULL,
    structured_data JSON NULL,
    intent VARCHAR(80) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (conversation_id) REFERENCES tbl_mcare_chat_conversations(conversation_id) ON DELETE CASCADE
);

CREATE TABLE tbl_nutrition_content (
    content_id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    content_body TEXT NOT NULL,
    trimester VARCHAR(10),
    content_type VARCHAR(50),
    language VARCHAR(10) DEFAULT 'en',
    created_by INT,
    is_active SMALLINT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE tbl_nutrition_checkins (
    checkin_id INT AUTO_INCREMENT PRIMARY KEY,
    mother_id INT NOT NULL,
    pregnancy_id INT,
    checkin_date DATE NOT NULL,
    meals_per_day INT,
    has_eaten SMALLINT DEFAULT 0,
    fruit_vegetable SMALLINT DEFAULT 0,
    nausea_or_difficulty SMALLINT DEFAULT 0,
    food_access_difficulty SMALLINT DEFAULT 0,
    food_groups_json TEXT,
    iron_supplement SMALLINT DEFAULT 0,
    folic_acid SMALLINT DEFAULT 0,
    notes TEXT,
    recorded_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id)
);

CREATE TABLE tbl_education_content (
    content_id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    content_body TEXT NOT NULL,
    category VARCHAR(50),
    trimester VARCHAR(10),
    language VARCHAR(10) DEFAULT 'en',
    is_active SMALLINT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE tbl_reminders (
    reminder_id INT AUTO_INCREMENT PRIMARY KEY,
    mother_id INT NOT NULL,
    reminder_type VARCHAR(50),
    reminder_message TEXT,
    reminder_date TIMESTAMP,
    is_sent SMALLINT DEFAULT 0,
    sent_at TIMESTAMP,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id)
);

CREATE TABLE tbl_notifications (
    notif_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    notif_type VARCHAR(50),
    notif_message TEXT,
    reference_id INT,
    reference_type VARCHAR(50),
    is_read SMALLINT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES tbl_users(u_id)
);

CREATE TABLE tbl_audit_log (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(100),
    table_name VARCHAR(50),
    record_id INT,
    old_values TEXT,
    new_values TEXT,
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Default admin user (password: Admin@1234)
INSERT INTO tbl_users (f_name, l_name, email, phone, usn, pwd, log_role, is_active, log_status)
VALUES ('System', 'Admin', 'admin@mcare.rw', '+250700000000', 'admin', '$2y$12$ozji3gFglrAjlkosrQfG9ePAlWLW3DPAhH332/qyVYpowIgnlnZBS', 1, 1, 1);
INSERT INTO tbl_password_updates (user_id, password_updated) VALUES (1, 0);
-- M-CARE maternal intelligence foundation. Additive migration; clinical rules
-- start in draft and disabled until a qualified clinical approver enables them.
CREATE TABLE IF NOT EXISTS tbl_clinical_rules (
    rule_id INT AUTO_INCREMENT PRIMARY KEY,
    rule_code VARCHAR(80) NOT NULL,
    version VARCHAR(30) NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    rule_definition JSON NOT NULL,
    approval_status VARCHAR(50) NOT NULL DEFAULT 'draft',
    is_enabled SMALLINT NOT NULL DEFAULT 0,
    effective_at TIMESTAMP NULL,
    review_due_at TIMESTAMP NULL,
    created_by INT NULL,
    approved_by INT NULL,
    approved_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_clinical_rule_creator FOREIGN KEY (created_by) REFERENCES tbl_users(u_id),
    CONSTRAINT fk_clinical_rule_approver FOREIGN KEY (approved_by) REFERENCES tbl_users(u_id)
);

CREATE TABLE IF NOT EXISTS tbl_ai_knowledge_documents (
    document_id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(250) NOT NULL,
    source_organization VARCHAR(200) NOT NULL,
    source_url VARCHAR(1000) NULL,
    version VARCHAR(50) NOT NULL,
    publication_date DATE NULL,
    language VARCHAR(10) NOT NULL,
    applicable_stage VARCHAR(40) NOT NULL DEFAULT 'all',
    content_category VARCHAR(60) NOT NULL,
    clinical_topic VARCHAR(120) NOT NULL DEFAULT '',
    attribution TEXT NULL,
    content_body TEXT NOT NULL,
    approval_status VARCHAR(50) NOT NULL DEFAULT 'draft',
    effective_at DATE NULL,
    review_due_at DATE NULL,
    approved_by INT NULL,
    approved_at TIMESTAMP NULL,
    reviewer_role VARCHAR(100) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_knowledge_approver FOREIGN KEY (approved_by) REFERENCES tbl_users(u_id),
    INDEX idx_ai_knowledge_topic_source (approval_status, language, clinical_topic)
);

CREATE TABLE IF NOT EXISTS tbl_ai_model_versions (
    model_id INT AUTO_INCREMENT PRIMARY KEY,
    model_name VARCHAR(120) NOT NULL,
    version VARCHAR(50) NOT NULL,
    model_type VARCHAR(60) NOT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'development',
    evaluation_summary JSON NULL,
    approved_by INT NULL,
    approved_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_model_approver FOREIGN KEY (approved_by) REFERENCES tbl_users(u_id)
);

CREATE TABLE IF NOT EXISTS tbl_maternal_ai_events (
    event_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    mother_id INT NOT NULL,
    pregnancy_id INT NULL,
    actor_user_id INT NULL,
    event_type VARCHAR(60) NOT NULL,
    source_type VARCHAR(60) NULL,
    source_id BIGINT NULL,
    language VARCHAR(10) NULL,
    model_name VARCHAR(120) NULL,
    model_version VARCHAR(50) NULL,
    rule_code VARCHAR(80) NULL,
    rule_version VARCHAR(30) NULL,
    input_digest CHAR(64) NULL,
    result_summary JSON NULL,
    review_status VARCHAR(50) NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_event_mother FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id),
    CONSTRAINT fk_ai_event_pregnancy FOREIGN KEY (pregnancy_id) REFERENCES tbl_pregnancies(pregnancy_id),
    CONSTRAINT fk_ai_event_actor FOREIGN KEY (actor_user_id) REFERENCES tbl_users(u_id)
);

CREATE TABLE IF NOT EXISTS tbl_ai_feedback (
    feedback_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    event_id BIGINT NOT NULL,
    reviewed_by INT NOT NULL,
    feedback_category VARCHAR(50) NOT NULL,
    feedback_note TEXT NULL,
    verified_outcome VARCHAR(120) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_feedback_event FOREIGN KEY (event_id) REFERENCES tbl_maternal_ai_events(event_id),
    CONSTRAINT fk_ai_feedback_reviewer FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id)
);

CREATE TABLE IF NOT EXISTS tbl_alert_events (
    alert_event_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    alert_id INT NOT NULL,
    actor_user_id INT NULL,
    event_type VARCHAR(50) NOT NULL,
    from_user_id INT NULL,
    to_user_id INT NULL,
    event_note VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_alert_event_alert FOREIGN KEY (alert_id) REFERENCES tbl_alerts(alert_id),
    CONSTRAINT fk_alert_event_actor FOREIGN KEY (actor_user_id) REFERENCES tbl_users(u_id),
    CONSTRAINT fk_alert_event_from_user FOREIGN KEY (from_user_id) REFERENCES tbl_users(u_id),
    CONSTRAINT fk_alert_event_to_user FOREIGN KEY (to_user_id) REFERENCES tbl_users(u_id)
);
-- Store a traceable, structured-intake summary for each maternal symptom report.
-- This is an administrative summary for professional review, not a diagnosis.
CREATE TABLE IF NOT EXISTS tbl_report_analyses (
    analysis_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    report_id INT NOT NULL,
    analysis_version VARCHAR(40) NOT NULL DEFAULT 'structured-intake-0.1',
    summary_text TEXT NOT NULL,
    findings_json JSON NOT NULL,
    review_status VARCHAR(50) NOT NULL DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    review_note VARCHAR(1000) NULL,
    generated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_report_analysis_report FOREIGN KEY (report_id) REFERENCES tbl_symptom_reports(report_id),
    CONSTRAINT fk_report_analysis_reviewer FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id)
);

-- Governed dataset preparation, offline training jobs, and held-out evaluation.
-- Raw conversations are not training data; only explicitly de-identified,
-- authorized and professionally reviewed examples belong in these tables.
CREATE TABLE IF NOT EXISTS tbl_ai_datasets (
    dataset_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    dataset_name VARCHAR(180) NOT NULL,
    dataset_version VARCHAR(50) NOT NULL,
    language_scope VARCHAR(40) NOT NULL DEFAULT 'en,rw',
    purpose VARCHAR(80) NOT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'draft',
    source_description VARCHAR(500) NULL,
    deidentification_method VARCHAR(200) NULL,
    consent_basis VARCHAR(500) NULL,
    created_by INT NULL,
    approved_by INT NULL,
    approved_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_dataset_creator FOREIGN KEY (created_by) REFERENCES tbl_users(u_id),
    CONSTRAINT fk_ai_dataset_approver FOREIGN KEY (approved_by) REFERENCES tbl_users(u_id)
);

CREATE TABLE IF NOT EXISTS tbl_ai_dataset_examples (
    example_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    dataset_id BIGINT  NOT NULL,
    split_name VARCHAR(50) NOT NULL,
    language VARCHAR(10) NOT NULL,
    input_text TEXT NOT NULL,
    expected_output TEXT NULL,
    annotations JSON NOT NULL,
    source_digest CHAR(64) NULL,
    quality_status VARCHAR(50) NOT NULL DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_example_dataset FOREIGN KEY (dataset_id) REFERENCES tbl_ai_datasets(dataset_id) ON DELETE CASCADE,
    CONSTRAINT fk_ai_example_reviewer FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id)
);

CREATE TABLE IF NOT EXISTS tbl_ai_training_jobs (
    job_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    dataset_id BIGINT  NOT NULL,
    base_model_id INT NULL,
    output_model_id INT NULL,
    job_type VARCHAR(50) NOT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'queued',
    configuration JSON NOT NULL,
    metrics JSON NULL,
    artifact_path VARCHAR(500) NULL,
    error_summary TEXT NULL,
    requested_by INT NOT NULL,
    started_at TIMESTAMP NULL,
    finished_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_training_dataset FOREIGN KEY (dataset_id) REFERENCES tbl_ai_datasets(dataset_id),
    CONSTRAINT fk_ai_training_base_model FOREIGN KEY (base_model_id) REFERENCES tbl_ai_model_versions(model_id),
    CONSTRAINT fk_ai_training_output_model FOREIGN KEY (output_model_id) REFERENCES tbl_ai_model_versions(model_id),
    CONSTRAINT fk_ai_training_requester FOREIGN KEY (requested_by) REFERENCES tbl_users(u_id)
);

CREATE TABLE IF NOT EXISTS tbl_ai_training_job_logs (
    log_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    job_id BIGINT  NOT NULL,
    log_level VARCHAR(50) NOT NULL DEFAULT 'info',
    message VARCHAR(2000) NOT NULL,
    details JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_job_log_job FOREIGN KEY (job_id) REFERENCES tbl_ai_training_jobs(job_id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS tbl_ai_model_evaluations (
    evaluation_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    model_id INT NOT NULL,
    dataset_id BIGINT  NOT NULL,
    job_id BIGINT  NULL,
    evaluation_scope VARCHAR(80) NOT NULL,
    metrics JSON NOT NULL,
    reviewer_notes TEXT NULL,
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_eval_model FOREIGN KEY (model_id) REFERENCES tbl_ai_model_versions(model_id),
    CONSTRAINT fk_ai_eval_dataset FOREIGN KEY (dataset_id) REFERENCES tbl_ai_datasets(dataset_id),
    CONSTRAINT fk_ai_eval_job FOREIGN KEY (job_id) REFERENCES tbl_ai_training_jobs(job_id),
    CONSTRAINT fk_ai_eval_reviewer FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id)
);

CREATE TABLE IF NOT EXISTS tbl_ai_knowledge_chunks (
    chunk_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    document_id INT NOT NULL,
    chunk_index INT  NOT NULL,
    chunk_text TEXT NOT NULL,
    embedding_model VARCHAR(120) NULL,
    embedding JSON NULL,
    content_hash CHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ai_knowledge_chunk_document FOREIGN KEY (document_id) REFERENCES tbl_ai_knowledge_documents(document_id) ON DELETE CASCADE
);


-- IVR development features and synthetic prompt fixtures.
-- Development-only IVR simulator and local Asterisk call records.
-- No live telephone integrations, patient identifiers, or outbound-call jobs are stored here.

CREATE TABLE IF NOT EXISTS ivr_calls (
    ivr_call_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    call_uuid CHAR(36) NOT NULL,
    call_source VARCHAR(50) NOT NULL DEFAULT 'web_simulator',
    is_test SMALLINT NOT NULL DEFAULT 1,
    caller_number VARCHAR(32) NOT NULL,
    caller_fixture VARCHAR(40) DEFAULT NULL,
    language VARCHAR(2) DEFAULT NULL,
    state VARCHAR(32) NOT NULL DEFAULT 'welcome',
    current_menu VARCHAR(32) NOT NULL DEFAULT 'welcome',
    last_input VARCHAR(16) DEFAULT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'active',
    created_by INT DEFAULT NULL,
    started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    answered_at TIMESTAMP NULL DEFAULT NULL,
    ended_at TIMESTAMP NULL DEFAULT NULL,
    duration_seconds INT  DEFAULT NULL,
    waiting_seconds INT  DEFAULT NULL,
    error_message VARCHAR(500) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ivr_calls_user FOREIGN KEY (created_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS ivr_call_events (
    event_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    ivr_call_id BIGINT  NOT NULL,
    event_type VARCHAR(40) NOT NULL,
    menu_key VARCHAR(40) DEFAULT NULL,
    event_value VARCHAR(100) DEFAULT NULL,
    event_payload TEXT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ivr_events_call FOREIGN KEY (ivr_call_id) REFERENCES ivr_calls(ivr_call_id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS ivr_call_queue (
    queue_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    ivr_call_id BIGINT  NOT NULL,
    queue_status VARCHAR(50) NOT NULL DEFAULT 'waiting',
    handled_by INT DEFAULT NULL,
    queued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL DEFAULT NULL,
    resolution_note VARCHAR(255) DEFAULT NULL,
    CONSTRAINT fk_ivr_queue_call FOREIGN KEY (ivr_call_id) REFERENCES ivr_calls(ivr_call_id) ON DELETE CASCADE,
    CONSTRAINT fk_ivr_queue_user FOREIGN KEY (handled_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS ivr_emergency_escalations (
    escalation_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    ivr_call_id BIGINT  NOT NULL,
    signal_key VARCHAR(60) NOT NULL,
    escalation_status VARCHAR(50) NOT NULL DEFAULT 'recorded_test',
    reviewed_by INT DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at TIMESTAMP NULL DEFAULT NULL,
    CONSTRAINT fk_ivr_escalation_call FOREIGN KEY (ivr_call_id) REFERENCES ivr_calls(ivr_call_id) ON DELETE CASCADE,
    CONSTRAINT fk_ivr_escalation_user FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS ivr_test_config (
    config_key VARCHAR(80) NOT NULL PRIMARY KEY,
    config_value VARCHAR(500) NOT NULL,
    updated_by INT DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ivr_config_user FOREIGN KEY (updated_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS ivr_voice_prompts (
    prompt_id INT AUTO_INCREMENT PRIMARY KEY,
    prompt_key VARCHAR(60) NOT NULL,
    language VARCHAR(2) NOT NULL,
    prompt_text TEXT NOT NULL,
    audio_path VARCHAR(255) DEFAULT NULL,
    is_active SMALLINT NOT NULL DEFAULT 1,
    updated_by INT DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ivr_prompt_user FOREIGN KEY (updated_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS ivr_menu_options (
    option_id INT AUTO_INCREMENT PRIMARY KEY,
    menu_key VARCHAR(40) NOT NULL,
    language VARCHAR(2) NOT NULL,
    digit CHAR(1) NOT NULL,
    option_label VARCHAR(180) NOT NULL,
    action_key VARCHAR(40) NOT NULL,
    is_active SMALLINT NOT NULL DEFAULT 1,
    sort_order SMALLINT  NOT NULL DEFAULT 0,
    updated_by INT DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ivr_menu_user FOREIGN KEY (updated_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS ivr_test_fixture_data (
    fixture_data_id INT AUTO_INCREMENT PRIMARY KEY,
    fixture_key VARCHAR(40) NOT NULL,
    data_type VARCHAR(50) NOT NULL,
    label_en VARCHAR(180) NOT NULL,
    label_rw VARCHAR(180) NOT NULL,
    details_en TEXT NOT NULL,
    details_rw TEXT NOT NULL,
    scheduled_at TIMESTAMP NULL DEFAULT NULL
);

INSERT INTO ivr_test_config (config_key,config_value) VALUES
('max_concurrent_calls','10'),('speech_test_enabled','1') ;

INSERT INTO ivr_voice_prompts (prompt_key,language,prompt_text) VALUES
('welcome','en','Welcome to M-CARE. This is a development test call. Press 1 for Kinyarwanda or 2 for English.'),
('welcome','rw','Murakaza neza kuri M-CARE. Iki ni ikigeragezo. Kanda 1 ukoreshe Ikinyarwanda cyangwa 2 ukoreshe Icyongereza.'),
('main','en','For pregnancy information press 1. For urgent warning signs press 2. For pregnancy nutrition and education press 3. For appointment information press 4. For medication reminders press 5. To request a simulated healthcare worker connection press 6. To repeat press 7. To end this test call press 8.'),
('main','rw','Ku makuru yo gutwita kanda 1. Ku bimenyetso by’akaga kanda 2. Ku mirire n’inyigisho kanda 3. Ku makuru y’igihe cyo kwisuzumisha kanda 4. Ku kwibutswa imiti kanda 5. Gusaba kuganira n’umukozi w’ubuzima mu kigeragezo kanda 6. Gusubiramo kanda 7. Gusoza ikigeragezo kanda 8.'),
('education','en','Press 1 for first trimester information, 2 for second trimester, 3 for third trimester, 4 for general pregnancy guidance, or 9 to return.'),
('education','rw','Ku makuru y’igihembwe cya mbere kanda 1, icya kabiri kanda 2, icya gatatu kanda 3, inama rusange kanda 4, cyangwa 9 usubire inyuma.'),
('emergency','en','If you may be experiencing a pregnancy emergency, seek immediate professional medical care now. This test call cannot contact emergency services. Press 1 to record a test escalation, or 9 to return to the main menu.'),
('emergency','rw','Niba ushobora kuba ufite ikibazo cyihutirwa mu gihe cyo gutwita, hita ushaka ubufasha bw’umukozi w’ubuzima. Iki kigeragezo ntigihamagara ubutabazi. Kanda 1 kugira ngo wandike ikigeragezo cy’ubutabazi, cyangwa 9 usubire ku ntangiriro.'),
('appointment','en','This synthetic test caller has no appointment records. No real appointment information was accessed.'),
('appointment','rw','Uyu muntu w’ikigeragezo nta makuru y’igihe cyo kwisuzumisha afite. Nta makuru y’umuntu nyawe yakoreshejwe.'),
('medication','en','This synthetic test caller has no medication reminder records. Follow instructions from your healthcare professional.'),
('medication','rw','Uyu muntu w’ikigeragezo nta makuru yo kwibutswa imiti afite. Kurikiza amabwiriza y’umukozi w’ubuzima.'),
('queue','en','Your test call has been placed in the simulated healthcare worker queue. No real call is being transferred.'),
('queue','rw','Ikigeragezo cyawe cyashyizwe ku rutonde rw’ikigeragezo rw’abakozi b’ubuzima. Nta guhamagara nyakuri kurimo gukorwa.'),
('emergency_instruction','en','Seek immediate medical care now. Do not wait for a return call or message.'),
('emergency_instruction','rw','Hita ushaka ubuvuzi. Ntutegereze ko baguhamagara cyangwa bakwandikira.'),
('invalid','en','That option is not available. Please try again.'),
('invalid','rw','Icyo wahisemo ntikiboneka. Ongera ugerageze.'),
('ended','en','Thank you. This M-CARE development test call has ended.'),
('ended','rw','Urakoze. Ikigeragezo cya M-CARE kirarangiye.') ;

INSERT INTO ivr_menu_options (menu_key,language,digit,option_label,action_key,sort_order) VALUES
('welcome','en','1','Kinyarwanda','set_rw',1),('welcome','en','2','English','set_en',2),
('welcome','rw','1','Ikinyarwanda','set_rw',1),('welcome','rw','2','Icyongereza','set_en',2),
('main','en','1','Pregnancy health information','pregnancy_info',1),('main','en','2','Pregnancy danger signs and emergency guidance','emergency',2),('main','en','3','Pregnancy nutrition and health education','nutrition',3),('main','en','4','Appointment information','appointment',4),('main','en','5','Medication reminders','medication',5),('main','en','6','Speak to a healthcare worker','queue',6),('main','en','7','Repeat the menu','repeat',7),('main','en','8','End the call','hangup',8),
('main','rw','1','Amakuru ku gutwita','pregnancy_info',1),('main','rw','2','Ibimenyetso by’akaga n’ubufasha bwihuse','emergency',2),('main','rw','3','Imirire n’inyigisho ku buzima','nutrition',3),('main','rw','4','Amakuru yo kwisuzumisha','appointment',4),('main','rw','5','Kwibutswa imiti','medication',5),('main','rw','6','Kuvugana n’umukozi w’ubuzima','queue',6),('main','rw','7','Subiramo amahitamo','repeat',7),('main','rw','8','Soza ikigeragezo','hangup',8),
('education','en','1','First trimester','trimester_1',1),('education','en','2','Second trimester','trimester_2',2),('education','en','3','Third trimester','trimester_3',3),('education','en','4','General guidance','trimester_all',4),('education','en','9','Return to main menu','back',9),
('education','rw','1','Igihembwe cya mbere','trimester_1',1),('education','rw','2','Igihembwe cya kabiri','trimester_2',2),('education','rw','3','Igihembwe cya gatatu','trimester_3',3),('education','rw','4','Inama rusange','trimester_all',4),('education','rw','9','Subira ku ntangiriro','back',9),
('emergency','en','1','Record a test emergency escalation','escalate_test',1),('emergency','en','9','Return to main menu','back',9),
('emergency','rw','1','Andika ikigeragezo cy’ubutabazi','escalate_test',1),('emergency','rw','9','Subira ku ntangiriro','back',9) ;

-- Synthetic reminders are explicitly unrelated to real mothers and clinical records.
INSERT INTO ivr_test_fixture_data (fixture_key,data_type,label_en,label_rw,details_en,details_rw,scheduled_at) VALUES
('synthetic_pregnancy_1','appointment','ANC test appointment','Igihe cy’ikigeragezo cyo kwisuzumisha inda','Synthetic demonstration appointment only. Confirm actual appointments with your care team.','Iki ni igihe cy’ikigeragezo gusa. Emeza igihe nyacyo n’itsinda ry’ubuzima.',DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 7 DAY)),
('synthetic_pregnancy_2','appointment','ANC test appointment','Igihe cy’ikigeragezo cyo kwisuzumisha inda','Synthetic demonstration appointment only. Confirm actual appointments with your care team.','Iki ni igihe cy’ikigeragezo gusa. Emeza igihe nyacyo n’itsinda ry’ubuzima.',DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 7 DAY)),
('synthetic_pregnancy_3','appointment','ANC test appointment','Igihe cy’ikigeragezo cyo kwisuzumisha inda','Synthetic demonstration appointment only. Confirm actual appointments with your care team.','Iki ni igihe cy’ikigeragezo gusa. Emeza igihe nyacyo n’itsinda ry’ubuzima.',DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 7 DAY)),
('synthetic_pregnancy_2','medication_reminder','Generic test medication reminder','Kwibutswa imiti mu kigeragezo','Synthetic reminder only; no medicine or dose is specified. Follow only your own clinician-approved instructions.','Kwibutsa mu kigeragezo gusa; nta muti cyangwa ingano byavuzwe. Kurikiza amabwiriza yemejwe n’umukozi w’ubuzima wawe gusa.',DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 1 DAY)),
('synthetic_pregnancy_3','medication_reminder','Generic test medication reminder','Kwibutswa imiti mu kigeragezo','Synthetic reminder only; no medicine or dose is specified. Follow only your own clinician-approved instructions.','Kwibutsa mu kigeragezo gusa; nta muti cyangwa ingano byavuzwe. Kurikiza amabwiriza yemejwe n’umukozi w’ubuzima wawe gusa.',DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 1 DAY)) ;


-- Reviewed education seeds.
-- migrations/011_ivr_education_seed.sql
-- Adds minimal approved IVR education and nutrition content in English and Kinyarwanda.
-- All content is generic maternal health guidance. Requires clinical review before deployment.
-- Reversible: DELETE FROM tbl_education_content WHERE created_by IS NULL AND category IN ('pregnancy','danger_signs','anc');
--             DELETE FROM tbl_nutrition_content WHERE created_by IS NULL;

INSERT INTO tbl_education_content (title, content_body, category, trimester, language, is_active) VALUES

-- English · Trimester 1
('First Trimester: What to Expect',
 'Weeks 1–12. Your baby''s major organs begin forming. You may feel nausea, fatigue, and breast tenderness. Take folic acid daily. Attend your first ANC visit as early as possible.',
 'pregnancy', '1', 'en', 1),

('First Trimester: Danger Signs',
 'Seek care immediately if you have heavy bleeding, severe abdominal pain, high fever, or fainting. Do not wait — go to the nearest health facility.',
 'danger_signs', '1', 'en', 1),

-- English · Trimester 2
('Second Trimester: What to Expect',
 'Weeks 13–26. Nausea usually improves. You will begin to feel the baby move around week 18–20. Attend your scheduled ANC visits. Monitor blood pressure.',
 'pregnancy', '2', 'en', 1),

('Second Trimester: Danger Signs',
 'Seek care immediately for severe headache, blurred vision, swelling of face or hands, reduced baby movement, or any bleeding.',
 'danger_signs', '2', 'en', 1),

-- English · Trimester 3
('Third Trimester: What to Expect',
 'Weeks 27–40. Your baby grows rapidly. Prepare your birth plan and know your nearest health facility. Attend all ANC visits. Rest and monitor baby movements daily.',
 'pregnancy', '3', 'en', 1),

('Third Trimester: Danger Signs',
 'Go to a health facility immediately for heavy bleeding, severe abdominal pain, no baby movement for several hours, severe headache, or difficulty breathing.',
 'danger_signs', '3', 'en', 1),

-- English · General
('ANC Visits: Why They Matter',
 'Antenatal care visits help detect problems early. You should have at least 8 ANC contacts during pregnancy. Bring your health card to every visit.',
 'anc', 'all', 'en', 1),

('Pregnancy Warning Signs',
 'Always seek immediate care for: heavy bleeding, severe headache, blurred vision, convulsions, difficulty breathing, high fever, or no baby movement. These are emergencies.',
 'danger_signs', 'all', 'en', 1),

-- Kinyarwanda · Trimester 1
('Igihembwe cya mbere: Ibyo gutegereza',
 'Indwi 1–12. Ingingo z''umwana zitangira gushingwa. Ushobora kumva isesemi, umunaniro, n''ububabare bw''amabere. Fata acide folique buri munsi. Genda kwisuzumisha vuba.',
 'pregnancy', '1', 'rw', 1),

('Igihembwe cya mbere: Ibimenyetso by''akaga',
 'Hita ushaka ubufasha niba ufite: amaraso menshi, ububabare bukabije mu nda, umuriro mwinshi, cyangwa guhindukira. Ntutegereze — genda ku kigo nderabuzima hafi.',
 'danger_signs', '1', 'rw', 1),

-- Kinyarwanda · Trimester 2
('Igihembwe cya kabiri: Ibyo gutegereza',
 'Indwi 13–26. Isesemi ikunze gukira. Uzatangira kumva umwana anyeganyeza hagati y''indwi 18–20. Genda kwisuzumisha nk''uko byateganyijwe. Genzura umuvuduko w''amaraso.',
 'pregnancy', '2', 'rw', 1),

('Igihembwe cya kabiri: Ibimenyetso by''akaga',
 'Hita ushaka ubufasha niba ufite: umutwe uribwa cyane, kutabona neza, kubyimba mu maso cyangwa mu ntoki, umwana ataginyeganyeza, cyangwa amaraso.',
 'danger_signs', '2', 'rw', 1),

-- Kinyarwanda · Trimester 3
('Igihembwe cya gatatu: Ibyo gutegereza',
 'Indwi 27–40. Umwana akura vuba. Tegura gahunda yo kubyarira no kumenya ikigo nderabuzima hafi. Genda kwisuzumisha buri gihe. Ruhuka kandi ugenzure inyeganyeza z''umwana buri munsi.',
 'pregnancy', '3', 'rw', 1),

('Igihembwe cya gatatu: Ibimenyetso by''akaga',
 'Genda vuba ku kigo nderabuzima niba ufite: amaraso menshi, ububabare bukabije mu nda, umwana ataginyeganyeza amasaha menshi, umutwe uribwa cyane, cyangwa guhumeka bigoranye.',
 'danger_signs', '3', 'rw', 1),

-- Kinyarwanda · General
('Kwisuzumisha inda: Impamvu bifite akamaro',
 'Kwisuzumisha inda bigufasha kumenya ibibazo vuba. Ugomba kwisuzumisha inshuro 8 nibura mu gihe cyo gutwita. Zana ikarita y''ubuzima buri gihe.',
 'anc', 'all', 'rw', 1),

('Ibimenyetso by''akaga mu gutwita',
 'Hita ushaka ubufasha niba ufite: amaraso menshi, umutwe uribwa cyane, kutabona neza, igicuri, guhumeka bigoranye, umuriro mwinshi, cyangwa umwana ataginyeganyeza. Izi ni impanuka.',
 'danger_signs', 'all', 'rw', 1) ;


INSERT INTO tbl_nutrition_content (title, content_body, trimester, content_type, language, is_active) VALUES

-- English
('Nutrition in Pregnancy: Key Foods',
 'Eat a variety of foods including vegetables, fruits, beans, eggs, and dairy. Iron-rich foods like dark leafy greens and meat help prevent anaemia. Drink clean water throughout the day.',
 'all', 'general', 'en', 1),

('First Trimester Nutrition',
 'Take folic acid supplements to prevent birth defects. Eat small frequent meals to manage nausea. Avoid alcohol, raw meat, and unpasteurised dairy.',
 '1', 'general', 'en', 1),

('Second Trimester Nutrition',
 'Increase iron and calcium intake. Eat beans, lentils, milk, and fortified foods. Your baby''s bones are developing — calcium is essential.',
 '2', 'general', 'en', 1),

('Third Trimester Nutrition',
 'Eat protein-rich foods to support baby''s growth. Continue iron and folic acid supplements. Avoid large meals before bed. Stay hydrated.',
 '3', 'general', 'en', 1),

-- Kinyarwanda
('Imirire mu gihe cyo gutwita: Ibiryo by''ingenzi',
 'Rya ibiryo bitandukanye harimo imboga, imbuto, ibishyimbo, amagi, n''amata. Ibiryo birimo icyuma nk''imboga z''icyatsi gikijije bigufasha kwirinda indwara y''amaraso macye. Nywa amazi meza buri munsi.',
 'all', 'general', 'rw', 1),

('Imirire mu gihembwe cya mbere',
 'Fata imiti ya acide folique kugirango wirinde indwara z''inzira z''inda. Rya kenshi ariko bike kugirango ugabanya isesemi. Irinde inzoga, inyama zitabitse, n''amata adatetse.',
 '1', 'general', 'rw', 1),

('Imirire mu gihembwe cya kabiri',
 'Ongerera icyuma na calcium mu mirire yawe. Rya ibishyimbo, amata, n''ibiryo byongewemo intungamubiri. Amagufwa y''umwana akura — calcium ni ngombwa.',
 '2', 'general', 'rw', 1),

('Imirire mu gihembwe cya gatatu',
 'Rya ibiryo birimo poroteyine nyinshi kugirango umwana akure neza. Komeza gufata imiti ya icyuma na acide folique. Irinde kurya byinshi mbere yo kuryama. Nywa amazi ahagije.',
 '3', 'general', 'rw', 1) ;


-- Outbound-call consent and queue features.
-- M-CARE outbound calling foundation. Requires a separately authorized PSTN/SIP
-- provider; this migration does not configure or originate a phone call.

CREATE TABLE IF NOT EXISTS mcare_call_consent (
    mother_id INT NOT NULL PRIMARY KEY,
    consent_status VARCHAR(50) NOT NULL DEFAULT 'not_recorded',
    consent_source VARCHAR(255) DEFAULT NULL,
    consented_at TIMESTAMP NULL DEFAULT NULL,
    withdrawn_at TIMESTAMP NULL DEFAULT NULL,
    recorded_by INT DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mcare_call_consent_mother FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id) ON DELETE CASCADE,
    CONSTRAINT fk_mcare_call_consent_user FOREIGN KEY (recorded_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS mcare_outbound_calls (
    call_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    call_uuid CHAR(36) NOT NULL,
    vonage_uuid VARCHAR(36) DEFAULT NULL,
    webhook_token_hash CHAR(64) DEFAULT NULL,
    mother_id INT NOT NULL,
    source_reminder_id INT DEFAULT NULL,
    destination_number VARCHAR(20) NOT NULL,
    purpose VARCHAR(50) NOT NULL,
    ivr_script_key VARCHAR(40) NOT NULL DEFAULT 'maternal_wellbeing',
    language VARCHAR(2) NOT NULL DEFAULT 'rw',
    status VARCHAR(50) NOT NULL DEFAULT 'pending',
    call_priority SMALLINT  NOT NULL DEFAULT 5,
    scheduled_at TIMESTAMP NULL DEFAULT NULL,
    started_at TIMESTAMP NULL DEFAULT NULL,
    answered_at TIMESTAMP NULL DEFAULT NULL,
    ended_at TIMESTAMP NULL DEFAULT NULL,
    duration_seconds INT  DEFAULT NULL,
    retry_count SMALLINT  NOT NULL DEFAULT 0,
    initiated_by INT DEFAULT NULL,
    ami_action_id VARCHAR(80) DEFAULT NULL,
    asterisk_uniqueid VARCHAR(80) DEFAULT NULL,
    asterisk_channel VARCHAR(255) DEFAULT NULL,
    failure_reason VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mcare_outbound_mother FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id) ON DELETE RESTRICT,
    CONSTRAINT fk_mcare_outbound_reminder FOREIGN KEY (source_reminder_id) REFERENCES tbl_reminders(reminder_id) ON DELETE SET NULL,
    CONSTRAINT fk_mcare_outbound_user FOREIGN KEY (initiated_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS mcare_outbound_call_events (
    event_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    call_id BIGINT  NOT NULL,
    event_type VARCHAR(40) NOT NULL,
    event_detail VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_mcare_outbound_event_call FOREIGN KEY (call_id) REFERENCES mcare_outbound_calls(call_id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS mcare_vonage_ivr_scripts (
    script_key VARCHAR(40) PRIMARY KEY,
    script_name VARCHAR(100) NOT NULL,
    is_active BOOLEAN NOT NULL DEFAULT TRUE,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
INSERT INTO mcare_vonage_ivr_scripts(script_key,script_name) VALUES
    ('maternal_wellbeing','Maternal wellbeing and care-team follow-up'),
    ('danger_signs','Danger signs and urgent care guidance') ;

CREATE TABLE IF NOT EXISTS mcare_vonage_webhook_events (
    webhook_event_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    call_id BIGINT NOT NULL REFERENCES mcare_outbound_calls(call_id) ON DELETE CASCADE,
    event_key CHAR(64) NOT NULL UNIQUE,
    event_type VARCHAR(40) NOT NULL,
    payload JSON NOT NULL,
    received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS mcare_vonage_ivr_responses (
    response_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    call_id BIGINT NOT NULL REFERENCES mcare_outbound_calls(call_id) ON DELETE CASCADE,
    step_key VARCHAR(40) NOT NULL,
    digits VARCHAR(16),
    timed_out BOOLEAN NOT NULL DEFAULT FALSE,
    conversation_uuid VARCHAR(64),
    received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    event_key CHAR(64) NOT NULL UNIQUE
);

CREATE UNIQUE INDEX uq_mcare_outbound_vonage_uuid ON mcare_outbound_calls(vonage_uuid);
CREATE INDEX idx_mcare_vonage_events_call ON mcare_vonage_webhook_events(call_id, received_at);
CREATE INDEX idx_mcare_vonage_responses_call ON mcare_vonage_ivr_responses(call_id, received_at);

CREATE TABLE IF NOT EXISTS mcare_call_back_requests (
    callback_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    call_id BIGINT  NOT NULL,
    mother_id INT NOT NULL,
    status VARCHAR(50) NOT NULL DEFAULT 'pending',
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL DEFAULT NULL,
    handled_by INT DEFAULT NULL,
    CONSTRAINT fk_mcare_callback_call FOREIGN KEY (call_id) REFERENCES mcare_outbound_calls(call_id) ON DELETE CASCADE,
    CONSTRAINT fk_mcare_callback_mother FOREIGN KEY (mother_id) REFERENCES tbl_mothers(mother_id) ON DELETE RESTRICT,
    CONSTRAINT fk_mcare_callback_user FOREIGN KEY (handled_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS mcare_outbound_runtime (
    runtime_key VARCHAR(50) NOT NULL PRIMARY KEY,
    runtime_status VARCHAR(50) NOT NULL DEFAULT 'disconnected',
    heartbeat_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Production prompts have separate keys from the synthetic development prompts.
-- Upload approved mono 8 kHz PCM WAV files from the IVR settings panel before enabling calls.
INSERT INTO ivr_voice_prompts (prompt_key,language,prompt_text) VALUES
('outbound_gate','rw','M-CARE iraguhamagaye. Niba ushaka kumva ubutumwa rusange kanda 1. Guhagarika kanda 0.'),
('outbound_gate','en','This is M-CARE. Press 1 to hear a general message, or 0 to end the call.'),
('outbound_language','rw','Gukomeza mu Kinyarwanda kanda 1. Continue in English, press 2.'),
('outbound_language','en','For Kinyarwanda, press 1. For English, press 2.'),
('outbound_welcome','rw','Murakaza neza kuri M-CARE. Turahari kugira ngo tugufashe. Iyi ni telefoni rusange. Nta makuru bwite ari buvugwe kuri iyi telefoni.'),
('outbound_welcome','en','Welcome to M-CARE. We are here to support you. This is a general automated call. We will not share personal health information on this call.'),
('outbound_menu','rw','Ku butumwa rusange ku buzima bwo gutwita kanda 1. Gusaba ko itsinda ry’ubuzima riguhamagara kanda 2. Gusoza kanda 0.'),
('outbound_menu','en','For general pregnancy health information, press 1. To request a call back from your care team, press 2. To end, press 0.'),
('outbound_general_info','rw','Jya kwisuzumisha inda ku gihe kandi ukurikize inama z’abakozi b’ubuzima. Niba ufite amaraso, ububabare bukabije, umutwe uribwa cyane, cyangwa guhumeka bigoranye, hita ushaka ubuvuzi.'),
('outbound_general_info','en','Attend antenatal care on schedule and follow your health worker’s advice. For bleeding, severe pain, a severe headache, or difficulty breathing, seek professional care promptly.'),
('outbound_callback_ack','rw','Twakiriye ubusabe bwawe. Itsinda ry’ubuzima rizasuzuma ubusabe bwo kuguhamagara.'),
('outbound_callback_ack','en','Your request has been recorded. Your care team will review the request to call you back.'),
('outbound_goodbye','rw','Murakoze. M-CARE iragushimira. Murabeho.'),
('outbound_goodbye','en','Thank you for listening. Goodbye.'),
('outbound_invalid','rw','Icyo wahisemo nticyumvikanye. Ongera ugerageze.'),
('outbound_invalid','en','That selection was not recognized. Please try again.'),
('outbound_vonage_menu','rw','Ku makuru rusange ku buzima kanda 1. Gusaba ko itsinda ry’ubuzima riguhamagara kanda 2. Niba ukeneye ubufasha bwihuse kanda 9.'),
('outbound_vonage_menu','en','For general maternal health information, press 1. To request a call from your care team, press 2. If you need urgent help, press 9.') ;


-- Secondary indexes extracted from the MySQL schema declarations.
CREATE UNIQUE INDEX uq_history_pregnancy ON tbl_maternal_history (pregnancy_id);
CREATE INDEX idx_mcare_chat_owner_status ON tbl_mcare_chat_conversations (mother_id,user_id,status,updated_at);
CREATE INDEX idx_mcare_chat_turn_order ON tbl_mcare_chat_turns (conversation_id,turn_id);
CREATE UNIQUE INDEX uq_clinical_rule_version ON tbl_clinical_rules (rule_code, version);
CREATE INDEX idx_clinical_rule_active ON tbl_clinical_rules (approval_status, is_enabled, effective_at);
CREATE INDEX idx_ai_knowledge_lookup ON tbl_ai_knowledge_documents (approval_status, language, applicable_stage, content_category);
CREATE UNIQUE INDEX uq_ai_model_version ON tbl_ai_model_versions (model_name, version);
CREATE INDEX idx_maternal_ai_event ON tbl_maternal_ai_events (mother_id, created_at);
CREATE INDEX idx_ai_event_review ON tbl_maternal_ai_events (review_status, created_at);
CREATE INDEX idx_ai_feedback_date ON tbl_ai_feedback (created_at);
CREATE INDEX idx_alert_events_timeline ON tbl_alert_events (alert_id, created_at);
CREATE UNIQUE INDEX uq_report_analysis_report ON tbl_report_analyses (report_id);
CREATE INDEX idx_report_analysis_review ON tbl_report_analyses (review_status, generated_at);
CREATE UNIQUE INDEX uq_ai_dataset_version ON tbl_ai_datasets (dataset_name,dataset_version);
CREATE INDEX idx_ai_dataset_status ON tbl_ai_datasets (status,purpose);
CREATE INDEX idx_ai_examples_dataset_split ON tbl_ai_dataset_examples (dataset_id,split_name,quality_status);
CREATE INDEX idx_ai_examples_dedup ON tbl_ai_dataset_examples (dataset_id,source_digest);
CREATE INDEX idx_ai_training_queue ON tbl_ai_training_jobs (status,created_at);
CREATE INDEX idx_ai_training_dataset ON tbl_ai_training_jobs (dataset_id,created_at);
CREATE INDEX idx_ai_job_log_order ON tbl_ai_training_job_logs (job_id,log_id);
CREATE INDEX idx_ai_eval_model ON tbl_ai_model_evaluations (model_id,created_at);
CREATE INDEX idx_ai_eval_dataset ON tbl_ai_model_evaluations (dataset_id,evaluation_scope);
CREATE UNIQUE INDEX uq_ai_knowledge_chunk ON tbl_ai_knowledge_chunks (document_id,chunk_index);
CREATE INDEX idx_ai_knowledge_chunk_hash ON tbl_ai_knowledge_chunks (content_hash);
CREATE UNIQUE INDEX uq_ivr_call_uuid ON ivr_calls (call_uuid);
CREATE INDEX idx_ivr_calls_active ON ivr_calls (is_test,status,started_at);
CREATE INDEX idx_ivr_calls_created_by ON ivr_calls (created_by,created_at);
CREATE INDEX idx_ivr_calls_language ON ivr_calls (language,created_at);
CREATE INDEX idx_ivr_events_call_time ON ivr_call_events (ivr_call_id,created_at);
CREATE INDEX idx_ivr_events_type_time ON ivr_call_events (event_type,created_at);
CREATE INDEX idx_ivr_queue_status_time ON ivr_call_queue (queue_status,queued_at);
CREATE UNIQUE INDEX uq_ivr_queue_call ON ivr_call_queue (ivr_call_id);
CREATE INDEX idx_ivr_escalation_time ON ivr_emergency_escalations (created_at);
CREATE UNIQUE INDEX uq_ivr_prompt_language ON ivr_voice_prompts (prompt_key,language);
CREATE INDEX idx_ivr_prompt_active ON ivr_voice_prompts (is_active,prompt_key);
CREATE UNIQUE INDEX uq_ivr_menu_digit_language ON ivr_menu_options (menu_key,language,digit);
CREATE INDEX idx_ivr_menu_active_order ON ivr_menu_options (menu_key,language,is_active,sort_order);
CREATE UNIQUE INDEX uq_ivr_fixture_data_type ON ivr_test_fixture_data (fixture_key,data_type);
CREATE INDEX idx_ivr_fixture_schedule ON ivr_test_fixture_data (fixture_key,scheduled_at);
CREATE UNIQUE INDEX uq_mcare_outbound_uuid ON mcare_outbound_calls (call_uuid);
CREATE UNIQUE INDEX uq_mcare_outbound_reminder ON mcare_outbound_calls (source_reminder_id);
CREATE UNIQUE INDEX uq_mcare_outbound_action ON mcare_outbound_calls (ami_action_id);
CREATE INDEX idx_mcare_outbound_status_schedule ON mcare_outbound_calls (status,scheduled_at);
CREATE INDEX idx_mcare_outbound_priority_schedule ON mcare_outbound_calls (status,call_priority,scheduled_at);
CREATE INDEX idx_mcare_outbound_mother_time ON mcare_outbound_calls (mother_id,created_at);
CREATE INDEX idx_mcare_outbound_asterisk ON mcare_outbound_calls (asterisk_uniqueid);
CREATE INDEX idx_mcare_outbound_events_call ON mcare_outbound_call_events (call_id,created_at);
CREATE UNIQUE INDEX uq_mcare_callback_call ON mcare_call_back_requests (call_id);
CREATE INDEX idx_mcare_callback_status ON mcare_call_back_requests (status,requested_at);

-- Kinyarwanda language platform tables (migrations 027 and 028).
CREATE TABLE IF NOT EXISTS tbl_kiny_import_sources (
    source_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_name VARCHAR(255) NOT NULL,
    source_url VARCHAR(1000) NOT NULL,
    source_version VARCHAR(255) DEFAULT NULL,
    license_name VARCHAR(100) NOT NULL,
    license_url VARCHAR(1000) DEFAULT NULL,
    attribution TEXT,
    content_sha256 CHAR(64) NOT NULL,
    record_counts JSON,
    imported_by INT NULL,
    imported_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_kiny_source_hash (content_sha256),
    INDEX idx_kiny_source_name (source_name),
    CONSTRAINT fk_kiny_source_user FOREIGN KEY (imported_by)
        REFERENCES tbl_users(u_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_kiny_vocabulary (
    word_id INT AUTO_INCREMENT PRIMARY KEY,
    kiny_word VARCHAR(200) NOT NULL,
    english_meaning TEXT NOT NULL,
    part_of_speech VARCHAR(50),
    noun_class VARCHAR(30),
    plural_form VARCHAR(200),
    singular_form VARCHAR(200),
    verb_root VARCHAR(100),
    pronunciation_guide VARCHAR(300),
    example_kiny TEXT,
    example_en TEXT,
    word_breakdown TEXT,
    related_words TEXT,
    synonyms TEXT,
    antonyms TEXT,
    common_mistakes TEXT,
    usage_notes TEXT,
    explanation_kiny TEXT,
    explanation_en TEXT,
    category VARCHAR(80),
    difficulty_level ENUM('beginner','intermediate','advanced') DEFAULT 'beginner',
    source_reference VARCHAR(300),
    source_id BIGINT UNSIGNED NULL,
    review_status ENUM('pending','approved','rejected') DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    created_by INT NULL,
    is_active SMALLINT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FULLTEXT KEY ft_kiny_vocab (kiny_word, english_meaning, example_kiny, example_en),
    INDEX idx_kiny_vocab_pos (part_of_speech),
    INDEX idx_kiny_vocab_category (category),
    INDEX idx_kiny_vocab_status (review_status, is_active),
    INDEX idx_kiny_vocab_difficulty (difficulty_level),
    INDEX idx_kiny_vocab_source (source_id),
    CONSTRAINT fk_kiny_vocab_source FOREIGN KEY (source_id)
        REFERENCES tbl_kiny_import_sources(source_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_vocab_reviewer FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_vocab_creator FOREIGN KEY (created_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_kiny_grammar (
    rule_id INT AUTO_INCREMENT PRIMARY KEY,
    category VARCHAR(100) NOT NULL,
    subcategory VARCHAR(100),
    title_en VARCHAR(300) NOT NULL,
    title_kiny VARCHAR(300),
    structure_pattern VARCHAR(500),
    explanation_en TEXT NOT NULL,
    explanation_kiny TEXT,
    example_kiny TEXT,
    example_en TEXT,
    word_breakdown TEXT,
    related_rules TEXT,
    common_mistakes TEXT,
    difficulty_level ENUM('beginner','intermediate','advanced') DEFAULT 'beginner',
    sort_order INT DEFAULT 0,
    source_id BIGINT UNSIGNED NULL,
    review_status ENUM('pending','approved','rejected') DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    created_by INT NULL,
    is_active SMALLINT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_kiny_grammar_cat (category, subcategory),
    INDEX idx_kiny_grammar_status (review_status, is_active),
    INDEX idx_kiny_grammar_order (category, sort_order),
    INDEX idx_kiny_grammar_source (source_id),
    CONSTRAINT fk_kiny_grammar_source FOREIGN KEY (source_id)
        REFERENCES tbl_kiny_import_sources(source_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_grammar_reviewer FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_grammar_creator FOREIGN KEY (created_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_kiny_user_progress (
    progress_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    word_id INT NULL,
    rule_id INT NULL,
    activity_type VARCHAR(50) NOT NULL,
    score TINYINT DEFAULT NULL,
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_kiny_progress_user (user_id, activity_type),
    INDEX idx_kiny_progress_word (word_id),
    CONSTRAINT fk_kiny_progress_user FOREIGN KEY (user_id) REFERENCES tbl_users(u_id) ON DELETE CASCADE,
    CONSTRAINT fk_kiny_progress_word FOREIGN KEY (word_id) REFERENCES tbl_kiny_vocabulary(word_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_progress_rule FOREIGN KEY (rule_id) REFERENCES tbl_kiny_grammar(rule_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tbl_kiny_saved_words (
    saved_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    word_id INT NOT NULL,
    saved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_kiny_saved (user_id, word_id),
    CONSTRAINT fk_kiny_saved_user FOREIGN KEY (user_id) REFERENCES tbl_users(u_id) ON DELETE CASCADE,
    CONSTRAINT fk_kiny_saved_word FOREIGN KEY (word_id) REFERENCES tbl_kiny_vocabulary(word_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tbl_kiny_chat_sessions (
    session_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    session_context JSON,
    learner_level ENUM('beginner','intermediate','advanced') DEFAULT 'beginner',
    scenario VARCHAR(80) DEFAULT 'general',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_kiny_chat_user (user_id),
    CONSTRAINT fk_kiny_chat_user FOREIGN KEY (user_id) REFERENCES tbl_users(u_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tbl_kiny_chat_turns (
    turn_id BIGINT AUTO_INCREMENT PRIMARY KEY,
    session_id BIGINT NOT NULL,
    speaker ENUM('user','tutor') NOT NULL,
    message TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_kiny_turn_session (session_id, turn_id),
    CONSTRAINT fk_kiny_turn_session FOREIGN KEY (session_id) REFERENCES tbl_kiny_chat_sessions(session_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tbl_kiny_verb_forms (
    verb_form_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    lemma VARCHAR(200) NOT NULL,
    verb_root VARCHAR(100) DEFAULT NULL,
    tense VARCHAR(100) NOT NULL,
    person VARCHAR(100) DEFAULT NULL,
    form VARCHAR(300) NOT NULL,
    english_meaning TEXT,
    example_kiny TEXT,
    example_en TEXT,
    source_id BIGINT UNSIGNED NULL,
    review_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    is_active SMALLINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_kiny_verb_lookup (lemma, tense, is_active, review_status),
    INDEX idx_kiny_verb_review (review_status, is_active),
    CONSTRAINT fk_kiny_verb_source FOREIGN KEY (source_id) REFERENCES tbl_kiny_import_sources(source_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_verb_reviewer FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tbl_kiny_sentence_examples (
    example_id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kiny_text TEXT NOT NULL,
    english_text TEXT NOT NULL,
    example_type ENUM('sentence','phrase') NOT NULL DEFAULT 'sentence',
    notes TEXT,
    source_id BIGINT UNSIGNED NULL,
    review_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT NULL,
    reviewed_at TIMESTAMP NULL,
    is_active SMALLINT NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FULLTEXT KEY ft_kiny_example (kiny_text, english_text),
    INDEX idx_kiny_example_review (review_status, is_active),
    CONSTRAINT fk_kiny_example_source FOREIGN KEY (source_id) REFERENCES tbl_kiny_import_sources(source_id) ON DELETE SET NULL,
    CONSTRAINT fk_kiny_example_reviewer FOREIGN KEY (reviewed_by) REFERENCES tbl_users(u_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dashboard and shared-header lookup indexes (also supplied as migration 020).
CREATE INDEX idx_mothers_chw_active ON tbl_mothers (chw_id, is_active);
CREATE INDEX idx_mothers_facility_active ON tbl_mothers (facility_id, is_active);
CREATE INDEX idx_pregnancies_mother_status ON tbl_pregnancies (mother_id, pregnancy_status);
CREATE INDEX idx_anc_mother_visit_date ON tbl_anc_visits (mother_id, visit_date);
CREATE INDEX idx_anc_mother_created ON tbl_anc_visits (mother_id, created_at DESC);
CREATE INDEX idx_alerts_mother_status ON tbl_alerts (mother_id, status);
CREATE INDEX idx_alerts_assigned_created ON tbl_alerts (assigned_to, created_at DESC);
CREATE INDEX idx_alerts_facility_created ON tbl_alerts (facility_id, created_at DESC);
CREATE INDEX idx_alerts_created ON tbl_alerts (created_at DESC);
CREATE INDEX idx_referrals_mother_status ON tbl_referrals (mother_id, status);
CREATE INDEX idx_referrals_date_mother ON tbl_referrals (referral_date, mother_id);
CREATE INDEX idx_notifications_unread_user ON tbl_notifications (user_id);
CREATE INDEX idx_messages_unread_receiver ON tbl_messages (receiver_id);
