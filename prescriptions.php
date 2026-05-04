<?php
session_start();
include("config.php");

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'staff') {
    header("Location: login.php");
    exit();
}

// Initialize variables
$edit_data = null;
$error_message = '';
$success_message = '';
$view_data = null;




//Handling Prescription adding

if (isset($_POST['add_prescription'])) {
    $patient_name = mysqli_real_escape_string($conn, trim($_POST['patient_name']));
    $patient_age = intval($_POST['patient_age']);
    $doctor_name = mysqli_real_escape_string($conn, trim($_POST['doctor_name']));
    $notes = mysqli_real_escape_string($conn, trim($_POST['notes']));
    $created_by = $_SESSION['username'] ?? 'staff';
    
    // Get items from dynamic form - FIXED variable name
    $product_ids = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $item_notes = $_POST['item_notes'] ?? [];
    
    $errors = [];
    if (empty($patient_name)) $errors[] = "Patient name is required";
    if (empty($product_ids) || count($product_ids) == 0) $errors[] = "Please add at least one medicine";
    
    // Validate each item
    foreach ($product_ids as $index => $product_id) {
        if ($product_id <= 0) $errors[] = "Please select a product for item " . ($index + 1);
        if ($quantities[$index] <= 0) $errors[] = "Quantity must be greater than 0 for item " . ($index + 1);
    }
    
    if (empty($errors)) {
         
        mysqli_begin_transaction($conn);
        
        try {
            // Insert prescription header - FIXED: removed product_id and quantity from header
            $query = "INSERT INTO prescriptions (patient_name, patient_age, doctor_name, notes, created_by, created_at, status)
                     VALUES ('$patient_name', $patient_age, '$doctor_name', '$notes', 'Riyad', NOW(), 'pending')";
            
            if (!mysqli_query($conn, $query)) {
                throw new Exception("Error adding prescription: " . mysqli_error($conn));
            }
            $prescription_id = mysqli_insert_id($conn);
            
            // Insert each medicine item
            $all_success = true;
            
            for ($i = 0; $i < count($product_ids); $i++) {
                $product_id = intval($product_ids[$i]);
                $quantity = intval($quantities[$i]);
                $item_note = mysqli_real_escape_string($conn, trim($item_notes[$i] ?? ''));
                
                // Get product price using subquery
                $item_query = "INSERT INTO prescription_items (prescription_id, product_id, quantity, unit_price, notes) 
                              VALUES ($prescription_id, $product_id, $quantity, (SELECT products.price FROM products WHERE products.id = $product_id), '$item_note')";
                
                if (!mysqli_query($conn, $item_query)) {
                    $all_success = false;
                    break;
                }
            }
            
            if ($all_success) {
                mysqli_commit($conn);
                $success_message = "Prescription added successfully with " . count($product_ids) . " medicine(s)!";
                $user_id = $_SESSION['user_id'] ?? 1;
                $action = 'CREATE';
                $module = 'prescription';
                
                // Insert audit log - using full table name
                $audit_query = "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at) 
                               VALUES ($user_id, '$action', '$module', $prescription_id, NOW())";
                
                if (!mysqli_query($conn, $audit_query)) {
                    // Log error but don't rollback prescription insertion
                    error_log("Failed to insert audit log: " . mysqli_error($conn));
                }
                
            } else {
                throw new Exception("Failed to add medicine items");
            }
            
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error_message = "Error adding prescription: " . $e->getMessage();
        }
    } else {
        $error_message = implode("<br>", $errors);
    }
}

//Upadate Prescription

