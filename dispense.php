<?php
session_start();
include("config.php");

//Checking Security
if (!isset($_SESSION['role']) || $_SESSION['role'] != 'staff') {
    header("Location: login.php");
    exit();
}

// Initialize variables
$error_message = '';
$success_message = '';


//Dispense prescriptions with multiple medicines

if (isset($_POST['dispense_prescription'])) {
    $prescription_id = intval($_POST['prescription_id']);
    $payment_method = mysqli_real_escape_string($conn, $_POST['payment_method']);
    $amount = floatval($_POST['amount']);
    
    // Get all items for a prescription
    $items_query = "SELECT prescription_items.* FROM prescription_items WHERE prescription_items.prescription_id = $prescription_id";
    $items_result = mysqli_query($conn, $items_query);
    $items = mysqli_fetch_all($items_result, MYSQLI_ASSOC);
    
    //Begin transaction
    mysqli_begin_transaction($conn);
    
    try {
        // Check if prescription exists and is pending
        $check_pres = mysqli_query($conn, "SELECT prescriptions.status FROM prescriptions WHERE prescriptions.prescription_id = $prescription_id");
        $pres_data = mysqli_fetch_assoc($check_pres);
        
        if (!$pres_data || $pres_data['status'] != 'pending') {
            throw new Exception("Invalid or already dispensed prescription");
        }
        
        // Looping for each item in items
        foreach ($items as $item) {
            $product_id = $item['product_id'];
            $quantity = $item['quantity'];
            $batch_id = intval($_POST['batch_id_' . $product_id]);
            
            // Check batch stock
            $check_batch = mysqli_query($conn, "SELECT batches.quantity FROM batches WHERE batches.id = $batch_id AND batches.medicine_id = $product_id FOR UPDATE");
            $batch_data = mysqli_fetch_assoc($check_batch);
            
            if (!$batch_data || $batch_data['quantity'] < $quantity) {
                throw new Exception("Insufficient stock for product ID: $product_id");
            }
            
            // Update batch quantity
            $update_batch = "UPDATE batches SET batches.quantity = batches.quantity - $quantity WHERE batches.id = $batch_id";
            if (!mysqli_query($conn, $update_batch) || mysqli_affected_rows($conn) == 0) {
                throw new Exception("Error updating batch stock for product ID: $product_id");
            }
            
            // Insert stock tracking for each item
            $insert_tracking = "INSERT INTO stock_tracking (product_id, batch_id, action_type, quantity, reference_id, user_id, created_at)
                               VALUES ($product_id, $batch_id, 'dispense', $quantity, $prescription_id, DEFAULT, NOW())";
            if (!mysqli_query($conn, $insert_tracking)) {
                throw new Exception("Error updating stock tracking for product ID: $product_id");
            }
        }
        
        // Update prescription status
        $update_pres = "UPDATE prescriptions SET prescriptions.status = 'dispensed', prescriptions.dispensed_at = NOW() WHERE prescriptions.prescription_id = $prescription_id";
        if (!mysqli_query($conn, $update_pres)) {
            throw new Exception("Error updating prescription");
        }
        
        // Generate unique receipt number
        $receipt_number = 'RCP-' . date('Ymd') . '-' . str_pad($prescription_id, 3, '0', STR_PAD_LEFT) . '-' . rand(100, 999);
        
        // Insert payment record
        $insert_payment = "INSERT INTO payments (prescription_id, amount, payment_method, receipt_number, payment_date)
                          VALUES ($prescription_id, $amount, '$payment_method', '$receipt_number', NOW())";
        if (!mysqli_query($conn, $insert_payment)) {
            throw new Exception("Error recording payment: " . mysqli_error($conn));
        }
        
        mysqli_commit($conn);
        $success_message = "Prescription dispensed successfully! Receipt: $receipt_number";
       
        $user_id = $_SESSION['user_id'] ?? 1;
        $action = 'UPDATE';
        $module = 'dispense';
        
        // Insert audit log - using full table name
        $audit_query = "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at)
                        VALUES ($user_id, '$action', '$module', $prescription_id, NOW())";
        
        if (!mysqli_query($conn, $audit_query)) {
            error_log("Failed to insert audit log: " . mysqli_error($conn));
        }
        
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $error_message = $e->getMessage();
    }
}


