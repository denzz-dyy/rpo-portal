-- ============================================================
-- RPO Portal — Database Schema & Seed Data
-- (includes the Research Directory & Mapping feature)
-- Import: mysql -u root -p < database.sql
-- (this file creates the database itself — no need to create it first)
-- ============================================================

CREATE DATABASE IF NOT EXISTS rpo_portal
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE rpo_portal;

-- Drop in reverse dependency order so re-importing this file never
-- fails with "table already exists" (child tables first).
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS research_work_sdgs;
DROP TABLE IF EXISTS research_work_agenda;
DROP TABLE IF EXISTS research_work_authors;
DROP TABLE IF EXISTS research_works;
DROP TABLE IF EXISTS sdgs;
DROP TABLE IF EXISTS research_agenda_items;
DROP TABLE IF EXISTS notifications;
DROP TABLE IF EXISTS activity_log;
DROP TABLE IF EXISTS lab_bookings;
DROP TABLE IF EXISTS distribution_retrieval_logs;
DROP TABLE IF EXISTS form_download_requests;
DROP TABLE IF EXISTS form_versions;
DROP TABLE IF EXISTS forms;
DROP TABLE IF EXISTS form_categories;
DROP TABLE IF EXISTS submission_status_history;
DROP TABLE IF EXISTS research_submissions;
DROP TABLE IF EXISTS statuses;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS colleges;
SET FOREIGN_KEY_CHECKS = 1;

-- ── Colleges / Departments ───────────────────────────────────
-- (used to organize Faculty/Student researchers in the Research Directory)
CREATE TABLE colleges (
    id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20)  NOT NULL UNIQUE,
    name VARCHAR(160) NOT NULL
);

-- ── Users ────────────────────────────────────────────────────
CREATE TABLE users (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(80)  NOT NULL UNIQUE,
    email         VARCHAR(160) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name     VARCHAR(160) NOT NULL,
    role          ENUM('super_admin','admin','teacher','student') NOT NULL,
    college_id    INT UNSIGNED NULL,          -- faculty/student college affiliation
    is_active     TINYINT(1) NOT NULL DEFAULT 1,
    profile_photo VARCHAR(255) NULL,
    created_at    DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_college FOREIGN KEY (college_id) REFERENCES colleges(id) ON DELETE SET NULL
);

-- ── Submission Statuses ───────────────────────────────────────
CREATE TABLE statuses (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug       VARCHAR(40)  NOT NULL UNIQUE,
    label      VARCHAR(80)  NOT NULL,
    sort_order INT          NOT NULL DEFAULT 0
);

-- ── Research Submissions ──────────────────────────────────────
CREATE TABLE research_submissions (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(500) NOT NULL,
    abstract    TEXT         NOT NULL,
    authors     VARCHAR(500) NOT NULL,
    category    ENUM('thesis','capstone','research_paper') NOT NULL,
    student_id  INT UNSIGNED NOT NULL,
    adviser_id  INT UNSIGNED     NULL,
    file_path   VARCHAR(255) NOT NULL,
    status      VARCHAR(40)  NOT NULL DEFAULT 'submitted',
    doi         VARCHAR(255)     NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rs_student FOREIGN KEY (student_id) REFERENCES users(id),
    CONSTRAINT fk_rs_adviser FOREIGN KEY (adviser_id) REFERENCES users(id)
);

-- ── Submission Status History ─────────────────────────────────
CREATE TABLE submission_status_history (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    submission_id INT UNSIGNED NOT NULL,
    status        VARCHAR(40)  NOT NULL,
    changed_by    INT UNSIGNED NOT NULL,
    remarks       TEXT             NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ssh_sub  FOREIGN KEY (submission_id) REFERENCES research_submissions(id),
    CONSTRAINT fk_ssh_user FOREIGN KEY (changed_by)    REFERENCES users(id)
);

-- ── Form Categories ───────────────────────────────────────────
CREATE TABLE form_categories (
    id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    slug VARCHAR(60)  NOT NULL UNIQUE,
    name VARCHAR(120) NOT NULL
);

-- ── Forms ─────────────────────────────────────────────────────
CREATE TABLE forms (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    form_code          VARCHAR(60)  NOT NULL UNIQUE,
    name               VARCHAR(255) NOT NULL,
    category_id        INT UNSIGNED NOT NULL,
    current_version_id INT UNSIGNED     NULL,  -- updated after version insert
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_forms_cat FOREIGN KEY (category_id) REFERENCES form_categories(id)
);

