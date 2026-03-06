<?php
require_once '../config/session.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Check if user is staff/user
if (!isset($_SESSION['user_id']) || $_SESSION['user_role'] != 'staff') {
    header('Location: ../login.php');
    exit;
}

$user_id = $_SESSION['user_id'];

$q = trim($_GET['q'] ?? '');

$search = '';
$date_from = date('Y-m-01'); // Default to current month
$date_to   = date('Y-m-d');

// Smart Parsing
if (!empty($q)) {
    if (preg_match('/^\d{4}$/', $q)) {
      
        $date_from = $q . '-01-01';
        $date_to   = $q . '-12-31';
    } elseif (preg_match('/^\d{4}-\d{2}$/', $q)) {
       
        $date_from = $q . '-01';
        $date_to   = date('Y-m-t', strtotime($date_from));
    } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $q)) {
       
        $date_from = $q;
        $date_to   = $q;
    } else {
       
        $search = $q;
    }
}

$where_conditions = ["DATE(t.created_at) BETWEEN ? AND ?", "t.requester_id = ?"];
$params = [$date_from, $date_to, $user_id];

if ($search) {
    $where_conditions[] = "(t.title LIKE ? OR t.description LIKE ? OR t.ticket_number LIKE ?)";
    $search_param = "%$search%";
    $params = array_merge($params, [$search_param, $search_param, $search_param]);
}

$where_clause = 'WHERE ' . implode(' AND ', $where_conditions);