$selected_prescription = null;
$prescription_items = [];
$total_amount = 0;

if (isset($_GET['prescription'])) {
    $prescription_id = intval($_GET['prescription']);
    
    // Get prescription header
    $prescription_query = "SELECT * FROM prescriptions WHERE prescriptions.prescription_id = $prescription_id AND prescriptions.status = 'pending'";
    $prescription_result = mysqli_query($conn, $prescription_query);
    
    if (mysqli_num_rows($prescription_result) > 0) {
        $selected_prescription = mysqli_fetch_assoc($prescription_result);
        
        // Get all items for this prescription
        $items_query = "
            SELECT prescription_items.*, products.name as product_name, products.price 
            FROM prescription_items
            JOIN products ON prescription_items.product_id = products.id
            WHERE prescription_items.prescription_id = $prescription_id
        ";
        $items_result = mysqli_query($conn, $items_query);
        $prescription_items = mysqli_fetch_all($items_result, MYSQLI_ASSOC);
        
        //Calculate total amount
        $total_amount = 0;
        foreach ($prescription_items as $item) {
            $total_amount += $item['quantity'] * $item['price'];
        }
    } else {
        $error_message = "Prescription not found or already dispensed";
    }
}

// Get all pending prescriptions for dropdown
$pending_prescriptions_query = "
    SELECT 
        prescriptions.prescription_id, 
        prescriptions.patient_name, 
        COUNT(prescription_items.item_id) as item_count,
        COALESCE(SUM(prescription_items.quantity * prescription_items.unit_price), 0) as total_amount
    FROM prescriptions
    LEFT JOIN prescription_items ON prescriptions.prescription_id = prescription_items.prescription_id
    WHERE prescriptions.status = 'pending'
    GROUP BY prescriptions.prescription_id
    ORDER BY prescriptions.created_at ASC
";
$pending_prescriptions = mysqli_query($conn, $pending_prescriptions_query);

// Get available batches with stock
$batches_query = "
    SELECT batches.*, products.name as product_name, products.price, products.id as product_id
    FROM batches
    JOIN products ON batches.medicine_id = products.id
    WHERE batches.quantity > 0 AND batches.expiry_date > CURDATE()
    ORDER BY products.name, batches.expiry_date ASC
";
$batches = mysqli_query($conn, $batches_query);

// Organize batches by product ID for easy access
$batches_by_product = [];
while ($batch = mysqli_fetch_assoc($batches)) {
    $product_id = $batch['product_id'];
    if (!isset($batches_by_product[$product_id])) {
        $batches_by_product[$product_id] = [];
    }
    $batches_by_product[$product_id][] = $batch;
}

// Get today's dispensing stats
$today_stats_query = "
    SELECT 
        COUNT(DISTINCT stock_tracking.movement_id) as transactions,
        COUNT(DISTINCT stock_tracking.reference_id) as prescriptions,
        COALESCE(SUM(payments.amount), 0) as revenue,
        COUNT(DISTINCT stock_tracking.batch_id) as batches_used
    FROM stock_tracking
    LEFT JOIN payments ON stock_tracking.reference_id = payments.prescription_id
    WHERE stock_tracking.action_type = 'dispense' AND DATE(stock_tracking.created_at) = CURDATE()
";
$today_stats_result = mysqli_query($conn, $today_stats_query);
$today_stats = mysqli_fetch_assoc($today_stats_result);

// Get recent dispensations
$recent_dispenses_query = "
    SELECT 
        prescriptions.prescription_id,
        prescriptions.patient_name,
        COUNT(prescription_items.item_id) as item_count,
        payments.amount,
        payments.receipt_number,
        payments.payment_method,
        payments.payment_date,
        'Riyad' as dispensed_by
    FROM prescriptions
    JOIN payments ON prescriptions.prescription_id = payments.prescription_id
    LEFT JOIN prescription_items ON prescriptions.prescription_id = prescription_items.prescription_id
    WHERE prescriptions.status = 'dispensed'
    GROUP BY prescriptions.prescription_id
    ORDER BY payments.payment_date DESC
    LIMIT 10
