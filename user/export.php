<?php
/**
 * FinancePro - CSV Export (Phase 7 Bonus)
 */
require_once '../config.php';
require_once '../includes/functions.php';
require_login();

$uid = $_SESSION['user_id'];
$type = $_GET['type'] ?? 'income';

if ($type !== 'income' && $type !== 'expenses') {
    die("Invalid export type.");
}

$date_column = $type === 'income' ? 'income_date' : 'expense_date';
$query = "
    SELECT t.{$date_column} as date, c.category_name as category, t.amount, t.description 
    FROM {$type} t 
    JOIN categories c ON t.category_id = c.category_id 
    WHERE t.user_id = ? 
    ORDER BY t.{$date_column} DESC
";

$stmt = $conn->prepare($query);
$stmt->bind_param('i', $uid);
$stmt->execute();
$result = $stmt->get_result();

$filename = "FinancePro_{$type}_export_" . date('Y-m-d') . ".csv";

// Output headers to force download as CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');

$output = fopen('php://output', 'w');
fputcsv($output, ['Date', 'Category', 'Amount (Rs)', 'Description']); // Header row

while ($row = $result->fetch_assoc()) {
    fputcsv($output, [
        $row['date'],
        $row['category'],
        $row['amount'],
        $row['description']
    ]);
}

fclose($output);
$stmt->close();
exit;
