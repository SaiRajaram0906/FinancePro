-- =====================================================================
-- FinancePro - Personal Finance & Expense Management System
-- Database: financepro
-- Engine: MySQL 8 / MariaDB (XAMPP)
-- =====================================================================

DROP DATABASE IF EXISTS financepro;
CREATE DATABASE financepro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE financepro;

-- =====================================================================
-- TABLE: users
-- Stores both normal users and admin accounts (role based access)
-- =====================================================================
CREATE TABLE users (
    user_id         INT AUTO_INCREMENT PRIMARY KEY,
    full_name       VARCHAR(100)  NOT NULL,
    email           VARCHAR(150)  NOT NULL UNIQUE,
    phone           VARCHAR(15)   DEFAULT NULL,
    password_hash   VARCHAR(255)  NOT NULL,
    profile_picture VARCHAR(255)  DEFAULT 'assets/images/default-avatar.png',
    role            ENUM('admin','user') NOT NULL DEFAULT 'user',
    status          ENUM('active','blocked') NOT NULL DEFAULT 'active',
    reset_token     VARCHAR(255)  DEFAULT NULL,
    reset_token_expiry DATETIME  DEFAULT NULL,
    created_at      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- =====================================================================
-- TABLE: categories
-- Shared category master for both income & expenses (admin manageable)
-- =====================================================================
CREATE TABLE categories (
    category_id     INT AUTO_INCREMENT PRIMARY KEY,
    category_name   VARCHAR(50)  NOT NULL,
    category_type   ENUM('income','expense') NOT NULL,
    icon_class      VARCHAR(50)  DEFAULT 'fa-solid fa-tag',
    is_default      TINYINT(1)   NOT NULL DEFAULT 0,
    created_by      INT DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_category_user FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE SET NULL,
    UNIQUE KEY uniq_category (category_name, category_type)
) ENGINE=InnoDB;

-- =====================================================================
-- TABLE: income
-- =====================================================================
CREATE TABLE income (
    income_id       INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    category_id     INT NOT NULL,
    amount          DECIMAL(12,2) NOT NULL CHECK (amount >= 0),
    income_date     DATE NOT NULL,
    description     VARCHAR(255) DEFAULT NULL,
    payment_mode    ENUM('cash','bank_transfer','upi','card','other') DEFAULT 'cash',
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_income_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_income_category FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================================
-- TABLE: expenses
-- =====================================================================
CREATE TABLE expenses (
    expense_id      INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    category_id     INT NOT NULL,
    amount          DECIMAL(12,2) NOT NULL CHECK (amount >= 0),
    expense_date    DATE NOT NULL,
    description     VARCHAR(255) DEFAULT NULL,
    payment_mode    ENUM('cash','bank_transfer','upi','card','other') DEFAULT 'cash',
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_expense_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_expense_category FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- =====================================================================
-- TABLE: budget
-- One budget row per user, per category, per month/year
-- =====================================================================
CREATE TABLE budget (
    budget_id       INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    category_id     INT NOT NULL,
    budget_amount   DECIMAL(12,2) NOT NULL CHECK (budget_amount >= 0),
    budget_month    TINYINT NOT NULL CHECK (budget_month BETWEEN 1 AND 12),
    budget_year     SMALLINT NOT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_budget_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_budget_category FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE CASCADE,
    UNIQUE KEY uniq_budget (user_id, category_id, budget_month, budget_year)
) ENGINE=InnoDB;

-- =====================================================================
-- TABLE: invoices
-- =====================================================================
CREATE TABLE invoices (
    invoice_id      INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    invoice_number  VARCHAR(30) NOT NULL UNIQUE,
    customer_name   VARCHAR(100) NOT NULL,
    customer_email  VARCHAR(150) DEFAULT NULL,
    customer_phone  VARCHAR(15)  DEFAULT NULL,
    customer_address VARCHAR(255) DEFAULT NULL,
    invoice_date    DATE NOT NULL,
    due_date        DATE DEFAULT NULL,
    cgst_percent    DECIMAL(5,2) DEFAULT 0,
    sgst_percent    DECIMAL(5,2) DEFAULT 0,
    igst_percent    DECIMAL(5,2) DEFAULT 0,
    subtotal        DECIMAL(12,2) NOT NULL DEFAULT 0,
    tax_amount      DECIMAL(12,2) NOT NULL DEFAULT 0,
    grand_total     DECIMAL(12,2) NOT NULL DEFAULT 0,
    status          ENUM('paid','unpaid','partial') NOT NULL DEFAULT 'unpaid',
    company_logo    VARCHAR(255) DEFAULT NULL,
    notes           VARCHAR(255) DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_invoice_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- TABLE: invoice_items
-- =====================================================================
CREATE TABLE invoice_items (
    item_id         INT AUTO_INCREMENT PRIMARY KEY,
    invoice_id      INT NOT NULL,
    product_name    VARCHAR(150) NOT NULL,
    quantity        INT NOT NULL DEFAULT 1 CHECK (quantity > 0),
    unit_price      DECIMAL(12,2) NOT NULL CHECK (unit_price >= 0),
    line_total      DECIMAL(12,2) NOT NULL,
    CONSTRAINT fk_item_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(invoice_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- TABLE: reports
-- Stores generated report metadata/history (for download/print log)
-- =====================================================================
CREATE TABLE reports (
    report_id       INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    report_type     ENUM('daily','weekly','monthly','yearly','profit_loss','savings') NOT NULL,
    period_start    DATE NOT NULL,
    period_end      DATE NOT NULL,
    total_income    DECIMAL(12,2) DEFAULT 0,
    total_expense   DECIMAL(12,2) DEFAULT 0,
    net_savings     DECIMAL(12,2) DEFAULT 0,
    generated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_report_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- TABLE: settings
-- Per-user application settings (currency, theme, GST defaults, etc.)
-- =====================================================================
CREATE TABLE settings (
    setting_id      INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL UNIQUE,
    currency_symbol VARCHAR(5)  DEFAULT 'Rs.',
    theme           ENUM('light','dark') DEFAULT 'light',
    default_cgst    DECIMAL(5,2) DEFAULT 9.00,
    default_sgst    DECIMAL(5,2) DEFAULT 9.00,
    default_igst    DECIMAL(5,2) DEFAULT 18.00,
    monthly_budget_alert TINYINT(1) DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_settings_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- SAMPLE DATA
-- =====================================================================

-- Admin account: email admin@financepro.com / password: Admin@123
-- User account:  email demo@financepro.com  / password: Demo@123
-- (hashes generated with PHP password_hash, bcrypt)
INSERT INTO users (full_name, email, phone, password_hash, role, status) VALUES
('System Administrator', 'admin@financepro.com', '9999999999', '$2y$12$S9FOrHnDUxI00NWpQ7JEkuyrynlQAgO8AvScesWJ97WtzYF2NE/su', 'admin', 'active'),
('Demo User', 'demo@financepro.com', '9876543210', '$2y$12$zLR/C48PzbzKFydfat0Q3uijvYteV417FrZ7Z6CmT9xG6ijrA.0.K', 'user', 'active');

-- Default income categories
INSERT INTO categories (category_name, category_type, icon_class, is_default) VALUES
('Salary', 'income', 'fa-solid fa-money-check-dollar', 1),
('Freelancing', 'income', 'fa-solid fa-laptop-code', 1),
('Business', 'income', 'fa-solid fa-briefcase', 1),
('Investment', 'income', 'fa-solid fa-chart-line', 1),
('Bonus', 'income', 'fa-solid fa-gift', 1),
('Others', 'income', 'fa-solid fa-circle-plus', 1);

-- Default expense categories
INSERT INTO categories (category_name, category_type, icon_class, is_default) VALUES
('Food', 'expense', 'fa-solid fa-utensils', 1),
('Rent', 'expense', 'fa-solid fa-house', 1),
('Shopping', 'expense', 'fa-solid fa-bag-shopping', 1),
('Fuel', 'expense', 'fa-solid fa-gas-pump', 1),
('Electricity', 'expense', 'fa-solid fa-bolt', 1),
('Entertainment', 'expense', 'fa-solid fa-film', 1),
('Education', 'expense', 'fa-solid fa-graduation-cap', 1),
('Medical', 'expense', 'fa-solid fa-briefcase-medical', 1),
('Others', 'expense', 'fa-solid fa-circle-minus', 1);

-- Sample income entries for demo user (user_id = 2)
INSERT INTO income (user_id, category_id, amount, income_date, description, payment_mode) VALUES
(2, 1, 45000.00, '2026-06-01', 'June Salary', 'bank_transfer'),
(2, 2, 12000.00, '2026-06-10', 'Freelance web project', 'upi'),
(2, 4, 3000.00, '2026-06-15', 'Mutual fund dividend', 'bank_transfer');

-- Sample expense entries for demo user (user_id = 2)
INSERT INTO expenses (user_id, category_id, amount, expense_date, description, payment_mode) VALUES
(2, 7, 12000.00, '2026-06-02', 'Monthly rent', 'bank_transfer'),
(2, 6, 4500.00, '2026-06-05', 'Groceries', 'upi'),
(2, 8, 1200.00, '2026-06-08', 'Petrol', 'cash'),
(2, 9, 2200.00, '2026-06-12', 'Electricity bill', 'upi'),
(2, 10, 1800.00, '2026-06-18', 'Movie & dinner', 'card');

-- Sample budget for demo user
INSERT INTO budget (user_id, category_id, budget_amount, budget_month, budget_year) VALUES
(2, 7, 12000.00, 6, 2026),
(2, 6, 6000.00, 6, 2026),
(2, 8, 2000.00, 6, 2026);

-- Default settings for demo user
INSERT INTO settings (user_id, currency_symbol, theme) VALUES (2, 'Rs.', 'light');