";
$recent_dispenses = mysqli_query($conn, $recent_dispenses_query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dispense Medicine - CityPharma</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="dispense.css">
    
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
            <a href="dispense.php" class="active">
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
                <h1><i class="fas fa-hand-holding-medical"></i> Dispense Medicine</h1>
                <div class="user-badge"><i class="fas fa-user-circle"></i></div>
            </div>

            <!-- Alert Messages -->
            <?php if ($error_message): ?>
                <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo $error_message; ?></div>
            <?php endif; ?>

            <?php if ($success_message): ?>
                <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo $success_message; ?></div>
            <?php endif; ?>

            <!-- Today's Stats -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="fa-solid fa-calendar-check"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $today_stats['prescriptions'] ?? 0; ?></h3>
                        <p>Dispensed Today</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon green"><i class="fas fa-money-bill"></i></div>
                    <div class="stat-content">
                        <h3>£<?php echo number_format($today_stats['revenue'] ?? 0, 2); ?></h3>
                        <p>Today's Sales</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon yellow"><i class="fa-solid fa-barcode"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $today_stats['batches_used'] ?? 0; ?></h3>
                        <p>Batches Used</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon purple"><i class="fas fa-exchange-alt"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $today_stats['transactions'] ?? 0; ?></h3>
                        <p>Transactions</p>
                    </div>
                </div>
            </div>

            <div class="dispense-grid">
                <!-- Dispense Form -->
                <div class="form-card">
                    <h3 class="form-title"><i class="fas fa-hand-holding-medical"></i> <?php echo $selected_prescription ? 'Dispense Prescription' : 'Select Prescription'; ?></h3>

                    <?php if (!$selected_prescription): ?>
                        <form method="GET" action="dispense.php">
                            <div class="form-group">
                                <label><i class="fas fa-prescription"></i> Choose Prescription</label>
                                <select name="prescription" required onchange="this.form.submit()">
                                    <option value="">-- Select a pending prescription --</option>
                                    <?php while ($pres = mysqli_fetch_assoc($pending_prescriptions)): ?>
                                        <option value="<?php echo $pres['prescription_id']; ?>">
                                            <?php echo str_pad($pres['prescription_id'], 3, '0', STR_PAD_LEFT); ?> - 
                                            <?php echo htmlspecialchars($pres['patient_name']); ?> - 
                                            <?php echo $pres['item_count']; ?> medicine(s) - 
                                            £<?php echo number_format($pres['total_amount'], 2); ?>
                                        </option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary" style="width: 100%;"><i class="fas fa-arrow-right"></i> Load Prescription</button>
                        </form>
                    <?php else: ?>
                        <!-- Prescription Details -->
                        <div class="prescription-info">
                            <div class="info-row">
                                <span class="info-label">Prescription</span>
                                <span class="info-value"><?php echo str_pad($selected_prescription['prescription_id'], 3, '0', STR_PAD_LEFT); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Patient</span>
                                <span class="info-value"><?php echo htmlspecialchars($selected_prescription['patient_name']); ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Doctor</span>
                                <span class="info-value"><?php echo $selected_prescription['doctor_name'] ? htmlspecialchars($selected_prescription['doctor_name']) : '-'; ?></span>
                            </div>
                            <div class="info-row">
                                <span class="info-label">Total Amount</span>
                                <span class="info-value highlight">£<?php echo number_format($total_amount, 2); ?></span>
                            </div>
                        </div>

                        <!-- Medicines List with Batch Selection -->
                        <form method="POST" id="dispenseForm">
                            <input type="hidden" name="prescription_id" value="<?php echo $selected_prescription['prescription_id']; ?>">
                            <input type="hidden" name="amount" value="<?php echo $total_amount; ?>">
                            
                            <label><i class="fas fa-capsules"></i> Medicines & Batch Selection</label>
                            <table class="items-table">
                                <thead>
                                    <tr>
                                        <th>Medicine</th>
                                        <th>Quantity</th>
                                        <th>Select Batch</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($prescription_items as $item): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($item['product_name']); ?></td>
                                            <td><?php echo $item['quantity']; ?> units</td>
                                            <td>
                                                <select name="batch_id_<?php echo $item['product_id']; ?>" class="batch-select" required>
                                                    <option value="">-- Select Batch --</option>
                                                    <?php if (isset($batches_by_product[$item['product_id']])): ?>
                                                        <?php foreach ($batches_by_product[$item['product_id']] as $batch): ?>
                                                            <option value="<?php echo $batch['id']; ?>"
                                                                <?php echo ($batch['quantity'] < $item['quantity']) ? 'disabled' : ''; ?>>
                                                                <?php echo $batch['batch_number']; ?> - 
                                                                Exp: <?php echo date('d M Y', strtotime($batch['expiry_date'])); ?> - 
                                                                Stock: <?php echo $batch['quantity']; ?> units
                                                                <?php echo ($batch['quantity'] < $item['quantity']) ? ' (Insufficient)' : ''; ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <option disabled>No batches available</option>
                                                    <?php endif; ?>
                                                </select>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>

                            <div class="form-group">
                                <label><i class="fas fa-credit-card"></i> Payment Method *</label>
                                <select name="payment_method" required>
                                    <option value="cash">Cash</option>
                                    <option value="card">Card</option>
                                    
                                </select>
                            </div>

                            <button type="submit" name="dispense_prescription" class="btn btn-success" onclick="return confirm('Dispense this prescription? This action cannot be undone.')">
                                <i class="fas fa-check-circle"></i> Complete Dispense (£<?php echo number_format($total_amount, 2); ?>)
                            </button>
                            
                            <a href="dispense.php" style="display: block; text-align: center; margin-top: 1rem; color: #64748b; text-decoration: none;">
                                <i class="fas fa-times"></i> Cancel and choose another
                            </a>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- Available Stock Summary -->
                <div class="form-card">
                    <h3 class="form-title"><i class="fas fa-boxes"></i> Available Stock Summary</h3>
                    <table style="font-size: 0.85rem; width: 100%;">
                        <thead>
                            <tr>
                                <th>Product</th>
                                <th>Batch</th>
                                <th>Stock</th>
                                <th>Expiry</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $count = 0;
                            foreach ($batches_by_product as $product_id => $product_batches):
                                foreach ($product_batches as $batch):
                                    if ($count < 3):
                            ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($batch['product_name']); ?></td>
                                            <td><?php echo $batch['batch_number']; ?></td>
                                            <td><?php echo $batch['quantity']; ?></td>
                                            <td><?php echo date('d M Y', strtotime($batch['expiry_date'])); ?></td>
                                        </tr>
                            <?php 
                                        $count++;
                                    endif;
                                endforeach;
                            endforeach; 
                            ?>
                            <?php if ($count == 0): ?>
                                <tr>
                                    <td colspan="4" style="text-align: center;">No stock available</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                    <a href="stock-check.php" style="display: block; text-align: center; margin-top: 1rem; color: #3b82f6; text-decoration: none;">
                        <i class="fas fa-arrow-right"></i> View All Stock
                    </a>
                </div>

                <!-- Recent Dispensations -->
                <div class="table-card">
                    <div class="table-header">
                        <h3><i class="fas fa-history"></i> Recent Dispensations</h3>
                    </div>

                    <table>
                        <thead>
                            <tr>
                                <th>Receipt</th>
                                <th>Patient</th>
                                <th>Items</th>
                                <th>Amount</th>
                                <th>Payment</th>
                                <th>Time</th>
                                <th>Staff</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($recent_dispenses) > 0): ?>
                                <?php while ($disp = mysqli_fetch_assoc($recent_dispenses)): 
                                    $payment_class = 'payment-' . strtolower($disp['payment_method']);
                                ?>
                                    <tr>
                                        <td><span class="receipt-badge"><?php echo $disp['receipt_number']; ?></span></td>
                                        <td><?php echo htmlspecialchars($disp['patient_name']); ?></td>
                                        <td><?php echo $disp['item_count']; ?> item(s)</td>
                                        <td><strong>£<?php echo number_format($disp['amount'], 2); ?></strong></td>
                                        <td><span class="payment-badge <?php echo $payment_class; ?>"><?php echo ucfirst($disp['payment_method']); ?></span></td>
                                        <td><?php echo date('H:i', strtotime($disp['payment_date'])); ?></td>
                                        <td><?php echo $disp['dispensed_by']; ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" style="text-align: center; padding: 2rem;">No dispensations yet today</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        setTimeout(function() {
            document.querySelectorAll('.alert').forEach(function(alert) {
                alert.style.opacity = '0';
                setTimeout(() => alert.style.display = 'none', 300);
            });
        }, 5000);
    </script>
</body>
</html>