if (isset($_POST['update_prescription'])) {
    $prescription_id = intval($_POST['prescription_id']);
    $patient_name = mysqli_real_escape_string($conn, trim($_POST['patient_name']));
    $patient_age = intval($_POST['patient_age']);
    $doctor_name = mysqli_real_escape_string($conn, trim($_POST['doctor_name']));
    $notes = mysqli_real_escape_string($conn, trim($_POST['notes']));
    $status = mysqli_real_escape_string($conn, $_POST['status']);
    
    // Get items from form
    $product_ids = $_POST['product_id'] ?? [];
    $quantities = $_POST['quantity'] ?? [];
    $item_notes = $_POST['item_notes'] ?? [];
    $item_ids = $_POST['item_id'] ?? [];
    
    $errors = [];
    if (empty($patient_name)) $errors[] = "Patient name is required";
    if (empty($product_ids)) $errors[] = "At least one medicine is required";
    
    if (empty($errors)) {
        mysqli_begin_transaction($conn);
        
        try {
            // Update prescription header
            $query = "UPDATE prescriptions 
                     SET prescriptions.patient_name = '$patient_name', 
                         prescriptions.patient_age = $patient_age, 
                         prescriptions.doctor_name = '$doctor_name', 
                         prescriptions.notes = '$notes', 
                         prescriptions.status = '$status'
                     WHERE prescriptions.prescription_id = $prescription_id";
            
            if (!mysqli_query($conn, $query)) {
                throw new Exception("Error updating prescription: " . mysqli_error($conn));
            }
            
            // Delete removed items (items not in the current list)
            if (!empty($item_ids)) {
                // Convert item_ids to comma-separated values for direct query
                $item_ids_list = implode(',', array_map('intval', $item_ids));
                $delete_query = "DELETE FROM prescription_items 
                                WHERE prescription_items.prescription_id = $prescription_id 
                                AND prescription_items.item_id NOT IN ($item_ids_list)";
                
                if (!mysqli_query($conn, $delete_query)) {
                    throw new Exception("Error deleting removed items: " . mysqli_error($conn));
                }
            } else {
                // No items kept - delete all
                $delete_query = "DELETE FROM prescription_items WHERE prescription_items.prescription_id = $prescription_id";
                if (!mysqli_query($conn, $delete_query)) {
                    throw new Exception("Error deleting all items: " . mysqli_error($conn));
                }
            }
            
            // Update or insert items
            for ($i = 0; $i < count($product_ids); $i++) {
                $product_id = intval($product_ids[$i]);
                $quantity = intval($quantities[$i]);
                $item_note = mysqli_real_escape_string($conn, trim($item_notes[$i] ?? ''));
                
                // Check if this is an existing item or new item
                $existing_item_id = isset($item_ids[$i]) ? intval($item_ids[$i]) : 0;
                
                if ($existing_item_id > 0) {
                    // Update existing item
                    $item_query = "UPDATE prescription_items 
                                  SET prescription_items.product_id = $product_id, 
                                      prescription_items.quantity = $quantity, 
                                      prescription_items.unit_price = (SELECT products.price FROM products WHERE products.id = $product_id), 
                                      prescription_items.notes = '$item_note'
                                  WHERE prescription_items.item_id = $existing_item_id 
                                  AND prescription_items.prescription_id = $prescription_id";
                    
                    if (!mysqli_query($conn, $item_query)) {
                        throw new Exception("Error updating item: " . mysqli_error($conn));
                    }
                } else {
                    // Insert new item
                    $item_query = "INSERT INTO prescription_items (prescription_id, product_id, quantity, unit_price, notes) 
                                  VALUES ($prescription_id, $product_id, $quantity, (SELECT products.price FROM products WHERE products.id = $product_id), '$item_note')";
                    
                    if (!mysqli_query($conn, $item_query)) {
                        throw new Exception("Error inserting new item: " . mysqli_error($conn));
                    }
                }
            }
            
            mysqli_commit($conn);
            $success_message = "Prescription updated successfully!";
            $user_id = $_SESSION['user_id'] ?? 1;
            $action = 'UPDATE';
            $module = 'prescriptions';
            
            // Insert audit log - using full table name
            $audit_query = "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at)
                           VALUES ($user_id, '$action', '$module', $prescription_id, NOW())";
            
            if (!mysqli_query($conn, $audit_query)) {
                // Log error but don't rollback prescription update
                error_log("Failed to insert audit log: " . mysqli_error($conn));
            }
            
        } catch (Exception $e) {
            mysqli_rollback($conn);
            $error_message = "Error updating prescription: " . $e->getMessage();
        }
    } else {
        $error_message = implode("<br>", $errors);
    }
}

