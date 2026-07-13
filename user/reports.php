<?php
/**
 * FinancePro - Financial Reports (Module 6)
 */
require_once '../config.php';
require_once '../includes/functions.php';
require_login();
$uid = $_SESSION['user_id'];

$report_type = $_GET['type'] ?? 'monthly';
$sel_year    = (int)($_GET['year'] ?? date('Y'));
$sel_month   = (int)($_GET['month'] ?? date('n'));

$month_names = ['','January','February','March','April','May','June','July','August','September','October','November','December'];

if ($report_type === 'monthly') {
    $period_label = $month_names[$sel_month] . ' ' . $sel_year;

    $inc = $conn->prepare("SELECT COALESCE(SUM(amount),0) FROM income WHERE user_id=? AND MONTH(income_date)=? AND YEAR(income_date)=?");
    $inc->bind_param('iii',$uid,$sel_month,$sel_year); $inc->execute();
    $total_income = (float)$inc->get_result()->fetch_row()[0]; $inc->close();

    $exp = $conn->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id=? AND MONTH(expense_date)=? AND YEAR(expense_date)=?");
    $exp->bind_param('iii',$uid,$sel_month,$sel_year); $exp->execute();
    $total_expense = (float)$exp->get_result()->fetch_row()[0]; $exp->close();

    // Income by category
    $ic = $conn->prepare("SELECT c.category_name, c.icon_class, SUM(i.amount) as total FROM income i JOIN categories c ON i.category_id=c.category_id WHERE i.user_id=? AND MONTH(i.income_date)=? AND YEAR(i.income_date)=? GROUP BY c.category_id ORDER BY total DESC");
    $ic->bind_param('iii',$uid,$sel_month,$sel_year); $ic->execute();
    $income_by_cat = $ic->get_result()->fetch_all(MYSQLI_ASSOC); $ic->close();

    // Expense by category
    $ec = $conn->prepare("SELECT c.category_name, c.icon_class, SUM(e.amount) as total FROM expenses e JOIN categories c ON e.category_id=c.category_id WHERE e.user_id=? AND MONTH(e.expense_date)=? AND YEAR(e.expense_date)=? GROUP BY c.category_id ORDER BY total DESC");
    $ec->bind_param('iii',$uid,$sel_month,$sel_year); $ec->execute();
    $expense_by_cat = $ec->get_result()->fetch_all(MYSQLI_ASSOC); $ec->close();

} else { // yearly
    $period_label = 'Year ' . $sel_year;

    $inc = $conn->prepare("SELECT COALESCE(SUM(amount),0) FROM income WHERE user_id=? AND YEAR(income_date)=?");
    $inc->bind_param('ii',$uid,$sel_year); $inc->execute();
    $total_income = (float)$inc->get_result()->fetch_row()[0]; $inc->close();

    $exp = $conn->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE user_id=? AND YEAR(expense_date)=?");
    $exp->bind_param('ii',$uid,$sel_year); $exp->execute();
    $total_expense = (float)$exp->get_result()->fetch_row()[0]; $exp->close();

    $ic = $conn->prepare("SELECT c.category_name, c.icon_class, SUM(i.amount) as total FROM income i JOIN categories c ON i.category_id=c.category_id WHERE i.user_id=? AND YEAR(i.income_date)=? GROUP BY c.category_id ORDER BY total DESC");
    $ic->bind_param('ii',$uid,$sel_year); $ic->execute();
    $income_by_cat = $ic->get_result()->fetch_all(MYSQLI_ASSOC); $ic->close();

    $ec = $conn->prepare("SELECT c.category_name, c.icon_class, SUM(e.amount) as total FROM expenses e JOIN categories c ON e.category_id=c.category_id WHERE e.user_id=? AND YEAR(e.expense_date)=? GROUP BY c.category_id ORDER BY total DESC");
    $ec->bind_param('ii',$uid,$sel_year); $ec->execute();
    $expense_by_cat = $ec->get_result()->fetch_all(MYSQLI_ASSOC); $ec->close();
}

$net_savings = $total_income - $total_expense;
$savings_pct = $total_income > 0 ? round($net_savings / $total_income * 100, 1) : 0;

