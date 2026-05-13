<?php
require_once __DIR__ . '/includes/admin_guard.php';
require_once __DIR__ . '/../config/database.php';

$message = '';
$messageType = '';

// Handle add/update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    $id = intval($_POST['id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $type = $_POST['penalty_type'] ?? 'percentage';
    $value = floatval($_POST['penalty_value'] ?? 0);
    $grace = intval($_POST['grace_period_days'] ?? 7);
    $maxPenalty = floatval($_POST['max_penalty'] ?? 0) ?: null;
    $frequency = $_POST['frequency'] ?? 'weekly';

    if (empty($name) || $value <= 0) {
        $message = 'Name and penalty value are required.';
        $messageType = 'error';
    } else {
        if ($id) {
            $pdo->prepare("UPDATE penalty_rules SET name=?, penalty_type=?, penalty_value=?, grace_period_days=?, max_penalty=?, frequency=? WHERE id=?")
                ->execute([$name, $type, $value, $grace, $maxPenalty, $frequency, $id]);
        } else {
            $pdo->prepare("INSERT INTO penalty_rules (name, penalty_type, penalty_value, grace_period_days, max_penalty, frequency) VALUES (?,?,?,?,?,?)")
                ->execute([$name, $type, $value, $grace, $maxPenalty, $frequency]);
        }
        $message = 'Penalty rule saved.';
        $messageType = 'success';
    }
}

// Handle toggle
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle') {
    $pdo->prepare("UPDATE penalty_rules SET is_active = NOT is_active WHERE id = ?")->execute([intval($_POST['id'])]);
    $message = 'Rule status updated.';
    $messageType = 'success';
}