//Delete Prescription
if (isset($_GET['delete'])) {
    $prescription_id = intval($_GET['delete']);
    
    $check_query = "SELECT prescriptions.status FROM prescriptions WHERE prescriptions.prescription_id = $prescription_id";
    $check_result = mysqli_query($conn, $check_query);
    
    if (mysqli_num_rows($check_result) > 0) {
        $row = mysqli_fetch_assoc($check_result);
        
        if ($row['status'] == 'pending') {
            $delete_query = "DELETE FROM prescriptions WHERE prescriptions.prescription_id = $prescription_id";
            
            if (mysqli_query($conn, $delete_query)) {
                $success_message = "Prescription deleted successfully!";
                $user_id = $_SESSION['user_id'] ?? 1;
                $action = 'DELETE';
                $module = 'prescription';
                
                // Insert audit log - using full table name
                $audit_query = "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at)
                               VALUES ($user_id, '$action', '$module', $prescription_id, NOW())";
                
                if (!mysqli_query($conn, $audit_query)) {
                    // Log error but don't affect the success message
                    error_log("Failed to insert audit log: " . mysqli_error($conn));
                }
            } else {
                $error_message = "Error deleting prescription: " . mysqli_error($conn);
            }
        } else {
            $error_message = "Cannot delete dispensed prescriptions!";
        }
    } else {
        $error_message = "Prescription not found!";
    }
    
    // Build redirect URL with appropriate message
    $redirect_url = "prescriptions.php";
    if (isset($success_message) && $success_message) {
        $redirect_url .= "?success=" . urlencode($success_message);
    } elseif (isset($error_message) && $error_message) {
        $redirect_url .= "?error=" . urlencode($error_message);
    }
    
    header("Location: $redirect_url");
    exit();
}


//Prescription details

if (isset($_GET['view'])) {
    $prescription_id = intval($_GET['view']);
    
    $query = "SELECT * FROM prescriptions WHERE prescriptions.prescription_id = $prescription_id";
    $result = mysqli_query($conn, $query);
    $view_data = mysqli_fetch_assoc($result);
    
    if ($view_data) {
        $items_query = "SELECT prescription_items.*, products.name as product_name, products.price 
                       FROM prescription_items
                       JOIN products ON prescription_items.product_id = products.id
                       WHERE prescription_items.prescription_id = $prescription_id";
        $items_result = mysqli_query($conn, $items_query);
        
        $total_amount = 0;
        $view_items_array = [];
        while ($item = mysqli_fetch_assoc($items_result)) {
            $total_amount += $item['quantity'] * $item['unit_price'];
            $view_items_array[] = $item;
        }
        $view_data['items'] = $view_items_array;
        $view_data['total'] = $total_amount;
    }
}

//Editing Prescription data
if (isset($_GET['edit'])) {
    $prescription_id = intval($_GET['edit']);
    
    $query = "SELECT * FROM prescriptions WHERE prescriptions.prescription_id = $prescription_id";
    $result = mysqli_query($conn, $query);
    
    if (mysqli_num_rows($result) > 0) {
        $edit_data = mysqli_fetch_assoc($result);
        
        // Get prescription items
        $items_query = "SELECT prescription_items.*, products.name as product_name 
                       FROM prescription_items
                       JOIN products ON prescription_items.product_id = products.id
                       WHERE prescription_items.prescription_id = $prescription_id";
        $items_result = mysqli_query($conn, $items_query);
        $edit_data['items'] = mysqli_fetch_all($items_result, MYSQLI_ASSOC);
    } else {
        $error_message = "Prescription not found!";
    }
}

