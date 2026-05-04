<?php
session_start();
include("config.php");

   

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'manager') {
    header("Location: login.php");
    exit();
}

// Initialize variables
$edit_data = null;
$error_message = '';
$success_message = '';


   //


// Handle Create Purchase Order
if (isset($_POST['create_order'])) {
    $supplier_id = intval($_POST['supplier_id']);
    $order_date = mysqli_real_escape_string($conn, $_POST['order_date']);
    
    
    // Validation
    $errors = [];
    if ($supplier_id <= 0) $errors[] = "Please select a supplier";
    if (empty($order_date)) $errors[] = "Order date is required";
    
    // Begin transaction
    mysqli_begin_transaction($conn);
    
    try {
        if (empty($errors)) {
            // Insert main order
            $query = "INSERT INTO purchase_orders 
                      (supplier_id, order_date, status, created_by, created_at)
                      VALUES ($supplier_id, '$order_date', 'Pending', DEFAULT, NOW())";
            
            if (!mysqli_query($conn, $query)) {
                throw new Exception("Error creating purchase order");
            }
            
            $order_id = mysqli_insert_id($conn);
            
            // Insert purchased items
            $medicine_ids = $_POST['medicine_id'] ?? [];
            $quantities = $_POST['quantity'] ?? [];
            $cost_prices = $_POST['cost_price'] ?? [];
            
            $items_added = 0;
            
            for ($i = 0; $i < count($medicine_ids); $i++) {
                $medicine_id = intval($medicine_ids[$i]);
                $quantity = intval($quantities[$i]);
                $cost_price = floatval($cost_prices[$i]);
                
                if ($medicine_id > 0 && $quantity > 0 && $cost_price > 0) {
                    $sql = "INSERT INTO purchased_items
                            (purchase_order_id, medicine_id, quantity, cost_price)
                            VALUES ($order_id, $medicine_id, $quantity, $cost_price)";
                    
                    if (!mysqli_query($conn, $sql)) {
                        throw new Exception("Error adding item to purchase order");
                    }
                    $items_added++;
                }
            }
            
            if ($items_added == 0) {
                throw new Exception("At least one valid item is required");
            }
            
            // Commit transaction
            mysqli_commit($conn);
            $success_message = "Purchase order $order_id created successfully!";
            $user_id = $_SESSION['user_id'] ?? 1;
            $action = 'CREATE';
            $module = 'orders';

                mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at)
                VALUES ($user_id, '$action', '$module', $order_id, NOW())");



        } else {
            $error_message = implode("<br>", $errors);
        }
        
    } catch (Exception $e) {
        // Rollback transaction on error
        mysqli_rollback($conn);
        $error_message = $e->getMessage();
    }
}

// Handle Update Order Status
if (isset($_POST['update_status'])) {
    $order_id = intval($_POST['order_id']);
    $status = mysqli_real_escape_string($conn, $_POST['status']);
    
    $valid_statuses = ['Pending','Received'];
    
    if (in_array($status, $valid_statuses)) {
        $update_query = "UPDATE purchase_orders SET status = '$status' WHERE id = $order_id";
        
        if (mysqli_query($conn, $update_query)) {
            $success_message = "Order status updated to $status";
            $user_id = $_SESSION['user_id'] ?? 1;
            $action = 'UPDATE';
            $module = 'orders';

            mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at)
            VALUES ($user_id, '$action', '$module', $order_id, NOW())");
        } 
        else {
            $error_message = "Error updating order status";
        }
    }
}

// Handle Delete Purchase Order
if (isset($_GET['delete'])) {
    $order_id = intval($_GET['delete']);
    $user_id = $_SESSION['user_id'] ?? 1;
    $action = 'DELETE';
    $module = 'orders';
    mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at)
    VALUES ($user_id, '$action', '$module', $order_id, NOW())");
    
    // Begin transaction
    mysqli_begin_transaction($conn);
    
    try {
        // Check if order exists
        $check_query = "SELECT id FROM purchase_orders WHERE id = $order_id";
        $check_result = mysqli_query($conn, $check_query);
        
        if (mysqli_num_rows($check_result) > 0) {
            // Delete items first
            mysqli_query($conn, "DELETE FROM purchased_items WHERE purchase_order_id = $order_id");
            
            // Delete order
            mysqli_query($conn, "DELETE FROM purchase_orders WHERE id = $order_id");
            
            mysqli_commit($conn);
            $success_message = "Purchase order deleted successfully!";
        } else {
            $error_message = "Purchase order not found!";
        }
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $error_message = "Error deleting purchase order";
    }
    
    header("Location: purchase-orders.php" . ($success_message ? "?success=" . urlencode($success_message) : ""));
    exit();
}

