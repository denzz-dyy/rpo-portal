CREATE TABLE distribution_retrieval_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    department_office VARCHAR(160) NOT NULL,
    forms_released INT UNSIGNED NOT NULL,
    control_numbers VARCHAR(500) NULL,
    date_released DATE NOT NULL,
    released_to VARCHAR(160) NOT NULL,
    date_returned DATE NULL,
    remarks VARCHAR(500) NULL,
    created_by INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_drl_user FOREIGN KEY (created_by) REFERENCES users(id)
);