// Get success message from redirect
if (isset($_GET['success'])) {
    $success_message = urldecode($_GET['success']);
}


  
//getting data


// Pagination
$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$records_per_page = 15;
$offset = ($page - 1) * $records_per_page;

// Filter by status
$status_filter = isset($_GET['status']) ? mysqli_real_escape_string($conn, $_GET['status']) : 'all';
$status_condition = "";

if ($status_filter != 'all') {
    $status_condition = "WHERE prescriptions.status = '$status_filter'";
}

// Get Total records for pagination
$total_query = "SELECT COUNT(*) as count FROM prescriptions $status_condition";
$total_result = mysqli_query($conn, $total_query);
$total_row = mysqli_fetch_assoc($total_result);
$total_pages = ceil($total_row['count'] / $records_per_page);

// get prescriptions with item count and total
$query = "
    SELECT 
        prescriptions.*,
        COUNT(prescription_items.item_id) as item_count,
        COALESCE(SUM(prescription_items.quantity * prescription_items.unit_price), 0) as total_amount
    FROM prescriptions
    LEFT JOIN prescription_items ON prescriptions.prescription_id = prescription_items.prescription_id
    $status_condition
    GROUP BY prescriptions.prescription_id
    ORDER BY 
        CASE WHEN prescriptions.status = 'pending' THEN 1 ELSE 2 END,
        prescriptions.created_at DESC
    LIMIT $records_per_page OFFSET $offset
";

$prescriptions = mysqli_query($conn, $query);

// Get products for dropdown
$products = mysqli_query($conn, "SELECT products.id, products.name, products.price FROM products ORDER BY products.name");

// Get statistics
$stats_query = "
    SELECT 
        COUNT(DISTINCT prescriptions.prescription_id) as total,
        SUM(CASE WHEN prescriptions.status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN prescriptions.status = 'dispensed' THEN 1 ELSE 0 END) as dispensed,
        COUNT(DISTINCT DATE(prescriptions.created_at)) as active_days,
        COALESCE(SUM(prescription_items.quantity * prescription_items.unit_price), 0) as total_value
    FROM prescriptions
    LEFT JOIN prescription_items ON prescriptions.prescription_id = prescription_items.prescription_id
