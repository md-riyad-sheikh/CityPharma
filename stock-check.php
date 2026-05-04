<?php
session_start();
include("config.php");


if (!isset($_SESSION['role']) || $_SESSION['role'] != 'staff') {
    header("Location: login.php");
    exit();
}



// Initialize variables
$error_message = '';
$success_message = '';

// Get filter parameters
$search = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';
$expiry_filter = isset($_GET['expiry']) ? $_GET['expiry'] : 'all';
$category_filter = isset($_GET['category']) ? mysqli_real_escape_string($conn, $_GET['category']) : '';

// Pagination
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$records_per_page = 10;
$offset = ($page - 1) * $records_per_page;

// Build WHERE clause for filters
$where_conditions = ["1=1"];

if (!empty($search)) {
    $where_conditions[] = "(products.name LIKE '%$search%' OR products.category LIKE '%$search%' OR batches.batch_number LIKE '%$search%')";
}

if ($expiry_filter == 'expired') {
    $where_conditions[] = "batches.expiry_date < CURDATE()";
} elseif ($expiry_filter == 'expiring_soon') {
    $where_conditions[] = "batches.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
} elseif ($expiry_filter == 'valid') {
    $where_conditions[] = "batches.expiry_date > DATE_ADD(CURDATE(), INTERVAL 30 DAY)";
}

if (!empty($category_filter)) {
    $where_conditions[] = "products.category = '$category_filter'";
}

$where_clause = implode(" AND ", $where_conditions);



// Get total records for pagination
$total_query = "
    SELECT COUNT(*) as count 
    FROM batches 
    JOIN products ON batches.medicine_id = products.id 
    WHERE $where_clause
";
$total_result = mysqli_query($conn, $total_query);
$total_row = mysqli_fetch_assoc($total_result);
$total_pages = ceil($total_row['count'] / $records_per_page);

// Get stock data with product information
$stock_query = "
    SELECT 
        batches.id as batch_id,
        batches.batch_number,
        batches.expiry_date,
        batches.quantity as batch_quantity,
        products.id as product_id,
        products.name as product_name,
        products.category,
        products.price,
        products.reorder_level,
        (SELECT SUM(quantity) FROM batches WHERE medicine_id = products.id) as total_stock
    FROM batches
    JOIN products ON batches.medicine_id = products.id
    WHERE $where_clause
    ORDER BY 
        CASE 
            WHEN batches.expiry_date < CURDATE() THEN 1
            WHEN batches.expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 2
            ELSE 3
        END,
        batches.expiry_date ASC,
        products.name ASC
    LIMIT $offset, $records_per_page
";
$stock_items = mysqli_query($conn, $stock_query);

// Get summary statistics
$summary_query = "
    SELECT 
        COUNT(DISTINCT products.id) as total_products,
        COUNT(batches.id) as total_batches,
        SUM(batches.quantity) as total_units,
        SUM(CASE WHEN batches.expiry_date < CURDATE() THEN batches.quantity ELSE 0 END) as expired_units,
        SUM(CASE WHEN batches.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN batches.quantity ELSE 0 END) as expiring_units,
        COUNT(CASE WHEN batches.quantity < products.reorder_level THEN 1 END) as low_stock_items
    FROM products
    LEFT JOIN batches ON products.id = batches.medicine_id
";
$summary_result = mysqli_query($conn, $summary_query);
$summary = mysqli_fetch_assoc($summary_result);

// Get unique categories for filter dropdown
$categories_query = "SELECT DISTINCT category FROM products ORDER BY category";
$categories = mysqli_query($conn, $categories_query);

// Get low stock products
$low_stock_query = "
    SELECT 
        products.id,
        products.name,
        products.category,
        products.reorder_level,
        COALESCE(SUM(batches.quantity), 0) as current_stock,
        (products.reorder_level - COALESCE(SUM(batches.quantity), 0)) as shortage
    FROM products
    LEFT JOIN batches ON products.id = batches.medicine_id AND batches.expiry_date >= CURDATE()
    GROUP BY products.id
    HAVING current_stock < products.reorder_level
    ORDER BY shortage DESC
    LIMIT 10