// Get report data
try {
    
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_tickets,
            SUM(CASE WHEN status IN ('new', 'pending', 'assigned', 'reopen') THEN 1 ELSE 0 END) as open_tickets,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_tickets,
            SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved_tickets,
            SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END) as closed_tickets,
            AVG(CASE WHEN resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, created_at, resolved_at) END) as avg_resolution_time,
            MIN(CASE WHEN resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, created_at, resolved_at) END) as fastest_resolution,
            MAX(CASE WHEN resolved_at IS NOT NULL THEN TIMESTAMPDIFF(HOUR, created_at, resolved_at) END) as slowest_resolution
        FROM tickets t
        $where_clause
    ");
    $stmt->execute($params);
    $overview = $stmt->fetch();

    // Calculate Resolution Rate
    $total = $overview['total_tickets'] ?? 0;
    $resolved_closed = ($overview['resolved_tickets'] ?? 0) + ($overview['closed_tickets'] ?? 0);
    $resolution_rate = $total > 0 ? round(($resolved_closed / $total) * 100, 1) : 0;

    // Recent tickets
    $stmt = $pdo->prepare("
        SELECT t.*, CONCAT(u.first_name, ' ', u.last_name) as requester_name, 
               sc.name as category_name
        FROM tickets t
        LEFT JOIN users u ON t.requester_id = u.id
        LEFT JOIN service_categories sc ON t.category_id = sc.id
        $where_clause
        ORDER BY t.created_at DESC
        LIMIT 20
    ");
    $stmt->execute($params);
    $recent_tickets = $stmt->fetchAll();

    // Ticket Trend Over Time
    $stmt = $pdo->prepare("
        SELECT DATE_FORMAT(t.created_at, '%b %Y') as month_name, 
               COUNT(*) as ticket_count 
        FROM tickets t 
        $where_clause 
        GROUP BY DATE_FORMAT(t.created_at, '%Y-%m'), month_name 
        ORDER BY DATE_FORMAT(t.created_at, '%Y-%m') ASC
    ");
    $stmt->execute($params);
    $trend_data = $stmt->fetchAll();
} catch (PDOException $e) {
    $overview = [
        'total_tickets' => 0,
        'open_tickets' => 0,
        'in_progress_tickets' => 0,
        'resolved_tickets' => 0,
        'closed_tickets' => 0,
        'avg_resolution_time' => 0,
        'fastest_resolution' => null,
        'slowest_resolution' => null
    ];
    $resolution_rate = 0;
    $recent_tickets = [];
    $trend_data = [];
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Reports - ServiceLink</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

    <style>
        :root {
            --primary-color: #5a4ad1;
            --bg-color: #f4f7fa;
        }

        html,
        body {
            height: 100%;
            overflow: hidden;
            background-color: var(--bg-color);
            margin: 0;
            padding: 0;
            font-family: 'Inter', sans-serif;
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

        .table-custom th {
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
            color: #6c757d;
            border-bottom: 2px solid #f0f2f5;
            background-color: #f8f9fa;
        }

        .table-custom td {
            vertical-align: middle;
            border-bottom: 1px solid #f0f2f5;
            font-size: 0.875rem;
        }

        .stat-box {
            background: #fff;
            border-radius: 0.75rem;
            padding: 1rem;
            text-align: center;
            height: 100%;
            display: flex;
            flex-direction: column;
            justify-content: center;
            border: 1px solid rgba(0, 0, 0, 0.05);
        }

        .form-control {
            border-radius: 0.5rem;
            border: 1px solid #dee2e6;
            font-size: 0.875rem;
            padding: 0.5rem 0.75rem;
        }

        .perf-item {
            display: flex;
            align-items: center;
            padding: 1rem;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
        }

        .perf-item:last-child {
            border-bottom: none;
        }

        .perf-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            margin-right: 1rem;
        }
    </style>
</head>

<body>
    <?php include 'includes/top_nav.php'; ?>
    <div class="container-fluid p-0">
        <?php include 'includes/sidebar.php'; ?>
        <main class="dashboard-content d-flex flex-column" style="margin-top: 70px; margin-left: 260px; padding: 1.25rem 1.5rem; height: calc(100vh - 70px);">

            <div class="d-flex justify-content-between align-items-center mb-3 flex-shrink-0">
                <h1 class="h4 fw-bold text-dark mb-0 d-flex align-items-center"><i class="fas fa-chart-bar text-success me-2"></i>My Personal Reports</h1>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-success rounded-3 shadow-sm d-flex align-items-center fw-medium px-3" onclick="exportReport('excel')"><i class="fas fa-file-excel me-2"></i> Export Excel</button>
                    <button type="button" class="btn btn-sm btn-danger rounded-3 shadow-sm d-flex align-items-center fw-medium px-3" onclick="exportReport('pdf')"><i class="fas fa-file-pdf me-2"></i> Export PDF</button>
                </div>
            </div>

            <!-- Single Field Smart Filter (Fixed) -->
            <div class="card border-0 shadow-sm mb-3 flex-shrink-0">
                <div class="card-body p-3">
                    <form method="GET" class="row g-2 align-items-center" id="filterForm">
                        <div class="col-md-11">
                            <label for="q" class="form-label text-muted small fw-semibold mb-1">Smart Search (Keywords or Dates: YYYY, YYYY-MM, or YYYY-MM-DD)</label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-search"></i></span>
                                <input type="text" class="form-control border-start-0 ps-0" id="q" name="q" placeholder="Search..." value="<?php echo htmlspecialchars($q); ?>">
                                <button class="btn btn-success px-4 fw-medium" type="submit">Update Report</button>
                            </div>
                        </div>
                        <div class="col-md-1 d-flex">
                            <a href="reports.php" class="btn btn-sm btn-light border w-100 rounded-3 text-secondary d-flex align-items-center justify-content-center" title="Reset" style="height: 31px; margin-top: 25px;"><i class="fas fa-times"></i></a>
                        </div>
                    </form>
                </div>
            </div>

            <div class="scrollable-wrapper custom-scrollbar pb-3">
                <!-- Summary Stats Dashboard Style -->
                <div class="row g-3 mb-4">
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-primary bg-opacity-10 border-primary border-opacity-25">
                            <div class="h4 fw-bold text-primary mb-0"><?php echo number_format($overview['total_tickets'] ?? 0); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Total Submitted</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-warning bg-opacity-10 border-warning border-opacity-25">
                            <div class="h4 fw-bold text-warning mb-0"><?php echo number_format($overview['open_tickets'] ?? 0); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Open / Pending</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-info bg-opacity-10 border-info border-opacity-25">
                            <div class="h4 fw-bold text-info mb-0"><?php echo number_format($overview['in_progress_tickets'] ?? 0); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">In Progress</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-success bg-opacity-10 border-success border-opacity-25">
                            <div class="h4 fw-bold text-success mb-0"><?php echo number_format($overview['resolved_tickets'] ?? 0); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Resolved</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-secondary bg-opacity-10 border-secondary border-opacity-25">
                            <div class="h4 fw-bold text-secondary mb-0"><?php echo number_format($overview['closed_tickets'] ?? 0); ?></div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Closed</div>
                        </div>
                    </div>
                    <div class="col-lg-2 col-md-4 col-6">
                        <div class="stat-box bg-dark bg-opacity-10 border-dark border-opacity-25">
                            <div class="h4 fw-bold text-dark mb-0"><?php echo $resolution_rate; ?>%</div>
                            <div class="text-muted small fw-semibold text-uppercase" style="font-size: 0.65rem;">Resolution Rate</div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-4">
                    <!-- Ticket Trend Over Time (Chart) -->
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white pt-3 pb-2 px-4">
                                <h6 class="fw-bold mb-0 text-dark"><i class="fas fa-chart-line text-success me-2"></i>Ticket Trend Over Time</h6>
                            </div>
                            <div class="card-body d-flex justify-content-center align-items-center" style="min-height: 250px;">
                                <?php if (empty($trend_data)): ?>
                                    <div class="text-muted small text-center">No trend data available for the selected period.</div>
                                <?php else: ?>
                                    <div style="width: 100%; height: 250px;">
                                        <canvas id="trendChart"></canvas>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Resolution Performance Info -->
                    <div class="col-lg-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-header bg-white pt-3 pb-2 px-4">
                                <h6 class="fw-bold mb-0 text-dark"><i class="fas fa-bolt text-warning me-2"></i>Resolution Performance</h6>
                            </div>
                            <div class="card-body p-0">
                                <div class="perf-item">
                                    <div class="perf-icon bg-success bg-opacity-10 text-success"><i class="fas fa-shipping-fast"></i></div>
                                    <div class="flex-grow-1">
                                        <h6 class="mb-0 fw-bold text-dark">Fastest Resolved Ticket</h6>
                                        <div class="small text-muted">The quickest time a ticket was resolved</div>
                                    </div>
                                    <div class="fw-bold text-success fs-5">
                                        <?php echo isset($overview['fastest_resolution']) ? round($overview['fastest_resolution'], 1) . 'h' : 'N/A'; ?>
                                    </div>
                                </div>
                                <div class="perf-item">
                                    <div class="perf-icon bg-danger bg-opacity-10 text-danger"><i class="fas fa-hourglass-half"></i></div>
                                    <div class="flex-grow-1">
                                        <h6 class="mb-0 fw-bold text-dark">Slowest Resolved Ticket</h6>
                                        <div class="small text-muted">The longest time a ticket took to resolve</div>
                                    </div>
                                    <div class="fw-bold text-danger fs-5">
                                        <?php echo isset($overview['slowest_resolution']) ? round($overview['slowest_resolution'], 1) . 'h' : 'N/A'; ?>
                                    </div>
                                </div>
                                <div class="perf-item">
                                    <div class="perf-icon bg-primary bg-opacity-10 text-primary"><i class="fas fa-stopwatch"></i></div>
                                    <div class="flex-grow-1">
                                        <h6 class="mb-0 fw-bold text-dark">Average Resolution Time</h6>
                                        <div class="small text-muted">Typical time from creation to resolution</div>
                                    </div>
                                    <div class="fw-bold text-primary fs-5">
                                        <?php echo isset($overview['avg_resolution_time']) ? round($overview['avg_resolution_time'], 1) . 'h' : 'N/A'; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white pt-3 pb-2 px-4">
                        <h6 class="fw-bold mb-0 text-dark"><i class="fas fa-history text-info me-2"></i>My Ticket History</h6>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive px-4 pb-4 mt-3">
                            <table class="table table-custom mb-0">
                                <thead>
                                    <tr>
                                        <th>Ticket #</th>
                                        <th>Subject</th>
                                        <th>Category</th>
                                        <th>Status</th>
                                        <th class="text-end">Date Created</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($recent_tickets)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-5 text-muted">No personal requests found matching your search.</td>
                                        </tr>
                                        <?php else: foreach ($recent_tickets as $rt): ?>
                                            <tr>
                                                <td><span class="badge bg-light text-dark border px-2 py-1"><?php echo htmlspecialchars($rt['ticket_number']); ?></span></td>
                                                <td>
                                                    <div class="text-dark fw-medium text-truncate" style="max-width: 250px;"><?php echo htmlspecialchars($rt['title']); ?></div>
                                                </td>
                                                <td class="small text-muted"><?php echo htmlspecialchars($rt['category_name'] ?? 'General'); ?></td>
                                                <td><span class="badge bg-<?php echo getStatusColor($rt['status']); ?> rounded-pill px-2"><?php echo ucfirst(str_replace('_', ' ', $rt['status'])); ?></span></td>
                                                <td class="text-end text-muted small"><?php echo date('M j, Y', strtotime($rt['created_at'])); ?></td>
                                            </tr>
                                    <?php endforeach;
                                    endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </main>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.body.style.opacity = '1';

            <?php if (!empty($trend_data)): ?>
                // Initialize Trend Chart
                const ctx = document.getElementById('trendChart').getContext('2d');
                new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: <?php echo json_encode(array_column($trend_data, 'month_name')); ?>,
                        datasets: [{
                            label: 'Tickets Submitted',
                            data: <?php echo json_encode(array_column($trend_data, 'ticket_count')); ?>,
                            borderColor: '#5a4ad1',
                            backgroundColor: 'rgba(90, 74, 209, 0.1)',
                            borderWidth: 2,
                            pointBackgroundColor: '#5a4ad1',
                            pointBorderColor: '#fff',
                            pointRadius: 4,
                            fill: true,
                            tension: 0.3
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: {
                                display: false
                            },
                            tooltip: {
                                callbacks: {
                                    label: function(context) {
                                        return context.raw + ' tickets';
                                    }
                                }
                            }
                        },
                        scales: {
                            y: {
                                beginAtZero: true,
                                ticks: {
                                    precision: 0,
                                    font: {
                                        family: "'Inter', sans-serif"
                                    }
                                }
                            },
                            x: {
                                ticks: {
                                    font: {
                                        family: "'Inter', sans-serif"
                                    }
                                }
                            }
                        }
                    }
                });
            <?php endif; ?>
        });

        function exportReport(type) {
            const params = new URLSearchParams(window.location.search);
            params.set('export', type);
            window.open('export.php?' + params.toString(), '_blank');
        }
    </script>
</body>

</html>