<?php
$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));

$base_path = '';
if ($current_dir == 'admin' || $current_dir == 'department' || $current_dir == 'staff' || $current_dir == 'student') {
    $base_path = '../';
} elseif ($current_dir == 'tickets' || $current_dir == 'reports') {
    $base_path = '../';
}
?>

<nav id="sidebarMenu" class="dashboard-sidebar">
    <div class="pt-3 pb-5">
        <div class="text-center mb-4 p-4 border-bottom border-light border-opacity-25">
            <div class="mb-3 position-relative d-inline-block">
                <?php
                $profile_picture = null;
                try {
                    $stmt = $pdo->prepare("SELECT profile_picture FROM users WHERE id = ?");
                    $stmt->execute([$_SESSION['user_id']]);
                    $user = $stmt->fetch();
                    $profile_picture = $user['profile_picture'] ?? null;
                } catch (PDOException $e) {
                    $profile_picture = $_SESSION['profile_picture'] ?? null;
                }

                if ($profile_picture): ?>
                    <img src="<?php echo ($current_dir == 'admin' || $current_dir == 'department' || $current_dir == 'staff' || $current_dir == 'student') ? '../' . htmlspecialchars($profile_picture) : htmlspecialchars($profile_picture); ?>"
                        alt="Profile" class="rounded-circle shadow-sm"
                        style="width: 70px; height: 70px; object-fit: cover; border: 3px solid #fff;">
                <?php else: ?>
                    <div class="bg-white bg-opacity-25 rounded-circle d-inline-flex align-items-center justify-content-center shadow-sm"
                        style="width: 70px; height: 70px; border: 3px solid #fff;">
                        <i class="fas fa-user fa-2x text-white"></i>
                    </div>
                <?php endif; ?>
            </div>
            <h6 class="text-white fw-bold mb-1"><?php echo htmlspecialchars($_SESSION['user_name']); ?></h6>
            <small class="badge bg-white bg-opacity-25 text-white border-0 mt-1 px-2 py-1">
                <?php
                $role = $_SESSION['user_role'];
                if ($role === 'admin' || $role === 'superadmin') {
                    echo 'System Admin';
                } else {
                    echo getRoleDisplayName($role);
                }
                ?>
            </small>
        </div>

        <ul class="nav flex-column sidebar-nav">
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>"
                    href="<?php
                            switch ($_SESSION['user_role']) {
                                case 'superadmin':
                                case 'admin':
                                    echo ($current_dir == 'admin') ? 'dashboard.php' : 'admin/dashboard.php';
                                    break;
                                case 'department_admin':
                                    echo ($current_dir == 'department') ? 'dashboard.php' : 'department/dashboard.php';
                                    break;
                                case 'staff':
                                    echo ($current_dir == 'staff') ? 'dashboard.php' : 'staff/dashboard.php';
                                    break;
                                default:
                                    echo ($current_dir == 'admin') ? 'dashboard.php' : 'admin/dashboard.php';
                                    break;
                            }
                            ?>">
                    <i class="fas fa-tachometer-alt me-2"></i>
                    Dashboard
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php
                                    $is_main_tickets = ($current_page == 'tickets.php' && in_array($_SESSION['user_role'], ['superadmin', 'admin', 'department_admin', 'staff'], true));
                                    echo $is_main_tickets ? 'active' : '';
                                    ?>"
                    href="<?php
                            switch ($_SESSION['user_role']) {
                                case 'superadmin':
                                case 'admin':
                                    echo ($current_dir == 'admin') ? 'tickets.php' : 'admin/tickets.php';
                                    break;
                                case 'department_admin':
                                    echo ($current_dir == 'department') ? 'tickets.php' : 'department/tickets.php';
                                    break;
                                case 'staff':
                                    echo ($current_dir == 'staff') ? 'tickets.php' : 'staff/tickets.php';
                                    break;
                                default:
                                    echo ($current_dir == 'staff') ? 'tickets.php' : 'staff/tickets.php';
                                    break;
                            }
                            ?>">
                    <i class="fas fa-ticket-alt me-2"></i>
                    Tickets
                    <?php
                    try {
                        $new_count = 0;
                        $avg_days = null;
                        if (in_array($_SESSION['user_role'], ['superadmin', 'admin'], true)) {
                            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM tickets WHERE status = 'new'");
                            $stmt->execute();
                            $new_count = (int)$stmt->fetch()['count'];
                            $stmt = $pdo->query("SELECT AVG(TIMESTAMPDIFF(DAY, created_at, resolved_at)) as avg_days FROM tickets WHERE resolved_at IS NOT NULL");
                            $row = $stmt->fetch();
                            $avg_days = $row && $row['avg_days'] !== null ? round($row['avg_days']) : null;
                        } else {
                            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM tickets WHERE department_id = ? AND status = 'new'");
                            $stmt->execute([$_SESSION['department_id']]);
                            $new_count = (int)$stmt->fetch()['count'];
                            $stmt = $pdo->prepare("SELECT AVG(TIMESTAMPDIFF(DAY, created_at, resolved_at)) as avg_days FROM tickets WHERE department_id = ? AND resolved_at IS NOT NULL");
                            $stmt->execute([$_SESSION['department_id']]);
                            $row = $stmt->fetch();
                            $avg_days = $row && $row['avg_days'] !== null ? round($row['avg_days']) : null;
                        }
                        if ($new_count > 0) echo '<span class="badge bg-danger ms-auto rounded-pill">' . $new_count . '</span>';
                        if ($avg_days !== null) echo ' <small class="text-muted ms-1" style="font-size: 0.75rem;">(~' . $avg_days . 'd)</small>';
                    } catch (PDOException $e) {
                    }
                    ?>
                </a>
            </li>

            <hr class="my-3 mx-4 text-secondary opacity-25">

            <li class="nav-item">
                <a class="nav-link <?php echo ($current_dir == 'reports' || $current_page == 'reports.php') ? 'active' : ''; ?>"
                    href="<?php
                            switch ($_SESSION['user_role']) {
                                case 'superadmin':
                                case 'admin':
                                    echo ($current_dir == 'admin') ? 'reports.php' : 'admin/reports.php';
                                    break;
                                case 'department_admin':
                                    echo ($current_dir == 'department') ? 'reports.php' : 'department/reports.php';
                                    break;
                                case 'staff':
                                    echo ($current_dir == 'staff') ? 'reports.php' : 'staff/reports.php';
                                    break;
                                default:
                                    echo ($current_dir == 'staff') ? 'reports.php' : 'staff/reports.php';
                                    break;
                            }
                            ?>">
                    <i class="fas fa-chart-bar me-2"></i>
                    Reports
                </a>
            </li>

            <?php if (in_array($_SESSION['user_role'], ['admin', 'superadmin'], true)): ?>
                <li class="nav-item">
                    <a class="nav-link <?php echo ($current_page == 'users.php') ? 'active' : ''; ?>"
                        href="<?php echo ($current_dir == 'admin') ? 'users.php' : 'admin/users.php'; ?>">
                        <i class="fas fa-users me-2"></i>
                        Manage Users
                    </a>
                </li>
            <?php endif; ?>

            <?php if ($_SESSION['user_role'] == 'department_admin'): ?>
                <li class="nav-item">
                    <a class="nav-link <?php echo ($current_page == 'staff.php') ? 'active' : ''; ?>"
                        href="<?php echo ($current_dir == 'department') ? 'staff.php' : 'department/staff.php'; ?>">
                        <i class="fas fa-user-tie me-2"></i>
                        Manage User
                    </a>
                </li>
            <?php endif; ?>

            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'profile.php') ? 'active' : ''; ?>"
                    href="<?php
                            switch ($_SESSION['user_role']) {
                                case 'superadmin':
                                case 'admin':
                                    echo ($current_dir == 'admin') ? 'profile.php' : 'admin/profile.php';
                                    break;
                                case 'department_admin':
                                    echo ($current_dir == 'department') ? 'profile.php' : 'department/profile.php';
                                    break;
                                case 'staff':
                                    echo ($current_dir == 'staff') ? 'profile.php' : 'staff/profile.php';
                                    break;
                                default:
                                    echo ($current_dir == 'staff') ? 'profile.php' : 'staff/profile.php';
                                    break;
                            }
                            ?>">
                    <i class="fas fa-user-cog me-2"></i>
                    Profile Settings
                </a>
            </li>

            <hr class="my-3 mx-4 text-secondary opacity-25">

            <li class="nav-item">
                <a class="nav-link text-danger <?php echo ($current_page == 'logout.php') ? 'active' : ''; ?>"
                    href="<?php echo ($current_dir == 'admin' || $current_dir == 'department' || $current_dir == 'staff' || $current_dir == 'student') ? '../logout.php' : 'logout.php'; ?>"
                    onclick="return confirm('Are you sure you want to logout?')">
                    <i class="fas fa-sign-out-alt me-2"></i>
                    Logout
                </a>
            </li>
        </ul>

        <?php if (in_array($_SESSION['user_role'], ['admin', 'superadmin'], true)): ?>
            <div class="mt-4 p-3 bg-white bg-opacity-10 border-0 rounded-4 mx-3 shadow-sm">
                <h6 class="text-white fw-bold mb-2 d-flex align-items-center">
                    <i class="fas fa-server me-2"></i>
                    System Status
                </h6>
                <div class="small text-white fw-medium lh-lg" style="opacity: 0.9;">
                    <?php
                    try {
                        $stmt = $pdo->query("SELECT COUNT(*) as total FROM tickets WHERE DATE(created_at) = CURDATE()");
                        $today_tickets = $stmt->fetch()['total'];
                        $stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE is_active = 1");
                        $active_users = $stmt->fetch()['total'];
                        echo "<div class='d-flex justify-content-between'><span>Today's Tickets:</span> <span class='text-white fw-bold'>{$today_tickets}</span></div>";
                        echo "<div class='d-flex justify-content-between'><span>Active Users:</span> <span class='text-white fw-bold'>{$active_users}</span></div>";
                    } catch (PDOException $e) {
                        echo "<span class='text-white'><i class='fas fa-exclamation-circle me-1'></i> Status unavailable</span>";
                    }
                    ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</nav>