-- ── Form Versions ─────────────────────────────────────────────
CREATE TABLE form_versions (
    id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    form_id        INT UNSIGNED NOT NULL,
    version_number INT          NOT NULL DEFAULT 1,
    file_path      VARCHAR(255) NOT NULL,
    uploaded_by    INT UNSIGNED NOT NULL,
    uploaded_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    is_current     TINYINT(1)   NOT NULL DEFAULT 1,
    CONSTRAINT fk_fv_form FOREIGN KEY (form_id)     REFERENCES forms(id),
    CONSTRAINT fk_fv_user FOREIGN KEY (uploaded_by) REFERENCES users(id)
);

CREATE TABLE form_download_requests (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    form_id     INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    status      ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    reviewed_by INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    downloaded_at DATETIME NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_form_request (form_id, user_id),
    CONSTRAINT fk_fdr_form FOREIGN KEY (form_id) REFERENCES forms(id) ON DELETE CASCADE,
    CONSTRAINT fk_fdr_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_fdr_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE distribution_retrieval_logs (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_office   VARCHAR(160) NOT NULL,
    forms_released      INT UNSIGNED NOT NULL,
    control_numbers     VARCHAR(500) NULL,
    date_released       DATE NOT NULL,
    released_to         VARCHAR(160) NOT NULL,
    date_returned       DATE NULL,
    remarks             VARCHAR(500) NULL,
    created_by          INT UNSIGNED NOT NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_drl_user FOREIGN KEY (created_by) REFERENCES users(id)
);

-- ── Lab Bookings ──────────────────────────────────────────────
CREATE TABLE lab_bookings (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id    INT UNSIGNED NOT NULL,
    booking_date  DATE         NOT NULL,
    time_start    TIME         NOT NULL,
    time_end      TIME         NOT NULL,
    purpose       VARCHAR(500) NOT NULL,
    room_label    VARCHAR(120) NOT NULL DEFAULT 'Research Lab 1',
    group_members TEXT             NULL,
    equipment_needed VARCHAR(255) NULL,
    adviser_id    INT UNSIGNED     NULL,
    status        ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    approved_by   INT UNSIGNED     NULL,
    approved_at   DATETIME         NULL,
    decision_reason VARCHAR(500)   NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_lb_student  FOREIGN KEY (student_id) REFERENCES users(id),
    CONSTRAINT fk_lb_adviser  FOREIGN KEY (adviser_id) REFERENCES users(id),
    CONSTRAINT fk_lb_approved FOREIGN KEY (approved_by) REFERENCES users(id)
);

-- ── Activity Log ──────────────────────────────────────────────
CREATE TABLE activity_log (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,
    action_type VARCHAR(80)  NOT NULL,
    ref_table   VARCHAR(80)      NULL,
    ref_id      INT UNSIGNED     NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_al_user FOREIGN KEY (user_id) REFERENCES users(id)
);

-- ── Notifications ─────────────────────────────────────────────
CREATE TABLE notifications (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id     INT UNSIGNED NOT NULL,       -- who receives it (e.g. the student)
    title       VARCHAR(160) NOT NULL,
    message     VARCHAR(500) NOT NULL,
    link        VARCHAR(255) NULL,           -- where "View" should take them
    is_read     TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id),
    INDEX idx_notif_user_unread (user_id, is_read)
);

-- ============================================================
-- Research Directory & Mapping
-- ============================================================

