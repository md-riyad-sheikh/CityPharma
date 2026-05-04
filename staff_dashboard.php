<?php
session_start();
include("config.php");


   //Security Check

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'staff') {
    header("Location: login.php");
    exit();
}




$error_message = '';
$success_message = '';

//Handle prescription part
if (isset($_POST['dispense_prescription'])) {
    $prescription_id = intval($_POST['prescription_id']);
    $batch_id = intval($_POST['batch_id']);
    $payment_method = mysqli_real_escape_string($conn, $_POST['payment_method']);
    $amount = floatval($_POST['amount']);
    
    // Begin transaction
    mysqli_begin_transaction($conn);
    
    try {
        // Get prescription items first
        $items_query = "SELECT prescription_items.*, products.price FROM prescription_items 
                       JOIN products ON prescription_items.product_id = products.id 
                       WHERE prescription_items.prescription_id = $prescription_id";
        $items_result = mysqli_query($conn, $items_query);
        
        if (mysqli_num_rows($items_result) == 0) {
            throw new Exception("No items found in this prescription");
        }
        
        // Update prescription status
        $update_prescription = "UPDATE prescriptions SET status = 'dispensed', dispensed_at = NOW(), dispensed_by = '$username' WHERE prescriptions.prescription_id = $prescription_id";
        if (!mysqli_query($conn, $update_prescription)) {
            throw new Exception("Error updating prescription status");
        }
        
        // Update batch quantity for each item (simplified - assumes one batch for all items)
        // For multiple items, you'd need more complex logic
        $update_batch = "UPDATE batches SET quantity = quantity - (SELECT SUM(prescription_items.quantity) FROM prescription_items WHERE prescription_items.prescription_id = $prescription_id) WHERE batches.id = $batch_id AND batches.quantity >= (SELECT SUM(prescription_items.quantity) FROM prescription_items WHERE prescription_items.prescription_id = $prescription_id)";
        
        if (!mysqli_query($conn, $update_batch) || mysqli_affected_rows($conn) == 0) {
            throw new Exception("Insufficient stock or batch not found");
        }
        
        // Insert payment record
        $receipt_number = 'RCP-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
        $insert_payment = "INSERT INTO payments (prescription_id, amount, payment_method, receipt_number, dispensed_by, payment_date)
                          VALUES ($prescription_id, $amount, '$payment_method', '$receipt_number', '$username', NOW())";
        
        if (!mysqli_query($conn, $insert_payment)) {
            throw new Exception("Error recording payment");
        }
        
        mysqli_commit($conn);
        $success_message = "Prescription dispensed successfully! Receipt: $receipt_number";
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $error_message = $e->getMessage();
    }
}

//Add prescription with multiple medicines
if (isset($_POST['add_prescription'])) {
    $patient_name = mysqli_real_escape_string($conn, trim($_POST['patient_name']));
    $patient_age = intval($_POST['patient_age']);
    $doctor_name = mysqli_real_escape_string($conn, trim($_POST['doctor_name']));
    $notes = mysqli_real_escape_string($conn, trim($_POST['notes']));
    
    // Get items from form
    $product_ids = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    
    $errors = [];
    if (empty($patient_name)) $errors[] = "Patient name is required";
    if (empty($product_ids)) $errors[] = "At least one medicine is required";
    
    if (empty($errors)) {
        mysqli_begin_transaction($conn);
        
        try {
            // Insert into prescriptions table
            $query = "INSERT INTO prescriptions (patient_name, patient_age, doctor_name, notes, created_by, created_at, status)
                     VALUES ('$patient_name', $patient_age, '$doctor_name', '$notes', '$username', NOW(), 'pending')";
            
            if (!mysqli_query($conn, $query)) {
                throw new Exception("Error adding prescription: " . mysqli_error($conn));
            }
            $prescription_id = mysqli_insert_id($conn);
            
            // Insert each item
            for ($i = 0; $i < count($product_ids); $i++) {
                $product_id = intval($product_ids[$i]);
                $quantity = intval($quantities[$i]);
                
                // Get product price using subquery
                $item_query = "INSERT INTO prescription_items (prescription_id, product_id, quantity, unit_price, notes) 
                              VALUES ($prescription_id, $product_id, $quantity, (SELECT products.price FROM products WHERE products.id = $product_id), NULL)";
                
                if (!mysqli_query($conn, $item_query)) {
                    throw new Exception("Error adding prescription item: " . mysqli_error($conn));
                }
            }
            
            mysqli_commit($conn);
            $success_message = "Prescription added successfully!";
            
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error_message = "Error adding prescription: " . $e->getMessage();
        }
    } else {
        $error_message = implode("<br>", $errors);
    }
}


