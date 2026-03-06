<?php
$current_page = basename($_SERVER['PHP_SELF']);
$current_dir = basename(dirname($_SERVER['PHP_SELF']));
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

                $full_image_path = '../' . $profile_picture;

                if ($profile_picture && file_exists($full_image_path)): ?>
                    <img src="<?php echo htmlspecialchars($full_image_path); ?>"
                        alt="Profile" class="rounded-circle shadow-sm"
                        style="width: 70px; height: 70px; object-fit: cover; border: 3px solid #fff;">
                <?php else: ?>
                    <div class="bg-white bg-opacity-25 rounded-circle d-inline-flex align-items-center justify-content-center shadow-sm"
                        style="width: 70px; height: 70px; border: 3px solid #fff;">
                        <i class="fas fa-user-cog fa-2x text-white"></i>
                    </div>
                <?php endif; ?>
            </div>
            <h6 class="text-white fw-bold mb-1"><?php echo htmlspecialchars($_SESSION['user_name']); ?></h6>
            <small class="badge bg-white bg-opacity-25 text-white border-0 mt-1 px-2 py-1">Department admin</small>
        </div>

        <ul class="nav flex-column sidebar-nav">
            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'dashboard.php') ? 'active' : ''; ?>" href="dashboard.php">
                    <i class="fas fa-tachometer-alt me-2"></i>
                    Dashboard
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'tickets.php' || $current_page == 'view.php') ? 'active' : ''; ?>" href="tickets.php">
                    <i class="fas fa-ticket-alt me-2"></i>
                    Tickets
                    <?php
                    try {
                        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM tickets WHERE department_id = ? AND status = 'new'");
                        $stmt->execute([$_SESSION['department_id']]);
                        $new_count = (int)$stmt->fetch()['count'];
                        if ($new_count > 0) echo '<span class="badge bg-danger ms-auto rounded-pill">' . $new_count . '</span>';
                    } catch (PDOException $e) {
                    }
                    ?>
                </a>
            </li>

            <hr class="my-3 mx-4 text-secondary opacity-25">

            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'reports.php') ? 'active' : ''; ?>" href="reports.php">
                    <i class="fas fa-chart-bar me-2"></i>
                    Reports
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'staff.php') ? 'active' : ''; ?>" href="staff.php">
                    <i class="fas fa-user-tie me-2"></i>
                    Manage User
                </a>
            </li>

            <li class="nav-item">
                <a class="nav-link <?php echo ($current_page == 'profile.php') ? 'active' : ''; ?>" href="profile.php">
                    <i class="fas fa-user-cog me-2"></i>
                    Profile Settings
                </a>
            </li>

            <hr class="my-3 mx-4 text-secondary opacity-25">

            <li class="nav-item">
                <a class="nav-link text-danger" href="../logout.php" onclick="return confirm('Are you sure you want to logout?')">
                    <i class="fas fa-sign-out-alt me-2"></i>
                    Logout
                </a>
            </li>
        </ul>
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

<script>
    document.addEventListener('DOMContentLoaded', function() {
        const sidebar = document.getElementById('sidebarMenu');
        if (sidebar) {
            const savedScrollPosition = localStorage.getItem('sidebarScrollPosition');
            if (savedScrollPosition && !isNaN(savedScrollPosition)) {
                sidebar.scrollTop = parseInt(savedScrollPosition);
            }

            const navLinks = sidebar.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.addEventListener('click', function() {
                    localStorage.setItem('sidebarScrollPosition', sidebar.scrollTop);
                });
            });
        }
    });
</script>