-- ── Research Agenda (institutional) ─────────────────────────────
CREATE TABLE research_agenda_items (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code        VARCHAR(20)  NULL,
    title       VARCHAR(200) NOT NULL,
    description TEXT         NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Sustainable Development Goals (fixed set of 17) ─────────────
CREATE TABLE sdgs (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sdg_number TINYINT UNSIGNED NOT NULL UNIQUE,
    title      VARCHAR(150) NOT NULL,
    color_hex  VARCHAR(7)   NOT NULL DEFAULT '#7A1218'
);

-- ── Research Works (Research Directory catalog entries) ─────────
CREATE TABLE research_works (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(500) NOT NULL,
    abstract      TEXT             NULL,
    category      ENUM('thesis','capstone','research_paper','journal_article',
                        'conference_paper','extension_research','ir','other')
                                NOT NULL DEFAULT 'research_paper',
    field_category VARCHAR(150)    NULL,   -- free-text research field/discipline
    research_year YEAR          NOT NULL,
    research_date DATE          NULL,     -- specific research/publication date (day-level)
    status        ENUM('ongoing','completed','presented','published') NULL,
    publication_link VARCHAR(500) NULL,     -- external link to the published paper (journal page, DOI, repository, etc.)
    college_id    INT UNSIGNED     NULL,   -- lead/owning college or department
    submission_id INT UNSIGNED     NULL,   -- optional link back to the originating submission
    created_by    INT UNSIGNED NOT NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rw_college    FOREIGN KEY (college_id)    REFERENCES colleges(id)              ON DELETE SET NULL,
    CONSTRAINT fk_rw_submission FOREIGN KEY (submission_id) REFERENCES research_submissions(id)   ON DELETE SET NULL,
    CONSTRAINT fk_rw_creator    FOREIGN KEY (created_by)    REFERENCES users(id),
    INDEX idx_rw_college (college_id),
    INDEX idx_rw_year    (research_year),
    INDEX idx_rw_category (category)
);

-- ── Individual authors / co-authors per research work ────────────
CREATE TABLE research_work_authors (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    research_work_id INT UNSIGNED NOT NULL,
    user_id         INT UNSIGNED     NULL,   -- linked account, if the author has one
    author_name     VARCHAR(160) NOT NULL,   -- always populated (from account or typed in)
    researcher_type ENUM('faculty','student') NOT NULL,
    college_id      INT UNSIGNED     NULL,
    is_lead         TINYINT(1)   NOT NULL DEFAULT 0,
    author_order    INT UNSIGNED NOT NULL DEFAULT 0,
    CONSTRAINT fk_rwa_work    FOREIGN KEY (research_work_id) REFERENCES research_works(id) ON DELETE CASCADE,
    CONSTRAINT fk_rwa_user    FOREIGN KEY (user_id)          REFERENCES users(id)          ON DELETE SET NULL,
    CONSTRAINT fk_rwa_college FOREIGN KEY (college_id)       REFERENCES colleges(id)       ON DELETE SET NULL,
    INDEX idx_rwa_work (research_work_id),
    INDEX idx_rwa_user (user_id),
    INDEX idx_rwa_type (researcher_type),
    INDEX idx_rwa_name (author_name)
);

-- ── Research Work <-> Research Agenda (many-to-many) ─────────────
CREATE TABLE research_work_agenda (
    research_work_id INT UNSIGNED NOT NULL,
    agenda_id         INT UNSIGNED NOT NULL,
    PRIMARY KEY (research_work_id, agenda_id),
    CONSTRAINT fk_rwag_work   FOREIGN KEY (research_work_id) REFERENCES research_works(id)         ON DELETE CASCADE,
    CONSTRAINT fk_rwag_agenda FOREIGN KEY (agenda_id)        REFERENCES research_agenda_items(id)  ON DELETE CASCADE
);

-- ── Research Work <-> SDGs (many-to-many) ─────────────────────────
CREATE TABLE research_work_sdgs (
    research_work_id INT UNSIGNED NOT NULL,
    sdg_id            INT UNSIGNED NOT NULL,
    PRIMARY KEY (research_work_id, sdg_id),
    CONSTRAINT fk_rwsdg_work FOREIGN KEY (research_work_id) REFERENCES research_works(id) ON DELETE CASCADE,
    CONSTRAINT fk_rwsdg_sdg  FOREIGN KEY (sdg_id)            REFERENCES sdgs(id)           ON DELETE CASCADE
);

-- ============================================================
-- SEED DATA
-- Passwords: password_hash('admin123'), etc.
-- Pre-hashed with PASSWORD_BCRYPT for PHP password_hash()
-- ============================================================

INSERT INTO colleges (code, name) VALUES
('BE-SHS', 'Basic Education (SHS)'),
('BE-JHS', 'Basic Education (JHS)'),
('BE-ELEM','Basic Education (Elementary)'),
('CEDAS', 'College of Education, Arts and Sciences'),
('CABE', 'College of Accountancy, Business and Entrepreneurship'),
('CCIS', 'College of Computing and Information Sciences'),
('COE',  'College of Engineering'),
('CHS',  'College of Health Sciences'),
('CSP',  'College of Special Programs');

INSERT INTO users (username, email, password_hash, full_name, role, college_id) VALUES
-- password: superadmin123
('superadmin','superadmin@cjc.edu.ph', '$2b$12$SHhyG/CnzifPuTmcyvGgAuKPxvtCTs9dnekBm.0hwHwUqWjBtdAR2',
 'RPO Super Admin', 'super_admin', NULL),
-- password: admin123
('admin',   'admin@cjc.edu.ph',       '$2b$12$CHEAkmDOnZUxJYwhdC9cAe10qVM4wV3USiLUtFVwi0LApL.f8SntK',
 'RPO Admin', 'admin', NULL),
-- password: teacher123
('jadmin',  'jane.adviser@cjc.edu.ph','$2b$12$r5pSeSbXF1uo5t3lyk7SH.5J.Ef62R2r1OVVGXWU9kBCHjgqU6Vby',
 'Jane Adviser', 'teacher', (SELECT id FROM colleges WHERE code = 'CCIS')),
-- password: student123
('sstudent','sam.student@g.cjc.edu.ph','$2b$12$m/oihHFdr1pPcB1ssfyrR.UrV9tNxakxtdCvfHW0SLc4Z8pfXj1fC',
 'Sam Student', 'student', (SELECT id FROM colleges WHERE code = 'CCIS')),
-- A few extra demo faculty / student accounts across other colleges so the
-- Researcher Organization view has more than one college to show.
-- Passwords mirror the accounts above (teacher123 / student123).
('lgarcia', 'liza.garcia@cjc.edu.ph',   '$2b$12$r5pSeSbXF1uo5t3lyk7SH.5J.Ef62R2r1OVVGXWU9kBCHjgqU6Vby', 'Liza Garcia',   'teacher', (SELECT id FROM colleges WHERE code = 'CEDAS')),
('rbautista','ronald.bautista@cjc.edu.ph','$2b$12$r5pSeSbXF1uo5t3lyk7SH.5J.Ef62R2r1OVVGXWU9kBCHjgqU6Vby','Ronald Bautista','teacher', (SELECT id FROM colleges WHERE code = 'CABE')),
('ktan',     'kim.tan@g.cjc.edu.ph',     '$2b$12$m/oihHFdr1pPcB1ssfyrR.UrV9tNxakxtdCvfHW0SLc4Z8pfXj1fC','Kim Tan',        'student', (SELECT id FROM colleges WHERE code = 'CCIS')),
('jcruz',    'jenny.cruz@g.cjc.edu.ph',  '$2b$12$m/oihHFdr1pPcB1ssfyrR.UrV9tNxakxtdCvfHW0SLc4Z8pfXj1fC','Jenny Cruz',     'student', (SELECT id FROM colleges WHERE code = 'CEDAS'));

-- These are REAL, working bcrypt hashes (verified with PHP password_verify()).
-- Demo credentials:
--   superadmin / superadmin123
--   admin      / admin123
--   jadmin     / teacher123
--   sstudent   / student123
--   lgarcia    / teacher123
--   rbautista  / teacher123
--   ktan       / student123
--   jcruz      / student123

INSERT INTO statuses (slug, label, sort_order) VALUES
('submitted',       'Submitted',        1),
('under_review',    'Under Review',     2),
('revisions_needed','Revisions Needed', 3),
('approved',        'Approved',         4),
('published',       'Published',        5);

-- ── Form Categories (RPO Office form stages) ─────────────────
INSERT INTO form_categories (slug, name) VALUES
('concept_paper', 'Concept Paper'),
('agreements', 'Agreements & Authorship'),
('proposal', 'Proposal Defense'),
('final_defense', 'Final Defense'),
('ethics', 'Ethics & Consent'),
('instrument_validation', 'Instrument Validation'),
('peer_review', 'Peer Review'),
('reporting', 'Status Reporting'),
('guidelines', 'Format Guidelines');

-- ── Forms: RPO Form 16 series (real office forms) ────────────
INSERT INTO forms (form_code, name, category_id) VALUES
('RPO-16.1', 'IR Concept Paper', (SELECT id FROM form_categories WHERE slug = 'concept_paper')),
('RPO-16.2', 'Concept Paper Evaluation Form', (SELECT id FROM form_categories WHERE slug = 'concept_paper')),
('RPO-16.3', 'Request Form', (SELECT id FROM form_categories WHERE slug = 'concept_paper')),
('RPO-16.4', 'Line-Item Budget', (SELECT id FROM form_categories WHERE slug = 'concept_paper')),
('RPO-16.5', 'IR Timeline', (SELECT id FROM form_categories WHERE slug = 'concept_paper')),
('RPO-16.5.3', 'Guidelines on IMRAD Format of Capstone/Thesis for Researchers', (SELECT id FROM form_categories WHERE slug = 'guidelines')),
('RPO-16.6', 'IR Memorandum of Agreement (MOA)', (SELECT id FROM form_categories WHERE slug = 'agreements')),
('RPO-16.7', 'IR Status Report', (SELECT id FROM form_categories WHERE slug = 'reporting')),
('RPO-16.8', 'Routing Form – Minutes of Defense', (SELECT id FROM form_categories WHERE slug = 'proposal')),
('RPO-16.9', 'Research Co-Authorship Agreement Form', (SELECT id FROM form_categories WHERE slug = 'agreements')),
('RPO-16.9.1', 'Research Co-Authorship Agreement Form (Revised)', (SELECT id FROM form_categories WHERE slug = 'agreements')),
('RPO-16.9.2', 'Certificate of Research Publication, Author Consent and Co-Authorship', (SELECT id FROM form_categories WHERE slug = 'agreements')),
('RPO-16.10.1', 'Informed Consent Form', (SELECT id FROM form_categories WHERE slug = 'ethics')),
('RPO-16.10.2', 'Assent Form', (SELECT id FROM form_categories WHERE slug = 'ethics')),
('RPO-16.10.3', 'Informed Consent Form (Inclusive Version)', (SELECT id FROM form_categories WHERE slug = 'ethics')),
('RPO-16.10.4', 'Assent Form (Inclusive Version)', (SELECT id FROM form_categories WHERE slug = 'ethics')),
('RPO-16.11.1', 'Instrument Validation Form (Quantitative)', (SELECT id FROM form_categories WHERE slug = 'instrument_validation')),
('RPO-16.11.2', 'Instrument Validation Form (Qualitative)', (SELECT id FROM form_categories WHERE slug = 'instrument_validation')),
('RPO-16.11.3', 'Non-Research Instrument Validation Form', (SELECT id FROM form_categories WHERE slug = 'instrument_validation')),
('RPO-16.12.1', 'Peer Reviewer Form (Qualitative)', (SELECT id FROM form_categories WHERE slug = 'peer_review')),
('RPO-16.12.2', 'Peer Reviewer Form (Quantitative)', (SELECT id FROM form_categories WHERE slug = 'peer_review')),
('RPO-16.13.1', 'IR Proposal Defense Evaluation Form', (SELECT id FROM form_categories WHERE slug = 'proposal')),
('RPO-16.13.2', 'IR Final Defense Evaluation Form', (SELECT id FROM form_categories WHERE slug = 'final_defense')),
('RPO-16.13.3', 'Proposal Defense Evaluation Form (Non-IR)', (SELECT id FROM form_categories WHERE slug = 'proposal')),
('RPO-16.13.4', 'Final Defense Evaluation Form (Non-IR)', (SELECT id FROM form_categories WHERE slug = 'final_defense')),
('RPO-16.14', 'Defense Evaluation Committee Report', (SELECT id FROM form_categories WHERE slug = 'final_defense')),
('RPO-16.15.1', 'IR IMRAD Format – Quantitative Research', (SELECT id FROM form_categories WHERE slug = 'guidelines')),
('RPO-16.15.2', 'IR IMRAD Format – Qualitative Research', (SELECT id FROM form_categories WHERE slug = 'guidelines')),
('RPO-16.16', 'Notice of Permission to Conduct Research', (SELECT id FROM form_categories WHERE slug = 'ethics')),
('RPO-16.17', 'Acknowledgment of Researcher''s Ethical Commitment and Compliance with Data Reporting Requirements', (SELECT id FROM form_categories WHERE slug = 'ethics'));

-- Give each form its current version (real uploaded files in uploads/forms/)
INSERT INTO form_versions (form_id, version_number, file_path, uploaded_by, is_current)
SELECT id, 1, 'form_16_1.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.1'
UNION ALL
SELECT id, 1, 'form_16_2.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.2'
UNION ALL
SELECT id, 1, 'form_16_3.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.3'
UNION ALL
SELECT id, 1, 'form_16_4.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.4'
UNION ALL
SELECT id, 1, 'form_16_5.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.5'
UNION ALL
SELECT id, 1, 'form_16_5_3.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.5.3'
UNION ALL
SELECT id, 1, 'form_16_6.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.6'
UNION ALL
SELECT id, 1, 'form_16_7.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.7'
UNION ALL
SELECT id, 1, 'form_16_8.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.8'
UNION ALL
SELECT id, 1, 'form_16_9.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.9'
UNION ALL
SELECT id, 1, 'form_16_9_1.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.9.1'
UNION ALL
SELECT id, 1, 'form_16_9_2.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.9.2'
UNION ALL
SELECT id, 1, 'form_16_10_1.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.10.1'
UNION ALL
SELECT id, 1, 'form_16_10_2.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.10.2'
UNION ALL
SELECT id, 1, 'form_16_10_3.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.10.3'
UNION ALL
SELECT id, 1, 'form_16_10_4.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.10.4'
UNION ALL
SELECT id, 1, 'form_16_11_1.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.11.1'
UNION ALL
SELECT id, 1, 'form_16_11_2.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.11.2'
UNION ALL
SELECT id, 1, 'form_16_11_3.doc', 1, 1 FROM forms WHERE form_code = 'RPO-16.11.3'
UNION ALL
SELECT id, 1, 'form_16_12_1.doc', 1, 1 FROM forms WHERE form_code = 'RPO-16.12.1'
UNION ALL
SELECT id, 1, 'form_16_12_2.doc', 1, 1 FROM forms WHERE form_code = 'RPO-16.12.2'
UNION ALL
SELECT id, 1, 'form_16_13_1.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.13.1'
UNION ALL
SELECT id, 1, 'form_16_13_2.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.13.2'
UNION ALL
SELECT id, 1, 'form_16_13_3.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.13.3'
UNION ALL
SELECT id, 1, 'form_16_13_4.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.13.4'
UNION ALL
SELECT id, 1, 'form_16_14.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.14'
UNION ALL
SELECT id, 1, 'form_16_15_1.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.15.1'
UNION ALL
SELECT id, 1, 'form_16_15_2.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.15.2'
UNION ALL
SELECT id, 1, 'form_16_16.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.16'
UNION ALL
SELECT id, 1, 'form_16_17.docx', 1, 1 FROM forms WHERE form_code = 'RPO-16.17';

UPDATE forms f JOIN form_versions fv ON fv.form_id = f.id AND fv.is_current = 1
SET f.current_version_id = fv.id;

-- Sample research submissions (adjust student_id / adviser_id to match real IDs)
INSERT INTO research_submissions (title, abstract, authors, category, student_id, adviser_id, file_path, status) VALUES
('Smart Campus Navigation System',
 'A mobile application for indoor navigation within university buildings.',
 'Sam Student', 'capstone', 3, 2, 'placeholder.pdf', 'submitted'),
('Machine Learning for Student Performance Prediction',
 'Applying ML algorithms to predict academic outcomes from historical data.',
 'Sam Student', 'thesis', 3, 2, 'placeholder.pdf', 'under_review'),
('IoT-Based Library Seat Management',
 'An IoT system for real-time monitoring and reservation of library seats.',
 'Sam Student', 'capstone', 3, 2, 'placeholder.pdf', 'approved'),
('Blockchain for Academic Credential Verification',
 'Decentralized credential verification system for academic records.',
 'Sam Student', 'thesis', 3, 2, 'placeholder.pdf', 'revisions_needed'),
('AI Chatbot for RPO Queries',
 'A conversational AI assistant to answer common RPO process questions.',
 'Sam Student', 'research_paper', 3, 2, 'placeholder.pdf', 'published'),
('Augmented Reality Laboratory Manual',
 'AR-enhanced lab manual overlays for IT laboratory practicals.',
 'Sam Student', 'capstone', 3, 2, 'placeholder.pdf', 'submitted');

-- Sample lab bookings
INSERT INTO lab_bookings (student_id, booking_date, time_start, time_end, purpose, status) VALUES
(3, CURDATE(), '09:00:00', '11:00:00', 'Capstone data collection', 'pending'),
(3, DATE_ADD(CURDATE(), INTERVAL 1 DAY), '13:00:00', '15:00:00', 'System testing', 'approved'),
(3, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '08:00:00', '10:00:00', 'Focus group discussion', 'rejected'),
(3, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '10:00:00', '12:00:00', 'User acceptance testing', 'cancelled');

-- ── Research Directory seed data ─────────────────────────────

INSERT INTO research_agenda_items (code, title, description) VALUES
('RA-1', 'Information & Communications Technology',
 'Studies advancing software, hardware, data, and digital-transformation solutions.'),
('RA-2', 'Education & Instructional Innovation',
 'Studies improving teaching practice, curricula, and learning outcomes.'),
('RA-3', 'Business, Economics & Entrepreneurship',
 'Studies on enterprise development, finance, marketing, and local economies.'),
('RA-4', 'Health & Allied Sciences',
 'Studies on public health, patient care, and wellness interventions.'),
('RA-5', 'Environment & Sustainable Development',
 'Studies on natural-resource management, climate resilience, and sustainability.'),
('RA-6', 'Social Sciences & Community Development',
 'Studies on culture, governance, and community-based programs.');

INSERT INTO sdgs (sdg_number, title, color_hex) VALUES
(1,  'No Poverty',                             '#E5243B'),
(2,  'Zero Hunger',                             '#DDA63A'),
(3,  'Good Health and Well-being',              '#4C9F38'),
(4,  'Quality Education',                       '#C5192D'),
(5,  'Gender Equality',                         '#FF3A21'),
(6,  'Clean Water and Sanitation',               '#26BDE2'),
(7,  'Affordable and Clean Energy',              '#FCC30B'),
(8,  'Decent Work and Economic Growth',          '#A21942'),
(9,  'Industry, Innovation and Infrastructure',  '#FD6925'),
(10, 'Reduced Inequalities',                     '#DD1367'),
(11, 'Sustainable Cities and Communities',       '#FD9D24'),
(12, 'Responsible Consumption and Production',   '#BF8B2E'),
(13, 'Climate Action',                           '#3F7E44'),
(14, 'Life Below Water',                         '#0A97D9'),
(15, 'Life on Land',                             '#56C02B'),
(16, 'Peace, Justice and Strong Institutions',   '#00689D'),
(17, 'Partnerships for the Goals',               '#19486A');

-- 1) Linked to an existing submission (capstone, published)
INSERT INTO research_works (title, abstract, category, field_category, research_year, status, college_id, submission_id, created_by)
SELECT 'Smart Campus Navigation System',
       'A mobile application for indoor navigation within university buildings.',
       'capstone', 'Mobile Computing', 2025, 'published',
       (SELECT id FROM colleges WHERE code='CCIS'), id, 1
