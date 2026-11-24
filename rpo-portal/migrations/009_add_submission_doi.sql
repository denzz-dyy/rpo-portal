-- 009_add_submission_doi.sql
-- Adds a field for the DOI (Digital Object Identifier) of a research
-- submission, e.g. once it has been published and assigned one.

ALTER TABLE research_submissions
    ADD COLUMN doi VARCHAR(255) NULL AFTER status;
