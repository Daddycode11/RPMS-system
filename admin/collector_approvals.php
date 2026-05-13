<?php
require_once __DIR__ . '/includes/admin_guard.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/mailer.php';

$message = '';
$messageType = '';

/**
 * Fetch collector info for email notification
 */
function getCollectorInfo(PDO $pdo, int $userId): ?array {
    $stmt = $pdo->prepare("SELECT first_name, last_name, email FROM users WHERE id = ? AND role = 'collector'");
    $stmt->execute([$userId]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

// Handle approve
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'approve') {
    $userId = intval($_POST['user_id'] ?? 0);
    if ($userId) {
        $collector = getCollectorInfo($pdo, $userId);
        $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role = 'collector'")->execute([$userId]);
        $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)")
            ->execute([$_SESSION['user_id'], "Approved collector account #$userId"]);

        // Send approval email
        $emailSent = false;
        if ($collector && $collector['email']) {
            $name = trim($collector['first_name'] . ' ' . $collector['last_name']);
            $html = rpmsEmailTemplate(
                'Account Approved!',
                '<p>Dear <strong>' . htmlspecialchars($name) . '</strong>,</p>
                <p>Great news! Your collector account for <strong>RPMS - San Jose Public Market</strong> has been <span style="color:#0e9e52;font-weight:700;">approved</span> by the administrator.</p>
                <p>You can now log in to the system and start collecting payments.</p>
                <div style="text-align:center;margin:24px 0;">
                    <a href="http://localhost/Rpms_web/auth/login.php" style="display:inline-block;padding:12px 28px;background:#0e9e52;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:700;font-size:14px;">Log In Now</a>
                </div>
                <p style="font-size:13px;color:#6b8878;">If the button doesn\'t work, copy and paste this link into your browser:<br>
                <a href="http://localhost/Rpms_web/auth/login.php" style="color:#0e9e52;">http://localhost/Rpms_web/auth/login.php</a></p>'
            );
            $result = sendRpmsMail($collector['email'], $name, 'Your RPMS Collector Account Has Been Approved', $html);
            $emailSent = $result['success'];
        }

        $message = 'Collector account approved successfully. They can now log in.';
        if ($emailSent) $message .= ' Notification email sent to ' . htmlspecialchars($collector['email']) . '.';
        elseif ($collector) $message .= ' (Email notification could not be sent)';
        $messageType = 'success';
    }
}

// Handle reject
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reject') {
    $userId = intval($_POST['user_id'] ?? 0);
    if ($userId) {
        $collector = getCollectorInfo($pdo, $userId);
        $pdo->prepare("UPDATE users SET status = 'inactive' WHERE id = ? AND role = 'collector'")->execute([$userId]);
        $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)")
            ->execute([$_SESSION['user_id'], "Rejected collector account #$userId"]);

        // Send rejection email
        $emailSent = false;
        if ($collector && $collector['email']) {
            $name = trim($collector['first_name'] . ' ' . $collector['last_name']);
            $html = rpmsEmailTemplate(
                'Account Update',
                '<p>Dear <strong>' . htmlspecialchars($name) . '</strong>,</p>
                <p>We regret to inform you that your collector account registration for <strong>RPMS - San Jose Public Market</strong> has been <span style="color:#dc2626;font-weight:700;">declined</span> by the administrator.</p>
                <p>This may be due to one of the following reasons:</p>
                <ul style="margin:12px 0;padding-left:20px;color:#3a5042;">
                    <li>Incomplete or incorrect registration details</li>
                    <li>Duplicate account detected</li>
                    <li>Authorization requirements not met</li>
                </ul>
                <p>If you believe this was a mistake or would like to reapply, please contact the market administration office for assistance.</p>
                <p style="font-size:13px;color:#6b8878;margin-top:20px;">If you have any questions, please visit the San Jose Public Market administration office.</p>'
            );
            $result = sendRpmsMail($collector['email'], $name, 'RPMS Collector Account Registration Update', $html);
            $emailSent = $result['success'];
        }

        $message = 'Collector account rejected.';
        if ($emailSent) $message .= ' Notification email sent to ' . htmlspecialchars($collector['email']) . '.';
        elseif ($collector) $message .= ' (Email notification could not be sent)';
        $messageType = 'success';
    }
}