FROM research_submissions WHERE title = 'Smart Campus Navigation System' LIMIT 1;

INSERT INTO research_works (title, abstract, category, field_category, research_year, status, college_id, submission_id, created_by)
SELECT 'IoT-Based Library Seat Management',
       'An IoT system for real-time monitoring and reservation of library seats.',
       'capstone', 'Internet of Things', 2025, 'completed',
       (SELECT id FROM colleges WHERE code='CCIS'), id, 1
FROM research_submissions WHERE title = 'IoT-Based Library Seat Management' LIMIT 1;

INSERT INTO research_works (title, abstract, category, field_category, research_year, status, college_id, submission_id, created_by)
SELECT 'AI Chatbot for RPO Queries',
       'A conversational AI assistant to answer common RPO process questions.',
       'research_paper', 'Artificial Intelligence', 2024, 'published',
       (SELECT id FROM colleges WHERE code='CCIS'), id, 1
FROM research_submissions WHERE title = 'AI Chatbot for RPO Queries' LIMIT 1;

-- 2) Standalone faculty publications (no linked student submission)
INSERT INTO research_works (title, abstract, category, field_category, research_year, status, college_id, created_by) VALUES
('Blended Learning Readiness Among Junior High Teachers',
 'Assessing instructional readiness for blended delivery across departments.',
 'journal_article', 'Educational Technology', 2024, 'published',
 (SELECT id FROM colleges WHERE code='CEDAS'), 1),
