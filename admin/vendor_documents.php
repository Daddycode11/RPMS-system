<?php
require_once __DIR__ . '/includes/admin_guard.php';
require_once __DIR__ . '/../config/database.php';

$message = '';
$messageType = '';

// Handle upload
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'upload') {
    $vendorId = intval($_POST['vendor_id'] ?? 0);
    $docType = trim($_POST['document_type'] ?? '');
    $file = $_FILES['document'] ?? null;

    if (!$vendorId || !$docType || !$file || $file['error'] !== UPLOAD_ERR_OK) {
        $message = 'Please fill all fields and select a file.';
        $messageType = 'error';
    } else {
        $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed)) {
            $message = 'Invalid file type. Allowed: ' . implode(', ', $allowed);
            $messageType = 'error';
        } elseif ($file['size'] > 10 * 1024 * 1024) {
            $message = 'File too large. Max 10MB.';
            $messageType = 'error';
        } else {
            $fileName = time() . '_' . $vendorId . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '', $file['name']);
            $filePath = '../uploads/documents/' . $fileName;
            if (move_uploaded_file($file['tmp_name'], __DIR__ . '/' . $filePath)) {
                $pdo->prepare("INSERT INTO vendor_documents (vendor_id, document_type, file_name, file_path, uploaded_by) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$vendorId, $docType, $file['name'], $filePath, $_SESSION['user_id']]);
                $message = 'Document uploaded successfully.';
                $messageType = 'success';
            } else {
                $message = 'Failed to save file.';
                $messageType = 'error';
            }
        }
    }
}

// Handle delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $docId = intval($_POST['doc_id'] ?? 0);
    $doc = $pdo->prepare("SELECT * FROM vendor_documents WHERE id = ?");
    $doc->execute([$docId]);
    $doc = $doc->fetch(PDO::FETCH_ASSOC);
    if ($doc) {
        @unlink(__DIR__ . '/' . $doc['file_path']);
        $pdo->prepare("DELETE FROM vendor_documents WHERE id = ?")->execute([$docId]);
        $message = 'Document deleted.';
        $messageType = 'success';
    }
}

// Get vendors for dropdown
$vendorsList = $pdo->query("SELECT v.id, v.stall_number, CONCAT(u.first_name,' ',u.last_name) AS name FROM vendors v JOIN users u ON v.user_id = u.id ORDER BY v.stall_number")->fetchAll(PDO::FETCH_ASSOC);

// Get all documents
$filterVendor = intval($_GET['vendor_id'] ?? 0);
$sql = "SELECT d.*, v.stall_number, CONCAT(u.first_name,' ',u.last_name) AS vendor_name
        FROM vendor_documents d
        JOIN vendors v ON d.vendor_id = v.id
        JOIN users u ON v.user_id = u.id";
if ($filterVendor) $sql .= " WHERE d.vendor_id = $filterVendor";
$sql .= " ORDER BY d.created_at DESC";
$documents = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Vendor Documents | RPMS</title>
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

.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.form-group{display:flex;flex-direction:column;gap:6px}
.form-group label{font-size:.82rem;font-weight:600;color:var(--ink-2)}
.form-group select,.form-group input[type=file]{padding:9px 12px;border:1px solid var(--border);border-radius:8px;font-family:inherit;font-size:.85rem;background:var(--white)}