// Get pending prescriptions (with items count and total)
$pending_prescriptions = mysqli_query($conn, "
    SELECT 
        prescriptions.*,
        COUNT(prescription_items.item_id) as item_count,
        COALESCE(SUM(prescription_items.quantity * prescription_items.unit_price), 0) as total_amount
    FROM prescriptions
    LEFT JOIN prescription_items ON prescriptions.prescription_id = prescription_items.prescription_id
    WHERE prescriptions.status = 'pending'
    GROUP BY prescriptions.prescription_id
    ORDER BY prescriptions.created_at DESC
");

// Get available batches with stock
$batches = mysqli_query($conn, "
    SELECT batches.*, products.name as product_name 
    FROM batches
    JOIN products ON batches.medicine_id = products.id
    WHERE batches.quantity > 0 AND batches.expiry_date > CURDATE()
    ORDER BY batches.expiry_date ASC
");

// Get products for dropdown
$products = mysqli_query($conn, "SELECT products.id, products.name, products.price FROM products ORDER BY products.name");

// Get today's stats
$today_stats = mysqli_fetch_assoc(mysqli_query($conn, "
    SELECT 
        COUNT(DISTINCT prescriptions.prescription_id) as prescriptions_today,
        COALESCE(SUM(payments.amount), 0) as revenue_today
    FROM prescriptions
    LEFT JOIN payments ON prescriptions.prescription_id = payments.prescription_id
    WHERE DATE(prescriptions.created_at) = CURDATE()
"));

// Get recent dispensed prescriptions
$recent_dispensed = mysqli_query($conn, "
    SELECT 
        prescriptions.prescription_id,
        prescriptions.patient_name,
        prescriptions.created_at,
        payments.amount,
        payments.receipt_number,
        payments.payment_method,
        COUNT(prescription_items.item_id) as item_count
    FROM prescriptions
    JOIN payments ON prescriptions.prescription_id = payments.prescription_id
    LEFT JOIN prescription_items ON prescriptions.prescription_id = prescription_items.prescription_id
    WHERE prescriptions.status = 'dispensed'
    GROUP BY prescriptions.prescription_id
    ORDER BY prescriptions.created_at DESC
    LIMIT 10
");

// Get low stock alerts
$low_stock = mysqli_query($conn, "
    SELECT products.name, products.reorder_level, COALESCE(SUM(batches.quantity), 0) as total_stock
    FROM products
    LEFT JOIN batches ON products.id = batches.medicine_id
    GROUP BY products.id
    HAVING total_stock < products.reorder_level
    LIMIT 5
");
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Staff Dashboard - CityPharma</title>
    
    <link rel="stylesheet" href="staff_dashboard.css">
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
            <a href="staff_dashboard.php" class="active">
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
            <a href="stock-check.php">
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
                <h1><i class="fa-solid fa-house"></i> Staff Dashboard</h1>
                <div class="user-welcome">
                    <i class="fas fa-user-circle"></i>
                </div>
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

            <!-- Low Stock Alerts -->
            <?php if (mysqli_num_rows($low_stock) > 0): ?>
                <div class="alert-box warning">
                    <h4><i class="fas fa-exclamation-triangle"></i> Low Stock Alert</h4>
                    <?php while ($stock = mysqli_fetch_assoc($low_stock)): ?>
                        <p><?php echo htmlspecialchars($stock['name']); ?>: <?php echo $stock['total_stock']; ?> units (Reorder at <?php echo $stock['reorder_level']; ?>)</p>
                    <?php endwhile; ?>
                </div>
            <?php endif; ?>

            <!-- Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="fas fa-prescription"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $today_stats['prescriptions_today'] ?? 0; ?></h3>
                        <p>Prescription/s Today</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon green"><i class="fas fa-money-bill"></i></div>
                    <div class="stat-content">
                        <h3>£<?php echo number_format($today_stats['revenue_today'] ?? 0, 2); ?></h3>
                        <p>Revenue Today</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon yellow"><i class="fas fa-hourglass-half"></i></div>
                    <div class="stat-content">
                        <h3><?php echo mysqli_num_rows($pending_prescriptions); ?></h3>
                        <p>Pending Prescription/s</p>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div style="display: flex; gap: 1rem; margin-bottom: 2rem;">
                <button class="btn btn-primary" onclick="redirectToAddPrescription()">
                    <i class="fas fa-plus"></i> New Prescription
                </button>
            </div>

            <div class="dashboard-grid">
                <!-- Pending Prescriptions -->
                <div class="dashboard-card">
                    <div class="card-header">
                        <h3><i class="fas fa-clock"></i> Pending Prescriptions</h3>
                        <span class="badge-count"><?php echo mysqli_num_rows($pending_prescriptions); ?></span>
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th>Patient</th>
                                <th>Items</th>
                                <th>Total</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($pending_prescriptions) > 0): ?>
                                <?php while ($pres = mysqli_fetch_assoc($pending_prescriptions)): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($pres['patient_name']); ?></td>
                                        <td><?php echo $pres['item_count']; ?> item(s)</td>
                                        <td>£<?php echo number_format($pres['total_amount'], 2); ?></td>
                                        <td>
                                            <button class="btn-small" onclick="window.location.href='dispense.php?prescription=<?php echo $pres['prescription_id']; ?>'">
                                                <i class="fas fa-hand-holding-medical"></i> Dispense
                                            </button>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="4" style="text-align: center;">No pending prescriptions</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Recent Dispensed -->
                <div class="dashboard-card">
                    <div class="card-header">
                        <h3><i class="fas fa-history"></i> Recently Dispensed</h3>
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th>Patient</th>
                                <th>Items</th>
                                <th>Receipt</th>
                                <th>Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($recent_dispensed) > 0): ?>
                                <?php while ($disp = mysqli_fetch_assoc($recent_dispensed)): ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($disp['patient_name']); ?></td>
                                        <td><?php echo $disp['item_count']; ?> item(s)</td>
                                        <td><?php echo $disp['receipt_number']; ?></td>
                                        <td>£<?php echo number_format($disp['amount'], 2); ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="4" style="text-align: center;">No recent dispensations</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Available Stock -->
                <div class="dashboard-card" style="grid-column: span 2;">
                    <div class="card-header">
                        <h3><i class="fas fa-boxes"></i> Available Stock</h3>
                    </div>
                    
                    <table>
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Batch</th>
                                <th>Quantity</th>
                                <th>Expiry Date</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($batches) > 0): ?>
                                <?php while ($batch = mysqli_fetch_assoc($batches)): 
                                    $days_left = (strtotime($batch['expiry_date']) - time()) / (60 * 60 * 24);
                                    $expiry_status = ($days_left < 0) ? 'Expired' : (($days_left <= 30) ? 'Expiring Soon' : 'Valid');
                                ?>
                                    <tr>
                                        <td><?php echo htmlspecialchars($batch['product_name']); ?></td>
                                        <td><?php echo $batch['batch_number']; ?></td>
                                        <td><?php echo $batch['quantity']; ?> units</td>
                                        <td><?php echo date('d M Y', strtotime($batch['expiry_date'])); ?></td>
                                        <td><span class="status-badge"><?php echo $expiry_status; ?></span></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr><td colspan="5" style="text-align: center;">No stock available</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

   
    <script>
        let itemCount = 1;
        
        function redirectToAddPrescription() {
    window.location.href = 'prescriptions.php?action=add';
}
        
        function closeModal(modalId) {
            document.getElementById(modalId).classList.remove('active');
        }
        
        window.onclick = function(event) {
            if (event.target.classList.contains('modal')) {
                event.target.classList.remove('active');
            }
        }
    </script>
</body>
</html>