// Handle apply penalties
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'apply') {
    $rule = $pdo->query("SELECT * FROM penalty_rules WHERE is_active = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
    if ($rule) {
        $overdueVendors = $pdo->query("
            SELECT v.id, v.monthly_rent, v.next_due_date
            FROM vendors v
            WHERE v.status = 'overdue' AND v.next_due_date < CURDATE()
        ")->fetchAll(PDO::FETCH_ASSOC);

        $applied = 0;
        foreach ($overdueVendors as $vendor) {
            $daysLate = (int)((time() - strtotime($vendor['next_due_date'])) / 86400);
            $daysLate = max(0, $daysLate - $rule['grace_period_days']);

            if ($daysLate <= 0) continue;

            // Calculate penalty
            if ($rule['penalty_type'] === 'percentage') {
                $multiplier = 1;
                if ($rule['frequency'] === 'daily') $multiplier = $daysLate;
                elseif ($rule['frequency'] === 'weekly') $multiplier = ceil($daysLate / 7);
                elseif ($rule['frequency'] === 'monthly') $multiplier = ceil($daysLate / 30);

                $penalty = ($rule['penalty_value'] / 100) * $vendor['monthly_rent'] * $multiplier;
            } else {
                $penalty = $rule['penalty_value'];
            }

            if ($rule['max_penalty'] && $penalty > $rule['max_penalty']) {
                $penalty = $rule['max_penalty'];
            }

            // Update vendor balance
            $pdo->prepare("UPDATE vendors SET balance = balance + ? WHERE id = ? AND balance < (monthly_rent + ?)")
                ->execute([$penalty, $vendor['id'], $rule['max_penalty'] ?? 99999]);
            $applied++;
        }
        $message = "Penalties applied to $applied overdue vendors.";
        $messageType = 'success';
    } else {
        $message = 'No active penalty rule found.';
        $messageType = 'error';
    }
}

$rules = $pdo->query("SELECT * FROM penalty_rules ORDER BY is_active DESC, created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

// Preview: show overdue vendors and calculated penalties
$activeRule = $pdo->query("SELECT * FROM penalty_rules WHERE is_active = 1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$preview = [];
if ($activeRule) {
    $overdueVendors = $pdo->query("
        SELECT v.id, v.stall_number, v.monthly_rent, v.balance, v.next_due_date,
               CONCAT(u.first_name,' ',u.last_name) AS vendor_name
        FROM vendors v
        JOIN users u ON v.user_id = u.id
        WHERE v.status = 'overdue' AND v.next_due_date < CURDATE()
        ORDER BY v.next_due_date ASC LIMIT 20
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($overdueVendors as $v) {
        $daysLate = (int)((time() - strtotime($v['next_due_date'])) / 86400);
        $effectiveDays = max(0, $daysLate - $activeRule['grace_period_days']);

        if ($activeRule['penalty_type'] === 'percentage') {
            $multiplier = 1;
            if ($activeRule['frequency'] === 'daily') $multiplier = $effectiveDays;
            elseif ($activeRule['frequency'] === 'weekly') $multiplier = ceil(max(1, $effectiveDays) / 7);
            elseif ($activeRule['frequency'] === 'monthly') $multiplier = ceil(max(1, $effectiveDays) / 30);
            $penalty = ($activeRule['penalty_value'] / 100) * $v['monthly_rent'] * $multiplier;
        } else {
            $penalty = $activeRule['penalty_value'];
        }
        if ($activeRule['max_penalty'] && $penalty > $activeRule['max_penalty']) {
            $penalty = $activeRule['max_penalty'];
        }

        $v['days_late'] = $daysLate;
        $v['calculated_penalty'] = $penalty;
        $preview[] = $v;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Penalty Settings | RPMS</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&family=Fraunces:opsz,wght@9..144,700&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--green:#0e9e52;--green-dark:#077a3c;--green-light:#d4f5e3;--ink:#0d1f14;--ink-2:#3a5042;--ink-3:#6b8878;--cream:#f0f4f1;--white:#fff;--border:rgba(14,158,82,.12);--radius:14px}
body{font-family:'DM Sans',sans-serif;background:var(--cream);color:var(--ink)}
.card{background:var(--white);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden}
.card-header{padding:18px 22px 14px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #edf2ee}
.card-title{font-size:.95rem;font-weight:700}
.card-body{padding:22px}
.page-header h1{font-family:'Fraunces',serif;font-size:1.7rem;font-weight:700}
.page-header .sub{font-size:.88rem;color:var(--ink-3);margin-top:4px}

.form-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px}
.form-group{display:flex;flex-direction:column;gap:6px}
.form-group label{font-size:.82rem;font-weight:600;color:var(--ink-2)}
.form-group input,.form-group select{padding:9px 12px;border:1px solid var(--border);border-radius:8px;font-family:inherit;font-size:.85rem}

.btn{display:inline-flex;align-items:center;gap:6px;padding:10px 20px;border-radius:8px;font-family:inherit;font-size:.85rem;font-weight:600;cursor:pointer;border:none;transition:.2s}
.btn-primary{background:var(--green);color:#fff}.btn-primary:hover{background:var(--green-dark)}
.btn-warning{background:#fef3c7;color:#92400e}.btn-warning:hover{background:#fde68a}
.btn-outline{background:var(--white);border:1px solid var(--border);color:var(--ink-2)}
.btn-sm{padding:6px 12px;font-size:.78rem}

.alert{padding:14px 18px;border-radius:10px;font-size:.88rem;margin-bottom:16px}
.alert-success{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}
.alert-error{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}

.data-table{width:100%;border-collapse:collapse}
.data-table th{font-size:.72rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-3);padding:10px 16px;text-align:left;background:var(--cream);border-bottom:1px solid #edf2ee}
.data-table td{padding:11px 16px;font-size:.875rem;color:var(--ink-2);border-bottom:1px solid #f0f4f1}
.data-table tr:hover td{background:#f7faf8}

.badge{display:inline-block;padding:3px 10px;border-radius:50px;font-size:.72rem;font-weight:700}
.badge-active{background:var(--green-light);color:var(--green-dark)}
.badge-inactive{background:#fee2e2;color:#dc2626}

.rule-list{display:flex;flex-direction:column;gap:10px;margin-bottom:16px}
.rule-card{border:1px solid var(--border);border-radius:10px;padding:14px;display:flex;justify-content:space-between;align-items:center}
.rule-card.inactive{opacity:.5}
.rule-info h4{font-size:.9rem;font-weight:700;color:var(--ink)}
.rule-info p{font-size:.78rem;color:var(--ink-3);margin-top:4px}
</style>
</head>
<body>
<?php include 'navbar.php'; ?>

<main class="rpms-main">
<div style="display:flex;flex-direction:column;gap:24px">

    <div class="page-header">
        <div>
            <h1>Penalty Auto-Calculation</h1>
            <p class="sub">Configure automatic late fee rules and apply penalties to overdue vendors.</p>
        </div>
        <form method="POST" style="display:inline" onsubmit="return confirm('Apply penalties to all overdue vendors?')">
            <input type="hidden" name="action" value="apply">
            <button type="submit" class="btn btn-warning">Apply Penalties Now</button>
        </form>
    </div>

    <?php if ($message): ?>
    <div class="alert alert-<?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header"><span class="card-title">Add / Edit Penalty Rule</span></div>
        <div class="card-body">
            <form method="POST">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" value="">
                <div class="form-grid">
                    <div class="form-group"><label>Rule Name</label><input type="text" name="name" placeholder="e.g. Default Late Fee" required></div>
                    <div class="form-group"><label>Type</label><select name="penalty_type"><option value="percentage">Percentage of Rent</option><option value="fixed">Fixed Amount</option></select></div>
                    <div class="form-group"><label>Value (% or &#8369;)</label><input type="number" name="penalty_value" step="0.01" min="0" required></div>
                    <div class="form-group"><label>Grace Period (days)</label><input type="number" name="grace_period_days" value="7" min="0"></div>
                    <div class="form-group"><label>Max Penalty (&#8369;)</label><input type="number" name="max_penalty" step="0.01" min="0" placeholder="No limit"></div>
                    <div class="form-group"><label>Frequency</label><select name="frequency"><option value="daily">Daily</option><option value="weekly" selected>Weekly</option><option value="monthly">Monthly</option></select></div>
                </div>
                <button type="submit" class="btn btn-primary" style="margin-top:14px">Save Rule</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Existing Rules</span></div>
        <div class="card-body">
            <div class="rule-list">
            <?php foreach ($rules as $r): ?>
            <div class="rule-card <?= $r['is_active'] ? '' : 'inactive' ?>">
                <div class="rule-info">
                    <h4><?= htmlspecialchars($r['name']) ?> <span class="badge <?= $r['is_active'] ? 'badge-active' : 'badge-inactive' ?>"><?= $r['is_active'] ? 'Active' : 'Inactive' ?></span></h4>
                    <p>
                        <?= $r['penalty_type'] === 'percentage' ? $r['penalty_value'] . '% of rent' : '&#8369;' . number_format($r['penalty_value'], 2) . ' flat' ?>
                        &middot; <?= ucfirst($r['frequency']) ?>
                        &middot; <?= $r['grace_period_days'] ?> day grace
                        <?= $r['max_penalty'] ? '&middot; Max &#8369;' . number_format($r['max_penalty'], 2) : '' ?>
                    </p>
                </div>
                <form method="POST"><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $r['id'] ?>">
                    <button type="submit" class="btn btn-outline btn-sm"><?= $r['is_active'] ? 'Disable' : 'Enable' ?></button>
                </form>
            </div>
            <?php endforeach; ?>
            <?php if (empty($rules)): ?><p style="text-align:center;color:var(--ink-3)">No rules configured.</p><?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (!empty($preview)): ?>
    <div class="card">
        <div class="card-header"><span class="card-title">Penalty Preview (<?= count($preview) ?> overdue vendors)</span></div>
        <table class="data-table">
            <thead><tr><th>Stall</th><th>Vendor</th><th>Rent</th><th>Days Late</th><th>Calculated Penalty</th><th>Current Balance</th></tr></thead>
            <tbody>
            <?php foreach ($preview as $p): ?>
            <tr>
                <td><?= htmlspecialchars($p['stall_number']) ?></td>
                <td><?= htmlspecialchars($p['vendor_name']) ?></td>
                <td>&#8369;<?= number_format($p['monthly_rent'], 2) ?></td>
                <td style="color:#dc2626;font-weight:600"><?= $p['days_late'] ?> days</td>
                <td style="color:#dc2626;font-weight:700">&#8369;<?= number_format($p['calculated_penalty'], 2) ?></td>
                <td>&#8369;<?= number_format($p['balance'], 2) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

</div>
</main>
</body>
</html>
