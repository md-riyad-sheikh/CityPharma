<?php
session_start();
include("config.php");


if (!isset($_SESSION['role']) || $_SESSION['role'] != 'manager') {
    header("Location: login.php");
    exit();
}

$edit_data = null;
$error_message = '';
$success_message = '';



// Handling Add Supplier
if (isset($_POST['add_supplier'])) {
    $name = mysqli_real_escape_string($conn, trim($_POST['name']));
    $phone = mysqli_real_escape_string($conn, trim($_POST['phone']));
    $email = mysqli_real_escape_string($conn, trim($_POST['email']));
    $address = mysqli_real_escape_string($conn, trim($_POST['address']));
    
    // Validation
    $errors = [];
    if (empty($name)) $errors[] = "Supplier name is required";
    
    // Validate email if provided
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }
    
    if (empty($errors)) {
        $query = "INSERT INTO suppliers (name, phone, email, address, created_at) 
                  VALUES ('$name', '$phone', '$email', '$address', NOW())";
        
        if (mysqli_query($conn, $query)) {
            $success_message = "Supplier added successfully!";
            $supplier_id = $_POST['id'];
            $user_id = $_SESSION['user_id'] ?? 1;
            $action = 'CREATE';
            $module = 'suppliers';

    mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at)
    VALUES ($user_id, '$action', '$module', $supplier_id, NOW())
    ");
        } else {
            $error_message = "Error adding supplier: " . mysqli_error($conn);
        }
    } else {
        $error_message = implode("<br>", $errors);
    }
}

// Handle Delete Supplier
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $user_id = $_SESSION['user_id'] ?? 1;
    $action = 'DELETE';
    $module = 'suppliers';
    

    mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at)
    VALUES ($user_id, '$action', '$module', $id, NOW())
    ");
    
    $delete_query = "DELETE FROM suppliers WHERE id = $id";
    
    if (mysqli_query($conn, $delete_query)) {
        $success_message = "Supplier deleted successfully!";
    } else {
        $error_message = "Error deleting supplier: " . mysqli_error($conn);
    }
    
    header("Location: suppliers.php" . ($success_message ? "?success=" . urlencode($success_message) : ""));
    exit();
}

// Handle Update Supplier
if (isset($_POST['update_supplier'])) {
    $id = intval($_POST['id']);
    $name = mysqli_real_escape_string($conn, trim($_POST['name']));
    $phone = mysqli_real_escape_string($conn, trim($_POST['phone']));
    $email = mysqli_real_escape_string($conn, trim($_POST['email']));
    $address = mysqli_real_escape_string($conn, trim($_POST['address']));
    
    // Validation
    $errors = [];
    if (empty($name)) $errors[] = "Supplier name is required";
    
    // Validate email if provided
    if (!empty($email) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }
    
    if (empty($errors)) {
        $query = "UPDATE suppliers 
                  SET name = '$name',
                      phone = '$phone',
                      email = '$email',
                      address = '$address'
                  WHERE id = $id";
        
        if (mysqli_query($conn, $query)) {
            $success_message = "Supplier updated successfully!";
            $user_id = $_SESSION['user_id'] ?? 1;
            $action = 'UPDATE';
            $module = 'suppliers';
            $supplier_id = $_POST['id'];

            mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at) 
                             VALUES ($user_id, '$action', '$module', $supplier_id, NOW())");

        } else {
            $error_message = "Error updating supplier: " . mysqli_error($conn);
        }
    } else {
        $error_message = implode("<br>", $errors);
    }
}

