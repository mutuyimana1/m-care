-- Migration 020: Dashboard performance indexes (MySQL/MariaDB)
-- MySQL does not support partial indexes; WHERE clauses are omitted.
CREATE INDEX idx_mothers_chw_active         ON tbl_mothers      (chw_id, is_active);
CREATE INDEX idx_mothers_facility_active    ON tbl_mothers      (facility_id, is_active);
CREATE INDEX idx_pregnancies_mother_status  ON tbl_pregnancies  (mother_id, pregnancy_status);
CREATE INDEX idx_anc_mother_visit_date      ON tbl_anc_visits   (mother_id, visit_date);
CREATE INDEX idx_anc_mother_created         ON tbl_anc_visits   (mother_id, created_at);
CREATE INDEX idx_alerts_mother_status       ON tbl_alerts       (mother_id, status);
CREATE INDEX idx_alerts_assigned_created    ON tbl_alerts       (assigned_to, created_at);
CREATE INDEX idx_alerts_facility_created    ON tbl_alerts       (facility_id, created_at);
CREATE INDEX idx_alerts_created             ON tbl_alerts       (created_at);
CREATE INDEX idx_referrals_mother_status    ON tbl_referrals    (mother_id, status);
CREATE INDEX idx_referrals_date_mother      ON tbl_referrals    (referral_date, mother_id);
CREATE INDEX idx_notifications_unread_user  ON tbl_notifications (user_id);
CREATE INDEX idx_messages_unread_receiver   ON tbl_messages     (receiver_id);
