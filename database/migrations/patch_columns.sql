-- Fix audit_log: add missing 'action' column alias for erp_upgrade compatibility
-- The existing table uses 'action_type'; our migration added 'action' column.
-- We ensure the new 'action' column exists and rename for compatibility.
ALTER TABLE audit_log ADD COLUMN IF NOT EXISTS `action` VARCHAR(100) DEFAULT NULL;
UPDATE audit_log SET `action` = action_type WHERE `action` IS NULL;

-- Add notifications table 'notif_id' column if using different PK name
-- (our erp_upgrade uses notif_id, existing may use notification_id)
-- Check which notifications table exists and patch
SHOW COLUMNS FROM notifications;