// Handle edit collector
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit_collector') {
    $userId    = intval($_POST['user_id'] ?? 0);
    $firstName = trim($_POST['first_name'] ?? '');
    $lastName  = trim($_POST['last_name'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $newPass   = trim($_POST['new_password'] ?? '');

    if ($userId && $firstName && $lastName && $email) {
        // Update basic info
        $pdo->prepare("UPDATE users SET first_name = ?, last_name = ?, email = ? WHERE id = ? AND role = 'collector'")
            ->execute([$firstName, $lastName, $email, $userId]);

        // Update password if provided
        $passChanged = false;
        if ($newPass !== '') {
            if (strlen($newPass) < 6) {
                $message = 'Password must be at least 6 characters.';
                $messageType = 'error';
                goto skip_edit_success;
            }
            $hashed = password_hash($newPass, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ? AND role = 'collector'")
                ->execute([$hashed, $userId]);
            $passChanged = true;
        }

        $pdo->prepare("INSERT INTO activity_logs (user_id, action) VALUES (?, ?)")
            ->execute([$_SESSION['user_id'], "Edited collector account #$userId" . ($passChanged ? ' (password reset)' : '')]);

        // Send email notification about changes
        $collector = getCollectorInfo($pdo, $userId);
        if ($collector && $collector['email']) {
            $name = trim($collector['first_name'] . ' ' . $collector['last_name']);
            $passNote = $passChanged
                ? '<p style="margin-top:12px;padding:12px 16px;background:#fef3c7;border-radius:8px;border:1px solid #fde68a;color:#92400e;font-weight:600;">Your password has been reset by the administrator. Your new password is: <code style="background:#fff;padding:2px 8px;border-radius:4px;font-size:14px;">' . htmlspecialchars($newPass) . '</code><br><small style="font-weight:400;">Please change it after logging in.</small></p>'
                : '';
            $html = rpmsEmailTemplate(
                'Account Details Updated',
                '<p>Dear <strong>' . htmlspecialchars($name) . '</strong>,</p>
                <p>Your collector account details have been updated by the administrator.</p>
                <table style="width:100%;border-collapse:collapse;margin:14px 0;">
                    <tr><td style="padding:6px 0;color:#6b8878;font-size:13px;">Name</td><td style="padding:6px 0;font-weight:600;">' . htmlspecialchars($name) . '</td></tr>
                    <tr><td style="padding:6px 0;color:#6b8878;font-size:13px;">Email</td><td style="padding:6px 0;font-weight:600;">' . htmlspecialchars($collector['email']) . '</td></tr>
                </table>'
                . $passNote .
                '<p style="font-size:13px;color:#6b8878;margin-top:16px;">If you did not request these changes, please contact the administration office immediately.</p>'
            );
            sendRpmsMail($collector['email'], $name, 'RPMS Account Details Updated', $html);
        }

        $message = 'Collector account updated successfully.';
        if ($passChanged) $message .= ' Password has been reset.';
        $messageType = 'success';
    }
    skip_edit_success:
}

// Handle revert to pending
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'revoke') {
    $userId = intval($_POST['user_id'] ?? 0);
    if ($userId) {
        $collector = getCollectorInfo($pdo, $userId);
        $pdo->prepare("UPDATE users SET status = 'pending' WHERE id = ? AND role = 'collector'")->execute([$userId]);

        // Send notification email
        if ($collector && $collector['email']) {
            $name = trim($collector['first_name'] . ' ' . $collector['last_name']);
            $html = rpmsEmailTemplate(
                'Account Under Review',
                '<p>Dear <strong>' . htmlspecialchars($name) . '</strong>,</p>
                <p>Your collector account for <strong>RPMS - San Jose Public Market</strong> has been placed <span style="color:#f59e0b;font-weight:700;">under review</span> by the administrator.</p>
                <p>Your access has been temporarily suspended while your account is being re-evaluated. You will receive another email once a decision has been made.</p>
                <p style="font-size:13px;color:#6b8878;margin-top:20px;">If you have any questions, please visit the San Jose Public Market administration office.</p>'
            );
            sendRpmsMail($collector['email'], $name, 'RPMS Account Under Review', $html);
        }

        $message = 'Collector account set back to pending.';
        $messageType = 'success';
    }
}

// Get pending collectors
$pending = $pdo->query("
    SELECT id, first_name, last_name, email, created_at
    FROM users
    WHERE role = 'collector' AND status = 'pending'
    ORDER BY created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Get all collectors with status
$filterStatus = $_GET['status'] ?? '';
$sql = "SELECT id, first_name, last_name, email, status, created_at
        FROM users WHERE role = 'collector'";
if ($filterStatus) $sql .= " AND status = " . $pdo->quote($filterStatus);
$sql .= " ORDER BY FIELD(status, 'pending', 'active', 'inactive'), created_at DESC";
$allCollectors = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

$counts = $pdo->query("
    SELECT
        COUNT(*) as total,
        SUM(CASE WHEN status='pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status='active' THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN status='inactive' THEN 1 ELSE 0 END) as inactive
    FROM users WHERE role = 'collector'
")->fetch(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Collector Approvals | RPMS</title>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&family=Fraunces:opsz,wght@9..144,700&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--green:#0e9e52;--green-dark:#077a3c;--green-light:#d4f5e3;--ink:#0d1f14;--ink-2:#3a5042;--ink-3:#6b8878;--cream:#f0f4f1;--white:#fff;--border:rgba(14,158,82,.12);--radius:14px}
body{font-family:'DM Sans',sans-serif;background:var(--cream);color:var(--ink)}
.card{background:var(--white);border:1px solid var(--border);border-radius:var(--radius);overflow:hidden}
.card-header{padding:18px 22px 14px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #edf2ee}
.card-title{font-size:.95rem;font-weight:700}
.card-body{padding:22px}
.page-header{display:flex;justify-content:space-between;align-items:flex-end;flex-wrap:wrap;gap:12px}
.page-header h1{font-family:'Fraunces',serif;font-size:1.7rem;font-weight:700}
.page-header .sub{font-size:.88rem;color:var(--ink-3);margin-top:4px}

.stats-row{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:24px}
.stat-card{background:var(--white);border:1px solid var(--border);border-radius:12px;padding:18px;text-align:center;transition:.2s}
.stat-card:hover{border-color:var(--green)}
.stat-num{font-family:'Fraunces',serif;font-size:1.6rem;font-weight:700}
.stat-num.orange{color:#f59e0b}
.stat-num.green{color:var(--green)}
.stat-num.red{color:#dc2626}
.stat-lbl{font-size:.75rem;color:var(--ink-3);text-transform:uppercase;letter-spacing:.08em;margin-top:4px}

.alert{padding:14px 18px;border-radius:10px;font-size:.88rem;margin-bottom:16px;display:flex;align-items:center;gap:8px}
.alert-success{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}

/* Pending cards */
.pending-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:14px}
.pending-card{border:2px solid #fde68a;border-radius:12px;padding:20px;background:#fffbeb;transition:.2s}
.pending-card:hover{border-color:#f59e0b;box-shadow:0 4px 16px rgba(245,158,11,.1)}
.pending-card .name{font-size:1rem;font-weight:700;color:var(--ink)}
.pending-card .email{font-size:.85rem;color:var(--ink-3);margin-top:2px}
.pending-card .date{font-size:.78rem;color:var(--ink-3);margin-top:6px}
.pending-card .actions{display:flex;gap:8px;margin-top:14px}

.btn{display:inline-flex;align-items:center;gap:6px;padding:9px 18px;border-radius:8px;font-family:inherit;font-size:.84rem;font-weight:600;cursor:pointer;border:none;transition:.2s}
.btn-approve{background:var(--green);color:#fff}.btn-approve:hover{background:var(--green-dark)}
.btn-reject{background:#fee2e2;color:#dc2626}.btn-reject:hover{background:#fecaca}
.btn-outline{background:var(--white);border:1px solid var(--border);color:var(--ink-2)}.btn-outline:hover{background:var(--cream)}
.btn-sm{padding:6px 12px;font-size:.78rem}

.filter-bar{display:flex;gap:10px;margin-bottom:16px}
.filter-bar select{padding:8px 12px;border:1px solid var(--border);border-radius:8px;font-family:inherit;font-size:.85rem}

.data-table{width:100%;border-collapse:collapse}
.data-table th{font-size:.72rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-3);padding:10px 16px;text-align:left;background:var(--cream);border-bottom:1px solid #edf2ee}
.data-table td{padding:11px 16px;font-size:.875rem;color:var(--ink-2);border-bottom:1px solid #f0f4f1}
.data-table tr:hover td{background:#f7faf8}

.badge{display:inline-block;padding:4px 12px;border-radius:50px;font-size:.74rem;font-weight:700}
.badge-pending{background:#fef3c7;color:#92400e}
.badge-active{background:var(--green-light);color:var(--green-dark)}
.badge-inactive{background:#fee2e2;color:#dc2626}

.empty-state{text-align:center;padding:40px 20px;color:var(--ink-3)}
.empty-state .icon{font-size:2.5rem;margin-bottom:12px}
.empty-state p{font-size:.9rem}

.btn-edit{background:#fff7ed;color:#b45309;border:1px solid #fde68a}.btn-edit:hover{background:#fde68a}
.alert-error{background:#fef2f2;color:#dc2626;border:1px solid #fecaca}

/* Modal */
.modal-backdrop{display:none;position:fixed;inset:0;background:rgba(13,31,20,.5);backdrop-filter:blur(4px);z-index:1000;align-items:center;justify-content:center}
.modal-backdrop.show{display:flex}
.modal-box{background:var(--white);border-radius:18px;width:100%;max-width:480px;max-height:90vh;overflow-y:auto;box-shadow:0 24px 60px rgba(0,0,0,.2);animation:modalPop .3s cubic-bezier(.34,1.56,.64,1) both}
@keyframes modalPop{from{transform:scale(.9);opacity:0}to{transform:scale(1);opacity:1}}
.modal-head{padding:22px 26px 18px;border-bottom:1px solid #edf2ee;display:flex;align-items:center;justify-content:space-between}
.modal-head h3{font-family:'Fraunces',serif;font-size:1.15rem;font-weight:700;color:var(--ink)}
.modal-close{background:var(--cream);border:none;border-radius:8px;width:32px;height:32px;cursor:pointer;font-size:1rem;color:var(--ink-3);transition:.2s}
.modal-close:hover{background:#fee2e2;color:#dc2626}
.modal-body{padding:22px 26px}
.modal-foot{padding:16px 26px;border-top:1px solid #edf2ee;display:flex;justify-content:flex-end;gap:10px}

.field{margin-bottom:16px}
.field label{display:block;font-size:.82rem;font-weight:600;color:var(--ink-2);margin-bottom:5px}
.field input{width:100%;padding:10px 13px;border:1.5px solid #e0e8e3;border-radius:9px;font-family:inherit;font-size:.9rem;color:var(--ink);outline:none;transition:.2s;background:var(--white)}
.field input:focus{border-color:var(--green);box-shadow:0 0 0 3px rgba(14,158,82,.12)}
.field input::placeholder{color:#b0c4b8}
.field small{display:block;margin-top:4px;font-size:.72rem;color:var(--ink-3)}
.field-row{display:grid;grid-template-columns:1fr 1fr;gap:14px}

.pass-section{margin-top:20px;padding-top:18px;border-top:2px dashed #edf2ee}
.pass-section-title{font-size:.82rem;font-weight:700;color:var(--ink-3);text-transform:uppercase;letter-spacing:.08em;margin-bottom:12px;display:flex;align-items:center;gap:6px}
.pass-toggle{display:flex;align-items:center;gap:8px;margin-bottom:12px;cursor:pointer;font-size:.84rem;color:var(--ink-2);user-select:none}
.pass-toggle input[type=checkbox]{accent-color:var(--green);width:16px;height:16px}
.pass-fields{display:none}
.pass-fields.show{display:block}
.pass-strength{height:4px;border-radius:2px;margin-top:6px;transition:.3s}
</style>
</head>
<body>
<?php include 'navbar.php'; ?>

<main class="rpms-main">
<div style="display:flex;flex-direction:column;gap:24px">

    <div class="page-header">
        <div>
            <h1>Collector Approvals</h1>
            <p class="sub">Review and approve new collector registrations before they can access the system.</p>
        </div>
    </div>

    <?php if ($message): ?>
    <div class="alert alert-<?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="stats-row">
        <div class="stat-card"><div class="stat-num"><?= $counts['total'] ?></div><div class="stat-lbl">Total Collectors</div></div>
        <div class="stat-card"><div class="stat-num orange"><?= $counts['pending'] ?></div><div class="stat-lbl">Pending Approval</div></div>
        <div class="stat-card"><div class="stat-num green"><?= $counts['active'] ?></div><div class="stat-lbl">Active</div></div>
        <div class="stat-card"><div class="stat-num red"><?= $counts['inactive'] ?></div><div class="stat-lbl">Rejected / Inactive</div></div>
    </div>

    <!-- Pending Approvals -->
    <?php if (!empty($pending)): ?>
    <div class="card">
        <div class="card-header">
            <span class="card-title">Pending Approvals</span>
            <span style="background:#fef3c7;color:#92400e;padding:4px 12px;border-radius:50px;font-size:.78rem;font-weight:700"><?= count($pending) ?> awaiting review</span>
        </div>
        <div class="card-body">
            <div class="pending-grid">
                <?php foreach ($pending as $p): ?>
                <div class="pending-card">
                    <div class="name"><?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?></div>
                    <div class="email"><?= htmlspecialchars($p['email']) ?></div>
                    <div class="date">Registered: <?= date('M d, Y h:i A', strtotime($p['created_at'])) ?></div>
                    <div class="actions">
                        <form method="POST" style="display:inline">
                            <input type="hidden" name="action" value="approve">
                            <input type="hidden" name="user_id" value="<?= $p['id'] ?>">
                            <button type="submit" class="btn btn-approve">Approve</button>
                        </form>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Reject this collector registration?')">
                            <input type="hidden" name="action" value="reject">
                            <input type="hidden" name="user_id" value="<?= $p['id'] ?>">
                            <button type="submit" class="btn btn-reject">Reject</button>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- All Collectors -->
    <div class="card">
        <div class="card-header">
            <span class="card-title">All Collectors</span>
            <div class="filter-bar" style="margin:0">
                <select onchange="window.location='collector_approvals.php'+(this.value?'?status='+this.value:'')">
                    <option value="">All Status</option>
                    <option value="pending" <?= $filterStatus==='pending'?'selected':'' ?>>Pending</option>
                    <option value="active" <?= $filterStatus==='active'?'selected':'' ?>>Active</option>
                    <option value="inactive" <?= $filterStatus==='inactive'?'selected':'' ?>>Inactive</option>
                </select>
            </div>
        </div>
        <?php if (empty($allCollectors)): ?>
        <div class="card-body">
            <div class="empty-state">
                <div class="icon">🪙</div>
                <p>No collector accounts found.</p>
            </div>
        </div>
        <?php else: ?>
        <table class="data-table">
            <thead><tr><th>Name</th><th>Email</th><th>Status</th><th>Registered</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($allCollectors as $c): ?>
            <tr>
                <td style="font-weight:600"><?= htmlspecialchars($c['first_name'] . ' ' . $c['last_name']) ?></td>
                <td><?= htmlspecialchars($c['email']) ?></td>
                <td><span class="badge badge-<?= $c['status'] ?>"><?= ucfirst($c['status']) ?></span></td>
                <td><?= date('M d, Y', strtotime($c['created_at'])) ?></td>
                <td style="display:flex;gap:6px;flex-wrap:wrap">
                    <button class="btn btn-edit btn-sm" onclick="openEditModal(<?= htmlspecialchars(json_encode($c)) ?>)">✏ Edit</button>
                    <?php if ($c['status'] === 'pending'): ?>
                        <form method="POST" style="display:inline"><input type="hidden" name="action" value="approve"><input type="hidden" name="user_id" value="<?= $c['id'] ?>">
                            <button type="submit" class="btn btn-approve btn-sm">Approve</button></form>
                        <form method="POST" style="display:inline"><input type="hidden" name="action" value="reject"><input type="hidden" name="user_id" value="<?= $c['id'] ?>">
                            <button type="submit" class="btn btn-reject btn-sm">Reject</button></form>
                    <?php elseif ($c['status'] === 'active'): ?>
                        <form method="POST" style="display:inline" onsubmit="return confirm('Deactivate this collector?')"><input type="hidden" name="action" value="reject"><input type="hidden" name="user_id" value="<?= $c['id'] ?>">
                            <button type="submit" class="btn btn-reject btn-sm">Deactivate</button></form>
                    <?php elseif ($c['status'] === 'inactive'): ?>
                        <form method="POST" style="display:inline"><input type="hidden" name="action" value="approve"><input type="hidden" name="user_id" value="<?= $c['id'] ?>">
                            <button type="submit" class="btn btn-approve btn-sm">Reactivate</button></form>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

</div>
</main>

<!-- ===== EDIT COLLECTOR MODAL ===== -->
<div class="modal-backdrop" id="editModal" onclick="if(event.target===this)closeEditModal()">
  <div class="modal-box">
    <div class="modal-head">
      <h3 id="editModalTitle">Edit Collector</h3>
      <button class="modal-close" onclick="closeEditModal()">✕</button>
    </div>
    <form method="POST" id="editCollectorForm">
      <input type="hidden" name="action" value="edit_collector">
      <input type="hidden" name="user_id" id="editUserId">
      <div class="modal-body">

        <div class="field-row">
          <div class="field">
            <label>First Name</label>
            <input type="text" name="first_name" id="editFirstName" required>
          </div>
          <div class="field">
            <label>Last Name</label>
            <input type="text" name="last_name" id="editLastName" required>
          </div>
        </div>

        <div class="field">
          <label>Email Address</label>
          <input type="email" name="email" id="editEmail" required>
          <small>Notification emails will be sent to this address</small>
        </div>

        <div class="field">
          <label>Status</label>
          <input type="text" id="editStatus" readonly style="background:var(--cream);cursor:default;font-weight:600">
          <small>Use Approve/Reject buttons to change status</small>
        </div>

        <!-- Password Reset Section -->
        <div class="pass-section">
          <div class="pass-section-title">🔑 Password Management</div>
          <label class="pass-toggle">
            <input type="checkbox" id="passToggle" onchange="togglePassFields()">
            <span>Reset collector's password</span>
          </label>
          <div class="pass-fields" id="passFields">
            <div class="field">
              <label>New Password</label>
              <input type="password" name="new_password" id="editNewPass" placeholder="Enter new password" minlength="6">
              <div class="pass-strength" id="passStrength"></div>
              <small id="passHint">Minimum 6 characters</small>
            </div>
            <div class="field">
              <label>Confirm Password</label>
              <input type="password" id="editConfirmPass" placeholder="Confirm new password">
              <small id="passMatch" style="color:var(--ink-3)"></small>
            </div>
          </div>
        </div>

      </div>
      <div class="modal-foot">
        <button type="button" class="btn btn-outline" onclick="closeEditModal()">Cancel</button>
        <button type="submit" class="btn btn-approve" id="editSaveBtn">Save Changes</button>
      </div>
    </form>
  </div>
</div>

<script>
function openEditModal(c) {
  document.getElementById('editUserId').value = c.id;
  document.getElementById('editFirstName').value = c.first_name;
  document.getElementById('editLastName').value = c.last_name;
  document.getElementById('editEmail').value = c.email;
  document.getElementById('editModalTitle').textContent = 'Edit: ' + c.first_name + ' ' + c.last_name;

  const statusEl = document.getElementById('editStatus');
  statusEl.value = c.status.charAt(0).toUpperCase() + c.status.slice(1);
  statusEl.style.color = c.status === 'active' ? 'var(--green-dark)' : c.status === 'pending' ? '#92400e' : '#dc2626';

  // Reset password section
  document.getElementById('passToggle').checked = false;
  document.getElementById('passFields').classList.remove('show');
  document.getElementById('editNewPass').value = '';
  document.getElementById('editConfirmPass').value = '';
  document.getElementById('passStrength').style.background = '';
  document.getElementById('passStrength').style.width = '0';
  document.getElementById('passMatch').textContent = '';

  document.getElementById('editModal').classList.add('show');
}

function closeEditModal() {
  document.getElementById('editModal').classList.remove('show');
}

function togglePassFields() {
  const show = document.getElementById('passToggle').checked;
  document.getElementById('passFields').classList.toggle('show', show);
  const passInput = document.getElementById('editNewPass');
  const confirmInput = document.getElementById('editConfirmPass');
  if (!show) {
    passInput.value = '';
    confirmInput.value = '';
    passInput.removeAttribute('required');
    confirmInput.removeAttribute('required');
  } else {
    passInput.setAttribute('required', '');
    confirmInput.setAttribute('required', '');
    passInput.focus();
  }
}

// Password strength indicator
document.getElementById('editNewPass').addEventListener('input', function() {
  const val = this.value;
  const bar = document.getElementById('passStrength');
  const hint = document.getElementById('passHint');
  let strength = 0, label = '', color = '';

  if (val.length >= 6) strength++;
  if (val.length >= 8) strength++;
  if (/[A-Z]/.test(val)) strength++;
  if (/[0-9]/.test(val)) strength++;
  if (/[^A-Za-z0-9]/.test(val)) strength++;

  if (val.length === 0) { bar.style.width = '0'; hint.textContent = 'Minimum 6 characters'; return; }
  if (strength <= 1) { label = 'Weak'; color = '#dc2626'; }
  else if (strength <= 3) { label = 'Medium'; color = '#f59e0b'; }
  else { label = 'Strong'; color = 'var(--green)'; }

  bar.style.width = (strength / 5 * 100) + '%';
  bar.style.background = color;
  hint.textContent = label + (val.length < 6 ? ' — need ' + (6 - val.length) + ' more characters' : '');
  hint.style.color = color;

  checkPassMatch();
});

document.getElementById('editConfirmPass').addEventListener('input', checkPassMatch);

function checkPassMatch() {
  const pass = document.getElementById('editNewPass').value;
  const confirm = document.getElementById('editConfirmPass').value;
  const el = document.getElementById('passMatch');
  if (!confirm) { el.textContent = ''; return; }
  if (pass === confirm) { el.textContent = 'Passwords match'; el.style.color = 'var(--green)'; }
  else { el.textContent = 'Passwords do not match'; el.style.color = '#dc2626'; }
}

// Form validation
document.getElementById('editCollectorForm').addEventListener('submit', function(e) {
  const passToggle = document.getElementById('passToggle').checked;
  if (passToggle) {
    const pass = document.getElementById('editNewPass').value;
    const confirm = document.getElementById('editConfirmPass').value;
    if (pass.length < 6) {
      e.preventDefault();
      alert('Password must be at least 6 characters.');
      return;
    }
    if (pass !== confirm) {
      e.preventDefault();
      alert('Passwords do not match.');
      return;
    }
  }
});
</script>
</body>
</html>
