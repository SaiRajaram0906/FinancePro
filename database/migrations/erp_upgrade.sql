-- =====================================================================
-- FinancePro - ERP Upgrade Migration
-- Adds Chart of Accounts, Journal Entries, Ledger, Goals, Audit Log
-- =====================================================================
USE financepro;

-- 1. accounts (Chart of Accounts)
CREATE TABLE IF NOT EXISTS accounts (
    account_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    account_name VARCHAR(100) NOT NULL,
    account_type ENUM('Asset', 'Liability', 'Equity', 'Revenue', 'Expense') NOT NULL,
    is_system TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_accounts_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    UNIQUE KEY uniq_acc_user_name (user_id, account_name)
) ENGINE=InnoDB;

-- 2. journal_entries
CREATE TABLE IF NOT EXISTS journal_entries (
    entry_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    entry_date DATE NOT NULL,
    description VARCHAR(255) NOT NULL,
    reference_type VARCHAR(50) DEFAULT NULL,
    reference_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_journal_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. journal_items (Debits and Credits)
CREATE TABLE IF NOT EXISTS journal_items (
    item_id INT AUTO_INCREMENT PRIMARY KEY,
    entry_id INT NOT NULL,
    account_id INT NOT NULL,
    debit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    credit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    CONSTRAINT fk_ji_entry FOREIGN KEY (entry_id) REFERENCES journal_entries(entry_id) ON DELETE CASCADE,
    CONSTRAINT fk_ji_account FOREIGN KEY (account_id) REFERENCES accounts(account_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. financial_goals
CREATE TABLE IF NOT EXISTS financial_goals (
    goal_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    goal_name VARCHAR(100) NOT NULL,
    target_amount DECIMAL(12,2) NOT NULL,
    saved_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
    deadline DATE NOT NULL,
    priority ENUM('Low', 'Medium', 'High') DEFAULT 'Medium',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_goals_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. audit_log
CREATE TABLE IF NOT EXISTS audit_log (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    action VARCHAR(100) NOT NULL,
    table_name VARCHAR(50) DEFAULT NULL,
    record_id INT DEFAULT NULL,
    description TEXT,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 6. notifications
CREATE TABLE IF NOT EXISTS notifications (
    notif_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type ENUM('success', 'warning', 'info', 'danger') DEFAULT 'info',
    title VARCHAR(100) NOT NULL,
    message TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Create System Accounts for all users
INSERT IGNORE INTO accounts (user_id, account_name, account_type, is_system)
SELECT user_id, 'Cash', 'Asset', 1 FROM users;

INSERT IGNORE INTO accounts (user_id, account_name, account_type, is_system)
SELECT user_id, 'Bank', 'Asset', 1 FROM users;

INSERT IGNORE INTO accounts (user_id, account_name, account_type, is_system)
SELECT user_id, 'Card', 'Liability', 1 FROM users; -- or Asset, but usually Bank/Cash is asset

INSERT IGNORE INTO accounts (user_id, account_name, account_type, is_system)
SELECT user_id, 'Other Asset', 'Asset', 1 FROM users;

-- For each existing category, create an account per user
INSERT IGNORE INTO accounts (user_id, account_name, account_type, is_system)
SELECT u.user_id, c.category_name, 
    CASE WHEN c.category_type = 'income' THEN 'Revenue' ELSE 'Expense' END, 
    0
FROM users u CROSS JOIN categories c;

-- Drop triggers if they exist
DROP TRIGGER IF EXISTS after_income_insert;
DROP TRIGGER IF EXISTS after_income_delete;
DROP TRIGGER IF EXISTS after_expense_insert;
DROP TRIGGER IF EXISTS after_expense_delete;

DELIMITER //

-- Income Triggers
CREATE TRIGGER after_income_insert
AFTER INSERT ON income
FOR EACH ROW
BEGIN
    DECLARE cat_name VARCHAR(100);
    DECLARE rev_account_id INT;
    DECLARE asset_account_id INT;
    DECLARE new_entry_id INT;
    
    -- Get category name
    SELECT category_name INTO cat_name FROM categories WHERE category_id = NEW.category_id;
    
    -- Get Revenue Account ID
    SELECT account_id INTO rev_account_id FROM accounts WHERE user_id = NEW.user_id AND account_name = cat_name LIMIT 1;
    
    -- Get Asset Account ID based on payment mode (default Bank if not found)
    IF NEW.payment_mode = 'cash' THEN
        SELECT account_id INTO asset_account_id FROM accounts WHERE user_id = NEW.user_id AND account_name = 'Cash' LIMIT 1;
    ELSEIF NEW.payment_mode = 'card' THEN
        SELECT account_id INTO asset_account_id FROM accounts WHERE user_id = NEW.user_id AND account_name = 'Card' LIMIT 1;
    ELSE
        SELECT account_id INTO asset_account_id FROM accounts WHERE user_id = NEW.user_id AND account_name = 'Bank' LIMIT 1;
    END IF;
    
    -- Fallback to first asset if null
    IF asset_account_id IS NULL THEN
        SELECT account_id INTO asset_account_id FROM accounts WHERE user_id = NEW.user_id AND account_type = 'Asset' LIMIT 1;
    END IF;

    -- Create Journal Entry
    INSERT INTO journal_entries (user_id, entry_date, description, reference_type, reference_id)
    VALUES (NEW.user_id, NEW.income_date, CONCAT('Income: ', IFNULL(NEW.description, cat_name)), 'income', NEW.income_id);
    
    SET new_entry_id = LAST_INSERT_ID();
    
    -- Debit Asset (Increase Asset)
    INSERT INTO journal_items (entry_id, account_id, debit, credit)
    VALUES (new_entry_id, asset_account_id, NEW.amount, 0);
    
    -- Credit Revenue (Increase Revenue)
    INSERT INTO journal_items (entry_id, account_id, debit, credit)
    VALUES (new_entry_id, rev_account_id, 0, NEW.amount);
END//

CREATE TRIGGER after_income_delete
AFTER DELETE ON income
FOR EACH ROW
BEGIN
    DELETE FROM journal_entries WHERE reference_type = 'income' AND reference_id = OLD.income_id;
END//

-- Expense Triggers
CREATE TRIGGER after_expense_insert
AFTER INSERT ON expenses
FOR EACH ROW
BEGIN
    DECLARE cat_name VARCHAR(100);
    DECLARE exp_account_id INT;
    DECLARE asset_account_id INT;
    DECLARE new_entry_id INT;
    
    -- Get category name
    SELECT category_name INTO cat_name FROM categories WHERE category_id = NEW.category_id;
    
    -- Get Expense Account ID
    SELECT account_id INTO exp_account_id FROM accounts WHERE user_id = NEW.user_id AND account_name = cat_name LIMIT 1;
    
    -- Get Asset Account ID based on payment mode
    IF NEW.payment_mode = 'cash' THEN
        SELECT account_id INTO asset_account_id FROM accounts WHERE user_id = NEW.user_id AND account_name = 'Cash' LIMIT 1;
    ELSEIF NEW.payment_mode = 'card' THEN
        SELECT account_id INTO asset_account_id FROM accounts WHERE user_id = NEW.user_id AND account_name = 'Card' LIMIT 1;
    ELSE
        SELECT account_id INTO asset_account_id FROM accounts WHERE user_id = NEW.user_id AND account_name = 'Bank' LIMIT 1;
    END IF;

    -- Fallback to first asset if null
    IF asset_account_id IS NULL THEN
        SELECT account_id INTO asset_account_id FROM accounts WHERE user_id = NEW.user_id AND account_type = 'Asset' LIMIT 1;
    END IF;

    -- Create Journal Entry
    INSERT INTO journal_entries (user_id, entry_date, description, reference_type, reference_id)
    VALUES (NEW.user_id, NEW.expense_date, CONCAT('Expense: ', IFNULL(NEW.description, cat_name)), 'expense', NEW.expense_id);
    
    SET new_entry_id = LAST_INSERT_ID();
    
    -- Debit Expense (Increase Expense)
    INSERT INTO journal_items (entry_id, account_id, debit, credit)
    VALUES (new_entry_id, exp_account_id, NEW.amount, 0);
    
    -- Credit Asset (Decrease Asset)
    INSERT INTO journal_items (entry_id, account_id, debit, credit)
    VALUES (new_entry_id, asset_account_id, 0, NEW.amount);
END//

CREATE TRIGGER after_expense_delete
AFTER DELETE ON expenses
FOR EACH ROW
BEGIN
    DELETE FROM journal_entries WHERE reference_type = 'expense' AND reference_id = OLD.expense_id;
END//

DELIMITER ;
