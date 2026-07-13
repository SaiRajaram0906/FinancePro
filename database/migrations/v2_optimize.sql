-- Database Optimizations and New Tables for Phase 1

-- 1. Notifications Table
CREATE TABLE IF NOT EXISTS notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type VARCHAR(50) NOT NULL, -- 'budget_exceeded', 'large_expense', 'system'
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- 2. User Settings Table
CREATE TABLE IF NOT EXISTS user_settings (
    user_id INT PRIMARY KEY,
    currency_symbol VARCHAR(10) DEFAULT 'Rs.',
    currency_position ENUM('prefix', 'suffix') DEFAULT 'prefix',
    theme ENUM('light', 'dark') DEFAULT 'light',
    large_expense_threshold DECIMAL(10,2) DEFAULT 5000.00,
    default_cgst DECIMAL(5,2) DEFAULT 9.00,
    default_sgst DECIMAL(5,2) DEFAULT 9.00,
    default_igst DECIMAL(5,2) DEFAULT 18.00,
    company_name VARCHAR(255) DEFAULT '',
    company_address TEXT,
    company_gstin VARCHAR(50) DEFAULT '',
    company_phone VARCHAR(50) DEFAULT '',
    company_email VARCHAR(100) DEFAULT '',
    invoice_logo VARCHAR(255) DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
);

-- 3. Audit Log Table
CREATE TABLE IF NOT EXISTS audit_log (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action_type VARCHAR(50) NOT NULL, -- 'create', 'update', 'delete', 'login'
    table_name VARCHAR(50) NOT NULL,
    record_id INT NULL,
    description TEXT,
    ip_address VARCHAR(45) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
);

-- 4. Recurring Entries Table
CREATE TABLE IF NOT EXISTS recurring_entries (
    recurring_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type ENUM('income', 'expense') NOT NULL,
    category_id INT NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    description VARCHAR(255),
    frequency ENUM('daily', 'weekly', 'monthly', 'yearly') NOT NULL DEFAULT 'monthly',
    next_run_date DATE NOT NULL,
    status ENUM('active', 'paused') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES categories(category_id) ON DELETE CASCADE
);

-- Optimizations: Indexes (Ignore errors if already exist)
CREATE INDEX idx_income_user_date ON income(user_id, income_date);
CREATE INDEX idx_expenses_user_date ON expenses(user_id, expense_date);
CREATE INDEX idx_invoices_user_date ON invoices(user_id, invoice_date);
CREATE INDEX idx_audit_user_date ON audit_log(user_id, created_at);
CREATE INDEX idx_notifications_user_read ON notifications(user_id, is_read);