";
$low_stock_items = mysqli_query($conn, $low_stock_query);

// Get recent stock movements
$recent_movements_query = "
    SELECT 
        stock_tracking.movement_id,
        stock_tracking.action_type,
        stock_tracking.quantity,
        stock_tracking.created_at,
        products.name as product_name,
        batches.batch_number,
        'Riyad' as user_id
    FROM stock_tracking
    JOIN products ON stock_tracking.product_id = products.id
    LEFT JOIN batches ON stock_tracking.batch_id = batches.id
    LEFT JOIN users ON stock_tracking.user_id = users.id
    ORDER BY stock_tracking.created_at DESC
    LIMIT 15
";
$recent_movements = mysqli_query($conn, $recent_movements_query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stock Check - CityPharma</title>
    <link rel="stylesheet" href="stock-check.css">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    
    <style>
        
    </style>
</head>

<body>
    <div class="container">
        <!-- Sidebar -->
        <div class="sidebar">
            <h2>
                <i class="fas fa-pills"></i>
                CityPharma
            </h2>
            <a href="staff_dashboard.php">
                <i class="fa-solid fa-house"></i>
                Dashboard
            </a>
            <a href="prescriptions.php">
                <i class="fas fa-prescription"></i>
                Prescriptions
            </a>
            <a href="dispense.php">
                <i class="fas fa-hand-holding-medical"></i>
                Dispense
            </a>
            <a href="stock-check.php"  class="active">
                <i class="fas fa-boxes"></i>
                Stock Check
            </a>
            <a class='logout' href="logout.php">
                <i class="fas fa-sign-out-alt"></i>
                Logout
            </a>
        </div>

        <!-- Main Content -->
        <div class="main">
            <div class="page-header">
                <h1><i class="fas fa-boxes"></i>Stock Check</h1>
                 <div class="user-badge">
                    <i class="fas fa-user-circle"></i>
                </div>
            </div>

            <!-- Summary Statistics -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="fas fa-capsules"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['total_products'] ?? 0; ?></h3>
                        <p>Products</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon purple"><i class="fa-solid fa-barcode"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['total_batches'] ?? 0; ?></h3>
                        <p>Batches</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon green"><i class="fas fa-cubes"></i></div>
                    <div class="stat-content">
                        <h3><?php echo number_format($summary['total_units'] ?? 0); ?></h3>
                        <p>Total Units</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon yellow"><i class="fas fa-exclamation-triangle"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['expiring_units'] ?? 0; ?></h3>
                        <p>Expiring Soon</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon red"><i class="fas fa-times-circle"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['expired_units'] ?? 0; ?></h3>
                        <p>Expired Units</p>
                    </div>
                </div>
            </div>

            <!-- Low Stock Alert -->
            <?php if (mysqli_num_rows($low_stock_items) > 0): ?>
            <div class="low-stock-card">
                <div class="low-stock-title">
                    <i class="fas fa-exclamation-circle"></i>
                    Low Stock Alert - Items Below Reorder Level
                </div>
                <div class="low-stock-grid">
                    <?php while ($low = mysqli_fetch_assoc($low_stock_items)): ?>
                    <div class="low-stock-item">
                        <div>
                            <span class="product"><?php echo htmlspecialchars($low['name']); ?></span>
                            <br>
                            <small>Reorder at: <?php echo $low['reorder_level']; ?> units</small>
                        </div>
                        <div class="stock">
                            <?php echo $low['current_stock']; ?> units
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Filter Section -->
            <div class="filter-section">
                <div class="filter-title">
                    <i class="fas fa-filter"></i> Filter Stock
                </div>
                
                <form method="GET" action="stock-check.php">
                    <div class="filter-grid">
                        <div class="filter-group">
                            <label>Search</label>
                            <input type="text" name="search" placeholder="Product, category, batch..." value="<?php echo htmlspecialchars($search); ?>">
                        </div>
                        
                        <div class="filter-group">
                            <label>Category</label>
                            <select name="category">
                                <option value="">All Categories</option>
                                <?php while ($cat = mysqli_fetch_assoc($categories)): ?>
                                    <option value="<?php echo $cat['category']; ?>" <?php echo $category_filter == $cat['category'] ? 'selected' : ''; ?>>
                                        <?php echo $cat['category']; ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="filter-group">
                            <label>Expiry Status</label>
                            <select name="expiry">
                                <option value="all" <?php echo $expiry_filter == 'all' ? 'selected' : ''; ?>>All Batches</option>
                                <option value="valid" <?php echo $expiry_filter == 'valid' ? 'selected' : ''; ?>>Valid (30+ days)</option>
                                <option value="expiring_soon" <?php echo $expiry_filter == 'expiring_soon' ? 'selected' : ''; ?>>Expiring Soon (≤30 days)</option>
                                <option value="expired" <?php echo $expiry_filter == 'expired' ? 'selected' : ''; ?>>Expired</option>
                            </select>
                        </div>
                        
                        <div class="filter-actions">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search"></i> Apply
                            </button>
                            <a href="stock-check.php" class="btn btn-reset">
                                <i class="fas fa-times"></i> Reset
                            </a>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Stock Table -->
            <div class="table-card">
                <div class="table-header">
                    <h3><i class="fas fa-clipboard-list"></i> Current Stock by Batch</h3>
                    <span class="record-info">
                        Showing <?php echo min($offset + 1, $total_row['count']); ?> - 
                        <?php echo min($offset + $records_per_page, $total_row['count']); ?> 
                        of <?php echo $total_row['count']; ?> batches
                    </span>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Category</th>
                            <th>Batch</th>
                            <th>Expiry Date</th>
                            <th>Status</th>
                            <th>Stock</th>
                            <th>Price</th>
                            <th>Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($stock_items) > 0): ?>
                            <?php while ($item = mysqli_fetch_assoc($stock_items)): 
                                $today = date('Y-m-d');
                                $expiry_date = $item['expiry_date'];
                                $row_class = '';
                                $status_class = '';
                                $status_text = '';
                                
                                if ($expiry_date < $today) {
                                    $row_class = 'expired';
                                    $status_class = 'status-expired';
                                    $status_text = 'Expired';
                                } elseif ($expiry_date <= date('Y-m-d', strtotime('+30 days'))) {
                                    $row_class = 'expiring-soon';
                                    $status_class = 'status-warning';
                                    $status_text = 'Expiring Soon';
                                } else {
                                    $status_class = 'status-valid';
                                    $status_text = 'Valid';
                                }
                                
                                $stock_value = $item['batch_quantity'] * $item['price'];
                                $stock_percentage = ($item['total_stock'] > 0 && $item['reorder_level'] > 0) 
                                    ? min(100, ($item['total_stock'] / $item['reorder_level']) * 100) 
                                    : 100;
                                $stock_class = $stock_percentage < 50 ? 'critical' : ($stock_percentage < 80 ? 'warning' : '');
                            ?>
                            <tr class="<?php echo $row_class; ?>">
                                <td>
                                    <strong><?php echo htmlspecialchars($item['product_name']); ?></strong>
                                </td>
                                <td>
                                    <span class="product-badge"><?php echo htmlspecialchars($item['category']); ?></span>
                                </td>
                                <td>
                                    <code><?php echo htmlspecialchars($item['batch_number']); ?></code>
                                </td>
                                <td>
                                    <i class="fas fa-calendar-alt" style="color: #64748b; margin-right: 5px;"></i>
                                    <?php echo date('d M Y', strtotime($item['expiry_date'])); ?>
                                </td>
                                <td>
                                    <span class="status-badge <?php echo $status_class; ?>">
                                        <?php echo $status_text; ?>
                                    </span>
                                </td>
                                <td>
                                    <div style="display: flex; justufy-content: center; gap: 0.01rem;">
                                        <span style="font-weight: 600;"><?php echo $item['batch_quantity'];?></span>
                                        <small style="margin-left: 4px;">units</small>
                                    </div>
                                    <?php if (($item['total_stock'] < $item['reorder_level']) && ($item['expiry_date'] > $today)): ?>
                                        <br>
                                        <span class="status-badge status-low">
                                            <i class="fas fa-exclamation-triangle"></i>
                                            Low Stock
                                        </span>
                                    
                                    <?php elseif($item['expiry_date'] < $today):?>
                                        <br>
                                        <span class="status-badge status-expired">
                                            <i class="fas fa-times-circle"></i>
                                            Expired
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td>£<?php echo number_format($item['price'], 2); ?></td>
                                <td>
                                    <strong>£<?php echo number_format($stock_value, 2); ?></strong>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 3rem;">
                                    <i class="fas fa-box-open" style="font-size: 3rem; color: #94a3b8; margin-bottom: 1rem;"></i>
                                    <p style="color: #64748b;">No stock found matching your filters.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php 
                        $query_params = [];
                        if (!empty($search)) $query_params['search'] = $search;
                        if (!empty($category_filter)) $query_params['category'] = $category_filter;
                        if (!empty($expiry_filter) && $expiry_filter != 'all') $query_params['expiry'] = $expiry_filter;
                        
                        $query_string = http_build_query($query_params);
                        $base_url = 'stock-check.php' . ($query_string ? '?' . $query_string . '&' : '?');
                        ?>
                        
                        <?php if ($page > 1): ?>
                            <a href="<?php echo $base_url; ?>page=1"><i class="fas fa-angle-double-left"></i></a>
                            <a href="<?php echo $base_url; ?>page=<?php echo $page - 1; ?>"><i class="fas fa-angle-left"></i></a>
                        <?php endif; ?>
                        
                        <?php
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        
                        for ($i = $start_page; $i <= $end_page; $i++):
                        ?>
                            <a href="<?php echo $base_url; ?>page=<?php echo $i; ?>" 
                               class="<?php echo $i == $page ? 'active' : ''; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="<?php echo $base_url; ?>page=<?php echo $page + 1; ?>"><i class="fas fa-angle-right"></i></a>
                            <a href="<?php echo $base_url; ?>page=<?php echo $total_pages; ?>"><i class="fas fa-angle-double-right"></i></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Recent Stock Movements -->
            <div class="table-card">
                <div class="table-header">
                    <h3><i class="fas fa-history"></i> Recent Stock Movements</h3>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>Time</th>
                            <th>Product</th>
                            <th>Batch</th>
                            <th>Action</th>
                            <th>Quantity</th>
                            <th>Staff</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($recent_movements) > 0): ?>
                            <?php while ($movement = mysqli_fetch_assoc($recent_movements)): ?>
                                <tr>
                                    <td><?php echo date('d M H:i', strtotime($movement['created_at'])); ?></td>
                                    <td><?php echo htmlspecialchars($movement['product_name']); ?></td>
                                    <td><code><?php echo $movement['batch_number'] ?? 'N/A'; ?></code></td>
                                    <td>
                                        <span class="action-badge action-<?php echo $movement['action_type']; ?>">
                                            <?php echo ucfirst($movement['action_type']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo $movement['quantity']; ?> units</td>
                                    <td>Riyad</td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 2rem;">
                                    <p style="color: #64748b;">No recent stock movements</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            document.querySelectorAll('.alert').forEach(function(alert) {
                alert.style.opacity = '0';
                setTimeout(() => alert.style.display = 'none', 300);
            });
        }, 5000);
    </script>
</body>
</html>