('Financial Literacy and Micro-Enterprise Resilience',
 'Examining the link between owner financial literacy and business resilience.',
 'journal_article', 'Entrepreneurship', 2023, 'published',
 (SELECT id FROM colleges WHERE code='CABE'), 1),
('Community-Based Solid Waste Segregation Program',
 'An extension research evaluating a barangay-level waste segregation intervention.',
 'extension_research', 'Environmental Management', 2025, 'ongoing',
 (SELECT id FROM colleges WHERE code='COE'), 1),
('Maternal Health Literacy in Rural Communities',
 'A survey-based study on maternal health knowledge and access to care.',
 'conference_paper', 'Public Health', 2024, 'presented',
 (SELECT id FROM colleges WHERE code='CHS'), 1);

-- Authors for each sample research work
INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, u.id, u.full_name, 'student', u.college_id, 1, 1
FROM research_works rw JOIN users u ON u.username = 'sstudent'
WHERE rw.title = 'Smart Campus Navigation System';
INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, u.id, u.full_name, 'faculty', u.college_id, 0, 2
FROM research_works rw JOIN users u ON u.username = 'jadmin'
WHERE rw.title = 'Smart Campus Navigation System';

INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, u.id, u.full_name, 'student', u.college_id, 1, 1
FROM research_works rw JOIN users u ON u.username = 'sstudent'
WHERE rw.title = 'IoT-Based Library Seat Management';
INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, u.id, u.full_name, 'student', u.college_id, 0, 2
FROM research_works rw JOIN users u ON u.username = 'ktan'
WHERE rw.title = 'IoT-Based Library Seat Management';
INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, u.id, u.full_name, 'faculty', u.college_id, 0, 3
FROM research_works rw JOIN users u ON u.username = 'jadmin'
WHERE rw.title = 'IoT-Based Library Seat Management';

INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, u.id, u.full_name, 'student', u.college_id, 1, 1
FROM research_works rw JOIN users u ON u.username = 'sstudent'
WHERE rw.title = 'AI Chatbot for RPO Queries';

INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, u.id, u.full_name, 'faculty', u.college_id, 1, 1
FROM research_works rw JOIN users u ON u.username = 'lgarcia'
WHERE rw.title = 'Blended Learning Readiness Among Junior High Teachers';
INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, u.id, u.full_name, 'student', u.college_id, 0, 2
FROM research_works rw JOIN users u ON u.username = 'jcruz'
WHERE rw.title = 'Blended Learning Readiness Among Junior High Teachers';

INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, u.id, u.full_name, 'faculty', u.college_id, 1, 1
FROM research_works rw JOIN users u ON u.username = 'rbautista'
WHERE rw.title = 'Financial Literacy and Micro-Enterprise Resilience';
-- external co-author with no portal account
INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, NULL, 'Patricia Nolasco', 'faculty', (SELECT id FROM colleges WHERE code='CABE'), 0, 2
FROM research_works rw WHERE rw.title = 'Financial Literacy and Micro-Enterprise Resilience';

INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, NULL, 'Engr. Michael Ramos', 'faculty', (SELECT id FROM colleges WHERE code='COE'), 1, 1
FROM research_works rw WHERE rw.title = 'Community-Based Solid Waste Segregation Program';

INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, NULL, 'Dr. Angela Mendoza', 'faculty', (SELECT id FROM colleges WHERE code='CHS'), 1, 1
FROM research_works rw WHERE rw.title = 'Maternal Health Literacy in Rural Communities';

-- Research Agenda links
INSERT INTO research_work_agenda (research_work_id, agenda_id)
SELECT rw.id, ra.id FROM research_works rw, research_agenda_items ra
WHERE rw.title = 'Smart Campus Navigation System' AND ra.code = 'RA-1';

INSERT INTO research_work_agenda (research_work_id, agenda_id)
SELECT rw.id, ra.id FROM research_works rw, research_agenda_items ra
WHERE rw.title = 'IoT-Based Library Seat Management' AND ra.code = 'RA-1';

INSERT INTO research_work_agenda (research_work_id, agenda_id)
SELECT rw.id, ra.id FROM research_works rw, research_agenda_items ra
WHERE rw.title = 'AI Chatbot for RPO Queries' AND ra.code = 'RA-1';

INSERT INTO research_work_agenda (research_work_id, agenda_id)
SELECT rw.id, ra.id FROM research_works rw, research_agenda_items ra
WHERE rw.title = 'Blended Learning Readiness Among Junior High Teachers' AND ra.code = 'RA-2';

