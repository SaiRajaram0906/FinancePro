<?php
require_once '../../config.php';
echo "Starting Backfill...\n";

// Income
$incomes = $conn->query("SELECT i.*, c.category_name FROM income i JOIN categories c ON i.category_id = c.category_id")->fetch_all(MYSQLI_ASSOC);
foreach ($incomes as $inc) {
    // Check if already in journal
    $res = $conn->query("SELECT * FROM journal_entries WHERE reference_type='income' AND reference_id=".$inc['income_id']);
    if ($res->num_rows > 0) continue;
    
    // Find rev_account
    $stmt = $conn->prepare("SELECT account_id FROM accounts WHERE user_id=? AND account_name=? LIMIT 1");
    $stmt->bind_param("is", $inc['user_id'], $inc['category_name']);
    $stmt->execute();
    $rev_account_id = $stmt->get_result()->fetch_assoc()['account_id'] ?? null;
    $stmt->close();

    $asset_name = ($inc['payment_mode'] == 'cash') ? 'Cash' : (($inc['payment_mode'] == 'card') ? 'Card' : 'Bank');
    $stmt = $conn->prepare("SELECT account_id FROM accounts WHERE user_id=? AND account_name=? LIMIT 1");
    $stmt->bind_param("is", $inc['user_id'], $asset_name);
    $stmt->execute();
    $asset_account_id = $stmt->get_result()->fetch_assoc()['account_id'] ?? null;
    $stmt->close();

    if ($rev_account_id && $asset_account_id) {
        $desc = "Income: " . ($inc['description'] ?: $inc['category_name']);
        $stmt = $conn->prepare("INSERT INTO journal_entries (user_id, entry_date, description, reference_type, reference_id) VALUES (?,?,?,?,?)");
        $type = 'income';
        $stmt->bind_param("isssi", $inc['user_id'], $inc['income_date'], $desc, $type, $inc['income_id']);
        $stmt->execute();
        $entry_id = $stmt->insert_id;
        $stmt->close();

        $stmt = $conn->prepare("INSERT INTO journal_items (entry_id, account_id, debit, credit) VALUES (?,?,?,?)");
        $zero = 0;
        $stmt->bind_param("iidd", $entry_id, $asset_account_id, $inc['amount'], $zero);
        $stmt->execute();
        $stmt->bind_param("iidd", $entry_id, $rev_account_id, $zero, $inc['amount']);
        $stmt->execute();
        $stmt->close();
    }
}

// Expenses
$expenses = $conn->query("SELECT e.*, c.category_name FROM expenses e JOIN categories c ON e.category_id = c.category_id")->fetch_all(MYSQLI_ASSOC);
foreach ($expenses as $exp) {
    // Check if already in journal
    $res = $conn->query("SELECT * FROM journal_entries WHERE reference_type='expense' AND reference_id=".$exp['expense_id']);
    if ($res->num_rows > 0) continue;
    
    // Find exp_account
    $stmt = $conn->prepare("SELECT account_id FROM accounts WHERE user_id=? AND account_name=? LIMIT 1");
    $stmt->bind_param("is", $exp['user_id'], $exp['category_name']);
    $stmt->execute();
    $exp_account_id = $stmt->get_result()->fetch_assoc()['account_id'] ?? null;
    $stmt->close();

    $asset_name = ($exp['payment_mode'] == 'cash') ? 'Cash' : (($exp['payment_mode'] == 'card') ? 'Card' : 'Bank');
    $stmt = $conn->prepare("SELECT account_id FROM accounts WHERE user_id=? AND account_name=? LIMIT 1");
    $stmt->bind_param("is", $exp['user_id'], $asset_name);
    $stmt->execute();
    $asset_account_id = $stmt->get_result()->fetch_assoc()['account_id'] ?? null;
    $stmt->close();

    if ($exp_account_id && $asset_account_id) {
        $desc = "Expense: " . ($exp['description'] ?: $exp['category_name']);
        $stmt = $conn->prepare("INSERT INTO journal_entries (user_id, entry_date, description, reference_type, reference_id) VALUES (?,?,?,?,?)");
        $type = 'expense';
        $stmt->bind_param("isssi", $exp['user_id'], $exp['expense_date'], $desc, $type, $exp['expense_id']);
        $stmt->execute();
        $entry_id = $stmt->insert_id;
        $stmt->close();

        $stmt = $conn->prepare("INSERT INTO journal_items (entry_id, account_id, debit, credit) VALUES (?,?,?,?)");
        $zero = 0;
        $stmt->bind_param("iidd", $entry_id, $exp_account_id, $exp['amount'], $zero);
        $stmt->execute();
        $stmt->bind_param("iidd", $entry_id, $asset_account_id, $zero, $exp['amount']);
        $stmt->execute();
        $stmt->close();
    }
}
echo "Backfill Complete.\n";