$active_page = 'reports'; $page_title = 'Financial Reports'; $page_subtitle = 'Analyse your financial performance';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0">
    <title>Reports - <?=e(SITE_NAME)?></title>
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

            <!-- Filters -->
            <form method="GET" style="display:flex; gap:10px; align-items:center; flex-wrap:wrap; margin-bottom:24px;">
                <select name="type" class="fp-select" style="width:150px;" onchange="this.form.submit()">
                    <option value="monthly" <?=$report_type==='monthly'?'selected':''?>>Monthly</option>
                    <option value="yearly"  <?=$report_type==='yearly'?'selected':''?>>Yearly</option>
                </select>
                <?php if($report_type==='monthly'): ?>
                <select name="month" class="fp-select" style="width:150px;">
                    <?php for($m=1;$m<=12;$m++): ?><option value="<?=$m?>" <?=$sel_month===$m?'selected':''?>><?=$month_names[$m]?></option><?php endfor; ?>
                </select>
                <?php endif; ?>
                <select name="year" class="fp-select" style="width:120px;">
                    <?php for($y=date('Y');$y>=date('Y')-4;$y--): ?><option value="<?=$y?>" <?=$sel_year===$y?'selected':''?>><?=$y?></option><?php endfor; ?>
                </select>
                <button type="submit" class="btn-fp btn-fp-primary btn-fp-sm"><i class="fa-solid fa-magnifying-glass-chart"></i> Generate</button>
                <button type="button" class="btn-fp btn-fp-outline btn-fp-sm no-print" onclick="window.print()"><i class="fa-solid fa-print"></i> Print</button>
                <div style="margin-left:auto; display:flex; gap:10px;">
                    <a href="export.php?type=income" class="btn-fp btn-fp-outline btn-fp-sm no-print"><i class="fa-solid fa-file-csv"></i> Export Income</a>
                    <a href="export.php?type=expenses" class="btn-fp btn-fp-outline btn-fp-sm no-print"><i class="fa-solid fa-file-csv"></i> Export Expenses</a>
                </div>
            </form>

            <!-- Summary -->
            <div class="cards-grid" style="margin-bottom:24px;">
                <div class="summary-card"><div class="card-icon income"><i class="fa-solid fa-arrow-trend-up"></i></div>
                    <div class="card-info"><div class="card-label">Total Income</div><div class="card-value income"><?=format_currency($total_income)?></div><div class="card-sub"><?=$period_label?></div></div></div>
                <div class="summary-card"><div class="card-icon expense"><i class="fa-solid fa-arrow-trend-down"></i></div>
                    <div class="card-info"><div class="card-label">Total Expenses</div><div class="card-value expense"><?=format_currency($total_expense)?></div><div class="card-sub"><?=$period_label?></div></div></div>
                <div class="summary-card"><div class="card-icon balance"><i class="fa-solid fa-piggy-bank"></i></div>
                    <?php $savings_class = $net_savings >= 0 ? 'balance' : 'expense'; ?>
                    <div class="card-info"><div class="card-label">Net Savings</div><div class="card-value <?=$savings_class?>"><?=format_currency($net_savings)?></div><div class="card-sub"><?=$savings_pct?>% savings rate</div></div></div>
            </div>

            <div style="display:grid; grid-template-columns:1fr 1fr; gap:20px;">
                <!-- Income Breakdown -->
                <div class="table-card">
                    <div class="table-card-header"><div><div class="tc-title" style="color:var(--fp-accent)"><i class="fa-solid fa-arrow-trend-up"></i> Income Breakdown</div></div></div>
                    <?php if(empty($income_by_cat)): ?>
                    <div class="empty-state" style="padding:30px;"><i class="fa-solid fa-inbox"></i><p>No income data</p></div>
                    <?php else: ?>
                    <table class="fp-table">
                        <thead><tr><th>Category</th><th>Amount</th><th>%</th></tr></thead>
                        <tbody>
                        <?php foreach($income_by_cat as $row):
                            $pct = $total_income>0?round($row['total']/$total_income*100,1):0; ?>
                        <tr>
                            <td><i class="<?=e($row['icon_class'])?>" style="color:var(--fp-accent);margin-right:6px;"></i><?=e($row['category_name'])?></td>
                            <td style="font-weight:600;color:var(--fp-accent);"><?=format_currency($row['total'])?></td>
                            <td>
                                <div style="display:flex;align-items:center;gap:8px;">
                                    <div class="fp-progress" style="flex:1;"><div class="fp-progress-bar" style="width:<?=$pct?>%"></div></div>
                                    <span style="font-size:0.75rem;color:var(--fp-text-muted);min-width:36px;"><?=$pct?>%</span>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>

                <!-- Expense Breakdown -->
                <div class="table-card">
                    <div class="table-card-header"><div><div class="tc-title" style="color:var(--fp-danger)"><i class="fa-solid fa-receipt"></i> Expense Breakdown</div></div></div>
                    <?php if(empty($expense_by_cat)): ?>
                    <div class="empty-state" style="padding:30px;"><i class="fa-solid fa-inbox"></i><p>No expense data</p></div>
                    <?php else: ?>
                    <table class="fp-table">
                        <thead><tr><th>Category</th><th>Amount</th><th>%</th></tr></thead>
                        <tbody>
                        <?php foreach($expense_by_cat as $row):
                            $pct = $total_expense>0?round($row['total']/$total_expense*100,1):0; ?>
                        <tr>
                            <td><i class="<?=e($row['icon_class'])?>" style="color:var(--fp-danger);margin-right:6px;"></i><?=e($row['category_name'])?></td>
                            <td style="font-weight:600;color:var(--fp-danger);"><?=format_currency($row['total'])?></td>
                            <td>
                                <div style="display:flex;align-items:center;gap:8px;">
                                    <div class="fp-progress" style="flex:1;"><div class="fp-progress-bar danger" style="width:<?=$pct?>%"></div></div>
                                    <span style="font-size:0.75rem;color:var(--fp-text-muted);min-width:36px;"><?=$pct?>%</span>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/app.js"></script>`r`n</body>
</html>