INSERT INTO research_work_agenda (research_work_id, agenda_id)
SELECT rw.id, ra.id FROM research_works rw, research_agenda_items ra
WHERE rw.title = 'Financial Literacy and Micro-Enterprise Resilience' AND ra.code = 'RA-3';

INSERT INTO research_work_agenda (research_work_id, agenda_id)
SELECT rw.id, ra.id FROM research_works rw, research_agenda_items ra
WHERE rw.title = 'Community-Based Solid Waste Segregation Program' AND ra.code = 'RA-5';

INSERT INTO research_work_agenda (research_work_id, agenda_id)
SELECT rw.id, ra.id FROM research_works rw, research_agenda_items ra
WHERE rw.title = 'Maternal Health Literacy in Rural Communities' AND ra.code = 'RA-4';

-- SDG links
INSERT INTO research_work_sdgs (research_work_id, sdg_id)
SELECT rw.id, s.id FROM research_works rw, sdgs s
WHERE rw.title = 'Smart Campus Navigation System' AND s.sdg_number IN (4, 9);

INSERT INTO research_work_sdgs (research_work_id, sdg_id)
SELECT rw.id, s.id FROM research_works rw, sdgs s
WHERE rw.title = 'IoT-Based Library Seat Management' AND s.sdg_number IN (4, 9, 11);

INSERT INTO research_work_sdgs (research_work_id, sdg_id)
SELECT rw.id, s.id FROM research_works rw, sdgs s
WHERE rw.title = 'AI Chatbot for RPO Queries' AND s.sdg_number IN (9);

INSERT INTO research_work_sdgs (research_work_id, sdg_id)
SELECT rw.id, s.id FROM research_works rw, sdgs s
WHERE rw.title = 'Blended Learning Readiness Among Junior High Teachers' AND s.sdg_number IN (4);

INSERT INTO research_work_sdgs (research_work_id, sdg_id)
SELECT rw.id, s.id FROM research_works rw, sdgs s
WHERE rw.title = 'Financial Literacy and Micro-Enterprise Resilience' AND s.sdg_number IN (1, 8);

INSERT INTO research_work_sdgs (research_work_id, sdg_id)
SELECT rw.id, s.id FROM research_works rw, sdgs s
WHERE rw.title = 'Community-Based Solid Waste Segregation Program' AND s.sdg_number IN (11, 12, 13);

INSERT INTO research_work_sdgs (research_work_id, sdg_id)
SELECT rw.id, s.id FROM research_works rw, sdgs s
WHERE rw.title = 'Maternal Health Literacy in Rural Communities' AND s.sdg_number IN (3, 5);