// Get Supplier for Edit
if (isset($_GET['edit'])) {
    $id = intval($_GET['edit']);
    $result = mysqli_query($conn, "SELECT * FROM suppliers WHERE id = $id");
    
    if (mysqli_num_rows($result) > 0) {
        $edit_data = mysqli_fetch_assoc($result);
    } else {
        $error_message = "Supplier not found!";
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
$total_query = "SELECT COUNT(*) as count FROM suppliers";
$total_result = mysqli_query($conn, $total_query);
$total_row = mysqli_fetch_assoc($total_result);
$total_pages = ceil($total_row['count'] / $records_per_page);

// Fetch suppliers
$query = "SELECT * FROM suppliers ORDER BY id DESC LIMIT $offset, $records_per_page";
$result = mysqli_query($conn, $query);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supplier Management-CityPharma</title>
    
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel= "stylesheet" href="suppliers.css">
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
            <a href="suppliers.php" class="active">
               <i class="fa-solid fa-truck-fast" ></i>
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
                    <i class="fas fa-truck"></i>
                    Supplier Management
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

            <!-- Stats Cards -->
            <div class="stats-grid">
                <?php
                $stats_query = "SELECT 
                    COUNT(*) as total_suppliers,
                    COUNT(CASE WHEN email != '' THEN 1 END) as with_email,
                    COUNT(CASE WHEN phone != '' THEN 1 END) as with_phone
                    FROM suppliers";
                $stats_result = mysqli_query($conn, $stats_query);
                $stats = mysqli_fetch_assoc($stats_result);
                ?>
                
                <div class="stat-card">
                    <i class="fas fa-truck"></i>
                    <h3><?php echo $stats['total_suppliers']; ?></h3>
                    <p>Total Suppliers</p>
                </div>
                
                <div class="stat-card">
                    <i class="fas fa-phone"></i>
                    <h3><?php echo $stats['with_phone']; ?></h3>
                    <p>With Phone Numbers</p>
                </div>
                
                <div class="stat-card">
                    <i class="fas fa-envelope"></i>
                    <h3><?php echo $stats['with_email']; ?></h3>
                    <p>With Email Addresses</p>
                </div>
            </div>

            <!-- Add/Edit Form -->
            <div class="form-card">
                <h3 class="form-title">
                    <?php if ($edit_data): ?>
                        <i class="fas fa-edit"></i> Edit Supplier
                    <?php else: ?>
                        <i class="fas fa-plus-circle"></i> Add New Supplier
                    <?php endif; ?>
                </h3>
                
                <form method="POST">
                    <?php if ($edit_data): ?>
                        <input type="hidden" name="id" value="<?php echo htmlspecialchars($edit_data['id']); ?>">
                    <?php endif; ?>
                    
                    <div class="form-grid">
                        <div class="form-group">
                            <label>
                                <i class="fas fa-building"></i>
                                Supplier Name *
                            </label>
                            <input type="text" name="name" 
                                   value="<?php echo $edit_data ? htmlspecialchars($edit_data['name']) : ''; ?>" 
                                   placeholder="Enter supplier name" 
                                   required>
                        </div>
                        
                        <div class="form-group">
                            <label>
                                <i class="fas fa-phone"></i>
                                Phone Number
                            </label>
                            <input type="text" name="phone" 
                                   value="<?php echo $edit_data ? htmlspecialchars($edit_data['phone']) : ''; ?>" 
                                   placeholder="e.g., +44 7405 029100">
                        </div>
                        
                        <div class="form-group">
                            <label>
                                <i class="fas fa-envelope"></i>
                                Email Address
                            </label>
                            <input type="email" name="email" 
                                   value="<?php echo $edit_data ? htmlspecialchars($edit_data['email']) : ''; ?>" 
                                   placeholder="riyad123@gmail.com">
                        </div>
                        
                        <div class="form-group">
                            <label>
                                <i class="fas fa-map-marker-alt"></i>
                                Address
                            </label>
                            <textarea name="address" placeholder="Enter full address"><?php echo $edit_data ? htmlspecialchars($edit_data['address']) : ''; ?></textarea>
                        </div>
                    </div>
                    
                    <div style="display: flex; gap: 1rem; margin-top: 1rem;">
                        <button type="submit" 
                                name="<?php echo $edit_data ? 'update_supplier' : 'add_supplier'; ?>" 
                                class="btn btn-primary">
                            <i class="fas <?php echo $edit_data ? 'fa-sync-alt' : 'fa-save'; ?>"></i>
                            <?php echo $edit_data ? 'Update Supplier' : 'Save Supplier'; ?>
                        </button>
                        
                        <?php if ($edit_data): ?>
                            <a href="suppliers.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i>
                                Cancel
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Suppliers Table -->
            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Supplier Name</th>
                            <th>Contact Information</th>
                            <th>Address</th>
                            <th>Created At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (mysqli_num_rows($result) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <tr>
                                    <td>
                                        <span class="badge id-badge">
                                            <?php echo str_pad($row['id'], 3, '0', STR_PAD_LEFT); ?>
                                        </span>
                                    </td>
                                    
                                    <td>
                                        <strong><?php echo htmlspecialchars($row['name']); ?></strong>
                                    </td>
                                    
                                    <td>
                                        <div class="contact-info">
                                            <?php if (!empty($row['phone'])): ?>
                                                <a href="tel:<?php echo htmlspecialchars($row['phone']); ?>" class="phone-link">
                                                    <i class="fas fa-phone"></i>
                                                    <?php echo htmlspecialchars($row['phone']); ?>
                                                </a>
                                            <?php else: ?>
                                                <span style="color: #94a3b8;"><i class="fas fa-phone"></i> No phone</span>
                                            <?php endif; ?>
                                            
                                            <?php if (!empty($row['email'])): ?>
                                                <a href="mailto:<?php echo htmlspecialchars($row['email']); ?>" class="email-link">
                                                    <i class="fas fa-envelope"></i>
                                                    <?php echo htmlspecialchars($row['email']); ?>
                                                </a>
                                            <?php else: ?>
                                                <span style="color: #94a3b8;"><i class="fas fa-envelope"></i> No email</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    
                                    <td>
                                        <?php if (!empty($row['address'])): ?>
                                            <div class="address-text">
                                                <i class="fas fa-map-marker-alt" style="color: #64748b; margin-right: 5px;"></i>
                                                <?php echo htmlspecialchars($row['address']); ?>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: #94a3b8;"><i class="fas fa-map-marker-alt"></i> No address</span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <td>
                                        <i class="fas fa-calendar-alt" style="color: #64748b; margin-right: 5px;"></i>
                                        <?php echo date('M d, Y', strtotime($row['created_at'])); ?>
                                    </td>
                                    
                                    <td>
                                        <div class="action-buttons">
                                            <a href="suppliers.php?edit=<?php echo $row['id']; ?>" class="btn-edit">
                                                <i class="fas fa-edit"></i>
                                                Edit
                                            </a>
                                            <a href="suppliers.php?delete=<?php echo $row['id']; ?>" 
                                               class="btn-delete"
                                               onclick="return confirm('Are you sure you want to delete this supplier? This action cannot be undone.');">
                                                <i class="fas fa-trash-alt"></i>
                                                Delete
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 3rem;">
                                    <i class="fas fa-truck" style="font-size: 3rem; color: #94a3b8; margin-bottom: 1rem;"></i>
                                    <p style="color: #64748b;">No suppliers found. Add your first supplier above.</p>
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