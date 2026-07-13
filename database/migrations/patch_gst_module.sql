-- 1. Add columns to invoices table
ALTER TABLE invoices
ADD COLUMN IF NOT EXISTS gst_type ENUM('intra_state', 'union_territory', 'inter_state') DEFAULT 'intra_state' AFTER due_date,
ADD COLUMN IF NOT EXISTS utgst_percent DECIMAL(5,2) DEFAULT 0 AFTER sgst_percent,
ADD COLUMN IF NOT EXISTS cgst_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER igst_percent,
ADD COLUMN IF NOT EXISTS sgst_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER cgst_amount,
ADD COLUMN IF NOT EXISTS utgst_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER sgst_amount,
ADD COLUMN IF NOT EXISTS igst_amount DECIMAL(12,2) NOT NULL DEFAULT 0 AFTER utgst_amount;

-- 2. Backfill existing invoices
-- Older invoices used CGST + SGST (intra_state) or IGST (inter_state).
-- We'll set them based on what was populated.
UPDATE invoices 
SET gst_type = 'inter_state'
WHERE igst_percent > 0 AND gst_type = 'intra_state';

UPDATE invoices
SET cgst_amount = subtotal * (cgst_percent / 100),
    sgst_amount = subtotal * (sgst_percent / 100),
    igst_amount = subtotal * (igst_percent / 100)
WHERE cgst_amount = 0 AND sgst_amount = 0 AND igst_amount = 0 AND tax_amount > 0;

-- 3. Add default UTGST to settings table
ALTER TABLE settings
ADD COLUMN IF NOT EXISTS default_utgst DECIMAL(5,2) DEFAULT 9.00 AFTER default_sgst;

-- 4. Add default UTGST to user_settings table
ALTER TABLE user_settings
ADD COLUMN IF NOT EXISTS default_utgst DECIMAL(5,2) DEFAULT 9.00 AFTER default_sgst;
