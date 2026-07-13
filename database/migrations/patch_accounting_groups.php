<?php
/**
 * Migration Script: Chart of Accounts & Rule Engine Mapping
 * Re-maps all existing categories and inserts proper accounting categories.
 */

// Allow running from CLI or Browser (for testing purposes, ideally CLI)
if (php_sapi_name() !== 'cli' && !isset($_GET['run'])) {
    die("Run from CLI or pass ?run=1");
}

$conn = new mysqli("127.0.0.1", "root", "", "financepro", 3307);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

echo "Starting accounting groups patch...\n";

// 1. Remap existing default categories
$updates = [
    // Incomes
    'Business' => 'Direct Income', // Typically Sales/Revenue is direct
    'Freelancing' => 'Indirect Income',
    'Salary' => 'Indirect Income',
    'Investment' => 'Indirect Income',
    'Bonus' => 'Indirect Income',
    'Others' => 'Indirect Income', // "Others" income usually indirect

    // Expenses
    'Food' => 'Indirect Expense',
    'Rent' => 'Indirect Expense',
    'Shopping' => 'Indirect Expense',
    'Fuel' => 'Indirect Expense',
    'Electricity' => 'Indirect Expense',
    'Entertainment' => 'Indirect Expense',
    'Education' => 'Indirect Expense',
    'Medical' => 'Indirect Expense'
];

foreach ($updates as $cat_name => $group) {
    $stmt = $conn->prepare("UPDATE categories SET accounting_group = ? WHERE category_name = ?");
    $stmt->bind_param("ss", $group, $cat_name);
    $stmt->execute();
    $stmt->close();
}
// Any remaining expense 'Others' goes to Indirect
$conn->query("UPDATE categories SET accounting_group = 'Indirect Expense' WHERE category_type='expense' AND accounting_group IS NULL");
$conn->query("UPDATE categories SET accounting_group = 'Indirect Income' WHERE category_type='income' AND accounting_group IS NULL");

// 2. Insert requested professional categories
$new_cats = [
    // Direct Expenses (Trading Account)
    ['Opening Stock', 'expense', 'Direct Expense', 'fa-solid fa-box-open'],
    ['Purchases', 'expense', 'Direct Expense', 'fa-solid fa-cart-shopping'],
    ['Purchase Returns', 'income', 'Direct Expense', 'fa-solid fa-arrow-right-arrow-left'], 
    ['Carriage Inward', 'expense', 'Direct Expense', 'fa-solid fa-truck'],
    ['Freight', 'expense', 'Direct Expense', 'fa-solid fa-ship'],
    ['Factory Wages', 'expense', 'Direct Expense', 'fa-solid fa-hard-hat'],
    ['Manufacturing Expenses', 'expense', 'Direct Expense', 'fa-solid fa-industry'],
    
    // Direct Income (Trading Account)
    ['Sales', 'income', 'Direct Income', 'fa-solid fa-cash-register'],
    ['Closing Stock', 'income', 'Direct Income', 'fa-solid fa-box'], 
    ['Sales Returns', 'expense', 'Direct Expense', 'fa-solid fa-undo-alt'], // Will place on Dr side of Trading A/c

    // Indirect Expenses (P&L Account)
    ['Telephone', 'expense', 'Indirect Expense', 'fa-solid fa-phone'],
    ['Advertisement', 'expense', 'Indirect Expense', 'fa-solid fa-ad'],
    ['Insurance', 'expense', 'Indirect Expense', 'fa-solid fa-shield-halved'],
    ['Depreciation', 'expense', 'Indirect Expense', 'fa-solid fa-arrow-trend-down'],
    ['Office Expenses', 'expense', 'Indirect Expense', 'fa-solid fa-building'],
    ['Bank Charges', 'expense', 'Indirect Expense', 'fa-solid fa-building-columns'],
    ['Interest', 'expense', 'Indirect Expense', 'fa-solid fa-percent'],
    ['Commission', 'expense', 'Indirect Expense', 'fa-solid fa-handshake'],

    // Indirect Income (P&L Account)
    ['Discount Received', 'income', 'Indirect Income', 'fa-solid fa-tags'],
    ['Miscellaneous Income', 'income', 'Indirect Income', 'fa-solid fa-coins'],

    // Assets & Liabilities (Balance Sheet)
    ['Inventory', 'expense', 'Asset', 'fa-solid fa-boxes-stacked'], 
    ['Debtors', 'expense', 'Asset', 'fa-solid fa-users'],
    ['Creditors', 'income', 'Liability', 'fa-solid fa-users-slash'],
    ['Loans', 'income', 'Liability', 'fa-solid fa-hand-holding-dollar'],
    ['Fixed Assets', 'expense', 'Asset', 'fa-solid fa-building'],
    
    // Capital
    ['Capital Contribution', 'income', 'Capital', 'fa-solid fa-seedling'],
    ['Drawings', 'expense', 'Capital', 'fa-solid fa-hand-holding']
];

$ins = $conn->prepare("INSERT INTO categories (category_name, category_type, accounting_group, icon_class, is_default) VALUES (?, ?, ?, ?, 1)");
foreach ($new_cats as $c) {
    // Check if exists
    $chk = $conn->prepare("SELECT category_id FROM categories WHERE category_name = ?");
    $chk->bind_param("s", $c[0]);
    $chk->execute();
    if ($chk->get_result()->num_rows === 0) {
        $ins->bind_param("ssss", $c[0], $c[1], $c[2], $c[3]);
        $ins->execute();
    }
    $chk->close();
}
$ins->close();

// 3. Create missing accounts for all users based on new categories
$conn->query("
    INSERT IGNORE INTO accounts (user_id, account_name, account_type, is_system)
    SELECT u.user_id, c.category_name, 
        CASE WHEN c.category_type = 'income' THEN 'Revenue' ELSE 'Expense' END, 
        0
    FROM users u CROSS JOIN categories c
");

echo "Accounting groups patched successfully.\n";
$conn->close();
