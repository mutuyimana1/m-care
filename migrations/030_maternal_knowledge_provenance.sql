-- Add auditable provenance and clinical review metadata for RAG knowledge.
-- Apply once after migrations 001–029; reviewed Kinyarwanda content remains
-- inactive until a qualified reviewer explicitly approves it.
ALTER TABLE tbl_ai_knowledge_documents
    ADD COLUMN source_url VARCHAR(1000) NULL AFTER source_organization,
    ADD COLUMN publication_date DATE NULL AFTER version,
    ADD COLUMN clinical_topic VARCHAR(120) NOT NULL DEFAULT '' AFTER content_category,
    ADD COLUMN attribution TEXT NULL AFTER clinical_topic,
    ADD COLUMN reviewer_role VARCHAR(100) NULL AFTER approved_at;

CREATE INDEX idx_ai_knowledge_topic_source
    ON tbl_ai_knowledge_documents (approval_status, language, clinical_topic);
