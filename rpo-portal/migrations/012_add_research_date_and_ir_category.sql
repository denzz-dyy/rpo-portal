-- 012_add_research_date_and_ir_category.sql
-- Adds a specific Research / Publication Date (day-level, not just the
-- year) to research works, and adds "IR" (Institutional Research) as a
-- selectable category in the Research Directory.

ALTER TABLE research_works
    ADD COLUMN research_date DATE NULL AFTER research_year;

-- Backfill existing rows with Jan 1 of their recorded year so nothing is left blank.
UPDATE research_works
    SET research_date = MAKEDATE(research_year, 1)
    WHERE research_date IS NULL;

ALTER TABLE research_works
    MODIFY COLUMN category ENUM('thesis','capstone','research_paper','journal_article',
                                 'conference_paper','extension_research','ir','other')
                            NOT NULL DEFAULT 'research_paper';
