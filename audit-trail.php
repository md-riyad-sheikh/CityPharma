<?php
session_start();
include("config.php");

//SECURITY CHECK

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'manager') {
    header("Location: login.php");
    exit();
}

// Initialize variables
$error_message = '';
$success_message = '';

// Get filter parameters
$action_filter = isset($_GET['action']) ? $_GET['action'] : '';
$module_filter = isset($_GET['module']) ? $_GET['module'] : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-7 days'));
$date_to = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d');

// Pagination
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$records_per_page = 20;
$offset = ($page - 1) * $records_per_page;

// Build WHERE clause for filters
$where_conditions = ["1=1"];
$params = [];

if (!empty($action_filter)) {
    $where_conditions[] = "audit_logs.action = '" . mysqli_real_escape_string($conn, $action_filter) . "'";
}
if (!empty($module_filter)) {
    $where_conditions[] = "audit_logs.module = '" . mysqli_real_escape_string($conn, $module_filter) . "'";
}
if (!empty($date_from)) {
    $where_conditions[] = "DATE(audit_logs.created_at) >= '" . mysqli_real_escape_string($conn, $date_from) . "'";
}
if (!empty($date_to)) {
    $where_conditions[] = "DATE(audit_logs.created_at) <= '" . mysqli_real_escape_string($conn, $date_to) . "'";
}

$where_clause = implode(" AND ", $where_conditions);

// Get total records for pagination
$total_query = "SELECT COUNT(*) as count FROM audit_logs WHERE $where_clause";
$total_result = mysqli_query($conn, $total_query);
$total_row = mysqli_fetch_assoc($total_result);
$total_records = $total_row['count'];
$total_pages = ceil($total_records / $records_per_page);

// Fetch audit logs with user information
$query = "
    SELECT 
        audit_logs.id,
        audit_logs.user_id,
        audit_logs.action,
        audit_logs.module,
        audit_logs.reference_id,
        audit_logs.created_at,
        users.username,
        users.role
    FROM audit_logs
    LEFT JOIN users ON audit_logs.user_id = users.id
    WHERE $where_clause
    ORDER BY audit_logs.created_at DESC
    LIMIT $offset, $records_per_page
";
$logs = mysqli_query($conn, $query);

// Get unique actions and modules for filter dropdowns
$actions_query = "SELECT DISTINCT action FROM audit_logs ORDER BY action";
$actions = mysqli_query($conn, $actions_query);

$modules_query = "SELECT DISTINCT module FROM audit_logs ORDER BY module";
$modules = mysqli_query($conn, $modules_query);

// Get summary statistics
$summary_query = "
    SELECT 
        COUNT(*) as total_logs,
        COUNT(DISTINCT user_id) as unique_users,
        SUM(CASE WHEN DATE(created_at) = CURDATE() THEN 1 ELSE 0 END) as today_logs,
        SUM(CASE WHEN action = 'CREATE' THEN 1 ELSE 0 END) as create_count,
        SUM(CASE WHEN action = 'UPDATE' THEN 1 ELSE 0 END) as update_count,
        SUM(CASE WHEN action = 'DELETE' THEN 1 ELSE 0 END) as delete_count
    FROM audit_logs
    WHERE $where_clause
";
$summary_result = mysqli_query($conn, $summary_query);
$summary = mysqli_fetch_assoc($summary_result);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audit Trail-CityPharma</title>
    <link rel="stylesheet" href="audit-trail.css">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    
</head>

