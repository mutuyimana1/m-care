-- Add clinical fields present in mysql_schema.sql but absent from older
-- care_db installations. All additions are nullable and preserve existing rows.
-- Apply once to an existing care_db that has not received these columns.

ALTER TABLE tbl_mothers
    ADD COLUMN emergency_contact_name VARCHAR(100) NULL,
    ADD COLUMN emergency_contact_phone VARCHAR(20) NULL,
    ADD COLUMN pregnancy_test_result VARCHAR(30) NULL;

ALTER TABLE tbl_pregnancies
    ADD COLUMN confirmation_method VARCHAR(80) NULL,
    ADD COLUMN pregnancy_test_result VARCHAR(30) NULL,
    ADD COLUMN pregnancy_test_date DATE NULL,
    ADD COLUMN delivery_date DATE NULL,
    ADD COLUMN postpartum_followup_date DATE NULL;

ALTER TABLE tbl_anc_visits
    ADD COLUMN gestational_age_days INT NULL,
    ADD COLUMN pulse INT NULL,
    ADD COLUMN oxygen_saturation DECIMAL(4,1) NULL,
    ADD COLUMN estimated_baby_weight_grams INT NULL,
    ADD COLUMN blood_group VARCHAR(10) NULL,
    ADD COLUMN rhesus_factor VARCHAR(20) NULL,
    ADD COLUMN hepatitis_b_status VARCHAR(20) NULL,
    ADD COLUMN malaria_status VARCHAR(20) NULL,
    ADD COLUMN sickle_cell_status VARCHAR(30) NULL,
    ADD COLUMN ultrasound_summary TEXT NULL,
    ADD COLUMN investigation_source VARCHAR(100) NULL,
    ADD COLUMN other_tests TEXT NULL;

ALTER TABLE tbl_maternal_history
    ADD COLUMN previous_pregnancies TEXT NULL,
    ADD COLUMN living_children VARCHAR(30) NULL,
    ADD COLUMN pregnancy_outcomes TEXT NULL,
    ADD COLUMN previous_delivery_mode VARCHAR(100) NULL,
    ADD COLUMN last_birth_date DATE NULL,
    ADD COLUMN birth_spacing VARCHAR(100) NULL,
    ADD COLUMN current_symptoms TEXT NULL,
    ADD COLUMN complications TEXT NULL,
    ADD COLUMN conditions TEXT NULL,
    ADD COLUMN surgical_history TEXT NULL,
    ADD COLUMN family_history TEXT NULL,
    ADD COLUMN mental_health_history TEXT NULL,
    ADD COLUMN medications TEXT NULL,
    ADD COLUMN allergies TEXT NULL,
    ADD COLUMN risk_factors TEXT NULL,
    ADD COLUMN priority_findings TEXT NULL,
    ADD COLUMN missing_assessments TEXT NULL,
    ADD COLUMN follow_up TEXT NULL,
    ADD COLUMN care_plan TEXT NULL,
    ADD COLUMN care_team_message TEXT NULL;