.btn{display:inline-flex;align-items:center;gap:6px;padding:10px 20px;border-radius:8px;font-family:inherit;font-size:.85rem;font-weight:600;cursor:pointer;border:none;transition:.2s}
.btn-primary{background:var(--green);color:#fff}.btn-primary:hover{background:var(--green-dark)}
.btn-danger{background:#fee2e2;color:#dc2626;font-size:.78rem;padding:6px 12px}.btn-danger:hover{background:#fecaca}
.btn-sm{padding:6px 12px;font-size:.78rem}

.alert{padding:14px 18px;border-radius:10px;font-size:.88rem;margin-bottom:16px}
.alert-success{background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}
.alert-error{background:#fef2f2;color:#991b1b;border:1px solid #fecaca}

.data-table{width:100%;border-collapse:collapse}
.data-table th{font-size:.72rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--ink-3);padding:10px 16px;text-align:left;background:var(--cream);border-bottom:1px solid #edf2ee}
.data-table td{padding:11px 16px;font-size:.875rem;color:var(--ink-2);border-bottom:1px solid #f0f4f1}
.data-table tr:hover td{background:#f7faf8}

.doc-type{display:inline-block;padding:3px 10px;border-radius:50px;font-size:.74rem;font-weight:700;background:var(--green-light);color:var(--green-dark)}
.filter-bar{display:flex;gap:10px;margin-bottom:16px}
.filter-bar select{padding:8px 12px;border:1px solid var(--border);border-radius:8px;font-family:inherit;font-size:.85rem}
</style>
</head>
<body>
<?php include 'navbar.php'; ?>

<main class="rpms-main">
<div style="display:flex;flex-direction:column;gap:24px">

    <div class="page-header">
        <div>
            <h1>Vendor Documents</h1>
            <p class="sub">Manage vendor IDs, permits, contracts and compliance documents.</p>
        </div>
    </div>

    <?php if ($message): ?>
    <div class="alert alert-<?= $messageType ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header"><span class="card-title">Upload Document</span></div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="action" value="upload">
                <div class="form-grid">
                    <div class="form-group">
                        <label>Vendor</label>
                        <select name="vendor_id" required>
                            <option value="">Select vendor...</option>
                            <?php foreach ($vendorsList as $v): ?>
                            <option value="<?= $v['id'] ?>"><?= htmlspecialchars($v['stall_number'] . ' - ' . $v['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Document Type</label>
                        <select name="document_type" required>
                            <option value="">Select type...</option>
                            <option value="ID">Government ID</option>
                            <option value="Business Permit">Business Permit</option>
                            <option value="Contract">Lease Contract</option>
                            <option value="Barangay Clearance">Barangay Clearance</option>
                            <option value="DTI Registration">DTI Registration</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                    <div class="form-group" style="grid-column:span 2">
                        <label>File (PDF, JPG, PNG, DOC - max 10MB)</label>
                        <input type="file" name="document" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary" style="margin-top:14px">Upload Document</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><span class="card-title">All Documents</span></div>
        <div class="card-body">
            <div class="filter-bar">
                <select onchange="window.location='vendor_documents.php'+(this.value?'?vendor_id='+this.value:'')">
                    <option value="">All Vendors</option>
                    <?php foreach ($vendorsList as $v): ?>
                    <option value="<?= $v['id'] ?>" <?= $filterVendor == $v['id'] ? 'selected' : '' ?>><?= htmlspecialchars($v['stall_number'] . ' - ' . $v['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <table class="data-table">
                <thead><tr><th>Vendor</th><th>Stall</th><th>Type</th><th>File</th><th>Uploaded</th><th>Actions</th></tr></thead>
                <tbody>
                <?php if (empty($documents)): ?>
                    <tr><td colspan="6" style="text-align:center;color:var(--ink-3)">No documents found.</td></tr>
                <?php else: ?>
                    <?php foreach ($documents as $d): ?>
                    <tr>
                        <td><?= htmlspecialchars($d['vendor_name']) ?></td>
                        <td><?= htmlspecialchars($d['stall_number']) ?></td>
                        <td><span class="doc-type"><?= htmlspecialchars($d['document_type']) ?></span></td>
                        <td><a href="<?= htmlspecialchars($d['file_path']) ?>" target="_blank" style="color:var(--green);font-weight:600"><?= htmlspecialchars($d['file_name']) ?></a></td>
                        <td><?= date('M d, Y', strtotime($d['created_at'])) ?></td>
                        <td>
                            <form method="POST" style="display:inline" onsubmit="return confirm('Delete this document?')">
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="doc_id" value="<?= $d['id'] ?>">
                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</main>
</body>
</html>
