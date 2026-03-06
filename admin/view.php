<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['user_role'], ['admin', 'superadmin'], true)) {
    header('Location: ../login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['user_role'];
$department_id = $_SESSION['department_id'] ?? null;
$ticket_id = $_GET['id'] ?? null;

$override_success = $_SESSION['override_success'] ?? null;
unset($_SESSION['override_success']);

if (!$ticket_id) {
    $_SESSION['error_message'] = "Invalid ticket ID provided.";
    header('Location: tickets.php');
    exit;
}

$ticket = null;
try {
    $stmt = $pdo->prepare("
        SELECT t.*, sc.name as category_name, ssc.name as subcategory_name,
               l.name as location_name, l.building, l.floor, l.room, l.campus_id as ticket_campus_id,
               lc.name as location_campus_name,
               CONCAT(requester.first_name, ' ', requester.last_name) as requester_name,
               requester.email as requester_email, requester.phone_number as requester_phone,
               requester.user_number as requester_id_number, 
               requester.user_type as requester_user_type,
               rc.name as requester_campus_name,
               requester.campus_id as requester_campus_id,
               requester.profile_picture as requester_profile,
               CONCAT(staff.first_name, ' ', staff.last_name) as assigned_staff_name,
               staff.email as assigned_staff_email,
               CASE 
                   WHEN t.resolved_at IS NOT NULL THEN TIMESTAMPDIFF(DAY, t.created_at, t.resolved_at)
                   ELSE DATEDIFF(CURDATE(), t.created_at)
               END as days_taken
        FROM tickets t 
        LEFT JOIN service_categories sc ON t.category_id = sc.id
        LEFT JOIN service_subcategories ssc ON t.subcategory_id = ssc.id
        LEFT JOIN locations l ON t.location_id = l.id
        LEFT JOIN campuses lc ON l.campus_id = lc.id
        LEFT JOIN users requester ON t.requester_id = requester.id
        LEFT JOIN campuses rc ON requester.campus_id = rc.id
        LEFT JOIN users staff ON t.assigned_to = staff.id
        WHERE t.id = ?
    ");
    $stmt->execute([$ticket_id]);
    $ticket = $stmt->fetch();

    if (!$ticket) {
        $_SESSION['error_message'] = "Ticket not found or has been deleted.";
        header('Location: tickets.php');
        exit;
    }
} catch (PDOException $e) {
    $_SESSION['error_message'] = "Database Error: " . $e->getMessage();
    header('Location: tickets.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['admin_update'])) {
    $new_status = $_POST['status'];
    $new_priority = $_POST['priority'];
    $new_staff = $_POST['assigned_to'] ?: null;
    $notes = trim($_POST['notes'] ?? '');

    try {
        $stmt = $pdo->prepare("
            UPDATE tickets 
            SET status = ?, priority = ?, assigned_to = ?, updated_at = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$new_status, $new_priority, $new_staff, $ticket_id]);

        $stmt = $pdo->prepare("
            INSERT INTO ticket_status_history (ticket_id, old_status, new_status, changed_by, notes, created_at)
            VALUES (?, ?, ?, ?, ?, NOW())
        ");
        $stmt->execute([$ticket_id, $ticket['status'], $new_status, $user_id, "Admin Override: $notes"]);

        $_SESSION['override_success'] = "Override committed successfully!";
        header("Location: view.php?id=$ticket_id");
        exit;
    } catch (PDOException $e) {
        $error = "Update Error: " . $e->getMessage();
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['comment'])) {
    $comment = trim($_POST['comment']);
    $is_internal = isset($_POST['is_internal']) ? 1 : 0;
    if (!empty($comment)) {
        try {
            $stmt = $pdo->prepare("INSERT INTO ticket_comments (ticket_id, user_id, comment, is_internal, created_at) VALUES (?, ?, ?, ?, NOW())");
            $stmt->execute([$ticket_id, $user_id, $comment, $is_internal]);
            header("Location: view.php?id=$ticket_id");
            exit;
        } catch (PDOException $e) {
            $error = "Error adding comment: " . $e->getMessage();
        }
    }
}

$target_campus_id = $ticket['ticket_campus_id'] ?: $ticket['requester_campus_id'];

$stmt = $pdo->prepare("
    SELECT id, CONCAT(first_name, ' ', last_name) as name, role, user_type 
    FROM users 
    WHERE role IN ('department_admin', 'admin', 'superadmin') 
    AND is_active = 1 
    AND (campus_id = ? OR role = 'superadmin')
    ORDER BY first_name
");
$stmt->execute([$target_campus_id]);
$all_staff = $stmt->fetchAll();

$comments = [];
try {
    $stmt = $pdo->prepare("
        SELECT tc.*, CONCAT(u.first_name, ' ', u.last_name) as user_name, u.role as user_role,
               u.profile_picture
        FROM ticket_comments tc
        JOIN users u ON tc.user_id = u.id
        WHERE tc.ticket_id = ? AND (tc.is_internal = 0 OR ? IN ('superadmin', 'admin'))
        ORDER BY tc.created_at ASC
    ");
    $stmt->execute([$ticket_id, $user_role]);
    $comments = $stmt->fetchAll();
} catch (PDOException $e) {
    $comments = [];
}

$attachments = $pdo->prepare("SELECT ta.*, CONCAT(u.first_name, ' ', u.last_name) as uploaded_by_name FROM ticket_attachments ta LEFT JOIN users u ON ta.uploaded_by = u.id WHERE ta.ticket_id = ? AND ta.uploaded_by = ? ORDER BY ta.created_at ASC");
$attachments->execute([$ticket_id, $ticket['requester_id']]);
$attachments = $attachments->fetchAll();

$proof_attachments = $pdo->prepare("SELECT ta.*, CONCAT(u.first_name, ' ', u.last_name) as uploaded_by_name, u.role FROM ticket_attachments ta LEFT JOIN users u ON ta.uploaded_by = u.id WHERE ta.ticket_id = ? AND ta.uploaded_by != ? ORDER BY ta.created_at DESC");
$proof_attachments->execute([$ticket_id, $ticket['requester_id']]);
$proof_attachments = $proof_attachments->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Control - Ticket #<?php echo htmlspecialchars($ticket['ticket_number'] ?? 'Unknown'); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-width: 260px;
            --navbar-height: 70px;
            --primary-color: #5a4ad1;
            --bg-color: #f4f7fa;
        }

        html,
        body {
            height: 100%;
            overflow: hidden;
            background-color: var(--bg-color);
        }

        body {
            font-family: 'Inter', sans-serif;
            margin: 0;
            padding: 0;
        }

        .navbar {
            height: var(--navbar-height);
            position: fixed;
            top: 0;
            right: 0;
            left: 0;
            z-index: 1030;
            background: rgba(255, 255, 255, 0.95) !important;
            backdrop-filter: blur(10px);
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        .dashboard-content {
            margin-top: var(--navbar-height);
            margin-left: var(--sidebar-width);
            padding: 1.25rem 1.5rem;
            height: calc(100vh - var(--navbar-height));
            display: flex;
            flex-direction: column;
            overflow: hidden;
            transition: margin-left 0.3s ease;
        }

        .scrollable-wrapper {
            flex-grow: 1;
            overflow-y: auto;
            min-height: 0;
            padding-right: 4px;
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 5px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: rgba(0, 0, 0, 0.1);
            border-radius: 10px;
        }

        .card {
            border-radius: 0.75rem;
            border: none;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.04);
        }

        .comment-bubble {
            background: #fff;
            border-radius: 1rem;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.02);
            max-width: 85%;
            border: 1px solid rgba(0, 0, 0, 0.03);
        }

        .comment-bubble.own {
            background: #f0fdf4;
            margin-left: auto;
            border-color: #d1fae5;
        }

        .comment-meta {
            font-size: 0.75rem;
            color: #6c757d;
            margin-top: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-control,
        .form-select {
            border-radius: 0.5rem;
            font-size: 0.875rem;
        }

        @media (max-width: 991.98px) {
            .dashboard-content {
                margin-left: 0;
            }
        }
    </style>
</head>

<body>
    <?php include '../includes/top_nav.php'; ?>
    <div class="container-fluid p-0">
        <?php include '../includes/sidebar.php'; ?>
        <main class="dashboard-content">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center">
                    <i class="fas fa-shield-alt text-danger me-2"></i> Admin Ticket Control
                </h1>
                <div class="d-flex gap-2">
                    <a href="tickets.php" class="btn btn-sm btn-light border rounded-3 text-secondary fw-medium px-3"><i class="fas fa-arrow-left me-1"></i> Back to Log</a>
                </div>
            </div>

            <?php if (isset($error)): ?><div class="alert alert-danger border-0 shadow-sm rounded-3 mb-3"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>

            <div class="scrollable-wrapper custom-scrollbar pb-3">
                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="card shadow-sm mb-4">
                            <div class="card-body p-4">
                                <div class="d-flex justify-content-between border-bottom pb-3 mb-3 align-items-start">
                                    <div>
                                        <h4 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($ticket['title']); ?></h4>
                                        <div class="text-muted small">ID: <span class="fw-bold text-primary">#<?php echo htmlspecialchars($ticket['ticket_number']); ?></span></div>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge bg-<?php echo getStatusColor($ticket['status']); ?> rounded-pill px-3 py-2"><?php echo ucfirst(str_replace('_', ' ', $ticket['status'])); ?></span>
                                    </div>
                                </div>

                                <h6 class="text-muted small fw-bold text-uppercase mb-2">Description</h6>
                                <p class="text-dark lh-base small mb-4" style="white-space: pre-wrap;"><?php echo htmlspecialchars($ticket['description']); ?></p>

                                <div class="row g-3 p-3 bg-light rounded-3 border">
                                    <div class="col-md-4">
                                        <div class="text-muted small fw-bold text-uppercase">Campus (Location)</div>
                                        <div class="text-dark small fw-medium"><?php echo htmlspecialchars($ticket['requester_campus_name'] ?: 'N/A'); ?></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="text-muted small fw-bold text-uppercase">Room</div>
                                        <div class="text-dark small fw-medium"><?php echo htmlspecialchars($ticket['location_name'] ?: 'N/A'); ?></div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="text-muted small fw-bold text-uppercase">Category</div>
                                        <div class="text-dark small fw-medium"><?php echo htmlspecialchars($ticket['category_name'] ?: 'N/A'); ?></div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <?php if (!empty($attachments) || !empty($proof_attachments)): ?>
                            <div class="card shadow-sm mb-4">
                                <div class="card-header bg-white border-0">
                                    <h6 class="mb-0 fw-bold small text-uppercase">Attachments & Evidence</h6>
                                </div>
                                <div class="card-body p-4 pt-1">
                                    <div class="row g-3">
                                        <?php foreach (array_merge($attachments, $proof_attachments) as $att):
                                            $att_path = '../' . $att['file_path'];
                                            $att_name = $att['original_filename'];
                                            $is_img = ($att['attachment_type'] ?? '') === 'image';
                                            $js_path = htmlspecialchars(json_encode($att_path), ENT_QUOTES, 'UTF-8');
                                            $js_name = htmlspecialchars(json_encode($att_name), ENT_QUOTES, 'UTF-8');
                                            $att_path_esc = htmlspecialchars($att_path, ENT_QUOTES, 'UTF-8');
                                            $att_name_esc = htmlspecialchars($att_name, ENT_QUOTES, 'UTF-8');
                                        ?>
                                            <div class="col-sm-4 col-md-3">
                                                <div class="card h-100 border bg-light text-center p-2 rounded-3" style="cursor: pointer;" <?php if ($is_img): ?>onclick="showImageModal(<?php echo $js_path; ?>, <?php echo $js_name; ?>)" <?php else: ?>onclick="window.open(<?php echo $js_path; ?>, '_blank')" <?php endif; ?>>
                                                    <?php if ($is_img): ?>
                                                        <img src="<?php echo $att_path_esc; ?>" class="img-fluid rounded mb-2" style="height: 60px; object-fit: cover;" alt="">
                                                    <?php else: ?><i class="fas fa-file-alt fa-2x text-muted mb-2 pt-2"></i><?php endif; ?>
                                                    <div class="small text-truncate text-dark fw-medium" style="font-size: 0.65rem;"><?php echo $att_name_esc; ?></div>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="card shadow-sm mb-4">
                            <div class="card-header bg-white border-0">
                                <h6 class="mb-0 fw-bold small text-uppercase">Conversation Thread</h6>
                            </div>
                            <div class="card-body bg-light bg-opacity-50 p-4">
                                <?php foreach ($comments as $comment): $is_own = $comment['user_id'] == $user_id; ?>
                                    <div class="comment-bubble <?php echo $is_own ? 'own' : ''; ?>">
                                        <div class="text-dark small lh-base"><?php echo nl2br(htmlspecialchars($comment['comment'])); ?></div>
                                        <div class="comment-meta">
                                            <?php if (!$is_own): ?><strong><?php echo htmlspecialchars($comment['user_name']); ?></strong><?php endif; ?>
                                            <span><?php echo timeAgo($comment['created_at']); ?></span>
                                            <?php if ($comment['is_internal']): ?><span class="badge bg-warning text-dark px-2">Internal Note</span><?php endif; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                                <form method="POST" class="mt-4 pt-3 border-top">
                                    <textarea class="form-control mb-2" name="comment" rows="2" placeholder="Post an official response..." required></textarea>
                                    <div class="d-flex justify-content-between align-items-center">
                                        <div class="form-check form-switch"><input type="checkbox" class="form-check-input" id="is_internal" name="is_internal" checked><label class="form-check-label small fw-medium" for="is_internal">Internal (Hidden from requester)</label></div>
                                        <button type="submit" class="btn btn-sm btn-primary px-4 rounded-pill fw-bold">Post Reply</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="card shadow-sm mb-4 border-top border-4 border-danger">
                            <div class="card-header bg-white border-0">
                                <h6 class="mb-0 fw-bold small text-uppercase text-danger"><i class="fas fa-crown me-2"></i>Admin Authority</h6>
                            </div>
                            <div class="card-body p-4 pt-1">
                                <form method="POST">
                                    <input type="hidden" name="admin_update" value="1">
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-muted">Assign Personnel</label>
                                        <select class="form-select" name="assigned_to">
                                            <option value="">Unassigned</option>
                                            <?php foreach ($all_staff as $staff): ?>
                                                <option value="<?php echo $staff['id']; ?>" <?php echo ($ticket['assigned_to'] == $staff['id']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($staff['name']); ?> (<?php echo ($staff['role'] === 'department_admin') ? 'Admin' : ucfirst($staff['role']); ?><?php echo $staff['user_type'] ? ' · ' . htmlspecialchars($staff['user_type']) : ''; ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-muted">Priority Override</label>
                                        <select class="form-select" name="priority">
                                            <option value="low" <?php echo $ticket['priority'] == 'low' ? 'selected' : ''; ?>>Low</option>
                                            <option value="medium" <?php echo $ticket['priority'] == 'medium' ? 'selected' : ''; ?>>Medium</option>
                                            <option value="high" <?php echo $ticket['priority'] == 'high' ? 'selected' : ''; ?>>High</option>
                                            <option value="emergency" <?php echo $ticket['priority'] == 'emergency' ? 'selected' : ''; ?>>Emergency</option>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-muted">Global Status</label>
                                        <select class="form-select" name="status">
                                            <?php $s = ['new', 'pending', 'assigned', 'on_hold', 'reopen', 'in_progress', 'resolved', 'closed']; ?>
                                            <?php foreach ($s as $st): ?>
                                                <option value="<?php echo $st; ?>" <?php echo ($ticket['status'] == $st) ? 'selected' : ''; ?>><?php echo ucfirst(str_replace('_', ' ', $st)); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small fw-bold text-muted">Authority Notes</label>
                                        <textarea class="form-control" name="notes" rows="2" placeholder="Record reason for override..."></textarea>
                                    </div>
                                    <button type="submit" class="btn btn-danger w-100 fw-bold rounded-3 shadow-sm py-2">COMMIT OVERRIDE</button>
                                </form>
                            </div>
                        </div>

                        <div class="card shadow-sm mb-4">
                            <div class="card-body text-center p-4">
                                <div class="mb-3">
                                    <?php if ($ticket['requester_profile']): ?>
                                        <img src="../<?php echo htmlspecialchars($ticket['requester_profile']); ?>" class="rounded-circle shadow-sm border border-2 border-white" style="width: 70px; height: 70px; object-fit: cover;">
                                    <?php else: ?><div class="bg-success bg-opacity-10 text-success rounded-circle d-inline-flex align-items-center justify-content-center shadow-sm" style="width: 70px; height: 70px;"><i class="fas fa-user-circle fa-2x"></i></div><?php endif; ?>
                                </div>
                                <h6 class="fw-bold text-dark mb-1 small"><?php echo htmlspecialchars($ticket['requester_name']); ?></h6>
                                <p class="text-muted extra-small mb-3"><?php echo htmlspecialchars($ticket['requester_email']); ?></p>
                                <div class="text-start extra-small border-top pt-3">
                                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">User ID:</span><span class="fw-medium">#<?php echo htmlspecialchars($ticket['requester_id_number'] ?: 'N/A'); ?></span></div>
                                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">User Type:</span><span class="fw-medium"><?php echo htmlspecialchars($ticket['requester_user_type'] ?? 'N/A'); ?></span></div>
                                    <div class="d-flex justify-content-between mb-2"><span class="text-muted">Campus:</span><span class="fw-medium"><?php echo htmlspecialchars($ticket['requester_campus_name'] ?? 'N/A'); ?></span></div>
                                    <div class="d-flex justify-content-between"><span class="text-muted">Created:</span><span class="fw-medium text-dark"><?php echo date('M d, Y', strtotime($ticket['created_at'])); ?></span></div>
                                </div>
                            </div>
                        </div>

                        <div class="card shadow-sm">
                            <div class="card-header bg-white border-0 d-flex justify-content-between align-items-center">
                                <h6 class="mb-0 fw-bold small text-uppercase">Status History</h6>
                                <i class="fas fa-history text-muted"></i>
                            </div>
                            <div class="card-body p-0">
                                <div class="list-group list-group-flush custom-scrollbar" style="max-height: 250px; overflow-y: auto;">
                                    <?php
                                    $stmt = $pdo->prepare("SELECT tsh.*, CONCAT(u.first_name, ' ', u.last_name) as name FROM ticket_status_history tsh LEFT JOIN users u ON tsh.changed_by = u.id WHERE tsh.ticket_id = ? ORDER BY tsh.created_at DESC");
                                    $stmt->execute([$ticket_id]);
                                    $history = $stmt->fetchAll();
                                    foreach ($history as $h): ?>
                                        <div class="list-group-item px-3 py-2 border-light">
                                            <div class="d-flex justify-content-between small"><span class="fw-bold text-success"><?php echo ucfirst($h['new_status']); ?></span><span class="text-muted" style="font-size: 0.6rem;"><?php echo date('M j, g:i A', strtotime($h['created_at'])); ?></span></div>
                                            <div class="extra-small text-muted"><?php echo htmlspecialchars($h['name']); ?></div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div class="modal fade" id="imageModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0">
                <div class="modal-header border-0">
                    <h5 class="modal-title" id="imageModalTitle"></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center"><img id="imageModalImg" src="" class="img-fluid rounded shadow"></div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="overrideModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content border-0 shadow">
                <div class="modal-body text-center p-4">
                    <div id="overrideModalIcon" class="mb-3"></div>
                    <h6 class="fw-bold text-dark mb-2" id="overrideModalTitle"></h6>
                    <p class="text-muted small mb-4" id="overrideModalMessage"></p>
                    <button type="button" class="btn btn-light rounded-3 w-100 fw-bold" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function showImageModal(src, title) {
            document.getElementById('imageModalImg').src = src;
            document.getElementById('imageModalTitle').textContent = title;
            const modalEl = document.getElementById('imageModal');
            let modal = bootstrap.Modal.getInstance(modalEl);
            if (!modal) {
                modal = new bootstrap.Modal(modalEl);
            }
            modal.show();
        }

        document.addEventListener('DOMContentLoaded', () => {
            document.body.style.opacity = '1';
            <?php if ($override_success): ?>
                document.getElementById('overrideModalIcon').innerHTML = '<div class="bg-success bg-opacity-10 text-success rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 60px; height: 60px;"><i class="fas fa-check fa-2x"></i></div>';
                document.getElementById('overrideModalTitle').innerText = 'Success!';
                document.getElementById('overrideModalMessage').innerText = '<?php echo addslashes($override_success); ?>';
                new bootstrap.Modal(document.getElementById('overrideModal')).show();
            <?php elseif (isset($_POST['admin_update']) && isset($error)): ?>
                document.getElementById('overrideModalIcon').innerHTML = '<div class="bg-danger bg-opacity-10 text-danger rounded-circle d-inline-flex align-items-center justify-content-center" style="width: 60px; height: 60px;"><i class="fas fa-times fa-2x"></i></div>';
                document.getElementById('overrideModalTitle').innerText = 'Override Failed';
                document.getElementById('overrideModalMessage').innerText = '<?php echo addslashes($error); ?>';
                new bootstrap.Modal(document.getElementById('overrideModal')).show();
            <?php endif; ?>
        });
    </script>
</body>

</html>