// Get success message from redirect
if (isset($_GET['success'])) {
    $success_message = urldecode($_GET['success']);
}

// Pagination
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$records_per_page = 10;
$offset = ($page - 1) * $records_per_page;

// Get total records
$total_query = "SELECT COUNT(*) as count FROM purchase_orders";
$total_result = mysqli_query($conn, $total_query);
$total_row = mysqli_fetch_assoc($total_result);
$total_pages = ceil($total_row['count'] / $records_per_page);

// Fetch suppliers for dropdown
$suppliers = mysqli_query($conn, "SELECT * FROM suppliers ORDER BY name");

// Fetch products for dropdown
$products = mysqli_query($conn, "SELECT * FROM products ORDER BY name");

// Fetch purchase orders with details
$orders_query = "
    SELECT 
        purchase_orders.id, 
        purchase_orders.order_date, 
        purchase_orders.status,
        purchase_orders.created_at,
        suppliers.name AS supplier_name,
        suppliers.phone AS supplier_phone,
        COUNT(purchased_items.id) AS total_items,
        COALESCE(SUM(purchased_items.cost_price * purchased_items.quantity), 0) AS total_amount
    FROM purchase_orders
    JOIN suppliers ON purchase_orders.supplier_id = suppliers.id
    LEFT JOIN purchased_items ON purchase_orders.id = purchased_items.purchase_order_id
    GROUP BY purchase_orders.id
    ORDER BY purchase_orders.id DESC
    LIMIT $offset, $records_per_page