<body>
    <div class="container">
        <!-- Sidebar -->
        <div class="sidebar">
            <h2>
                <i class="fas fa-pills"></i>
                CityPharma
            </h2>
            <a href="manager_dashboard.php">
                <i class="fa-solid fa-house"></i>
                Dashboard
            </a>

            <a href="medicines.php">
                <i class="fas fa-capsules"></i>
                Medicines
            </a>
            <a href="batches.php" >
                <i class="fa-solid fa-barcode"></i> 
                Batches
            </a>
            <a href="suppliers.php" >
               <i class="fa-solid fa-truck-fast"></i>
                Suppliers
            </a>
            <a href="purchase-orders.php">
               <i class="fa-solid fa-bag-shopping"></i>
                Purchase Orders
            </a>
        
            <a href="reports.php">
                <i class="fa-solid fa-chart-line"></i> 
                Reports
            </a>
            <a href="audit-trail.php"  class = "active">
                <i class="fa-solid fa-file"></i>
                Audit Trail
            </a>
            <a class='logout' href="logout.php">
                <i class="fas fa-sign-out-alt"></i>
                Logout
            </a>
        </div>

        <!-- Main Content -->
        <div class="main">
            <div class="page-header">
                <h1>
                    <i class="fa-solid fa-file"></i>
                    Audit Logs
                </h1>
                <div class="header-actions">
                    <button class="btn btn-outline" onclick="refreshLogs()">
                        <i class="fas fa-sync-alt"></i> Refresh
                    </button>
                    <button class="btn btn-danger" onclick="clearFilters()">
                        <i class="fas fa-times"></i> Clear Filters
                    </button>
                </div>
            </div>

            <!-- Filter Card -->
            <div class="filter-card">
                <div class="filter-title">
                    <i class="fas fa-filter"></i> Filter Logs
                </div>
                
                <form method="GET" action="audit-trail.php" id="filterForm">
                    <div class="filter-grid">
                        <div class="filter-group">
                            <label>Action</label>
                            <select name="action">
                                <option value="">All Actions</option>
                                <?php while ($action = mysqli_fetch_assoc($actions)): ?>
                                    <option value="<?php echo $action['action']; ?>" 
                                        <?php echo $action_filter == $action['action'] ? 'selected' : ''; ?>>
                                        <?php echo $action['action']; ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label>Module</label>
                            <select name="module">
                                <option value="">All Modules</option>
                                <?php while ($module = mysqli_fetch_assoc($modules)): ?>
                                    <option value="<?php echo $module['module']; ?>" 
                                        <?php echo $module_filter == $module['module'] ? 'selected' : ''; ?>>
                                        <?php echo ucfirst(str_replace('_', ' ', $module['module'])); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label>From Date</label>
                            <input type="date" name="date_from" value="<?php echo $date_from; ?>">
                        </div>
                        
                        <div class="filter-group">
                            <label>To Date</label>
                            <input type="date" name="date_to" value="<?php echo $date_to; ?>">
                        </div>
                        
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Apply
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Summary Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="fas fa-list"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['total_logs']; ?></h3>
                        <p>Total Logs</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon green"><i class="fas fa-users"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['unique_users']; ?></h3>
                        <p>Unique Users</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon yellow"><i class="fas fa-calendar-day"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['today_logs']; ?></h3>
                        <p>Today</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon green"><i class="fas fa-plus-circle"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['create_count']; ?></h3>
                        <p>Creates</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="fas fa-edit"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['update_count']; ?></h3>
                        <p>Updates</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon red"><i class="fas fa-trash"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['delete_count']; ?></h3>
                        <p>Deletes</p>
                    </div>
                </div>
            </div>

            <!-- Logs Table -->
            <div class="table-card">
                <div class="table-header">
                    <h3><i class="fas fa-stream"></i> Activity Logs</h3>
                    <span class="record-info">
                        Showing <?php echo min($offset + 1, $total_records); ?> - 
                        <?php echo min($offset + $records_per_page, $total_records); ?> 
                        of <?php echo $total_records; ?> records
                    </span>
                </div>
                
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>User</th>
                            <th>Action</th>
                            <th>Module</th>
                            <th>Reference</th>
                            <th>Timestamp</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($logs) > 0): ?>
                            <?php while ($log = mysqli_fetch_assoc($logs)): 
                                // Determine action badge class
                                $action_class = 'action-' . strtolower($log['action']);
                                if (!in_array($log['action'], ['CREATE', 'UPDATE', 'DELETE'])) {
                                    $action_class = 'action-view';
                                }
                                
                                // Determine module badge class
                                $module_class = 'module-' . str_replace(' ', '_', strtolower($log['module']));
                            ?>
                                <tr>
                                    <td>
                                        <span class="ref-id"><?php echo str_pad($log['id'], 3, '0', STR_PAD_LEFT); ?></span>
                                        
                                    </td>
                                    <td>
                                        <div class="user-info">
                                            <div class="user-avatar">
                                                <?php echo strtoupper(substr($log['username'] ?? 'U', 0, 1)); ?>
                                            </div>
                                            <div class="user-details">
                                                <div class="user-name">
                                                    <?php echo htmlspecialchars($log['username'] ?? 'Unknown'); ?>
                                                </div>
                                                <div class="user-role">
                                                    <?php echo strtoupper(htmlspecialchars($log['role'] ?? 'N/A')); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="action-badge <?php echo $action_class; ?>">
                                            <i class="fas 
                                                <?php 
                                                    echo $log['action'] == 'CREATE' ? 'fa-plus-circle' : 
                                                        ($log['action'] == 'UPDATE' ? 'fa-edit' : 
                                                        ($log['action'] == 'DELETE' ? 'fa-trash' : 
                                                        ($log['action'] == 'LOGIN' ? 'fa-sign-in-alt' : 
                                                        ($log['action'] == 'LOGOUT' ? 'fa-sign-out-alt' : 'fa-eye')))); 
                                                ?>">
                                            </i>
                                            <?php echo $log['action']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="module-badge <?php echo $module_class; ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $log['module'])); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <?php if ($log['reference_id']): ?>
                                            <span class="ref-id">
                                                <i class="fas fa-hashtag"></i>
                                                <?php echo $log['reference_id']; ?>
                                            </span>
                                        <?php else: ?>
                                            <span style="color: #94a3b8;">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="timestamp">
                                            <div class="timestamp-date">
                                                <i class="fas fa-calendar-alt" style="color: #64748b; margin-right: 5px;"></i>
                                                <?php echo date('M d, Y', strtotime($log['created_at'])); ?>
                                            </div>
                                            <div class="timestamp-time">
                                                <i class="fas fa-clock" style="color: #94a3b8; margin-right: 5px;"></i>
                                                <?php echo date('h:i:s A', strtotime($log['created_at'])); ?>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 3rem;">
                                    <i class="fas fa-history" style="font-size: 2.5rem; color: #94a3b8; margin-bottom: 1rem;"></i>
                                    <p style="color: #64748b;">No audit logs found matching your filters.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?page=1&action=<?php echo urlencode($action_filter); ?>&module=<?php echo urlencode($module_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">
                                <i class="fas fa-angle-double-left"></i>
                            </a>
                            <a href="?page=<?php echo $page - 1; ?>&action=<?php echo urlencode($action_filter); ?>&module=<?php echo urlencode($module_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">
                                <i class="fas fa-angle-left"></i>
                            </a>
                        <?php endif; ?>
                        
                        <?php
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        
                        for ($i = $start_page; $i <= $end_page; $i++):
                        ?>
                            <a href="?page=<?php echo $i; ?>&action=<?php echo urlencode($action_filter); ?>&module=<?php echo urlencode($module_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>" 
                               class="<?php echo $i == $page ? 'active' : ''; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="?page=<?php echo $page + 1; ?>&action=<?php echo urlencode($action_filter); ?>&module=<?php echo urlencode($module_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">
                                <i class="fas fa-angle-right"></i>
                            </a>
                            <a href="?page=<?php echo $total_pages; ?>&action=<?php echo urlencode($action_filter); ?>&module=<?php echo urlencode($module_filter); ?>&date_from=<?php echo urlencode($date_from); ?>&date_to=<?php echo urlencode($date_to); ?>">
                                <i class="fas fa-angle-double-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        function refreshLogs() {
            location.reload();
        }

        function clearFilters() {
            window.location.href = 'audit-trail.php';
        }

        // Auto-refresh every 60 seconds (optional)
        // setInterval(refreshLogs, 60000);
    </script>
</body>
</html>