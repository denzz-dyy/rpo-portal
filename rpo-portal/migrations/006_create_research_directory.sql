-- ============================================================
-- Migration 006 — Research Directory & Research Mapping
-- Run once for existing RPO Portal databases:
--   mysql -u root -p rpo_portal < migrations/006_create_research_directory.sql
--
-- Adds:
--   colleges                 lookup of colleges / departments
--   research_agenda_items    institution's Research Agenda
--   sdgs                     the 17 UN Sustainable Development Goals
--   research_works           the Research Directory catalog entries
--   research_work_authors    individual authors / co-authors per work
--   research_work_agenda     research_works <-> research_agenda_items (M:N)
--   research_work_sdgs       research_works <-> sdgs (M:N)
-- Alters:
--   users                    + college_id (faculty/student college affiliation)
-- ============================================================

-- ── Colleges / Departments ──────────────────────────────────────
CREATE TABLE IF NOT EXISTS colleges (
    id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(20)  NOT NULL UNIQUE,
    name VARCHAR(160) NOT NULL
);

-- ── Research Agenda (institutional) ─────────────────────────────
CREATE TABLE IF NOT EXISTS research_agenda_items (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code        VARCHAR(20)  NULL,
    title       VARCHAR(200) NOT NULL,
    description TEXT         NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ── Sustainable Development Goals (fixed set of 17) ─────────────
CREATE TABLE IF NOT EXISTS sdgs (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sdg_number TINYINT UNSIGNED NOT NULL UNIQUE,
    title      VARCHAR(150) NOT NULL,
    color_hex  VARCHAR(7)   NOT NULL DEFAULT '#7A1218'
);

-- ── users: college / department affiliation ─────────────────────
ALTER TABLE users
    ADD COLUMN college_id INT UNSIGNED NULL AFTER role,
    ADD CONSTRAINT fk_users_college FOREIGN KEY (college_id) REFERENCES colleges(id) ON DELETE SET NULL;

-- ── Research Works (Research Directory catalog entries) ─────────
CREATE TABLE IF NOT EXISTS research_works (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title         VARCHAR(500) NOT NULL,
    abstract      TEXT             NULL,
    category      ENUM('thesis','capstone','research_paper','journal_article',
                        'conference_paper','extension_research','other')
                                NOT NULL DEFAULT 'research_paper',
    field_category VARCHAR(150)    NULL,   -- free-text research field/discipline
    research_year YEAR          NOT NULL,
    status        ENUM('ongoing','completed','presented','published') NULL,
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
CREATE TABLE IF NOT EXISTS research_work_authors (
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
CREATE TABLE IF NOT EXISTS research_work_agenda (
    research_work_id INT UNSIGNED NOT NULL,
    agenda_id         INT UNSIGNED NOT NULL,
    PRIMARY KEY (research_work_id, agenda_id),
    CONSTRAINT fk_rwag_work   FOREIGN KEY (research_work_id) REFERENCES research_works(id)         ON DELETE CASCADE,
    CONSTRAINT fk_rwag_agenda FOREIGN KEY (agenda_id)        REFERENCES research_agenda_items(id)  ON DELETE CASCADE
);

-- ── Research Work <-> SDGs (many-to-many) ─────────────────────────
CREATE TABLE IF NOT EXISTS research_work_sdgs (
    research_work_id INT UNSIGNED NOT NULL,
    sdg_id            INT UNSIGNED NOT NULL,
    PRIMARY KEY (research_work_id, sdg_id),
    CONSTRAINT fk_rwsdg_work FOREIGN KEY (research_work_id) REFERENCES research_works(id) ON DELETE CASCADE,
    CONSTRAINT fk_rwsdg_sdg  FOREIGN KEY (sdg_id)            REFERENCES sdgs(id)           ON DELETE CASCADE
);

-- ============================================================
-- SEED DATA
-- ============================================================

INSERT INTO colleges (code, name) VALUES
('CCS',   'College of Computer Studies'),
('CEAS',  'College of Education, Arts & Sciences'),
('CBA',   'College of Business Administration & Accountancy'),
('CEA',   'College of Engineering & Architecture'),
('CNAHS', 'College of Nursing & Allied Health Sciences');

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

-- Assign existing demo accounts to colleges
UPDATE users SET college_id = (SELECT id FROM colleges WHERE code = 'CCS') WHERE username IN ('jadmin','sstudent');

-- A few extra demo faculty / student accounts across other colleges so the
-- Researcher Organization view has more than one college to show.
-- Passwords mirror the existing demo accounts (teacher123 / student123).
INSERT INTO users (username, email, password_hash, full_name, role, college_id) VALUES
('lgarcia', 'liza.garcia@cjc.edu.ph',   '$2b$12$r5pSeSbXF1uo5t3lyk7SH.5J.Ef62R2r1OVVGXWU9kBCHjgqU6Vby', 'Liza Garcia',   'teacher', (SELECT id FROM colleges WHERE code = 'CEAS')),
('rbautista','ronald.bautista@cjc.edu.ph','$2b$12$r5pSeSbXF1uo5t3lyk7SH.5J.Ef62R2r1OVVGXWU9kBCHjgqU6Vby','Ronald Bautista','teacher', (SELECT id FROM colleges WHERE code = 'CBA')),
('ktan',     'kim.tan@g.cjc.edu.ph',     '$2b$12$m/oihHFdr1pPcB1ssfyrR.UrV9tNxakxtdCvfHW0SLc4Z8pfXj1fC','Kim Tan',        'student', (SELECT id FROM colleges WHERE code = 'CCS')),
('jcruz',    'jenny.cruz@g.cjc.edu.ph',  '$2b$12$m/oihHFdr1pPcB1ssfyrR.UrV9tNxakxtdCvfHW0SLc4Z8pfXj1fC','Jenny Cruz',     'student', (SELECT id FROM colleges WHERE code = 'CEAS'));

-- Sample Research Works (only entries connected to >=1 Agenda and/or SDG
-- ever surface in the Research Directory — see directory/index.php).

-- 1) Linked to an existing submission (capstone, published)
INSERT INTO research_works (title, abstract, category, field_category, research_year, status, college_id, submission_id, created_by)
SELECT 'Smart Campus Navigation System',
       'A mobile application for indoor navigation within university buildings.',
       'capstone', 'Mobile Computing', 2025, 'published',
       (SELECT id FROM colleges WHERE code='CCS'), id, 1
FROM research_submissions WHERE title = 'Smart Campus Navigation System' LIMIT 1;

INSERT INTO research_works (title, abstract, category, field_category, research_year, status, college_id, submission_id, created_by)
SELECT 'IoT-Based Library Seat Management',
       'An IoT system for real-time monitoring and reservation of library seats.',
       'capstone', 'Internet of Things', 2025, 'completed',
       (SELECT id FROM colleges WHERE code='CCS'), id, 1
FROM research_submissions WHERE title = 'IoT-Based Library Seat Management' LIMIT 1;

INSERT INTO research_works (title, abstract, category, field_category, research_year, status, college_id, submission_id, created_by)
SELECT 'AI Chatbot for RPO Queries',
       'A conversational AI assistant to answer common RPO process questions.',
       'research_paper', 'Artificial Intelligence', 2024, 'published',
       (SELECT id FROM colleges WHERE code='CCS'), id, 1
FROM research_submissions WHERE title = 'AI Chatbot for RPO Queries' LIMIT 1;

-- 2) Standalone faculty publications (no linked student submission)
INSERT INTO research_works (title, abstract, category, field_category, research_year, status, college_id, created_by) VALUES
('Blended Learning Readiness Among Junior High Teachers',
 'Assessing instructional readiness for blended delivery across departments.',
 'journal_article', 'Educational Technology', 2024, 'published',
 (SELECT id FROM colleges WHERE code='CEAS'), 1),
('Financial Literacy and Micro-Enterprise Resilience',
 'Examining the link between owner financial literacy and business resilience.',
 'journal_article', 'Entrepreneurship', 2023, 'published',
 (SELECT id FROM colleges WHERE code='CBA'), 1),
('Community-Based Solid Waste Segregation Program',
 'An extension research evaluating a barangay-level waste segregation intervention.',
 'extension_research', 'Environmental Management', 2025, 'ongoing',
 (SELECT id FROM colleges WHERE code='CEA'), 1),
('Maternal Health Literacy in Rural Communities',
 'A survey-based study on maternal health knowledge and access to care.',
 'conference_paper', 'Public Health', 2024, 'presented',
 (SELECT id FROM colleges WHERE code='CNAHS'), 1);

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
SELECT rw.id, NULL, 'Patricia Nolasco', 'faculty', (SELECT id FROM colleges WHERE code='CBA'), 0, 2
FROM research_works rw WHERE rw.title = 'Financial Literacy and Micro-Enterprise Resilience';

INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, NULL, 'Engr. Michael Ramos', 'faculty', (SELECT id FROM colleges WHERE code='CEA'), 1, 1
FROM research_works rw WHERE rw.title = 'Community-Based Solid Waste Segregation Program';

INSERT INTO research_work_authors (research_work_id, user_id, author_name, researcher_type, college_id, is_lead, author_order)
SELECT rw.id, NULL, 'Dr. Angela Mendoza', 'faculty', (SELECT id FROM colleges WHERE code='CNAHS'), 1, 1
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
