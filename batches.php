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



//Add Batch
if (isset($_POST['add_batch'])) {
    $medicine_id = intval($_POST['medicine_id']);
    $batch_number = mysqli_real_escape_string($conn, trim($_POST['batch_number']));
    $expiry_date = mysqli_real_escape_string($conn, $_POST['expiry_date']);
    $quantity = intval($_POST['quantity']);
    
    // Validation
    $errors = [];
    if ($medicine_id <= 0) $errors[] = "Please select a medicine";
    if (empty($batch_number)) $errors[] = "Batch number is required";
    if (empty($expiry_date)) $errors[] = "Expiry date is required";
    if ($quantity <= 0) $errors[] = "Quantity must be greater than 0";
    
    // Check if batch number already exists
    $check_query = "SELECT id FROM batches WHERE batch_number = '$batch_number'";
    $check_result = mysqli_query($conn, $check_query);
    if (mysqli_num_rows($check_result) > 0) {
        $errors[] = "Batch number already exists";
    }
    
    if (empty($errors)) {
        $query = "INSERT INTO batches (medicine_id, batch_number, expiry_date, quantity, created_at) 
                  VALUES ($medicine_id, '$batch_number', '$expiry_date', $quantity, NOW())";
        
        if (mysqli_query($conn, $query)) {
            $success_message = "Batch added successfully!";
            $user_id = $_SESSION['user_id'] ?? 1;
            $action = 'CREATE';
            $module = 'batches';
            $medicine_id = $_POST['medicine_id'];

            mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at) 
                             VALUES ($user_id, '$action', '$module', $medicine_id, NOW())");
        } else {
            $error_message = "Error adding batch: " . mysqli_error($conn);
        }
    } else {
        $error_message = implode("<br>", $errors);
    }
}

// Handle Delete Batch
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $user_id = $_SESSION['user_id'] ?? 1;
    $action = 'DELETE';
    $module = 'batches';

    mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at)
    VALUES ($user_id, '$action', '$module', $id, NOW())
    ");


    $check_query = "SELECT id FROM batches WHERE id = $id";
    $check_result = mysqli_query($conn, $check_query);
    
    if (mysqli_num_rows($check_result) > 0) {
        $delete_query = "DELETE FROM batches WHERE id = $id";
        
        if (mysqli_query($conn, $delete_query)) {
            $success_message = "Batch deleted successfully!";
        } else {
            $error_message = "Error deleting batch: " . mysqli_error($conn);
        }
    } else {
        $error_message = "Batch not found!";
    }
    
    header("Location: batches.php" . ($success_message ? "?success=" . urlencode($success_message) : ""));
    exit();
}

// Handle Update Batch
if (isset($_POST['update_batch'])) {
    $id = intval($_POST['id']);
    $medicine_id = intval($_POST['medicine_id']);
    $batch_number = mysqli_real_escape_string($conn, trim($_POST['batch_number']));
    $expiry_date = mysqli_real_escape_string($conn, $_POST['expiry_date']);
    $quantity = intval($_POST['quantity']);
    
    // Validation
    $errors = [];
    if ($medicine_id <= 0) $errors[] = "Please select a medicine";
    if (empty($batch_number)) $errors[] = "Batch number is required";
    if (empty($expiry_date)) $errors[] = "Expiry date is required";
    if ($quantity <= 0) $errors[] = "Quantity must be greater than 0";
    
    // Check if batch number exists for other records
    $check_query = "SELECT id FROM batches WHERE batch_number = '$batch_number' AND id != $id";
    $check_result = mysqli_query($conn, $check_query);
    if (mysqli_num_rows($check_result) > 0) {
        $errors[] = "Batch number already exists";
    }
    
    if (empty($errors)) {
        $query = "UPDATE batches 
                  SET medicine_id = $medicine_id,
                      batch_number = '$batch_number',
                      expiry_date = '$expiry_date',
                      quantity = $quantity
                  WHERE id = $id";
        
        if (mysqli_query($conn, $query)) {
            $success_message = "Batch updated successfully!";
            $user_id = $_SESSION['user_id'] ?? 1;
            $action = 'UPDATE';
            $module = 'products';
            $medicine_id = $_POST['id'];

            mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at) 
                             VALUES ($user_id, '$action', '$module', $medicine_id, NOW())");
        } else {
            $error_message = "Error updating batch: " . mysqli_error($conn);
        }
    } else {
        $error_message = implode("<br>", $errors);
    }
}

