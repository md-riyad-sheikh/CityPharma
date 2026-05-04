<?php
session_start();
include("config.php");


if (!isset($_SESSION['role']) || $_SESSION['role'] != 'manager') {
    header("Location: login.php");
    exit();
}

// Get date range from filters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');

//Getting report data
$summary = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT 
        (SELECT COUNT(*) FROM products) as total_products,
        (SELECT COUNT(*) FROM suppliers) as total_suppliers,
        (SELECT COUNT(*) FROM batches) as total_batches,
        (SELECT COUNT(*) FROM batches WHERE expiry_date < CURDATE()) as expired_batches,
        (SELECT COUNT(*) FROM purchase_orders) as total_orders,
        (SELECT COUNT(*) FROM purchase_orders WHERE status = 'Pending') as pending_orders,
        (SELECT COUNT(*) FROM purchase_orders WHERE status = 'Received') as received_orders,
        (SELECT COALESCE(SUM(quantity), 0) FROM batches) as total_stock
"));

// Recent Purchase Orders
$recent_orders = mysqli_query($conn, "
    SELECT 
        purchase_orders.id,
        purchase_orders.order_date,
        purchase_orders.status,
        suppliers.name as supplier_name,
        COUNT(purchased_items.id) as item_count,
        COALESCE(SUM(purchased_items.quantity * purchased_items.cost_price), 0) as order_total
    FROM purchase_orders
    JOIN suppliers ON purchase_orders.supplier_id = suppliers.id
    LEFT JOIN purchased_items ON purchase_orders.id = purchased_items.purchase_order_id
    GROUP BY purchase_orders.id
    ORDER BY purchase_orders.created_at DESC
    LIMIT 10
");

// Expiring Products
$expiring = mysqli_query($conn, "
    SELECT 
        products.name as product_name,
        batches.batch_number,
        batches.expiry_date,
        batches.quantity,
        DATEDIFF(batches.expiry_date, CURDATE()) as days_left
    FROM batches
    JOIN products ON batches.medicine_id = products.id
    WHERE batches.expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    ORDER BY batches.expiry_date ASC
    LIMIT 10
");

// Top Products
$top_products = mysqli_query($conn, "
    SELECT 
        products.name,
        purchased_items.purchase_order_id as id,
        SUM(purchased_items.quantity) as total_quantity,
        SUM(purchased_items.quantity * purchased_items.cost_price) as total_spent
    FROM products
    JOIN purchased_items ON products.id = purchased_items.medicine_id
    JOIN purchase_orders ON purchased_items.purchase_order_id = purchase_orders.id
    WHERE purchase_orders.order_date BETWEEN '$start_date' AND '$end_date'
    GROUP BY products.id
    ORDER BY total_quantity DESC
    LIMIT 5
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report-CityPharma</title>
    <link rel="stylesheet" href="reports.css">
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- jsPDF -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>

    
    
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
        
            <a href="reports.php"  class = "active">
                <i class="fa-solid fa-chart-line"></i> 
                Reports
            </a>
            <a href="audit-trail.php">
                <i class="fa-solid fa-file"></i>
                Audit Trail
            </a>
            <a class='logout'  href="logout.php">
                <i class="fas fa-sign-out-alt"></i>
                Logout
            </a>
        </div>

        <!-- Main Content -->
        <div class="main">
            <div class="page-header">
                <h1>
                    <i class="fa-solid fa-chart-line"></i>
                    Reports
                </h1>
                <button class="btn btn-pdf" onclick="generatePDF()">
                    <i class="fas fa-file-pdf"></i> Download PDF
                </button>
            </div>

            <!-- Date Filter -->
            <div class="filter-card">
                <div class="filter-group">
                    <label><i class="fas fa-calendar-alt"></i> From</label>
                    <input type="date" id="start_date" value="<?php echo $start_date; ?>">
                </div>
                <div class="filter-group">
                    <label><i class="fas fa-calendar-alt"></i> To</label>
                    <input type="date" id="end_date" value="<?php echo $end_date; ?>">
                </div>
                <button class="btn btn-primary" onclick="applyFilter()">
                    <i class="fas fa-filter"></i> Apply
                </button>
            </div>

            <!-- Summary Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="fas fa-capsules"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['total_products']; ?></h3>
                        <p>Total Products</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon green"><i class="fas fa-truck"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['total_suppliers']; ?></h3>
                        <p>Suppliers</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon purple"><i class="fas fa-boxes"></i></div>
                    <div class="stat-content">
                        <h3><?php echo number_format($summary['total_stock']); ?></h3>
                        <p>Total Stock</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon yellow"><i class="fas fa-clock"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['pending_orders']; ?></h3>
                        <p>Pending Orders</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon red"><i class="fas fa-exclamation-triangle"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $summary['expired_batches']; ?></h3>
                        <p>Expired Batches</p>
                    </div>
                </div>
            </div>

            <!-- Reports Grid -->
            <div class="report-grid">
                <!-- Recent Orders -->
                <div class="report-card">
                    <h3><i class="fas fa-shopping-cart"></i> Recent Purchase Orders</h3>
                    <table>
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Supplier</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($recent_orders) > 0): ?>
                                <?php while ($order = mysqli_fetch_assoc($recent_orders)): ?>
                                    <tr>
                                        <td><?php echo str_pad($order['id'], 3, '0', STR_PAD_LEFT); ?></td>
                                        <td><?php echo htmlspecialchars($order['supplier_name']); ?></td>
                                        <td><?php echo date('d M Y', strtotime($order['order_date'])); ?></td>
                                        <td>
                                            <span class="status-badge status-<?php echo strtolower($order['status']); ?>">
                                                <?php echo $order['status']; ?>
                                            </span>
                                        </td>
                                        <td class="text-right">$<?php echo number_format($order['order_total'], 2); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="5" style="text-align:center;">No orders found</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Expiring Products -->
                <div class="report-card">
                    <h3><i class="fas fa-exclamation-triangle"></i> Expiring Soon (30 Days)</h3>
                    <table>
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Batch</th>
                                <th>Expiry Date</th>
                                <th>Qty</th>
                                <th>Days Left</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($expiring) > 0): ?>
                                <?php while ($item = mysqli_fetch_assoc($expiring)): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                        <td><?php echo $item['batch_number']; ?></td>
                                        <td><?php echo date('d M Y', strtotime($item['expiry_date'])); ?></td>
                                        <td><?php echo $item['quantity']; ?></td>
                                        <td>
                                            <span class="status-badge <?php echo $item['days_left'] <= 30 ? 'status-warning' : 'status-pending'; ?>">
                                                <?php echo $item['days_left']; ?> days
                                            </span>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="5" style="text-align:center;">No expiring products</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Top Products -->
                <div class="report-card">
                    <h3><i class="fas fa-star"></i> Top Products (<?php echo date('d M Y', strtotime($start_date)); ?> - <?php echo date('d M Y', strtotime($end_date)); ?>)</h3>
                    <table>
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Order ID</th>
                                <th class="text-right">Quantity</th>
                                <th class="text-right">Total Spent</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($top_products) > 0): ?>
                                <?php while ($product = mysqli_fetch_assoc($top_products)): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($product['name']); ?></td>
                                        <td><?php echo ($product['id']);?> </td>
                                        <td class="text-right"><?php echo number_format($product['total_quantity']); ?></td>
                                        <td class="text-right">$<?php echo number_format($product['total_spent'], 2); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="3" style="text-align:center;">No data for selected period</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        function applyFilter() {
            const start = document.getElementById('start_date').value;
            const end = document.getElementById('end_date').value;
            window.location.href = `reports.php?start_date=${start}&end_date=${end}`;
        }

        function generatePDF() {
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF();
            
            // Get filter dates
            const startDate = document.getElementById('start_date').value;
            const endDate = document.getElementById('end_date').value;
            
            // Title
            doc.setFontSize(20);
            doc.setTextColor(0,0,0);
            doc.text('CityPharma - Pharmacy Report', 14, 20);
            
            // Date Range
            doc.setFontSize(11);
            doc.setTextColor(100, 100, 100);
            doc.text(`Period: ${startDate} to ${endDate}`, 14, 30);
            doc.text(`Generated: ${new Date().toLocaleDateString()}`, 14, 36);
            
            // Summary Statistics
            doc.setFontSize(14);
            doc.setTextColor(0, 0, 0);
            doc.text('Summary Table', 14, 48);
            
            const summaryData = [
                ['Total Products', '<?php echo $summary['total_products']; ?>'],
                ['Total Suppliers', '<?php echo $summary['total_suppliers']; ?>'],
                ['Total Stock', '<?php echo number_format($summary['total_stock']); ?> units'],
                ['Pending Orders', '<?php echo $summary['pending_orders']; ?>'],
                ['Expired Batches', '<?php echo $summary['expired_batches']; ?>']
            ];
            
            doc.autoTable({
                startY: 52,
                head: [['Modules', 'Values']],
                body: summaryData,
                theme: 'grid',
                headStyles: { fillColor: [41, 128, 185] }
            });
            
            // Recent Orders
            let finalY = doc.lastAutoTable.finalY + 10;
            doc.text('Recent Purchase Orders', 14, finalY);
            
            const ordersData = [
                <?php 
                mysqli_data_seek($recent_orders, 0);
                while($order = mysqli_fetch_assoc($recent_orders)): 
                ?>
                ['<?php echo str_pad($order['id'], 3, '0', STR_PAD_LEFT); ?>', 
                 '<?php echo addslashes($order['supplier_name']); ?>', 
                 '<?php echo date('d M Y', strtotime($order['order_date'])); ?>', 
                 '£<?php echo number_format($order['order_total'], 2); ?>'],
                <?php endwhile; ?>
            ];
            
            doc.autoTable({
                startY: finalY + 4,
                head: [['Order ID', 'Supplier', 'Date', 'Total']],
                body: ordersData,
                theme: 'striped'
            });
            
            // Expiring Products
            finalY = doc.lastAutoTable.finalY + 10;
            doc.text('Expiring Products (Next 30 Days)', 14, finalY);
            
            const expiringData = [
                <?php 
                mysqli_data_seek($expiring, 0);
                while($item = mysqli_fetch_assoc($expiring)): 
                ?>
                ['<?php echo addslashes($item['product_name']); ?>', 
                 '<?php echo $item['batch_number']; ?>', 
                 '<?php echo date('d M Y', strtotime($item['expiry_date'])); ?>', 
                 '<?php echo $item['quantity']; ?> units',
                 '<?php echo $item['days_left']; ?> days'],
                <?php endwhile; ?>
            ];
            
            doc.autoTable({
                startY: finalY + 4,
                head: [['Product', 'Batch', 'Expiry Date', 'Quantity', 'Days Left']],
                body: expiringData,
                theme: 'striped'
            });
            
            // Save PDF
            doc.save(`pharmacy_report_${startDate}_to_${endDate}.pdf`);
        }
    </script>
</body>
</html>