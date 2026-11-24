-- Adds Basic Education units to the shared Colleges / Departments list.
-- INSERT IGNORE makes the migration safe to run more than once.
INSERT IGNORE INTO colleges (code, name) VALUES
    ('BE-SHS',  'Basic Education (SHS)'),
    ('BE-JHS',  'Basic Education (JHS)'),
    ('BE-ELEM', 'Basic Education (Elementary)');
