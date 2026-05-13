<?php
require_once __DIR__ . '/includes/admin_guard.php';
require_once __DIR__ . '/../config/database.php';

// Handle export requests
if (isset($_GET['export'])) {
    $type = $_GET['export'];
    $format = $_GET['format'] ?? 'csv';
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';

    $data = [];
    $headers = [];
    $filename = '';

    switch ($type) {
        case 'payments':
            $sql = "SELECT p.id, v.stall_number, CONCAT(u.first_name,' ',u.last_name) AS vendor_name,
                           p.amount_paid, p.discount, p.penalty, p.payment_date, p.status,
                           CONCAT(c.first_name,' ',c.last_name) AS collector_name
                    FROM payments p
                    JOIN vendors v ON v.id = p.vendor_id
                    JOIN users u ON u.id = v.user_id
                    LEFT JOIN users c ON c.id = p.collector_id
                    WHERE 1=1";
            $params = [];
            if ($dateFrom) { $sql .= " AND p.payment_date >= ?"; $params[] = $dateFrom; }
            if ($dateTo) { $sql .= " AND p.payment_date <= ?"; $params[] = $dateTo; }
            $sql .= " ORDER BY p.payment_date DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $headers = ['ID', 'Stall', 'Vendor', 'Amount', 'Discount', 'Penalty', 'Date', 'Status', 'Collector'];
            $filename = 'payments_export';
            break;

        case 'vendors':
            $data = $pdo->query("
                SELECT v.id, v.stall_number, CONCAT(u.first_name,' ',u.last_name) AS vendor_name,
                       u.email, v.monthly_rent, v.balance, v.status, s.section_name, v.next_due_date
                FROM vendors v
                JOIN users u ON u.id = v.user_id
                LEFT JOIN sections s ON s.id = v.section_id
                ORDER BY v.stall_number
            ")->fetchAll(PDO::FETCH_ASSOC);
            $headers = ['ID', 'Stall', 'Name', 'Email', 'Monthly Rent', 'Balance', 'Status', 'Section', 'Next Due Date'];
            $filename = 'vendors_export';
            break;

        case 'collections':
            $sql = "SELECT CONCAT(u.first_name,' ',u.last_name) AS collector,
                           COUNT(p.id) AS total_payments,
                           SUM(p.amount_paid) AS total_collected,
                           SUM(p.discount) AS total_discount,
                           SUM(p.penalty) AS total_penalty
                    FROM payments p
                    JOIN users u ON u.id = p.collector_id
                    WHERE 1=1";
            $params = [];
            if ($dateFrom) { $sql .= " AND p.payment_date >= ?"; $params[] = $dateFrom; }
            if ($dateTo) { $sql .= " AND p.payment_date <= ?"; $params[] = $dateTo; }
            $sql .= " GROUP BY p.collector_id ORDER BY total_collected DESC";
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $headers = ['Collector', 'Total Payments', 'Total Collected', 'Total Discount', 'Total Penalty'];
            $filename = 'collections_export';
            break;

        case 'overdue':
            $data = $pdo->query("
                SELECT v.stall_number, CONCAT(u.first_name,' ',u.last_name) AS vendor_name,
                       u.email, v.monthly_rent, v.balance, v.next_due_date, s.section_name
                FROM vendors v
                JOIN users u ON u.id = v.user_id
                LEFT JOIN sections s ON s.id = v.section_id
                WHERE v.status = 'overdue'
                ORDER BY v.next_due_date ASC
            ")->fetchAll(PDO::FETCH_ASSOC);
            $headers = ['Stall', 'Vendor', 'Email', 'Monthly Rent', 'Balance', 'Due Date', 'Section'];
            $filename = 'overdue_vendors_export';
            break;
    }

    if ($format === 'csv' && !empty($data)) {
        $filename .= '_' . date('Y-m-d') . '.csv';
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        $output = fopen('php://output', 'w');
        fputcsv($output, $headers);
        foreach ($data as $row) {
            fputcsv($output, array_values($row));
        }
        fclose($output);
        exit;
    }

    if ($format === 'html_pdf' && !empty($data)) {
        // Generate printable HTML page for browser PDF printing
        $filename .= '_' . date('Y-m-d');
        ?>
        <!DOCTYPE html>
        <html><head><meta charset="UTF-8">
        <title><?= $filename ?></title>
        <style>
            body{font-family:Arial,sans-serif;font-size:12px;margin:20px}
            h1{font-size:18px;color:#0e9e52;margin-bottom:4px}
            .meta{color:#666;font-size:11px;margin-bottom:16px}
            table{width:100%;border-collapse:collapse;margin-top:10px}
            th{background:#0e9e52;color:#fff;padding:8px 10px;text-align:left;font-size:11px}
            td{padding:7px 10px;border-bottom:1px solid #eee;font-size:11px}
            tr:nth-child(even) td{background:#f9faf9}
            .footer{margin-top:20px;font-size:10px;color:#999;text-align:center}
            @media print{.no-print{display:none}}
        </style>
        </head><body>
        <div class="no-print" style="margin-bottom:16px">
            <button onclick="window.print()" style="padding:8px 16px;background:#0e9e52;color:#fff;border:none;border-radius:6px;cursor:pointer;font-size:13px">Print / Save as PDF</button>
            <button onclick="window.close()" style="padding:8px 16px;background:#eee;border:none;border-radius:6px;cursor:pointer;font-size:13px;margin-left:8px">Close</button>
        </div>
        <h1>RPMS - <?= ucfirst($type) ?> Report</h1>
        <div class="meta">Generated: <?= date('F d, Y h:i A') ?><?= $dateFrom ? " | From: $dateFrom" : '' ?><?= $dateTo ? " | To: $dateTo" : '' ?></div>
        <table>
            <thead><tr><?php foreach ($headers as $h) echo "<th>$h</th>"; ?></tr></thead>
            <tbody>
            <?php foreach ($data as $row): ?>
                <tr><?php foreach (array_values($row) as $val) echo '<td>' . htmlspecialchars($val) . '</td>'; ?></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="footer">RPMS Report &mdash; <?= date('Y') ?> &mdash; Total Records: <?= count($data) ?></div>
        </body></html>
        <?php exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Export Data | RPMS</title>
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

.export-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:16px}
.export-card{border:1px solid var(--border);border-radius:var(--radius);padding:24px;background:var(--white);transition:.3s}
.export-card:hover{border-color:var(--green);box-shadow:0 4px 20px rgba(14,158,82,.1)}
.export-card .icon{font-size:2rem;margin-bottom:12px}
.export-card h3{font-size:1rem;font-weight:700;color:var(--ink);margin-bottom:6px}
.export-card p{font-size:.82rem;color:var(--ink-3);margin-bottom:16px;line-height:1.5}
.export-card .actions{display:flex;gap:8px;flex-wrap:wrap}

.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;font-family:inherit;font-size:.82rem;font-weight:600;cursor:pointer;border:none;transition:.2s;text-decoration:none}
.btn-csv{background:var(--green-light);color:var(--green-dark)}.btn-csv:hover{background:var(--green);color:#fff}
.btn-pdf{background:#fef3c7;color:#92400e}.btn-pdf:hover{background:#f59e0b;color:#fff}

.date-filters{display:flex;gap:10px;align-items:center;margin-bottom:24px;flex-wrap:wrap}
.date-filters label{font-size:.82rem;font-weight:600;color:var(--ink-2)}
.date-filters input{padding:8px 12px;border:1px solid var(--border);border-radius:8px;font-family:inherit;font-size:.85rem}
</style>
</head>
<body>
<?php include 'navbar.php'; ?>

<main class="rpms-main">
<div style="display:flex;flex-direction:column;gap:24px">

    <div class="page-header">
        <div>
            <h1>Export Data</h1>
            <p class="sub">Export reports, payment history, and vendor lists to CSV or printable PDF.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">Date Range Filter (applies to Payments & Collections)</span></div>
        <div class="card-body">
            <div class="date-filters">
                <label>From:</label>
                <input type="date" id="dateFrom">
                <label>To:</label>
                <input type="date" id="dateTo">
            </div>
        </div>
    </div>

    <div class="export-grid">

        <div class="export-card">
            <div class="icon">💳</div>
            <h3>Payment History</h3>
            <p>Export all payment records including vendor name, amount, date, and collector info.</p>
            <div class="actions">
                <a class="btn btn-csv" onclick="doExport('payments','csv')">CSV Download</a>
                <a class="btn btn-pdf" onclick="doExport('payments','html_pdf')">Print / PDF</a>
            </div>
        </div>

        <div class="export-card">
            <div class="icon">🏪</div>
            <h3>Vendor List</h3>
            <p>Export all registered vendors with stall numbers, contact info, and rental status.</p>
            <div class="actions">
                <a class="btn btn-csv" onclick="doExport('vendors','csv')">CSV Download</a>
                <a class="btn btn-pdf" onclick="doExport('vendors','html_pdf')">Print / PDF</a>
            </div>
        </div>

        <div class="export-card">
            <div class="icon">🪙</div>
            <h3>Collection Summary</h3>
            <p>Export collector performance data with total amounts and payment counts.</p>
            <div class="actions">
                <a class="btn btn-csv" onclick="doExport('collections','csv')">CSV Download</a>
                <a class="btn btn-pdf" onclick="doExport('collections','html_pdf')">Print / PDF</a>
            </div>
        </div>

        <div class="export-card">
            <div class="icon">&#9888;</div>
            <h3>Overdue Vendors</h3>
            <p>Export a list of all vendors with overdue payments for follow-up.</p>
            <div class="actions">
                <a class="btn btn-csv" onclick="doExport('overdue','csv')">CSV Download</a>
                <a class="btn btn-pdf" onclick="doExport('overdue','html_pdf')">Print / PDF</a>
            </div>
        </div>

    </div>

</div>
</main>

<script>
function doExport(type, format) {
    let url = 'export.php?export=' + type + '&format=' + format;
    const from = document.getElementById('dateFrom').value;
    const to = document.getElementById('dateTo').value;
    if (from) url += '&date_from=' + from;
    if (to) url += '&date_to=' + to;

    if (format === 'html_pdf') {
        window.open(url, '_blank');
    } else {
        window.location.href = url;
    }
}
</script>
</body>
</html>
