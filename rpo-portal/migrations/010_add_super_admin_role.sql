-- 010_add_super_admin_role.sql
-- Adds a 'super_admin' role, ranked above 'admin'. Super Admin gets
-- exclusive access to Manage Accounts (account creation/termination),
-- which is removed from the regular Admin's sidebar; Super Admin
-- otherwise keeps all Admin capabilities (forms, directory, bookings,
-- reports, activity log).
--
-- Safe to run on an existing database — it only widens the ENUM and
-- adds one demo account. Existing 'admin' rows are left as 'admin'.

ALTER TABLE users
    MODIFY COLUMN role ENUM('super_admin','admin','teacher','student') NOT NULL;

-- Optional demo Super Admin account (password: superadmin123).
-- Skip this INSERT, or change the username/email, if you already have
-- an account you'd rather promote — in that case just run:
--   UPDATE users SET role = 'super_admin' WHERE username = 'your_username';
INSERT INTO users (username, email, password_hash, full_name, role, college_id)
VALUES (
    'superadmin',
    'superadmin@cjc.edu.ph',
    '$2b$12$SHhyG/CnzifPuTmcyvGgAuKPxvtCTs9dnekBm.0hwHwUqWjBtdAR2',
    'RPO Super Admin',
    'super_admin',
    NULL
);
