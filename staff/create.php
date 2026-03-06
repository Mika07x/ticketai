<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'staff') {
    header('Location: ../login.php');
    exit;
}

if (isset($_GET['action']) && $_GET['action'] == 'get_subcategories' && isset($_GET['category_id'])) {
    header('Content-Type: application/json');
    try {
        $stmt = $pdo->prepare("
            SELECT id, name 
            FROM service_subcategories 
            WHERE category_id = ? AND is_active = 1 
            ORDER BY name
        ");
        $stmt->execute([$_GET['category_id']]);
        $subcategories = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo json_encode($subcategories);
    } catch (PDOException $e) {
        echo json_encode([]);
    }
    exit;
}

if (isset($_GET['action']) && $_GET['action'] == 'get_recommendations') {
    header('Content-Type: application/json');
    $title = strtolower($_POST['title'] ?? '');
    $description = strtolower($_POST['description'] ?? '');
    $category_id = $_POST['category_id'] ?? null;
    $subcategory_id = $_POST['subcategory_id'] ?? null;

    $category_name = '';
    $subcategory_name = '';

    if ($category_id) {
        $stmt = $pdo->prepare("SELECT name FROM service_categories WHERE id = ?");
        $stmt->execute([$category_id]);
        $category_name = strtolower($stmt->fetchColumn() ?: '');
    }

    if ($subcategory_id) {
        $stmt = $pdo->prepare("SELECT name FROM service_subcategories WHERE id = ?");
        $stmt->execute([$subcategory_id]);
        $subcategory_name = strtolower($stmt->fetchColumn() ?: '');
    }

    $combined_text = $title . ' ' . $description . ' ' . $category_name . ' ' . $subcategory_name;
    $recommendations = [];

    if (preg_match('/scholarship|financial aid|grant|discount|tuition|payment|fee/i', $combined_text)) {
        $recommendations = [
            "Verify your current enrollment/employment status and ensure all prerequisite documents are submitted.",
            "Check the official portal for announcements regarding application or payment deadlines.",
            "Ensure you have no pending academic or financial accountabilities.",
            "Prepare your ID number and related financial forms for faster processing."
        ];
    } elseif (preg_match('/enrollment|register|grade|transcript|clearance|diploma|academic|record/i', $combined_text)) {
        $recommendations = [
            "Ensure you have cleared all previous accountabilities with relevant offices.",
            "Double-check the official calendar for specific processing deadlines.",
            "If requesting official documents, prepare a valid ID and any required forms/fees.",
            "Verify that all necessary grades or clearances have been posted to your account."
        ];
    } elseif (preg_match('/payroll|salary|leave|absence|benefits|human resources|hr|employee/i', $combined_text)) {
        $recommendations = [
            "Verify your DTR (Daily Time Record) for any missed logs or discrepancies.",
            "Ensure that any leave requests were properly filed and approved by your immediate supervisor.",
            "Check the portal for recent memos regarding schedules, cut-offs, or benefit updates.",
            "Have your employee ID number ready for reference."
        ];
    } elseif (preg_match('/network|internet|wi-fi|wifi|connection|disconnect|router/i', $combined_text)) {
        $recommendations = [
            "Restart your computer and check if the connection restores.",
            "Disconnect and reconnect to the Wi-Fi network.",
            "Check if the ethernet cable is securely plugged into your device and the wall port.",
            "Verify if other users in the same room are experiencing the same issue."
        ];
    } elseif (preg_match('/password|login|account|access|locked|credential/i', $combined_text)) {
        $recommendations = [
            "Ensure your Caps Lock key is turned off.",
            "Try clearing your browser cache and cookies, then attempt to log in again.",
            "Use the 'Forgot Password' option if available to reset your credentials.",
            "Verify you are using the correct organizational email address."
        ];
    } elseif (preg_match('/printer|print|ink|paper|jam|scanner/i', $combined_text)) {
        $recommendations = [
            "Check the printer screen for specific error codes or paper jam locations.",
            "Ensure the printer has sufficient paper and is turned on.",
            "Cancel all pending print jobs in your queue and restart the printer.",
            "Verify that the printer is properly connected to the network or your computer."
        ];
    } elseif (preg_match('/hardware|computer|laptop|screen|monitor|keyboard|mouse|power|cpu/i', $combined_text)) {
        $recommendations = [
            "Check that all power cables are securely plugged into the outlet and the device.",
            "If the device is unresponsive, hold the power button for 10 seconds to force a restart.",
            "Try unplugging and reconnecting external devices (mouse, keyboard, monitor).",
            "Ensure the monitor is turned on and the correct input source is selected."
        ];
    } elseif (preg_match('/software|app|system|program|error|crash|update|install/i', $combined_text)) {
        $recommendations = [
            "Close the application completely and try opening it again.",
            "Save your work, restart your computer, and check if the issue persists.",
            "Take a screenshot or write down the exact error message/code shown.",
            "Ensure your operating system and the software are updated to the latest versions."
        ];
    } elseif (preg_match('/ac|aircon|air condition|fan|cooling|hvac/i', $combined_text)) {
        $recommendations = [
            "Check if the remote has batteries and is set to the correct cooling mode.",
            "Ensure all windows and doors in the room are completely closed.",
            "Verify that the AC unit is plugged into a working power outlet."
        ];
    } elseif (preg_match('/light|electrical|bulb|outlet|power|switch/i', $combined_text)) {
        $recommendations = [
            "Do not attempt to fix exposed wires or electrical panels yourself.",
            "Check if other appliances work in the same outlet to rule out device failure.",
            "If there is a burning smell or sparks, immediately isolate the area and wait for staff."
        ];
    } elseif (preg_match('/plumbing|water|leak|sink|toilet|pipe|clog/i', $combined_text)) {
        $recommendations = [
            "If it is a major leak, attempt to shut off the local water valve if visible and safe.",
            "Place a bucket or towels to prevent water damage to surrounding equipment.",
            "Do not use electrical devices near the water leak."
        ];
    } else {
        $recommendations = [
            "Please provide specific details, error messages, or reference numbers related to your request.",
            "If this is an urgent matter, clearly state 'URGENT' in your description.",
            "Attach any relevant screenshots, documents, or photos that can help us understand the issue.",
            "Keep your contact lines open in case the assigned personnel needs to reach out for clarification."
        ];
    }

    echo json_encode(['recommendations' => $recommendations]);
    exit;
}

$user_id = $_SESSION['user_id'];
$error = '';
$success = '';

$user_info = [];
try {
    $stmt = $pdo->prepare("
        SELECT u.*, c.name as campus_name, d.name as department_name 
        FROM users u 
        LEFT JOIN campuses c ON u.campus_id = c.id 
        LEFT JOIN departments d ON u.department_id = d.id 
        WHERE u.id = ?
    ");
    $stmt->execute([$user_id]);
    $user_info = $stmt->fetch();
} catch (PDOException $e) {
    $error = 'Failed to load user information.';
}

$departments = [];
$categories = [];
$locations = [];

try {
    $stmt = $pdo->query("SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name");
    $departments = $stmt->fetchAll();

    $stmt = $pdo->query("SELECT id, name, department_id FROM service_categories WHERE is_active = 1 ORDER BY name");
    $categories = $stmt->fetchAll();

    if ($user_info['campus_id']) {
        $stmt = $pdo->prepare("SELECT id, name, description FROM locations WHERE (campus_id = ? OR campus_id IS NULL) AND is_active = 1 ORDER BY name");
        $stmt->execute([$user_info['campus_id']]);
    } else {
        $stmt = $pdo->prepare("SELECT id, name, description FROM locations WHERE is_active = 1 ORDER BY name");
        $stmt->execute();
    }
    $locations = $stmt->fetchAll();
} catch (PDOException $e) {
    $locations = [];
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $title = trim($_POST['title']);
    $description = trim($_POST['description']);
    $category_id = $_POST['category_id'];
    $subcategory_id = !empty($_POST['subcategory_id']) ? $_POST['subcategory_id'] : null;
    $location_id = $_POST['location_id'];

    if (empty($title) || empty($description) || empty($category_id) || empty($location_id)) {
        $error = 'Please fill in all required fields.';
    } else {
        try {
            $ticket_number = generateTicketNumber($pdo);

            $stmt = $pdo->prepare("SELECT department_id FROM service_categories WHERE id = ?");
            $stmt->execute([$category_id]);
            $category = $stmt->fetch();

            if (!$category) {
                throw new Exception("Invalid category selected.");
            }

            $department_id = $category['department_id'];

            if (empty($department_id)) {
                throw new Exception("Category does not have an assigned department.");
            }

            $priority = 'medium';

            $recommendations_list = getTicketRecommendations($title, $description, $category_id, $pdo);
            $recommendations_text = implode("\n", $recommendations_list);

            $estimated_days = calculateEstimatedDaysToSolve($priority, $category_id, $pdo);
            $resolution_type = $_POST['resolution_type'] ?? 'online';
            $ai_analysis = "Ticket submitted by staff. AI analysis pending for priority and routing.";

            $columns_exist = false;
            try {
                $check_stmt = $pdo->query("SHOW COLUMNS FROM tickets LIKE 'resolution_type'");
                $columns_exist = $check_stmt->rowCount() > 0;
            } catch (PDOException $e) {
                $columns_exist = false;
            }

            if ($columns_exist) {
                $stmt = $pdo->prepare("
                    INSERT INTO tickets (ticket_number, title, description, category_id, subcategory_id, 
                                       location_id, priority, status, requester_id, department_id, ai_analysis,
                                       resolution_type, estimated_days_to_solve, recommendations) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'new', ?, ?, ?, ?, ?, ?)
                ");

                $result = $stmt->execute([
                    $ticket_number,
                    $title,
                    $description,
                    $category_id,
                    $subcategory_id,
                    $location_id,
                    $priority,
                    $user_id,
                    $department_id,
                    $ai_analysis,
                    $resolution_type,
                    $estimated_days,
                    $recommendations_text
                ]);
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO tickets (ticket_number, title, description, category_id, subcategory_id, 
                                       location_id, priority, status, requester_id, department_id, ai_analysis) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, 'new', ?, ?, ?)
                ");

                $result = $stmt->execute([
                    $ticket_number,
                    $title,
                    $description,
                    $category_id,
                    $subcategory_id,
                    $location_id,
                    $priority,
                    $user_id,
                    $department_id,
                    $ai_analysis
                ]);
            }

            if ($result) {
                $ticket_id = $pdo->lastInsertId();
                $upload_errors = [];
                $upload_dir = '../uploads/tickets/';
                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                if (!empty($_FILES['image_attachments']['name'][0])) {
                    foreach ($_FILES['image_attachments']['tmp_name'] as $key => $tmp_name) {
                        if ($_FILES['image_attachments']['error'][$key] == 0) {
                            try {
                                $file_info = [
                                    'name' => $_FILES['image_attachments']['name'][$key],
                                    'tmp_name' => $tmp_name,
                                    'size' => $_FILES['image_attachments']['size'][$key],
                                    'error' => $_FILES['image_attachments']['error'][$key]
                                ];

                                if ($file_info['size'] > 100 * 1024 * 1024) {
                                    $upload_errors[] = "Image file {$file_info['name']} exceeds 100MB limit";
                                    continue;
                                }

                                $upload_result = uploadFile($file_info, $upload_dir, 'image');

                                $stmt = $pdo->prepare("
                                    INSERT INTO ticket_attachments 
                                    (ticket_id, filename, original_filename, file_path, file_size, mime_type, attachment_type, uploaded_by) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                                ");
                                $stmt->execute([
                                    $ticket_id,
                                    $upload_result['filename'],
                                    $upload_result['original_filename'],
                                    $upload_result['file_path'],
                                    $upload_result['file_size'],
                                    $upload_result['mime_type'],
                                    'image',
                                    $user_id
                                ]);
                            } catch (Exception $e) {
                                $upload_errors[] = "Failed to upload image: {$file_info['name']}";
                            }
                        }
                    }
                }

                if (!empty($_FILES['video_attachments']['name'][0])) {
                    foreach ($_FILES['video_attachments']['tmp_name'] as $key => $tmp_name) {
                        if ($_FILES['video_attachments']['error'][$key] == 0) {
                            try {
                                $file_info = [
                                    'name' => $_FILES['video_attachments']['name'][$key],
                                    'tmp_name' => $tmp_name,
                                    'size' => $_FILES['video_attachments']['size'][$key],
                                    'error' => $_FILES['video_attachments']['error'][$key]
                                ];

                                if ($file_info['size'] > 100 * 1024 * 1024) {
                                    $upload_errors[] = "Video file {$file_info['name']} exceeds 100MB limit";
                                    continue;
                                }

                                $upload_result = uploadFile($file_info, $upload_dir, 'video');

                                $stmt = $pdo->prepare("
                                    INSERT INTO ticket_attachments 
                                    (ticket_id, filename, original_filename, file_path, file_size, mime_type, attachment_type, uploaded_by) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                                ");
                                $stmt->execute([
                                    $ticket_id,
                                    $upload_result['filename'],
                                    $upload_result['original_filename'],
                                    $upload_result['file_path'],
                                    $upload_result['file_size'],
                                    $upload_result['mime_type'],
                                    'video',
                                    $user_id
                                ]);
                            } catch (Exception $e) {
                                $upload_errors[] = "Failed to upload video: {$file_info['name']}";
                            }
                        }
                    }
                }

                if (!empty($_FILES['document_attachments']['name'][0])) {
                    foreach ($_FILES['document_attachments']['tmp_name'] as $key => $tmp_name) {
                        if ($_FILES['document_attachments']['error'][$key] == 0) {
                            try {
                                $file_info = [
                                    'name' => $_FILES['document_attachments']['name'][$key],
                                    'tmp_name' => $tmp_name,
                                    'size' => $_FILES['document_attachments']['size'][$key],
                                    'error' => $_FILES['document_attachments']['error'][$key]
                                ];

                                if ($file_info['size'] > 100 * 1024 * 1024) {
                                    $upload_errors[] = "Document file {$file_info['name']} exceeds 100MB limit";
                                    continue;
                                }

                                $upload_result = uploadFile($file_info, $upload_dir, 'document');

                                $stmt = $pdo->prepare("
                                    INSERT INTO ticket_attachments 
                                    (ticket_id, filename, original_filename, file_path, file_size, mime_type, attachment_type, uploaded_by) 
                                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                                ");
                                $stmt->execute([
                                    $ticket_id,
                                    $upload_result['filename'],
                                    $upload_result['original_filename'],
                                    $upload_result['file_path'],
                                    $upload_result['file_size'],
                                    $upload_result['mime_type'],
                                    'document',
                                    $user_id
                                ]);
                            } catch (Exception $e) {
                                $upload_errors[] = "Failed to upload document: {$file_info['name']}";
                            }
                        }
                    }
                }

                $stmt = $pdo->prepare("
                    SELECT id FROM users 
                    WHERE department_id = ? AND role IN ('staff', 'department_admin') AND is_active = 1
                ");
                $stmt->execute([$department_id]);
                $staff_members = $stmt->fetchAll();

                foreach ($staff_members as $staff) {
                    sendNotification(
                        $pdo,
                        $staff['id'],
                        $ticket_id,
                        'New Ticket Assigned',
                        "A new ticket #{$ticket_number} has been submitted: {$title}",
                        'ticket_created'
                    );
                }

                $success_message = "Ticket #{$ticket_number} has been created successfully!";
                if (!empty($upload_errors)) {
                    $success_message .= " Note: " . implode(", ", $upload_errors);
                }
                $success = $success_message;

                $_POST = [];
            } else {
                $error = 'Failed to create ticket. Please try again.';
            }
        } catch (PDOException $e) {
            $error = 'Failed to create ticket: ' . $e->getMessage();
            error_log("Ticket creation error: " . $e->getMessage());
        } catch (Exception $e) {
            $error = $e->getMessage();
            error_log("Ticket creation error: " . $e->getMessage());
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create New Service Request - ServiceLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <style>
        :root {
            --primary-color: #5a4ad1;
            --bg-color: #f4f7fa;
        }

        html,
        body {
            min-height: 100vh;
            overflow-x: hidden;
            overflow-y: auto;
            background-color: var(--bg-color);
            margin: 0;
            padding: 0;
            font-family: 'Inter', sans-serif;
        }

        @media (min-width: 769px) {
            .dashboard-content {
                display: flex;
                flex-direction: column;
            }

            .scrollable-wrapper {
                flex-grow: 1;
                padding-right: 4px;
            }
        }

        @media (max-width: 768px) {
            .scrollable-wrapper {
                overflow-y: visible;
            }
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: transparent;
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

        .card-header {
            background-color: transparent;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            padding: 1.25rem 1.5rem;
        }

        .form-control,
        .form-select {
            border-radius: 0.5rem;
            border: 1px solid #dee2e6;
            font-size: 0.875rem;
            padding: 0.6rem 0.75rem;
        }

        .form-control:focus,
        .form-select:focus {
            box-shadow: 0 0 0 0.25rem rgba(90, 74, 209, 0.25);
            border-color: var(--primary-color);
        }

        .modal-content {
            border-radius: 1rem;
            border: none;
        }
    </style>
</head>

<body>
    <?php include 'includes/top_nav.php'; ?>
    <div class="container-fluid p-0">
        <?php include 'includes/sidebar.php'; ?>
        <main class="dashboard-content">
            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center"><i class="fas fa-plus-circle text-success me-2"></i>New Service Request</h1>
                <div class="d-flex gap-2"><a href="tickets.php" class="btn btn-sm btn-light border rounded-3 shadow-sm text-secondary fw-medium px-3"><i class="fas fa-arrow-left me-1"></i> Back to Requests</a></div>
            </div>

            <?php if ($error): ?><div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm rounded-3 flex-shrink-0" role="alert"><i class="fas fa-exclamation-circle me-2"></i><?php echo htmlspecialchars($error); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>
            <?php if ($success): ?><div class="alert alert-success alert-dismissible fade show border-0 shadow-sm rounded-3 flex-shrink-0" role="alert"><i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success); ?><div class="mt-2"><a href="tickets.php" class="btn btn-success btn-sm rounded-pill px-3 shadow-sm me-2">View Requests</a><a href="dashboard.php" class="btn btn-outline-success btn-sm rounded-pill px-3 shadow-sm">Go to Dashboard</a></div><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif; ?>

            <div class="scrollable-wrapper custom-scrollbar pb-3">
                <div class="row g-4">
                    <div class="col-lg-8">
                        <div class="card border-0 shadow-sm mb-4">
                            <div class="card-body p-3 bg-light rounded-3 border">
                                <div class="row g-3 small">
                                    <div class="col-md-4"><span class="text-muted fw-semibold text-uppercase d-block" style="font-size: 0.65rem;">Requester</span><span class="text-dark fw-medium"><?php echo htmlspecialchars($user_info['first_name'] . ' ' . $user_info['last_name']); ?> (<?php echo htmlspecialchars($user_info['user_number'] ?? 'N/A'); ?>)</span></div>
                                    <div class="col-md-4"><span class="text-muted fw-semibold text-uppercase d-block" style="font-size: 0.65rem;">Location</span><span class="text-dark fw-medium"><?php echo htmlspecialchars($user_info['campus_name'] ?? 'Not specified'); ?></span></div>
                                    <div class="col-md-4"><span class="text-muted fw-semibold text-uppercase d-block" style="font-size: 0.65rem;">User Type</span><span class="text-dark fw-medium"><?php echo htmlspecialchars($user_info['user_type'] ?? 'Not specified'); ?></span></div>
                                </div>
                            </div>
                        </div>

                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white border-bottom-0 pt-4 pb-0 px-4">
                                <h6 class="fw-bold text-dark mb-0">Request Details</h6>
                            </div>
                            <div class="card-body p-4">
                                <form method="POST" enctype="multipart/form-data" id="ticketForm">
                                    <div class="mb-4"><label for="title" class="form-label text-muted small fw-semibold mb-1">Request Title <span class="text-danger">*</span></label><input type="text" class="form-control" id="title" name="title" value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>" placeholder="What is the issue or request?" required></div>
                                    <div class="row g-3 mb-4">
                                        <div class="col-md-4"><label for="category_id" class="form-label text-muted small fw-semibold mb-1">Category <span class="text-danger">*</span></label><select class="form-select" id="category_id" name="category_id" required>
                                                <option value="">Select Category</option><?php $categories_by_dept = [];
                                                                                            foreach ($categories as $category) {
                                                                                                $dept_id = $category['department_id'];
                                                                                                if (!isset($categories_by_dept[$dept_id])) $categories_by_dept[$dept_id] = [];
                                                                                                $categories_by_dept[$dept_id][] = $category;
                                                                                            }
                                                                                            foreach ($departments as $dept): if (isset($categories_by_dept[$dept['id']])): ?><optgroup label="<?php echo htmlspecialchars($dept['name']); ?>"><?php foreach ($categories_by_dept[$dept['id']] as $category): ?><option value="<?php echo $category['id']; ?>" <?php echo (($_POST['category_id'] ?? '') == $category['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($category['name']); ?></option><?php endforeach; ?></optgroup><?php endif;
                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            endforeach; ?>
                                            </select></div>
                                        <div class="col-md-4"><label for="subcategory_id" class="form-label text-muted small fw-semibold mb-1">Subcategory</label><select class="form-select" id="subcategory_id" name="subcategory_id">
                                                <option value="">Select sub category</option>
                                            </select></div>
                                        <div class="col-md-4"><label for="location_id" class="form-label text-muted small fw-semibold mb-1">Room/Location <span class="text-danger">*</span></label><select class="form-select" id="location_id" name="location_id" required>
                                                <option value="">Select location</option><?php foreach ($locations as $location): ?><option value="<?php echo $location['id']; ?>" <?php echo (($_POST['location_id'] ?? '') == $location['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($location['name']); ?></option><?php endforeach; ?>
                                            </select></div>
                                    </div>
                                    <div class="mb-4"><label for="description" class="form-label text-muted small fw-semibold mb-1">Detailed Description <span class="text-danger">*</span></label><textarea class="form-control" id="description" name="description" rows="5" placeholder="Provide as much detail as possible..." required><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea></div>
                                    <div class="alert alert-warning border-0 bg-warning bg-opacity-10 mb-4 rounded-3" id="recommendations_section" style="display: none;">
                                        <h6 class="alert-heading fw-bold mb-2 text-dark" style="font-size: 0.9rem;"><i class="fas fa-lightbulb me-2 text-warning"></i>Recommended Fixes</h6>
                                        <div id="recommendations_list" class="small text-dark mb-3"></div>
                                        <div class="form-check"><input class="form-check-input" type="checkbox" id="recommendations_tried" name="recommendations_tried"><label class="form-check-label small fw-medium" for="recommendations_tried">I have tried these steps and the issue persists</label></div>
                                    </div>
                                    <div class="mb-4"><label class="form-label text-muted small fw-semibold mb-1 d-block">Preferred Resolution Method <span class="text-danger">*</span></label>
                                        <div class="btn-group w-100 shadow-sm" role="group"><input type="radio" class="btn-check" name="resolution_type" id="resolution_online" value="online" checked><label class="btn btn-outline-primary py-2 fw-medium" for="resolution_online"><i class="fas fa-laptop me-2"></i> Online / Remote</label><input type="radio" class="btn-check" name="resolution_type" id="resolution_onsite" value="onsite"><label class="btn btn-outline-primary py-2 fw-medium" for="resolution_onsite"><i class="fas fa-tools me-2"></i> On-Site Visit</label></div>
                                    </div>
                                    <div class="card bg-light border-0 mb-4">
                                        <div class="card-body p-3">
                                            <h6 class="fw-bold text-dark mb-3" style="font-size: 0.85rem;">Attachments (Max 100MB each)</h6>
                                            <div class="row g-3">
                                                <div class="col-md-4"><label class="form-label text-muted small fw-semibold mb-1"><i class="fas fa-image text-success me-1"></i> Images</label>
                                                    <div id="image_attachments_container">
                                                        <div class="image-attachment-item mb-2"><input type="file" class="form-control form-control-sm" name="image_attachments[]" accept=".jpg,.jpeg,.png,.gif,.bmp,.webp"></div>
                                                    </div><button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-success fw-medium" onclick="addImageAttachment()"><i class="fas fa-plus-circle me-1"></i> Add Image</button>
                                                </div>
                                                <div class="col-md-4"><label class="form-label text-muted small fw-semibold mb-1"><i class="fas fa-video text-danger me-1"></i> Videos</label>
                                                    <div id="video_attachments_container">
                                                        <div class="video-attachment-item mb-2"><input type="file" class="form-control form-control-sm" name="video_attachments[]" accept=".mp4,.avi,.mov,.wmv,.flv,.webm,.mkv"></div>
                                                    </div><button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-danger fw-medium" onclick="addVideoAttachment()"><i class="fas fa-plus-circle me-1"></i> Add Video</button>
                                                </div>
                                                <div class="col-md-4"><label class="form-label text-muted small fw-semibold mb-1"><i class="fas fa-file-alt text-primary me-1"></i> Documents</label>
                                                    <div id="document_attachments_container">
                                                        <div class="document-attachment-item mb-2"><input type="file" class="form-control form-control-sm" name="document_attachments[]" accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,.rtf,.odt,.ods"></div>
                                                    </div><button type="button" class="btn btn-link btn-sm text-decoration-none p-0 text-primary fw-medium" onclick="addDocumentAttachment()"><i class="fas fa-plus-circle me-1"></i> Add File</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex gap-3 pt-3 border-top"><button type="button" class="btn btn-primary rounded-3 px-4 fw-bold shadow-sm" id="previewBtn"><i class="fas fa-eye me-2"></i> Preview Request</button><button type="button" class="btn btn-light border text-secondary rounded-3 px-4 fw-medium shadow-sm" id="clearAllBtn">Clear All</button></div>
                                </form>
                            </div>
                        </div>
                    </div>
                    <div class="col-lg-4">
                        <div class="card border-0 shadow-sm mb-4">
                            <div class="card-header bg-white">
                                <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-question-circle text-success me-2"></i> Submission Tips</h6>
                            </div>
                            <div class="card-body p-4 pt-3">
                                <ul class="list-group list-group-flush small">
                                    <li class="list-group-item bg-transparent px-0 py-3 border-light">
                                        <div class="fw-bold text-dark mb-1">Be Specific</div>
                                        <div class="text-muted">Include error codes, exact room numbers, and asset tags if applicable.</div>
                                    </li>
                                    <li class="list-group-item bg-transparent px-0 py-3 border-light">
                                        <div class="fw-bold text-dark mb-1">Visual Evidence</div>
                                        <div class="text-muted">Attachments help our technical staff diagnose issues faster without redundant visits.</div>
                                    </li>
                                    <li class="list-group-item bg-transparent px-0 py-3 border-light">
                                        <div class="fw-bold text-dark mb-1">Smart Fixes</div>
                                        <div class="text-muted">Always check the auto-suggested fixes. They can often solve common problems immediately.</div>
                                    </li>
                                </ul>
                            </div>
                        </div>
                        <div class="card border-0 shadow-sm">
                            <div class="card-header bg-white">
                                <h6 class="mb-0 fw-bold text-dark"><i class="fas fa-history text-secondary me-2"></i> Recent History</h6>
                            </div>
                            <div class="card-body p-4 pt-3"><?php try {
                                                                $stmt = $pdo->prepare("SELECT ticket_number, title, status FROM tickets WHERE requester_id = ? ORDER BY created_at DESC LIMIT 3");
                                                                $stmt->execute([$user_id]);
                                                                $recent = $stmt->fetchAll();
                                                                if ($recent): foreach ($recent as $r): ?><div class="mb-3 pb-2 border-bottom border-light last-child-border-0">
                                                <div class="d-flex justify-content-between align-items-start mb-1"><span class="text-muted fw-bold" style="font-size: 0.7rem;"><?php echo htmlspecialchars($r['ticket_number']); ?></span><span class="badge bg-<?php echo getStatusColor($r['status']); ?> px-2" style="font-size: 0.6rem;"><?php echo ucfirst($r['status']); ?></span></div>
                                                <div class="text-dark fw-medium text-truncate small"><?php echo htmlspecialchars($r['title']); ?></div>
                                            </div><?php endforeach;
                                                                else: ?><p class="text-muted small text-center mb-0 py-3">No recent submissions.</p><?php endif;
                                                                                                                                                } catch (PDOException $e) {
                                                                                                                                                } ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>

    <div class="modal fade" id="previewModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-bottom-0">
                    <h5 class="modal-title fw-bold">Review Your Submission</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4 pt-0">
                    <div class="p-3 bg-light rounded-3 border mb-4">
                        <div class="row g-3">
                            <div class="col-md-6"><small class="text-muted d-block fw-semibold text-uppercase" style="font-size: 0.6rem;">Title</small><span id="preview-title" class="fw-bold"></span></div>
                            <div class="col-md-6"><small class="text-muted d-block fw-semibold text-uppercase" style="font-size: 0.6rem;">Category</small><span id="preview-category"></span></div>
                            <div class="col-md-6"><small class="text-muted d-block fw-semibold text-uppercase" style="font-size: 0.6rem;">Subcategory</small><span id="preview-subcategory"></span></div>
                            <div class="col-md-6"><small class="text-muted d-block fw-semibold text-uppercase" style="font-size: 0.6rem;">Location</small><span id="preview-location"></span></div>
                        </div>
                    </div>
                    <div class="mb-4"><small class="text-muted d-block fw-semibold text-uppercase mb-2" style="font-size: 0.6rem;">Description</small>
                        <div class="p-3 border rounded-3 bg-white" id="preview-description" style="white-space: pre-wrap; font-size: 0.9rem;"></div>
                    </div>
                    <div><small class="text-muted d-block fw-semibold text-uppercase mb-2" style="font-size: 0.6rem;">Attachments</small>
                        <div id="preview-attachments" class="row g-2"></div>
                    </div>
                </div>
                <div class="modal-footer bg-light border-0"><button type="button" class="btn btn-link text-secondary text-decoration-none" data-bs-dismiss="modal">Edit Details</button><button type="button" class="btn btn-success rounded-3 px-4 fw-bold" id="confirmSubmit">Confirm & Submit</button></div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="clearAllModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header border-bottom-0 pb-0"><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body text-center p-4">
                    <div class="bg-warning bg-opacity-10 text-warning rounded-circle d-inline-flex align-items-center justify-content-center mb-3" style="width: 60px; height: 60px;"><i class="fas fa-eraser fa-2x"></i></div>
                    <h5 class="fw-bold text-dark">Clear all fields?</h5>
                    <p class="text-muted small">This will reset the entire form and remove all selected attachments. This action cannot be undone.</p>
                </div>
                <div class="modal-footer border-0 pt-0 justify-content-center pb-4"><button type="button" class="btn btn-light rounded-3 px-4" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-danger rounded-3 px-4 fw-bold" id="confirmClearAll">Yes, Clear All</button></div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.body.style.opacity = '0';
            document.body.style.transition = 'opacity 0.3s ease-in-out';
            setTimeout(function() {
                document.body.style.opacity = '1';
            }, 50);
            document.getElementById('title').focus();
        });

        function validateFileSize(files, maxSize = 100 * 1024 * 1024) {
            for (let file of files) {
                if (file.size > maxSize) {
                    alert(`File "${file.name}" is too large. Maximum size is 100MB.`);
                    return false;
                }
            }
            return true;
        }

        function addImageAttachment() {
            const container = document.getElementById('image_attachments_container');
            const newItem = document.createElement('div');
            newItem.className = 'image-attachment-item mb-2';
            newItem.innerHTML = `<div class="input-group"><input type="file" class="form-control form-control-sm" name="image_attachments[]" accept=".jpg,.jpeg,.png,.gif,.bmp,.webp"><button type="button" class="btn btn-outline-danger btn-sm" onclick="this.parentElement.parentElement.remove()"><i class="fas fa-times"></i></button></div>`;
            container.appendChild(newItem);
        }

        function addVideoAttachment() {
            const container = document.getElementById('video_attachments_container');
            const newItem = document.createElement('div');
            newItem.className = 'video-attachment-item mb-2';
            newItem.innerHTML = `<div class="input-group"><input type="file" class="form-control form-control-sm" name="video_attachments[]" accept=".mp4,.avi,.mov,.wmv,.flv,.webm,.mkv"><button type="button" class="btn btn-outline-danger btn-sm" onclick="this.parentElement.parentElement.remove()"><i class="fas fa-times"></i></button></div>`;
            container.appendChild(newItem);
        }

        function addDocumentAttachment() {
            const container = document.getElementById('document_attachments_container');
            const newItem = document.createElement('div');
            newItem.className = 'document-attachment-item mb-2';
            newItem.innerHTML = `<div class="input-group"><input type="file" class="form-control form-control-sm" name="document_attachments[]" accept=".pdf,.doc,.docx,.xls,.xlsx,.txt,.rtf,.odt,.ods"><button type="button" class="btn btn-outline-danger btn-sm" onclick="this.parentElement.parentElement.remove()"><i class="fas fa-times"></i></button></div>`;
            container.appendChild(newItem);
        }

        function updateRecommendations() {
            const title = document.getElementById('title').value;
            const description = document.getElementById('description').value;
            const categoryId = document.getElementById('category_id').value;
            const subcategoryId = document.getElementById('subcategory_id').value;

            if (!title && !description && !categoryId) {
                document.getElementById('recommendations_section').style.display = 'none';
                return;
            }
            const formData = new URLSearchParams();
            formData.append('title', title);
            formData.append('description', description);
            formData.append('category_id', categoryId);
            formData.append('subcategory_id', subcategoryId);

            fetch('?action=get_recommendations', {
                    method: 'POST',
                    body: formData
                })
                .then(r => r.json())
                .then(data => {
                    const section = document.getElementById('recommendations_section');
                    const list = document.getElementById('recommendations_list');
                    if (data.recommendations && data.recommendations.length > 0) {
                        list.innerHTML = '<ul class="ps-3 mb-0">' + data.recommendations.map(r => `<li>${r}</li>`).join('') + '</ul>';
                        section.style.display = 'block';
                    } else {
                        section.style.display = 'none';
                    }
                });
        }

        document.getElementById('category_id').addEventListener('change', function() {
            const id = this.value;
            const sub = document.getElementById('subcategory_id');
            sub.innerHTML = '<option value="">Loading...</option>';
            if (id) {
                fetch(`?action=get_subcategories&category_id=${id}`)
                    .then(r => r.json())
                    .then(data => {
                        sub.innerHTML = '<option value="">Select sub category</option>';
                        data.forEach(s => {
                            const opt = document.createElement('option');
                            opt.value = s.id;
                            opt.textContent = s.name;
                            sub.appendChild(opt);
                        });
                    });
            }
            updateRecommendations();
        });

        document.getElementById('subcategory_id').addEventListener('change', updateRecommendations);
        document.getElementById('title').addEventListener('input', updateRecommendations);
        document.getElementById('description').addEventListener('input', updateRecommendations);

        document.getElementById('previewBtn').addEventListener('click', function() {
            const form = document.getElementById('ticketForm');
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            document.getElementById('preview-title').textContent = document.getElementById('title').value;
            document.getElementById('preview-category').textContent = document.getElementById('category_id').options[document.getElementById('category_id').selectedIndex].text;
            document.getElementById('preview-subcategory').textContent = document.getElementById('subcategory_id').value ? document.getElementById('subcategory_id').options[document.getElementById('subcategory_id').selectedIndex].text : 'None';
            document.getElementById('preview-location').textContent = document.getElementById('location_id').options[document.getElementById('location_id').selectedIndex].text;
            document.getElementById('preview-description').textContent = document.getElementById('description').value;

            const attPreview = document.getElementById('preview-attachments');
            attPreview.innerHTML = '';
            let fileCount = 0;
            document.querySelectorAll('input[type="file"]').forEach(input => {
                if (input.files.length > 0) {
                    fileCount++;
                    const file = input.files[0];
                    const div = document.createElement('div');
                    div.className = 'col-4';
                    div.innerHTML = `<div class="p-2 border rounded-3 bg-light text-center small text-truncate"><i class="fas fa-paperclip me-1 opacity-50"></i>${file.name}</div>`;
                    attPreview.appendChild(div);
                }
            });
            if (fileCount === 0) attPreview.innerHTML = '<div class="col-12 text-muted small">No files attached.</div>';
            new bootstrap.Modal(document.getElementById('previewModal')).show();
        });

        document.getElementById('confirmSubmit').addEventListener('click', () => document.getElementById('ticketForm').submit());
        document.getElementById('clearAllBtn').addEventListener('click', () => new bootstrap.Modal(document.getElementById('clearAllModal')).show());
        document.getElementById('confirmClearAll').addEventListener('click', () => location.reload());
    </script>
</body>

</html>