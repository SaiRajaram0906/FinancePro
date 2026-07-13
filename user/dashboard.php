<?php
/**
 * FinancePro - User Dashboard (Module 2)
 */
require_once '../config.php';
require_once '../includes/functions.php';
require_login();

$uid = $_SESSION['user_id'];
$month = date('n'); $year = date('Y');

// --- Summary totals (current month) ---
// Total income this month (Rule Engine)
$stmt = $conn->prepare("
    SELECT COALESCE(SUM(amount),0) FROM income i 
    JOIN categories c ON i.category_id = c.category_id
    WHERE i.user_id=? AND MONTH(i.income_date)=? AND YEAR(i.income_date)=? AND c.accounting_group IN ('Direct Income', 'Indirect Income')
");
$stmt->bind_param('iii', $uid, $month, $year);
$stmt->execute();
$total_income = $stmt->get_result()->fetch_row()[0]; $stmt->close();

// Total expense this month (Rule Engine)
$stmt = $conn->prepare("
    SELECT COALESCE(SUM(amount),0) FROM expenses e 
    JOIN categories c ON e.category_id = c.category_id
    WHERE e.user_id=? AND MONTH(e.expense_date)=? AND YEAR(e.expense_date)=? AND c.accounting_group IN ('Direct Expense', 'Indirect Expense')
");
$stmt->bind_param('iii', $uid, $month, $year);
$stmt->execute();
$total_expense = $stmt->get_result()->fetch_row()[0]; $stmt->close();

$balance  = $total_income - $total_expense;
$savings_pct = $total_income > 0 ? round(($balance / $total_income) * 100, 1) : 0;

// --- Monthly trend (last 6 months) ---
$trend_labels = []; $trend_income = []; $trend_expense = [];
for ($i = 5; $i >= 0; $i--) {
    $m = date('n', strtotime("-$i months"));
    $y = date('Y', strtotime("-$i months"));
    $trend_labels[] = date('M', strtotime("-$i months"));

    $r = $conn->prepare("
        SELECT COALESCE(SUM(amount),0) FROM income i 
        JOIN categories c ON i.category_id=c.category_id
        WHERE i.user_id=? AND MONTH(i.income_date)=? AND YEAR(i.income_date)=? AND c.accounting_group IN ('Direct Income', 'Indirect Income')
    ");
    $r->bind_param('iii', $uid, $m, $y); $r->execute();
    $trend_income[] = (float)$r->get_result()->fetch_row()[0]; $r->close();

    $r = $conn->prepare("
        SELECT COALESCE(SUM(amount),0) FROM expenses e 
        JOIN categories c ON e.category_id=c.category_id
        WHERE e.user_id=? AND MONTH(e.expense_date)=? AND YEAR(e.expense_date)=? AND c.accounting_group IN ('Direct Expense', 'Indirect Expense')
    ");
    $r->bind_param('iii', $uid, $m, $y); $r->execute();
    $trend_expense[] = (float)$r->get_result()->fetch_row()[0]; $r->close();
}

// --- Category breakdown (expenses this month) ---
$cat_stmt = $conn->prepare("
    SELECT c.category_name, c.icon_class, COALESCE(SUM(e.amount),0) as total
    FROM expenses e JOIN categories c ON e.category_id=c.category_id
    WHERE e.user_id=? AND MONTH(e.expense_date)=? AND YEAR(e.expense_date)=?
    GROUP BY c.category_id ORDER BY total DESC LIMIT 5");
$cat_stmt->bind_param('iii', $uid, $month, $year);
$cat_stmt->execute();
$cat_data = $cat_stmt->get_result()->fetch_all(MYSQLI_ASSOC); $cat_stmt->close();

// --- Recent transactions ---
$recent_sql = "
    (SELECT 'income' as type, income_id as id, amount, income_date as txn_date, description, c.category_name, c.icon_class, payment_mode
     FROM income i JOIN categories c ON i.category_id=c.category_id WHERE i.user_id=?)
    UNION ALL
    (SELECT 'expense' as type, expense_id, amount, expense_date, description, c.category_name, c.icon_class, payment_mode
     FROM expenses e JOIN categories c ON e.category_id=c.category_id WHERE e.user_id=?)
    ORDER BY txn_date DESC LIMIT 8";
$r = $conn->prepare($recent_sql);
$r->bind_param('ii', $uid, $uid);
$r->execute();
$recent = $r->get_result()->fetch_all(MYSQLI_ASSOC); $r->close();

// --- Accounting KPIs ---
// Year-to-date income & expense (Using Accounting Rule Engine)
$ytd_stmt = $conn->prepare("
    SELECT COALESCE(SUM(amount),0) FROM income i 
    JOIN categories c ON i.category_id = c.category_id 
    WHERE i.user_id=? AND YEAR(i.income_date)=? AND c.accounting_group IN ('Direct Income', 'Indirect Income')
");
$ytd_stmt->bind_param("ii", $uid, $year); $ytd_stmt->execute();
$ytd_income = (float)$ytd_stmt->get_result()->fetch_row()[0]; $ytd_stmt->close();

$ytd_stmt = $conn->prepare("
    SELECT COALESCE(SUM(amount),0) FROM expenses e 
    JOIN categories c ON e.category_id = c.category_id 
    WHERE e.user_id=? AND YEAR(e.expense_date)=? AND c.accounting_group IN ('Direct Expense', 'Indirect Expense')
");
$ytd_stmt->bind_param("ii", $uid, $year); $ytd_stmt->execute();
$ytd_expense = (float)$ytd_stmt->get_result()->fetch_row()[0]; $ytd_stmt->close();

$net_profit     = $ytd_income - $ytd_expense;
$expense_ratio  = $ytd_income > 0 ? round($ytd_expense / $ytd_income * 100, 1) : 0;

// Budget utilization (current month)
$bud_stmt = $conn->prepare("SELECT COALESCE(SUM(budget_amount),0) FROM budget WHERE user_id=? AND budget_month=? AND budget_year=?");
$bud_stmt->bind_param("iii", $uid, $month, $year); $bud_stmt->execute();
$total_budget = (float)$bud_stmt->get_result()->fetch_row()[0]; $bud_stmt->close();
$budget_util   = $total_budget > 0 ? round($total_expense / $total_budget * 100, 1) : 0;

// Financial goals summary
$goal_stmt = $conn->prepare("SELECT COUNT(*), COALESCE(SUM(target_amount),0), COALESCE(SUM(saved_amount),0) FROM financial_goals WHERE user_id=?");
$goal_stmt->bind_param("i", $uid); $goal_stmt->execute();
[$goal_count, $goal_target, $goal_saved] = $goal_stmt->get_result()->fetch_row(); $goal_stmt->close();
$goal_pct = $goal_target > 0 ? round($goal_saved / $goal_target * 100, 1) : 0;

// Previous month for comparisons
$prev_month = $month == 1 ? 12 : $month - 1;
$prev_year  = $month == 1 ? $year - 1 : $year;
$pm_stmt = $conn->prepare("
    SELECT COALESCE(SUM(amount),0) FROM income i 
    JOIN categories c ON i.category_id=c.category_id
    WHERE i.user_id=? AND MONTH(i.income_date)=? AND YEAR(i.income_date)=? AND c.accounting_group IN ('Direct Income', 'Indirect Income')
");
$pm_stmt->bind_param("iii", $uid, $prev_month, $prev_year); $pm_stmt->execute();
$prev_income = (float)$pm_stmt->get_result()->fetch_row()[0]; $pm_stmt->close();

$pm_stmt = $conn->prepare("
    SELECT COALESCE(SUM(amount),0) FROM expenses e 
    JOIN categories c ON e.category_id=c.category_id
    WHERE e.user_id=? AND MONTH(e.expense_date)=? AND YEAR(e.expense_date)=? AND c.accounting_group IN ('Direct Expense', 'Indirect Expense')
");
$pm_stmt->bind_param("iii", $uid, $prev_month, $prev_year); $pm_stmt->execute();
$prev_expense = (float)$pm_stmt->get_result()->fetch_row()[0]; $pm_stmt->close();

$income_growth  = $prev_income  > 0 ? round(($total_income  - $prev_income)  / $prev_income  * 100, 1) : 0;
$expense_growth = $prev_expense > 0 ? round(($total_expense - $prev_expense) / $prev_expense * 100, 1) : 0;
$prev_savings   = $prev_income - $prev_expense;
$curr_savings   = $balance;
$savings_growth = $prev_savings > 0 ? round(($curr_savings - $prev_savings) / abs($prev_savings) * 100, 1) : 0;

// Financial Health Score (0-100)
$health_score = 50; // base
if ($savings_pct >= 20) $health_score += 20; elseif ($savings_pct >= 10) $health_score += 10;
if ($budget_util <= 80 && $total_budget > 0) $health_score += 10;
if ($expense_ratio <= 70) $health_score += 10; elseif ($expense_ratio > 100) $health_score -= 20;
if ($income_growth > 0) $health_score += 5;
if ($expense_growth < 0) $health_score += 5;
$health_score = max(0, min(100, $health_score));

// Top expense category
$top_cat_stmt = $conn->prepare("
    SELECT c.category_name, COALESCE(SUM(e.amount),0) AS total
    FROM expenses e JOIN categories c ON e.category_id=c.category_id
    WHERE e.user_id=? AND MONTH(e.expense_date)=? AND YEAR(e.expense_date)=?
    GROUP BY c.category_id ORDER BY total DESC LIMIT 1");
$top_cat_stmt->bind_param("iii", $uid, $month, $year); $top_cat_stmt->execute();
$top_cat = $top_cat_stmt->get_result()->fetch_assoc() ?? ['category_name'=>'N/A','total'=>0]; $top_cat_stmt->close();

// GST Overview (YTD)
$gst_stmt = $conn->prepare("
    SELECT 
        COALESCE(SUM(cgst_amount),0), 
        COALESCE(SUM(sgst_amount),0), 
        COALESCE(SUM(utgst_amount),0), 
        COALESCE(SUM(igst_amount),0), 
        COALESCE(SUM(tax_amount),0) 
    FROM invoices 
    WHERE user_id=? AND YEAR(invoice_date)=? AND status != 'cancelled'
");
$gst_stmt->bind_param("ii", $uid, $year); $gst_stmt->execute();
[$ytd_cgst, $ytd_sgst, $ytd_utgst, $ytd_igst, $ytd_total_gst] = $gst_stmt->get_result()->fetch_row(); $gst_stmt->close();

// --- AI Finance Insights (Rule-Based) ---
$insights = [];
if ($expense_growth > 15) {
    $insights[] = ['type'=>'warning', 'icon'=>'fa-triangle-exclamation', 'msg'=>"Your expenses increased by <strong>{$expense_growth}%</strong> compared to last month. Consider reviewing your spending."];
}
if ($income_growth > 0) {
    $insights[] = ['type'=>'success', 'icon'=>'fa-chart-line', 'msg'=>"Great! Your income grew by <strong>{$income_growth}%</strong> this month compared to last month."];
}
if ($savings_growth > 10) {
    $insights[] = ['type'=>'success', 'icon'=>'fa-piggy-bank', 'msg'=>"Excellent! Your savings improved by <strong>{$savings_growth}%</strong> compared to last month."];
}
if ($budget_util >= 100 && $total_budget > 0) {
    $insights[] = ['type'=>'danger', 'icon'=>'fa-exclamation-circle', 'msg'=>"<strong>Budget Exceeded!</strong> You have spent {$budget_util}% of your monthly budget. Control spending immediately."];
} elseif ($budget_util >= 80 && $total_budget > 0) {
    $insights[] = ['type'=>'warning', 'icon'=>'fa-bullseye', 'msg'=>"Budget utilization is at <strong>{$budget_util}%</strong>. You are approaching your limit."];
}
if ($top_cat['total'] > 0) {
    $insights[] = ['type'=>'info', 'icon'=>'fa-receipt', 'msg'=>"<strong>{$top_cat['category_name']}</strong> is your highest expense this month at " . format_currency($top_cat['total']) . "."];
}
if ($savings_pct < 10 && $total_income > 0) {
    $insights[] = ['type'=>'warning', 'icon'=>'fa-piggy-bank', 'msg'=>"Your savings rate is only <strong>{$savings_pct}%</strong>. Financial experts recommend saving at least 20% of income."];
}
if ($expense_ratio > 90) {
    $insights[] = ['type'=>'danger', 'icon'=>'fa-chart-pie', 'msg'=>"Expense ratio is <strong>{$expense_ratio}%</strong>. Your expenses are consuming almost all your income!"];
}
if (empty($insights)) {
    $insights[] = ['type'=>'success', 'icon'=>'fa-circle-check', 'msg'=>"Your finances look healthy this month! Keep up the good work."];
}

$active_page = 'dashboard';
$page_title = 'Dashboard';
$page_subtitle = 'Welcome back, ' . ($_SESSION['full_name'] ?? '') . '!';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - <?= e(SITE_NAME) ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/style-dashboard.css">`r`n    <link rel="stylesheet" href="../assets/css/dark-mode.css">
</head>
<body>
<div class="fp-layout">
    <?php include '../includes/sidebar.php'; ?>
    <div class="fp-main">
        <?php include '../includes/header.php'; ?>
        <div class="fp-content">
            <?php include '../includes/alerts.php'; ?>

            <!-- Summary Cards -->
            <div class="cards-grid">
                <div class="summary-card">
                    <div class="card-icon income"><i class="fa-solid fa-arrow-trend-up"></i></div>
                    <div class="card-info">
                        <div class="card-label">Total Income</div>
                        <div class="card-value income"><?= format_currency($total_income) ?></div>
                        <div class="card-sub"><?= date('F Y') ?></div>
                    </div>
                </div>
                <div class="summary-card">
                    <div class="card-icon expense"><i class="fa-solid fa-arrow-trend-down"></i></div>
                    <div class="card-info">
                        <div class="card-label">Total Expenses</div>
                        <div class="card-value expense"><?= format_currency($total_expense) ?></div>
                        <div class="card-sub"><?= date('F Y') ?></div>
                    </div>
                </div>
                <div class="summary-card">
                    <div class="card-icon balance"><i class="fa-solid fa-scale-balanced"></i></div>
                    <div class="card-info">
                        <div class="card-label">Net Balance</div>
                        <div class="card-value balance"><?= format_currency($balance) ?></div>
                        <div class="card-sub"><?= $balance >= 0 ? 'Surplus' : 'Deficit' ?></div>
                    </div>
                </div>
                <div class="summary-card">
                    <div class="card-icon savings"><i class="fa-solid fa-piggy-bank"></i></div>
                    <div class="card-info">
                        <div class="card-label">Savings Rate</div>
                        <div class="card-value savings"><?= $savings_pct ?>%</div>
                        <div class="card-sub">of income saved</div>
                    </div>
                </div>
            </div>

            <!-- Accounting KPI Row -->
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-bottom:24px;">
                <div class="summary-card" style="gap:10px;">
                    <div class="card-icon balance"><i class="fa-solid fa-arrow-trend-up"></i></div>
                    <div class="card-info">
                        <div class="card-label">Net Profit (YTD)</div>
                        <div class="card-value" style="font-size:1rem;color:<?= $net_profit>=0?'var(--fp-accent)':'var(--fp-danger)' ?>;"><?= format_currency($net_profit) ?></div>
                    </div>
                </div>
                <div class="summary-card" style="gap:10px;">
                    <div class="card-icon expense"><i class="fa-solid fa-chart-pie"></i></div>
                    <div class="card-info">
                        <div class="card-label">Expense Ratio</div>
                        <div class="card-value" style="font-size:1rem;color:<?= $expense_ratio>90?'var(--fp-danger)':($expense_ratio>70?'var(--fp-warning)':'var(--fp-accent)') ?>;"><?= $expense_ratio ?>%</div>
                    </div>
                </div>
                <div class="summary-card" style="gap:10px;">
                    <div class="card-icon balance"><i class="fa-solid fa-bullseye"></i></div>
                    <div class="card-info">
                        <div class="card-label">Budget Usage</div>
                        <div class="card-value" style="font-size:1rem;color:<?= $budget_util>=100?'var(--fp-danger)':($budget_util>=80?'var(--fp-warning)':'var(--fp-accent)') ?>;"><?= $total_budget>0?$budget_util.'%':'N/A' ?></div>
                    </div>
                </div>
                <div class="summary-card" style="gap:10px;">
                    <div class="card-icon income"><i class="fa-solid fa-star"></i></div>
                    <div class="card-info">
                        <div class="card-label">Goal Progress</div>
                        <div class="card-value" style="font-size:1rem;color:var(--fp-primary);"><?= $goal_count>0 ? $goal_pct.'%' : 'No Goals' ?></div>
                    </div>
                </div>
                <div class="summary-card" style="gap:10px;">
                    <div class="card-icon <?= $health_score>=70?'income':($health_score>=50?'balance':'expense') ?>">
                        <i class="fa-solid fa-heart-pulse"></i>
                    </div>
                    <div class="card-info">
                        <div class="card-label">Financial Health</div>
                        <div class="card-value" style="font-size:1rem;color:<?= $health_score>=70?'var(--fp-accent)':($health_score>=50?'var(--fp-warning)':'var(--fp-danger)') ?>;"><?= $health_score ?>/100</div>
                    </div>
                </div>
                <div class="summary-card" style="gap:10px;">
                    <div class="card-icon income"><i class="fa-solid fa-receipt"></i></div>
                    <div class="card-info">
                        <div class="card-label">Top Expense</div>
                        <div class="card-value" style="font-size:.88rem;color:var(--fp-danger);"><?= e($top_cat['category_name']) ?></div>
                        <div style="font-size:.72rem;color:var(--fp-text-muted);"><?= format_currency($top_cat['total']) ?></div>
                    </div>
                </div>
            </div>

            <!-- GST KPI Row -->
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-bottom:24px;">
                <div class="summary-card" style="gap:10px;">
                    <div class="card-icon balance" style="background:rgba(52,152,219,0.1); color:#3498db;"><i class="fa-solid fa-building-columns"></i></div>
                    <div class="card-info">
                        <div class="card-label">CGST (YTD)</div>
                        <div class="card-value" style="font-size:1rem;"><?= format_currency($ytd_cgst) ?></div>
                    </div>
                </div>
                <div class="summary-card" style="gap:10px;">
                    <div class="card-icon balance" style="background:rgba(46,204,113,0.1); color:#2ecc71;"><i class="fa-solid fa-map"></i></div>
                    <div class="card-info">
                        <div class="card-label">SGST (YTD)</div>
                        <div class="card-value" style="font-size:1rem;"><?= format_currency($ytd_sgst) ?></div>
                    </div>
                </div>
                <div class="summary-card" style="gap:10px;">
                    <div class="card-icon balance" style="background:rgba(241,196,15,0.1); color:#f1c40f;"><i class="fa-solid fa-city"></i></div>
                    <div class="card-info">
                        <div class="card-label">UTGST (YTD)</div>
                        <div class="card-value" style="font-size:1rem;"><?= format_currency($ytd_utgst) ?></div>
                    </div>
                </div>
                <div class="summary-card" style="gap:10px;">
                    <div class="card-icon balance" style="background:rgba(155,89,182,0.1); color:#9b59b6;"><i class="fa-solid fa-earth-asia"></i></div>
                    <div class="card-info">
                        <div class="card-label">IGST (YTD)</div>
                        <div class="card-value" style="font-size:1rem;"><?= format_currency($ytd_igst) ?></div>
                    </div>
                </div>
                <div class="summary-card" style="gap:10px;">
                    <div class="card-icon balance"><i class="fa-solid fa-receipt"></i></div>
                    <div class="card-info">
                        <div class="card-label">Total GST (YTD)</div>
                        <div class="card-value" style="font-size:1rem;color:var(--fp-accent);"><?= format_currency($ytd_total_gst) ?></div>
                    </div>
                </div>
            </div>

            <!-- AI Finance Insights -->
            <div class="table-card" style="margin-bottom:24px;">
                <div style="display:flex;align-items:center;gap:10px;margin-bottom:16px;">
                    <div style="width:36px;height:36px;background:linear-gradient(135deg,#7c3aed,#2457d9);border-radius:10px;display:flex;align-items:center;justify-content:center;">
                        <i class="fa-solid fa-brain" style="color:#fff;font-size:.9rem;"></i>
                    </div>
                    <div>
                        <h3 style="margin:0;font-size:.95rem;font-weight:700;color:var(--fp-text-dark);">AI Finance Insights</h3>
                        <p style="margin:0;font-size:.75rem;color:var(--fp-text-muted);">Rule-based analysis of your financial patterns</p>
                    </div>
                </div>
                <div style="display:flex;flex-direction:column;gap:10px;">
                <?php foreach ($insights as $ins): ?>
                <div class="fp-alert fp-alert-<?= e($ins['type']) ?>" style="margin:0;display:flex;align-items:flex-start;gap:10px;">
                    <i class="fa-solid <?= e($ins['icon']) ?>" style="margin-top:2px;flex-shrink:0;"></i>
                    <span><?= $ins['msg'] ?></span>
                </div>
                <?php endforeach; ?>
                </div>
            </div>

            <!-- Charts -->
            <div class="charts-grid">
                <div class="chart-card">
                    <div class="chart-header">
                        <div>
                            <div class="chart-title">Income vs Expenses</div>
                            <div class="chart-subtitle"><?= date('F Y') ?></div>
                        </div>
                    </div>
                    <div class="chart-container" style="height:240px; display:flex; justify-content:center;">
                        <canvas id="donutChart"></canvas>
                    </div>
                </div>
                <div class="chart-card">
                    <div class="chart-header">
                        <div>
                            <div class="chart-title">Monthly Trend</div>
                            <div class="chart-subtitle">Last 6 months</div>
                        </div>
                    </div>
                    <div class="chart-container" style="height:240px;">
                        <canvas id="trendChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Recent Transactions + Category Breakdown -->
            <div style="display:grid; grid-template-columns: 1fr 340px; gap:20px; align-items:start;">

                <!-- Recent Transactions -->
                <div class="table-card">
                    <div class="table-card-header">
                        <div>
                            <div class="tc-title">Recent Transactions</div>
                            <div class="tc-sub">Latest income & expenses</div>
                        </div>
                        <div style="display:flex; gap:8px;">
                            <a href="income.php" class="btn-fp btn-fp-outline btn-fp-sm">Income</a>
                            <a href="expenses.php" class="btn-fp btn-fp-outline btn-fp-sm">Expenses</a>
                        </div>
                    </div>
                    <?php if (empty($recent)): ?>
                        <div class="empty-state">
                            <i class="fa-solid fa-inbox"></i>
                            <h3>No transactions yet</h3>
                            <p>Start by adding your income or expenses.</p>
                            <a href="income.php" class="btn-fp btn-fp-primary btn-fp-sm">Add Income</a>
                        </div>
                    <?php else: ?>
                    <table class="fp-table">
                        <thead>
                            <tr>
                                <th>Category</th>
                                <th>Description</th>
                                <th>Date</th>
                                <th>Amount</th>
                                <th>Type</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recent as $tx): ?>
                            <tr>
                                <td>
                                    <span style="display:flex; align-items:center; gap:8px;">
                                        <i class="<?= e($tx['icon_class']) ?>" style="color:var(--fp-primary)"></i>
                                        <?= e($tx['category_name']) ?>
                                    </span>
                                </td>
                                <td style="color:var(--fp-text-muted); font-size:0.82rem;"><?= e($tx['description'] ?: '—') ?></td>
                                <td style="font-size:0.82rem; color:var(--fp-text-muted);"><?= format_date($tx['txn_date']) ?></td>
                                <td style="font-weight:700; color:<?= $tx['type']==='income' ? 'var(--fp-accent)' : 'var(--fp-danger)' ?>">
                                    <?= $tx['type']==='income' ? '+' : '-' ?><?= format_currency($tx['amount']) ?>
                                </td>
                                <td><span class="badge-fp badge-<?= $tx['type'] ?>"><?= ucfirst($tx['type']) ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>

                <!-- Top Expense Categories -->
                <div class="chart-card" style="height:fit-content;">
                    <div class="chart-header">
                        <div>
                            <div class="chart-title">Top Expenses</div>
                            <div class="chart-subtitle">By category this month</div>
                        </div>
                    </div>
                    <?php if (empty($cat_data)): ?>
                        <div class="empty-state" style="padding:30px 10px;">
                            <i class="fa-solid fa-chart-pie"></i>
                            <p>No expense data yet</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($cat_data as $cat):
                            $pct = $total_expense > 0 ? ($cat['total'] / $total_expense * 100) : 0;
                        ?>
                        <div style="margin-bottom:14px;">
                            <div style="display:flex; justify-content:space-between; margin-bottom:5px; font-size:0.82rem;">
                                <span style="font-weight:600; display:flex; align-items:center; gap:6px;">
                                    <i class="<?= e($cat['icon_class']) ?>" style="color:var(--fp-danger)"></i>
                                    <?= e($cat['category_name']) ?>
                                </span>
                                <span style="color:var(--fp-text-muted);"><?= format_currency($cat['total']) ?></span>
                            </div>
                            <div class="fp-progress">
                                <div class="fp-progress-bar <?= $pct>80?'danger':($pct>50?'warning':'') ?>" style="width:<?= $pct ?>%"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        </div><!-- /.fp-content -->
    </div><!-- /.fp-main -->
</div><!-- /.fp-layout -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.2/dist/chart.umd.min.js"></script>
<script>
Chart.defaults.font.family = "'Inter', system-ui, sans-serif";

// Donut Chart
const donutCtx = document.getElementById('donutChart').getContext('2d');
new Chart(donutCtx, {
    type: 'doughnut',
    data: {
        labels: ['Income', 'Expenses'],
        datasets: [{
            data: [<?= $total_income ?>, <?= $total_expense ?>],
            backgroundColor: ['#17b978', '#e5484d'],
            borderWidth: 0,
            hoverOffset: 6
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '70%',
        plugins: {
            legend: { position: 'bottom', labels: { padding: 16, usePointStyle: true, pointStyle: 'circle' } },
            tooltip: { callbacks: { label: ctx => ' Rs. ' + ctx.parsed.toLocaleString('en-IN', {minimumFractionDigits:2}) } }
        }
    }
});

// Trend Chart
const trendCtx = document.getElementById('trendChart').getContext('2d');
new Chart(trendCtx, {
    type: 'bar',
    data: {
        labels: <?= json_encode($trend_labels) ?>,
        datasets: [
            {
                label: 'Income',
                data: <?= json_encode($trend_income) ?>,
                backgroundColor: 'rgba(23,185,120,0.85)',
                borderRadius: 6, borderSkipped: false
            },
            {
                label: 'Expenses',
                data: <?= json_encode($trend_expense) ?>,
                backgroundColor: 'rgba(229,72,77,0.85)',
                borderRadius: 6, borderSkipped: false
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        scales: {
            x: { grid: { display: false }, ticks: { font: { size: 11 } } },
            y: { grid: { color: '#f0f4fc' }, ticks: { font: { size: 11 }, callback: v => 'Rs.' + v.toLocaleString('en-IN') } }
        },
        plugins: {
            legend: { position: 'top', labels: { usePointStyle: true, pointStyle: 'circle', padding: 16 } },
            tooltip: { callbacks: { label: ctx => ' Rs. ' + ctx.parsed.y.toLocaleString('en-IN', {minimumFractionDigits:2}) } }
        }
    }
});
</script>
<script src="../assets/js/app.js"></script>`r`n</body>
</html>