// Get Batch for Edit
if (isset($_GET['edit'])) {
    $id = intval($_GET['edit']);
    $result = mysqli_query($conn, "SELECT * FROM batches WHERE id = $id");
    
    if (mysqli_num_rows($result) > 0) {
        $edit_data = mysqli_fetch_assoc($result);
    } else {
        $error_message = "Batch not found!";
    }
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
$total_query = "SELECT COUNT(*) as count FROM batches";
$total_result = mysqli_query($conn, $total_query);
$total_row = mysqli_fetch_assoc($total_result);
$total_pages = ceil($total_row['count'] / $records_per_page);

// Fetch batches with medicine names
$query = "SELECT batches.*, products.name AS medicine_name, products.category 
          FROM batches 
          JOIN products ON batches.medicine_id = products.id 
          ORDER BY 
            CASE 
                WHEN expiry_date < CURDATE() THEN 1
                WHEN expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 2
                ELSE 3
            END,
            expiry_date ASC
          LIMIT $offset, $records_per_page";
$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Batch-Management-CityPharma</title>
    <link rel="stylesheet" href="batches.css">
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
            <a href="batches.php" class="active">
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
                    <i class="fa-solid fa-barcode"></i> 
                    Batch Management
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
                <strong>Expiry Tracking:</strong> 
                <span style="color: #991b1b;">Red rows</span> = Expired | 
                <span style="color: #92400e;">Yellow rows</span> = Expiring within 30 days |
                <span style="color: #166534;">Green rows</span> = Valid
            </div>

            <!-- Add/Edit Form -->
            <div class="form-card">
                <h3 class="form-title">
                    <?php if ($edit_data): ?>
                        <i class="fas fa-edit"></i> Edit Batch
                    <?php else: ?>
                        <i class="fas fa-plus-circle"></i> Add New Batch
                    <?php endif; ?>
                </h3>
                
                <form method="POST" action="batches.php">
                    <?php if ($edit_data): ?>
                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($edit_data['id']); ?>">
                    <?php endif; ?>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label>
                                <i class="fas fa-capsules"></i>
                                Medicine
                            </label>
                            <select name="medicine_id" required>
                                <option value="">-- Select Medicine --</option>
                                <?php
                                $medicines = mysqli_query($conn, "SELECT * FROM products ORDER BY name");
                                while ($medicine = mysqli_fetch_assoc($medicines)):
                                    $selected = ($edit_data && $edit_data['medicine_id'] == $medicine['id']) ? 'selected' : '';
                                ?>
                                    <option value="<?php echo $medicine['id']; ?>" <?php echo $selected; ?>>
                                        <?php echo htmlspecialchars($medicine['name']); ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>
                                <i class="fas fa-barcode"></i>
                                Batch Number
                            </label>
                            <input type="text" name="batch_number" 
                                   value="<?php echo $edit_data ? htmlspecialchars($edit_data['batch_number']) : ''; ?>" 
                                   placeholder="e.g., BATCH-2024-001" 
                                   required>
                        </div>
                        
                        <div class="form-group">
                            <label>
                                <i class="fas fa-calendar-alt"></i>
                                Expiry Date
                            </label>
                            <input type="date" name="expiry_date" 
                                   value="<?php echo $edit_data ? htmlspecialchars($edit_data['expiry_date']) : ''; ?>" 
                                   min="<?php echo date('Y-m-d'); ?>"
                                   required>
                        </div>
                        
                        <div class="form-group">
                            <label>
                                <i class="fas fa-boxes"></i>
                                Quantity
                            </label>
                            <input type="number" name="quantity" 
                                   value="<?php echo $edit_data ? htmlspecialchars($edit_data['quantity']) : ''; ?>" 
                                   placeholder="Enter quantity" 
                                   min="1" 
                                   required>
                        </div>
                    </div>
                    
                    <div class="button-box">
                        <button type="submit" 
                                name="<?php echo $edit_data ? 'update_batch' : 'add_batch'; ?>" 
                                class="btn btn-primary">
                            <i class="fas <?php echo $edit_data ? 'fa-sync-alt' : 'fa-save'; ?>"></i>
                            <?php echo $edit_data ? 'Update Batch' : 'Save Batch'; ?>
                        </button>
                        
                        <?php if ($edit_data): ?>
                            <a href="batches.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i>
                                Cancel
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Batches Table -->
            <div class="table-container">
                <div class="table-header">
                    <h3>
                        <i class="fas fa-list"></i>
                        Batch Inventory List
                    </h3>
                    
                    <?php
                    // Get statistics
                    $stats_query = "SELECT 
                        SUM(CASE WHEN expiry_date < CURDATE() THEN 1 ELSE 0 END) as expired_count,
                        SUM(CASE WHEN expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) as expiring_count,
                        COUNT(*) as total_count
                        FROM batches";
                    $stats_result = mysqli_query($conn, $stats_query);
                    $stats = mysqli_fetch_assoc($stats_result);
                    ?>
                    
                    <div class="stats-badge">
                        <span class="stat-item expired">
                            <i class="fas fa-times-circle"></i>
                            Expired: <?php echo $stats['expired_count']; ?>
                        </span>
                        <span class="stat-item warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            Expiring Soon: <?php echo $stats['expiring_count']; ?>
                        </span>
                        <span class="stat-item valid">
                            <i class="fas fa-check-circle"></i>
                            Total: <?php echo $stats['total_count']; ?>
                        </span>
                    </div>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Medicine</th>
                            <th>Batch Number</th>
                            <th>Expiry Date</th>
                            <th>Quantity</th>
                            <th>Days Left</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
    <?php if (mysqli_num_rows($result) > 0): ?>
        <?php while ($row = mysqli_fetch_assoc($result)): 
            $today = new DateTime();
            $today->setTime(0, 0, 0); // Set to midnight for accurate comparison
            
            $expiry = new DateTime($row['expiry_date']);
            $expiry->setTime(0, 0, 0);
            
            $interval = $today->diff($expiry);
            
            // Get correct days left (negative if expired)
            $days_left = $interval->days;
            if ($expiry < $today) {
                $days_left = -$days_left;
            }
            
            $row_class = '';
            $status_class = '';
            $status_text = '';
            
            // Use DateTime objects for consistent comparison
            if ($expiry < $today) {
                $row_class = 'expired';
                $status_class = 'status-expired';
                $status_text = 'Expired';
            } elseif ($expiry <= (new DateTime('+30 days'))->setTime(0, 0, 0)) {
                $row_class = 'warning';
                $status_class = 'status-warning';
                $status_text = 'Expiring Soon';
            } else {
                $row_class = "valid";
                $status_class = 'status-valid';
                $status_text = 'Valid';
            }
        ?>
            <tr class="<?php echo $row_class; ?>">
                <td>
                    <span class="medicine-badge">
                        <?php echo str_pad($row['id'], 3, '0', STR_PAD_LEFT); ?>
                    </span>
                </td>
                <td>
                    <strong><?php echo htmlspecialchars($row['medicine_name']); ?></strong>
                    <br>
                    <small style="color: #64748b;"><?php echo htmlspecialchars($row['category']); ?></small>
                </td>
                <td>
                    <code><?php echo htmlspecialchars($row['batch_number']); ?></code>
                </td>
                <td>
                    <i class="fas fa-calendar-alt" style="color: #64748b; margin-right: 5px;"></i>
                    <?php echo date('M d, Y', strtotime($row['expiry_date'])); ?>
                </td>
                <td>
                    <span style="font-weight: 600;">
                        <?php echo number_format($row['quantity']); ?>
                    </span>
                    <small style="color: #64748b;">units</small>
                </td>
                <td>
                    <?php if ($days_left < 0): ?>
                        <span style="color: #991b1b; font-weight: 600;">
                            <i class="fas fa-arrow-down"></i>
                            <?php echo abs($days_left); ?> days overdue
                        </span>
                    <?php elseif ($days_left == 0): ?>
                        <span style="color: #991b1b; font-weight: 600;">
                            <i class="fas fa-exclamation-circle"></i>
                            Expires today
                        </span>
                    <?php else: ?>
                        <span style="color: <?php echo $days_left <= 30 ? '#92400e' : '#166534'; ?>; font-weight: 600;">
                            <i class="fas fa-arrow-up"></i>
                            <?php echo $days_left; ?> days left
                        </span>
                    <?php endif; ?>
                </td>
                <td>
                    <span class="status-badge <?php echo $status_class; ?>">
                        <i class="fas 
                            <?php 
                                echo $status_text == 'Expired' ? 'fa-times-circle' : 
                                    ($status_text == 'Expiring Soon' ? 'fa-exclamation-triangle' : 'fa-check-circle'); 
                            ?>">
                        </i>
                        <?php echo $status_text; ?>
                    </span>
                </td>
                <td>
                    <div class="action-buttons">
                        <a href="batches.php?edit=<?php echo $row['id']; ?>" class="btn-edit">
                            <i class="fas fa-edit"></i>
                            Edit
                        </a>
                        <a href="batches.php?delete=<?php echo $row['id']; ?>" 
                           class="btn-delete"
                           onclick="return confirm('Are you sure you want to delete this batch? This action cannot be undone.');">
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
                <i class="fas fa-layer-group" style="font-size: 3rem; color: #94a3b8; margin-bottom: 1rem;"></i>
                <p style="color: #64748b;">No batches found. Add your first batch above.</p>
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
</body>
</html>