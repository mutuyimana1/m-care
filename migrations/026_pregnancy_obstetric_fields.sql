-- Reconcile installations whose fresh schema omitted the obstetric history
-- fields added by migration 022. Safe to run more than once.

SET @mcare_has_column = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tbl_pregnancies' AND column_name='prev_miscarriages');
SET @mcare_ddl = IF(@mcare_has_column=0, 'ALTER TABLE tbl_pregnancies ADD COLUMN prev_miscarriages SMALLINT DEFAULT 0', 'SELECT 1');
PREPARE mcare_stmt FROM @mcare_ddl; EXECUTE mcare_stmt; DEALLOCATE PREPARE mcare_stmt;

SET @mcare_has_column = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tbl_pregnancies' AND column_name='prev_abortions');
SET @mcare_ddl = IF(@mcare_has_column=0, 'ALTER TABLE tbl_pregnancies ADD COLUMN prev_abortions SMALLINT DEFAULT 0', 'SELECT 1');
PREPARE mcare_stmt FROM @mcare_ddl; EXECUTE mcare_stmt; DEALLOCATE PREPARE mcare_stmt;

SET @mcare_has_column = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tbl_pregnancies' AND column_name='prev_ectopic');
SET @mcare_ddl = IF(@mcare_has_column=0, 'ALTER TABLE tbl_pregnancies ADD COLUMN prev_ectopic SMALLINT DEFAULT 0', 'SELECT 1');
PREPARE mcare_stmt FROM @mcare_ddl; EXECUTE mcare_stmt; DEALLOCATE PREPARE mcare_stmt;

SET @mcare_has_column = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tbl_pregnancies' AND column_name='prev_stillbirths');
SET @mcare_ddl = IF(@mcare_has_column=0, 'ALTER TABLE tbl_pregnancies ADD COLUMN prev_stillbirths SMALLINT DEFAULT 0', 'SELECT 1');
PREPARE mcare_stmt FROM @mcare_ddl; EXECUTE mcare_stmt; DEALLOCATE PREPARE mcare_stmt;

SET @mcare_has_column = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tbl_pregnancies' AND column_name='prev_neonatal_death');
SET @mcare_ddl = IF(@mcare_has_column=0, 'ALTER TABLE tbl_pregnancies ADD COLUMN prev_neonatal_death SMALLINT DEFAULT 0', 'SELECT 1');
PREPARE mcare_stmt FROM @mcare_ddl; EXECUTE mcare_stmt; DEALLOCATE PREPARE mcare_stmt;

SET @mcare_has_column = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tbl_pregnancies' AND column_name='prev_caesarean');
SET @mcare_ddl = IF(@mcare_has_column=0, 'ALTER TABLE tbl_pregnancies ADD COLUMN prev_caesarean SMALLINT DEFAULT 0', 'SELECT 1');
PREPARE mcare_stmt FROM @mcare_ddl; EXECUTE mcare_stmt; DEALLOCATE PREPARE mcare_stmt;

SET @mcare_has_column = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tbl_pregnancies' AND column_name='obstetric_flags');
SET @mcare_ddl = IF(@mcare_has_column=0, 'ALTER TABLE tbl_pregnancies ADD COLUMN obstetric_flags TEXT', 'SELECT 1');
PREPARE mcare_stmt FROM @mcare_ddl; EXECUTE mcare_stmt; DEALLOCATE PREPARE mcare_stmt;

SET @mcare_has_column = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tbl_pregnancies' AND column_name='obstetric_verified_by');
SET @mcare_ddl = IF(@mcare_has_column=0, 'ALTER TABLE tbl_pregnancies ADD COLUMN obstetric_verified_by INT', 'SELECT 1');
PREPARE mcare_stmt FROM @mcare_ddl; EXECUTE mcare_stmt; DEALLOCATE PREPARE mcare_stmt;

SET @mcare_has_column = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='tbl_pregnancies' AND column_name='obstetric_verified_at');
SET @mcare_ddl = IF(@mcare_has_column=0, 'ALTER TABLE tbl_pregnancies ADD COLUMN obstetric_verified_at TIMESTAMP NULL DEFAULT NULL', 'SELECT 1');
PREPARE mcare_stmt FROM @mcare_ddl; EXECUTE mcare_stmt; DEALLOCATE PREPARE mcare_stmt;

SET @mcare_has_constraint = (SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='tbl_pregnancies' AND constraint_name='fk_obstetric_verified_by' AND constraint_type='FOREIGN KEY');
SET @mcare_ddl = IF(@mcare_has_constraint=0, 'ALTER TABLE tbl_pregnancies ADD CONSTRAINT fk_obstetric_verified_by FOREIGN KEY (obstetric_verified_by) REFERENCES tbl_users(u_id)', 'SELECT 1');
PREPARE mcare_stmt FROM @mcare_ddl; EXECUTE mcare_stmt; DEALLOCATE PREPARE mcare_stmt;