<style>
    .sidebar-nav .nav-link {
        color: rgba(255, 255, 255, 0.9);
        border-radius: 0.5rem;
        margin: 0.25rem 1rem;
        padding: 0.75rem 1rem;
        font-weight: 500;
        transition: all 0.2s ease;
        display: flex;
        align-items: center;
    }

    .sidebar-nav .nav-link i {
        width: 24px;
        text-align: center;
        font-size: 1.1rem;
    }

    .sidebar-nav .nav-link:hover {
        background-color: rgba(255, 255, 255, 0.15);
        color: white;
    }

    .sidebar-nav .nav-link.active {
        background-color: rgba(255, 255, 255, 0.2);
        color: white;
        font-weight: 600;
        border-left: 4px solid white;
    }

    .sidebar-nav .nav-link.text-danger {
        color: rgba(255, 255, 255, 0.9) !important;
    }

    .sidebar-nav .nav-link.text-danger:hover {
        background-color: #dc3545;
        color: white !important;
    }

    #sidebarMenu {
        background: linear-gradient(135deg, #10b981 0%, #047857 100%);
    }

    @media (max-width: 768px) {
        #sidebarMenu {
            position: fixed !important;
            top: 60px !important;
            left: 0 !important;
            width: 280px !important;
            height: calc(100vh - 60px) !important;
            transform: translateX(-100%) !important;
            transition: transform 0.3s ease !important;
            z-index: 1040 !important;
            overflow-y: auto !important;
            display: block !important;
        }

        #sidebarMenu.show {
            transform: translateX(0) !important;
        }

        .dashboard-content {
            margin-left: 0 !important;
            width: 100% !important;
        }
    }

    @media (min-width: 769px) {
        #sidebarMenu {
            position: fixed !important;
            top: 70px !important;
            left: 0 !important;
            width: 260px !important;
            height: calc(100vh - 70px) !important;
            transform: translateX(0) !important;
            z-index: 1040 !important;
            overflow-y: auto !important;
            display: block !important;
        }

        .dashboard-content {
            margin-left: 260px !important;
            padding-top: 90px !important;
            padding-left: 30px !important;
            padding-right: 30px !important;
            padding-bottom: 30px !important;
        }
    }

    #sidebarMenu::-webkit-scrollbar {
        width: 6px;
    }

    #sidebarMenu::-webkit-scrollbar-track {
        background: transparent;
    }

    #sidebarMenu::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.3);
        border-radius: 10px;
    }

    #sidebarMenu::-webkit-scrollbar-thumb:hover {
        background: rgba(255, 255, 255, 0.5);
    }
</style>