";
$stats_result = mysqli_query($conn, $stats_query);
$stats = mysqli_fetch_assoc($stats_result);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prescriptions - CityPharma</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="prescriptions.css">
    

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
            <a href="prescriptions.php" class="active">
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
                <h1><i class="fas fa-prescription"></i> Prescriptions Management</h1>
                <div class="user-badge">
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

            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="fas fa-prescription"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $stats['total'] ?? 0; ?></h3>
                        <p>Total Prescriptions</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon yellow"><i class="fas fa-clock"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $stats['pending'] ?? 0; ?></h3>
                        <p>Pending</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon green"><i class="fas fa-check-circle"></i></div>
                    <div class="stat-content">
                        <h3><?php echo $stats['dispensed'] ?? 0; ?></h3>
                        <p>Dispensed</p>
                    </div>
                </div>
                
                <div class="stat-card">
                    <div class="stat-icon purple"><i class="fas fa-pound-sign"></i></div>
                    <div class="stat-content">
                        <h3>£<?php echo number_format($stats['total_value'] ?? 0, 2); ?></h3>
                        <p>Total Value</p>
                    </div>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="filter-bar">
                <form method="GET" action="prescriptions.php" style="display: flex; gap: 1rem; align-items: center; flex-wrap: wrap;">
                    <div class="filter-group">
                        <label><i class="fas fa-filter"></i> Status:</label>
                        <select name="status" class="filter-select">
                            <option value="all" <?php echo $status_filter == 'all' ? 'selected' : ''; ?>>All Prescriptions</option>
                            <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending Only</option>
                            <option value="dispensed" <?php echo $status_filter == 'dispensed' ? 'selected' : ''; ?>>Dispensed Only</option>
                        </select>
                    </div>
                    <button type="submit" class="btn-filter">
                        <i class="fas fa-search"></i> Apply Filter
                    </button>
                    <a href="prescriptions.php" class="btn-reset">
                        <i class="fas fa-times"></i> Reset
                    </a>
                </form>
                
                <button class="btn btn-primary" onclick="showAddForm()" style="margin-left: auto;">
                    <i class="fas fa-plus"></i> New Prescription
                </button>
            </div>

            <!-- Add/Edit Form -->
            <div id="formContainer" class="form-card" style="<?php echo $edit_data ? 'display: block;' : 'display: none;'; ?>">
                <h3 class="form-title">
                    <?php echo $edit_data ? '<i class="fas fa-edit"></i> Edit Prescription' : '<i class="fas fa-plus-circle"></i> Add New Prescription'; ?>
                </h3>

                <form method="POST" id="prescriptionForm">
                    <?php if ($edit_data): ?>
                        <input type="hidden" name="prescription_id" value="<?php echo $edit_data['prescription_id']; ?>">
                    <?php endif; ?>

                    <div class="form-grid">
                        <div class="form-group">
                            <label><i class="fas fa-user"></i> Patient Name *</label>
                            <input type="text" name="patient_name" value="<?php echo $edit_data ? htmlspecialchars($edit_data['patient_name']) : ''; ?>" required>
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-calendar"></i> Patient Age</label>
                            <input type="number" name="patient_age" value="<?php echo $edit_data ? $edit_data['patient_age'] : ''; ?>">
                        </div>

                        <div class="form-group">
                            <label><i class="fas fa-user-md"></i> Doctor Name</label>
                            <input type="text" name="doctor_name" value="<?php echo $edit_data ? htmlspecialchars($edit_data['doctor_name']) : ''; ?>">
                        </div>

                        <?php if ($edit_data): ?>
                            <div class="form-group">
                                <label><i class="fas fa-tag"></i> Status</label>
                                <select name="status">
                                    <option value="pending" <?php echo $edit_data['status'] == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                    <option value="dispensed" <?php echo $edit_data['status'] == 'dispensed' ? 'selected' : ''; ?>>Dispensed</option>
                                </select>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Dynamic Items Container -->
                    <div class="items-container">
                        <label><i class="fas fa-capsules"></i> Medicines *</label>
                        <div id="itemsList">
                            <?php if ($edit_data && isset($edit_data['items']) && count($edit_data['items']) > 0): ?>
                                <?php foreach ($edit_data['items'] as $index => $item): ?>
                                    <div class="item-row" data-item-id="<?php echo $index; ?>">
                                        <div class="item-header">
                                            <span class="item-title">Medicine <?php echo $index + 1; ?></span>
                                            <button type="button" class="remove-item" onclick="removeItem(this)">Remove</button>
                                        </div>
                                        <input type="hidden" name="item_id[]" value="<?php echo $item['item_id']; ?>">
                                        <div class="form-grid">
                                            <div class="form-group">
                                                <label>Product *</label>
                                                <select name="product_id[]" class="product-select" required>
                                                    <option value="">Select Product</option>
                                                    <?php 
                                                    $products_temp = mysqli_query($conn, "SELECT id, name, price FROM products ORDER BY name");
                                                    while ($product = mysqli_fetch_assoc($products_temp)): 
                                                    ?>
                                                        <option value="<?php echo $product['id']; ?>" <?php echo $item['product_id'] == $product['id'] ? 'selected' : ''; ?>>
                                                            <?php echo htmlspecialchars($product['name']); ?> - £<?php echo $product['price']; ?>
                                                        </option>
                                                    <?php endwhile; ?>
                                                </select>
                                            </div>
                                            <div class="form-group">
                                                <label>Quantity *</label>
                                                <input type="number" name="quantity[]" min="1" value="<?php echo $item['quantity']; ?>" required>
                                            </div>
                                            <div class="form-group">
                                                <label>Notes</label>
                                                <input type="text" name="item_notes[]" value="<?php echo htmlspecialchars($item['notes'] ?? ''); ?>">
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="item-row" data-item-id="0">
                                    <div class="item-header">
                                        <span class="item-title">Medicine 1</span>
                                    </div>
                                    <div class="form-grid">
                                        <div class="form-group">
                                            <label>Product *</label>
                                            <select name="product_id[]" class="product-select" required>
                                                <option value="">Select Product</option>
                                                <?php 
                                                $products_temp2 = mysqli_query($conn, "SELECT id, name, price FROM products ORDER BY name");
                                                while ($product = mysqli_fetch_assoc($products_temp2)): 
                                                ?>
                                                    <option value="<?php echo $product['id']; ?>">
                                                        <?php echo htmlspecialchars($product['name']); ?> - £<?php echo $product['price']; ?>
                                                    </option>
                                                <?php endwhile; ?>
                                            </select>
                                        </div>
                                        <div class="form-group">
                                            <label>Quantity *</label>
                                            <input type="number" name="quantity[]" min="1" value="1" required>
                                        </div>
                                        <div class="form-group">
                                            <label>Notes</label>
                                            <input type="text" name="item_notes[]">
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="add-item-btn" onclick="addItem()">
                            <i class="fas fa-plus"></i> Add Medicine
                        </button>
                    </div>

                    <div class="form-group">
                        <label><i class="fas fa-sticky-note"></i> Prescription Notes</label>
                        <textarea name="notes"><?php echo $edit_data ? htmlspecialchars($edit_data['notes']) : ''; ?></textarea>
                    </div>

                    <div style="display: flex; gap: 1rem; margin-top: 1rem;">
                        <button type="submit" name="<?php echo $edit_data ? 'update_prescription' : 'add_prescription'; ?>" 
                                class="btn btn-primary">
                            <i class="fas <?php echo $edit_data ? 'fa-sync-alt' : 'fa-save'; ?>"></i>
                            <?php echo $edit_data ? 'Update Prescription' : 'Save Prescription'; ?>
                        </button>
                        
                        <?php if ($edit_data): ?>
                            <a href="prescriptions.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel
                            </a>
                        <?php endif; ?>
                        
                        <button type="button" class="btn btn-secondary" onclick="hideAddForm()" style="<?php echo $edit_data ? 'display: none;' : ''; ?>">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>

            <!-- Prescriptions Table -->
            <div class="table-card">
                <div class="table-header">
                    <h3><i class="fas fa-list"></i> Prescriptions List</h3>
                    <span class="record-info">
                        Showing <?php echo min($offset + 1, $total_row['count']); ?> - 
                        <?php echo min($offset + $records_per_page, $total_row['count']); ?> 
                        of <?php echo $total_row['count']; ?> records
                    </span>
                </div>

                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Patient</th>
                            <th>Age</th>
                            <th>Doctor</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Created</th>
                            <th>By</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($prescriptions) > 0): ?>
                            <?php while ($pres = mysqli_fetch_assoc($prescriptions)): ?>
                                <tr>
                                    <td><span class="product-badge"><?php echo str_pad($pres['prescription_id'], 3, '0', STR_PAD_LEFT); ?></span></td>
                                    <td><strong><?php echo htmlspecialchars($pres['patient_name']); ?></strong></td>
                                    <td><?php echo $pres['patient_age'] ? $pres['patient_age'] : '-'; ?></td>
                                    <td><?php echo $pres['doctor_name'] ? htmlspecialchars($pres['doctor_name']) : '-'; ?></td>
                                    <td><?php echo $pres['item_count']; ?></td>
                                    <td><strong>£<?php echo number_format($pres['total_amount'], 2); ?></strong></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $pres['status']; ?>">
                                            <?php echo ucfirst($pres['status']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('d M Y', strtotime($pres['created_at'])); ?></td>
                                    <td><?php echo htmlspecialchars($pres['created_by']); ?></td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="get_prescription_details.php?id=<?php echo $pres['prescription_id']; ?>" class="btn-view">
                                                <i class="fas fa-eye"></i> View
                                            </a>
                                            <?php if ($pres['status'] == 'pending'): ?>
                                            <a href="prescriptions.php?edit=<?php echo $pres['prescription_id']; ?>" class="btn-edit">
                                                <i class="fas fa-edit"></i> Edit
                                            </a>
                                            <a href="prescriptions.php?delete=<?php echo $pres['prescription_id']; ?>" 
                                                class="btn-delete"
                                                onclick="return confirm('Delete this prescription? This action cannot be undone.');">
                                                <i class="fas fa-trash"></i> Delete
                                            </a>
                                            <a href="dispense.php?prescription=<?php echo $pres['prescription_id']; ?>" class="btn-view">
                                                <i class="fas fa-hand-holding-medical"></i> Dispense
                                            </a>
                                            <?php else: ?>
                                                <span class="btn-disabled">
                                                    <i class="fas fa-check"></i> Dispensed
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="10" style="text-align: center; padding: 3rem;">
                                    <i class="fas fa-prescription" style="font-size: 3rem; color: #94a3b8; margin-bottom: 1rem;"></i>
                                    <p style="color: #64748b;">No prescriptions found.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                    <div class="pagination">
                        <?php if ($page > 1): ?>
                            <a href="?page=1&status=<?php echo $status_filter; ?>"><i class="fas fa-angle-double-left"></i></a>
                            <a href="?page=<?php echo $page - 1; ?>&status=<?php echo $status_filter; ?>"><i class="fas fa-angle-left"></i></a>
                        <?php endif; ?>
                        
                        <?php
                        $start_page = max(1, $page - 2);
                        $end_page = min($total_pages, $page + 2);
                        for ($i = $start_page; $i <= $end_page; $i++):
                        ?>
                            <a href="?page=<?php echo $i; ?>&status=<?php echo $status_filter; ?>" 
                               class="<?php echo $i == $page ? 'active' : ''; ?>">
                                <?php echo $i; ?>
                            </a>
                        <?php endfor; ?>
                        
                        <?php if ($page < $total_pages): ?>
                            <a href="?page=<?php echo $page + 1; ?>&status=<?php echo $status_filter; ?>"><i class="fas fa-angle-right"></i></a>
                            <a href="?page=<?php echo $total_pages; ?>&status=<?php echo $status_filter; ?>"><i class="fas fa-angle-double-right"></i></a>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- View Prescription Modal -->
    <div id="viewModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h2><i class="fas fa-prescription"></i> Prescription Details</h2>
                <button class="close-modal" onclick="closeModal()">&times;</button>
            </div>
            <div id="modalBody">
                <!-- Dynamic content will be loaded here -->
            </div>
        </div>
    </div>

    <script>
        let itemCounter = <?php echo ($edit_data && isset($edit_data['items'])) ? count($edit_data['items']) : 1; ?>;
        
        // Get products for JavaScript
        const productsList = [
            <?php
            $products_js = mysqli_query($conn, "SELECT id, name, price FROM products ORDER BY name");
            while ($product = mysqli_fetch_assoc($products_js)):
            ?>
            {
                id: <?php echo $product['id']; ?>,
                name: "<?php echo htmlspecialchars($product['name']); ?>",
                price: <?php echo $product['price']; ?>
            },
            <?php endwhile; ?>
        ];

        function addItem() {
            itemCounter++;
            const itemsList = document.getElementById('itemsList');
            const newItem = document.createElement('div');
            newItem.className = 'item-row';
            newItem.setAttribute('data-item-id', itemCounter);
            
            let options = '<option value="">Select Product</option>';
            productsList.forEach(product => {
                options += `<option value="${product.id}">${product.name} - £${product.price}</option>`;
            });
            
            newItem.innerHTML = `
                <div class="item-header">
                    <span class="item-title">Medicine ${itemCounter}</span>
                    <button type="button" class="remove-item" onclick="removeItem(this)">Remove</button>
                </div>
                <div class="form-grid">
                    <div class="form-group">
                        <label>Product *</label>
                        <select name="product_id[]" class="product-select" required>
                            ${options}
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Quantity *</label>
                        <input type="number" name="quantity[]" min="1" value="1" required>
                    </div>
                    <div class="form-group">
                        <label>Notes</label>
                        <input type="text" name="item_notes[]">
                    </div>
                </div>
            `;
            itemsList.appendChild(newItem);
        }

        function removeItem(button) {
            const itemRow = button.closest('.item-row');
            itemRow.remove();
            // Renumber remaining items
            const items = document.querySelectorAll('#itemsList .item-row');
            items.forEach((item, index) => {
                item.querySelector('.item-title').textContent = `Medicine ${index + 1}`;
            });
        }

        // function showAddForm() {
        //     document.getElementById('formContainer').style.display = 'block';
        //     window.scrollTo({
        //         top: document.getElementById('formContainer').offsetTop - 20,
        //         behavior: 'smooth'
        //     });
        //}
        function showAddForm() {
            document.getElementById('formContainer').style.display = 'block';
            window.scrollTo({
            top: document.getElementById('formContainer').offsetTop - 20,
            behavior: 'smooth'
             });
        }

        window.addEventListener("load", () => {
        const params = new URLSearchParams(window.location.search);

        if (params.get("action") === "add") {
        showAddForm();
        }
        });

        function hideAddForm() {
            document.getElementById('formContainer').style.display = 'none';
        }

        function viewPrescription(id) {
            fetch(`get_prescription_details.php?id=${id}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        let itemsHtml = '';
                        let total = 0;
                        data.items.forEach((item, index) => {
                            const itemTotal = item.quantity * item.unit_price;
                            total += itemTotal;
                            itemsHtml += `
                                <tr>
                                    <td>${index + 1}</td>
                                    <td>${item.product_name}</td>
                                    <td>${item.quantity}</td>
                                    <td>£${parseFloat(item.unit_price).toFixed(2)}</td>
                                    <td>£${itemTotal.toFixed(2)}</td>
                                    <td>${item.notes || '-'}</td>
                                </tr>
                            `;
                        });
                        
                        document.getElementById('modalBody').innerHTML = `
                            <div class="prescription-header">
                                <p><strong>Patient:</strong> ${data.prescription.patient_name}</p>
                                <p><strong>Age:</strong> ${data.prescription.patient_age || '-'}</p>
                                <p><strong>Doctor:</strong> ${data.prescription.doctor_name || '-'}</p>
                                <p><strong>Created:</strong> ${new Date(data.prescription.created_at).toLocaleString()}</p>
                                <p><strong>Status:</strong> <span class="status-badge status-${data.prescription.status}">${data.prescription.status}</span></p>
                                <p><strong>Notes:</strong> ${data.prescription.notes || '-'}</p>
                            </div>
                            <h3>Medicines Prescribed:</h3>
                            <table class="items-table">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Medicine</th>
                                        <th>Qty</th>
                                        <th>Unit Price</th>
                                        <th>Subtotal</th>
                                        <th>Notes</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    ${itemsHtml}
                                </tbody>
                            </table>
                            <div class="grand-total">
                                <strong>Total Amount: £${total.toFixed(2)}</strong>
                            </div>
                        `;
                        document.getElementById('viewModal').style.display = 'flex';
                    } else {
                        alert('Error loading prescription details');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('Error loading prescription details');
                });
        }

        function closeModal() {
            document.getElementById('viewModal').style.display = 'none';
        }

        // Auto-hide alerts after 5 seconds
        setTimeout(function() {
            document.querySelectorAll('.alert').forEach(function(alert) {
                alert.style.display = 'none';
            });
        }, 5000);

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('viewModal');
            if (event.target == modal) {
                closeModal();
            }
        }
    </script>
</body>
</html>