";
$orders = mysqli_query($conn, $orders_query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Puchase Orders- CityPharma</title>
    <link rel="stylesheet" href="purchase-order.css">
   
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    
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
            <a href="purchase-orders.php" class = "active">
               <i class="fa-solid fa-bag-shopping"></i>
                Purchase Orders
            </a>
        
            <a href="reports.php">
                <i class="fa-solid fa-chart-line"></i> 
                Reports
            </a>
            <a href="audit-trail.php">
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
                    <i class="fa-solid fa-bag-shopping"></i>
                    Purchase Order Management
                </h1>
            </div>

            <!-- Alert Messages -->
            <?php if ($error_message): ?>
                <div class="alert alert-error">
                    <i class="fas fa-exclamation-circle"></i>
                    <?php echo $error_message; ?>
                </div>
            <?php endif; ?>

            <?php if ($success_message): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo $success_message; ?>
                </div>
            <?php endif; ?>

            <!-- Info Card -->
            <div class="info-card">
                <i class="fas fa-info-circle"></i>
                <strong>Order Status:</strong> 
                <span style="color: #92400e;">Pending</span> | 
                <span style="color: #166534;">Received</span>
            </div>

            <!-- Create Order Form -->
            <div class="form-card">
                <h3 class="form-title">
                    <i class="fas fa-plus-circle"></i> Create New Purchase Order
                </h3>
                
                <form method="POST" action="purchase-orders.php" id="purchaseOrderForm">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>
                                <i class="fas fa-truck"></i>
                                Supplier
                            </label>
                            <select name="supplier_id" required>
                                <option value="">-- Select Supplier --</option>
                                <?php
                                mysqli_data_seek($suppliers, 0);
                                while ($supplier = mysqli_fetch_assoc($suppliers)):
                                ?>
                                    <option value="<?php echo $supplier['id']; ?>">
                                        <?php echo htmlspecialchars($supplier['name']); ?>
                                        <?php if (!empty($supplier['phone'])): ?>
                                            - <?php echo htmlspecialchars($supplier['phone']); ?>
                                        <?php endif; ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>
                                <i class="fas fa-calendar-alt"></i>
                                Order Date
                            </label>
                            <input type="date" name="order_date" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>
                    
                    <h4 style="margin-bottom: 1rem; margin-top: 1rem;">
                        <i class="fas fa-boxes"></i>
                        Order Items
                    </h4>
                    
                    <div id="itemsContainer" class="items-container form-group">
                        <!-- Items will be added here dynamically -->
                    </div>
                    
                    <button type="button" class="btn btn-secondary" onclick="addItem()" style="margin-bottom: 1rem;">
                        <i class="fas fa-plus"></i>
                        Add Item
                    </button>
                    
                    <!-- Order Summary -->
                    <div class="order-summary" id="orderSummary">
                        <div class="summary-row">
                            <span>Items:</span>
                            <span id="itemCount">0</span>
                        </div>
                        <div class="summary-row">
                            <span>Total Quantity:</span>
                            <span id="totalQuantity">0</span>
                        </div>
                        <div class="summary-row total">
                            <span>Total Amount:</span>
                            <span id="totalAmount">£0.00</span>
                        </div>
                    </div>
                    
                    <button type="submit" name="create_order" class="btn btn-success" id="create-order">
                        <i class="fas fa-check-circle"></i>
                        Create Purchase Order
                    </button>
                </form>
            </div>

            <!-- Purchase Orders Table -->
            <div class="table-container">
                <div class="table-header">
                    <h3>
                        <i class="fas fa-list"></i>
                        Purchase Orders List
                    </h3>
                    
                    <?php
                    // Get statistics
                    $stats_query = "SELECT 
                        COUNT(*) as total_count,
                        SUM(CASE WHEN status = 'Pending' THEN 1 ELSE 0 END) as pending_count,
                        SUM(CASE WHEN status = 'Received' THEN 1 ELSE 0 END) as received_count
                        FROM purchase_orders";
                    $stats_result = mysqli_query($conn, $stats_query);
                    $stats = mysqli_fetch_assoc($stats_result);
                    ?>
                    
                    <div class="stats-badge">
                        <span class="stat-item total">
                            <i class="fas fa-shopping-cart"></i>
                            Total: <?php echo $stats['total_count']; ?>
                        </span>
                        <span class="stat-item pending">
                            <i class="fas fa-clock"></i>
                            Pending: <?php echo $stats['pending_count']; ?>
                        </span>
                        <span class="stat-item received">
                            <i class="fas fa-check-circle"></i>
                            Received: <?php echo $stats['received_count']; ?>
                        </span>
                    </div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>Order ID</th>
                            <th>Supplier</th>
                            <th>Order Date</th>
                            <th>Items</th>
                            <th>Total Amount</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($orders) > 0): ?>
                            <?php while ($order = mysqli_fetch_assoc($orders)): 
                                $status_class = '';

                                if ($order['status'] == 'Pending') {
                                    $status_class = 'status-pending';
                                } elseif ($order['status'] == 'Received') {
                                    $status_class = 'status-received';
                                }

                            ?>

                                <tr>
                                    <td>
                                        <span class="supplier-badge">
                                            <?php echo str_pad($order['id'], 3, '0', STR_PAD_LEFT); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($order['supplier_name']); ?></strong>
                                        <?php if (!empty($order['supplier_phone'])): ?>
                                            <br>
                                            <small style="color: #64748b;">
                                                <i class="fas fa-phone"></i>
                                                <?php echo htmlspecialchars($order['supplier_phone']); ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <i class="fas fa-calendar-alt" style="color: #64748b; margin-right: 5px;"></i>
                                        <?php echo date('M d, Y', strtotime($order['order_date'])); ?>
                                    </td>
                                    <td>
                                        <span class="status-badge status-approved">
                                            <?php echo $order['total_items']; ?> items
                                        </span>
                                    </td>
                                    <td>
                                        <strong>£<?php echo number_format($order['total_amount'], 2); ?></strong>
                                    </td>
                                    <td>
                                        <span class="status-badge <?php echo $status_class; ?>">
                                            <i class="fas 
                                                <?php 
                                                    echo $order['status'] == 'Pending' ? 'fa-clock' : ($order['status'] == 'Received' ? 'fa-check-double' : 'fa-times-circle'); 
                                                ?>">
                                            </i>
                                            <?php echo $order['status']; ?>
                                        </span>
                                        
                                        <!-- Status Update Form -->
                                        <form method="POST" action='purchase-orders.php' class="status-form">
                                            <input type="hidden" name="order_id" value="<?php echo $order['id']; ?>">
                                            <select name="status" class="status-select">
                                                <option value="Pending"  <?php echo $order['status'] == 'Pending' ?  'selected' : ''; ?>>Pending</option>
                                                <option value="Received" <?php echo $order['status'] == 'Received' ? 'selected' : ''; ?>>Received</option>
                                            </select>
                                            <button type="submit" name="update_status" class="status-update-btn">
                                                <i class="fas fa-sync-alt"></i>
                                            </button>
                                        </form>
                                    </td>
                                    <td>
                                        <?php echo date('M d, Y', strtotime($order['created_at'])); ?>
                                    </td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="#" onclick="viewOrderDetails(<?php echo $order['id']; ?>)" class="btn-view">
                                                <i class="fas fa-eye"></i>
                                                View
                                            </a>
                                            <a href="purchase-orders.php?delete=<?php echo $order['id']; ?>" 
                                               class="btn-delete"
                                               onclick="return confirm('Are you sure you want to delete this purchase order? This action cannot be undone.');">
                                                <i class="fas fa-trash-alt"></i>
                                                Delete
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" style="text-align: center; padding: 3rem;">
                                    <i class="fas fa-shopping-cart" style="font-size: 3rem; color: #94a3b8; margin-bottom: 1rem;"></i>
                                    <p style="color: #64748b;">No purchase orders found. Create your first order above.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?page=<?php echo $page - 1; ?>">
                                <i class="fas fa-chevron-left"></i>
                            </a>
                        <?php endif; ?>
                        
                        <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                            <a href="?page=<?php echo $i; ?>" <?php echo $i == $page ? 'class="active"' : ''; ?>>
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="?page=<?php echo $page + 1; ?>">
                                <i class="fas fa-chevron-right"></i>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- JavaScript for dynamic items -->
    <script>
        // Store products data for JavaScript
        const products = [
            <?php 
            mysqli_data_seek($products, 0);
            while($product = mysqli_fetch_assoc($products)): 
            ?>
            {
                id: <?php echo $product['id']; ?>,
                name: "<?php echo htmlspecialchars($product['name']); ?>",
                price: <?php echo $product['price'] ?? 0; ?>
            },
            <?php endwhile; ?>
        ];

        let itemCount = 0;

        function addItem() {
            const container = document.getElementById('itemsContainer');
            const itemDiv = document.createElement('div');
            itemDiv.className = 'item-row';
            itemDiv.id = `item_${itemCount}`;
            
            // Create select options - using medicine_id as field name
            let options = '<select name="medicine_id[]" required onchange="updateItemSummary()">';
            options += '<option value="">Select Product</option>';
            products.forEach(product => {
                options += `<option value="${product.id}">${product.name}</option>`;
            });
            options += '</select>';
            
            itemDiv.innerHTML = `
                ${options}
                <input type="number" name="quantity[]" placeholder="Qty" min="1" required onchange="updateItemSummary()">
                <input type="number" step="0.01" name="cost_price[]" placeholder="Cost £" min="0" required onchange="updateItemSummary()">
                <button type="button" class="remove-item" onclick="removeItem(${itemCount})">
                    <i class="fas fa-times"></i>
                </button>
            `;
            
            container.appendChild(itemDiv);
            itemCount++;
            updateItemSummary();
        }

        function removeItem(id) {
            const item = document.getElementById(`item_${id}`);
            if (item) {
                item.remove();
                updateItemSummary();
            }
        }

        function updateItemSummary() {
            const items = document.querySelectorAll('.item-row');
            document.getElementById('itemCount').textContent = items.length;
            
            let totalQuantity = 0;
            let totalAmount = 0;
            
            items.forEach(item => {
                const quantity = item.querySelector('input[name="quantity[]"]').value || 0;
                const cost_price = item.querySelector('input[name="cost_price[]"]').value || 0;
                
                totalQuantity += parseInt(quantity);
                totalAmount += parseFloat(quantity) * parseFloat(cost_price);
            });
            
            document.getElementById('totalQuantity').textContent = totalQuantity;
            document.getElementById('totalAmount').textContent = '£' + totalAmount.toFixed(2);
        }

        // Add first item by default
       
         window.onload = function(){
            addItem();
        };
        function viewOrderDetails(orderId) {
            // You can implement a modal to show order details
            alert('Viewing order details is not available at this moment');
        }
    </script>
</body>
</html>