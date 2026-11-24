-- 008_research_work_publication_link.sql
-- Adds a field to store an external link to the published paper
-- (journal page, DOI, institutional repository, etc.) once a
-- research work's status is set to "published".

ALTER TABLE research_works
    ADD COLUMN publication_link VARCHAR(500) NULL AFTER status;
