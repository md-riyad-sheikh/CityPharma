<?php 
    session_start();
    include("config.php");

    if(!isset($_SESSION['role']) || $_SESSION['role'] != 'manager'){
    header("Location:index.php");
    exit();
    }


    $edit_data = null;
    $error_message = '';
    $success_message = '';

//Handling Medicine addition
    if(isset($_POST['add_medicine'])){
        $name = mysqli_real_escape_string($conn,trim($_POST['name']));
        $category = mysqli_real_escape_string($conn, trim($_POST['category']));
        $price = floatval($_POST['price']);
        $reorder_level = intval($_POST['reorder_level']);


        $errors = [];
        if(empty($name)){
            $errors[] = "Medicine name is required";
        }
        if(empty($category)){
            $errors[] = "Category is required";
        }
        if($price <= 0){
            $errors[] = "Price must be greater than 0";
        }
        if ($reorder_level < 0){
            $errors[] = "Reorder level cannot be negative";
        }


        if(empty($errors)){
            $query = "INSERT INTO products (name, category, price, reorder_level,created_at)
            VALUES('$name', '$category', '$price', '$reorder_level', NOW())";
            

            if(mysqli_query($conn,$query)){
                $success_message= "Medicine added successfully!";
                $medicine_id = mysqli_insert_id($conn);
                $user_id = $_SESSION['user_id'] ?? 1;
                $action = 'CREATE';
                $module = 'products';

                mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at)
                VALUES ($user_id, '$action', '$module', $medicine_id, NOW())");
                }
                else{
                    $error_message = "Error adding medicine:". mysqli_error($conn);
                }
                
            }
            else{
                $error_message = implode("<br>", $errors);
            }
    }




//Deleting medicine
if(isset($_GET['delete'])) {
    $medicine_id = intval($_GET['delete']);
    $user_id = $_SESSION['user_id'] ?? 1;
    $action = 'DELETE';
    $module = 'products';

    mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at)
    VALUES ($user_id, '$action', '$module', $medicine_id, NOW())
    ");
    
    $check_query = "SELECT id FROM products WHERE id = $medicine_id";
    $check_result = mysqli_query($conn, $check_query);
    
    if (mysqli_num_rows($check_result) > 0) {
        $delete_query = "DELETE FROM products WHERE id = $medicine_id";
        
        if (mysqli_query($conn, $delete_query)) {
            $success_message = "Medicine deleted successfully!";

        } else {
            $error_message = "Error deleting medicine: " . mysqli_error($conn);
        }
    } else {
        $error_message = "Medicine not found!";
    }
    
   
    header("Location: medicines.php" . ($success_message ? "?success =" . urlencode($success_message) : ""));
    exit();
}

//Update medicine
if (isset($_POST['update_medicine'])) {
    $id = intval($_POST['id']);
    $name = mysqli_real_escape_string($conn, trim($_POST['name']));
    $category = mysqli_real_escape_string($conn, trim($_POST['category']));
    $price = floatval($_POST['price']);
    $reorder_level = intval($_POST['reorder_level']);
    
    
    $errors = [];
    if (empty($name)) $errors[] = "Medicine name is required";
    if (empty($category)) $errors[] = "Category is required";
    if ($price <= 0) $errors[] = "Price must be greater than 0";
    if ($reorder_level < 0) $errors[] = "Reorder level cannot be negative";
    
    if (empty($errors)) {
        $query = "UPDATE products 
                  SET name='$name', 
                      category='$category', 
                      price=$price, 
                      reorder_level=$reorder_level 
                  WHERE id=$id";
        
        if (mysqli_query($conn, $query)) {
            $success_message = "Medicine updated successfully!";
            $user_id = $_SESSION['user_id'] ?? 1;
            $action = 'UPDATE';
            $module = 'products';
            $medicine_id = $_POST['id'];

            mysqli_query($conn, "INSERT INTO audit_logs (user_id, action, module, reference_id, created_at) 
                             VALUES ($user_id, '$action', '$module', $medicine_id, NOW())");


        } else {
            $error_message = "Error updating medicine: " . mysqli_error($conn);
        }
    } else {
        $error_message = implode("<br>", $errors);
    }
}

// Get Medicine for Edit
if (isset($_GET['edit'])) {
    $id = intval($_GET['edit']);
    $result = mysqli_query($conn, "SELECT * FROM products WHERE id = $id");
    
    if (mysqli_num_rows($result) > 0) {
        $edit_data = mysqli_fetch_assoc($result);
    } else {
        $error_message = "Medicine not found!";
    }
}


if (isset($_GET['success'])) {
    $success_message = urldecode($_GET['success']);
}


//Pagination

$page = isset($_GET['page']) ? intval($_GET['page']) : 1;
$records_per_page = 10;
$offset = ($page - 1) * $records_per_page;

// Get total records for pagination
$total_query = "SELECT COUNT(*) as count FROM products";
$total_result = mysqli_query($conn, $total_query);
$total_row = mysqli_fetch_assoc($total_result);
$total_pages = ceil($total_row['count'] / $records_per_page);

// Fetch medicines with pagination
$query = "SELECT * FROM products ORDER BY id DESC LIMIT $offset, $records_per_page";
$result = mysqli_query($conn, $query);

?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medicine-CityPharma</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel= "stylesheet" href="medicine.css">
</head>
<body>
    <div class="container">
        <!--Side bar-->
        <div class="sidebar">
            <h2>
                <i class="fas fa-pills"></i>
                CityPharma
            </h2>
            <a href="manager_dashboard.php">
                <i class="fa-solid fa-house"></i>
                Dashboard
            </a>

            <a href="medicines.php" class = "active">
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
            <a href="audit-trail.php">
                <i class="fa-solid fa-file"></i>
                Audit Trail
            </a>
            <a class='logout' href="logout.php">
                <i class="fas fa-sign-out-alt"></i>
                Logout
            </a>
        </div>

        <main class="main">
            <div class="page-header">
                <h1>
                     <i class="fas fa-capsules"></i>
                     Medicines Management
                </h1>
            </div>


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
            

            <div class="form-card">
                <h3 class="form-title">
                    <?php echo $edit_data ? '<i class="fas fa-edit"></i> Edit Medicine' : '<i class="fas fa-plus-circle"></i> Add New Medicine'; ?>
                </h3>

                <form method="POST" action="medicines.php">
                    <?php if ($edit_data): ?>
                        <input type = "hidden" name = "id" value= "<?php echo htmlspecialchars($edit_data['id']); ?>">

                    <?php endif; ?>

                    <div class="form-grid">
                        <div class="form-group">
                            <label for="medicine_name">Medicine Name</label>
                            <input type="text" name="name" id="name" value="<?php echo $edit_data ? htmlspecialchars($edit_data['name']): ''; ?>" placeholder="Enter medicine name"
                            required>
                        </div>
                        
                        <div class="form-group">
                            <label for="category">Catergory</label>
                            <input type="text" name="category" value="<?php echo $edit_data ? htmlspecialchars($edit_data['category']): ''; ?>" placeholder="Enter category" required>

                        </div>

                        <div class="form-group">
                            <label>Price (£)</label>
                            <input type="number" step="0.01" name="price" 
                                   value="<?php echo $edit_data ? htmlspecialchars($edit_data['price']) : ''; ?>" 
                                   placeholder="0.00" 
                                   min="0.01" 
                                   required>
                        </div>

                        <div class="form-group">
                           <label for="reorder">Reorder Level</label>
                           <input type="number" name="reorder_level" value="<?php echo $edit_data ? htmlspecialchars($edit_data['reorder_level']): ''; ?>" placeholder="Enter reorder level" min="0" required>
                        </div>

                    </div>

                    <div style="display: flex; gap: 1rem; margin-top: 1rem;">
                        <button type="submit" name="<?php echo $edit_data ? 'update_medicine' : 'add_medicine'; ?>" 
                                class="btn btn-primary">
                            <i class="fas <?php echo $edit_data ? 'fa-sync-alt' : 'fa-save'; ?>"></i>
                            <?php echo $edit_data ? 'Update Medicine' : 'Save Medicine'; ?>
                        </button>
                        
                        <?php if ($edit_data): ?>
                            <a href="medicines.php" class="btn btn-secondary">
                                <i class="fas fa-times"></i>
                                Cancel
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!--Medicines Table-->

            <div class="table-container">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Medicine Name</th>
                            <th>Category</th>
                            <th>Price</th>
                            <th>Reorder Level</th>
                            <th>Created At</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                        <?php if (mysqli_num_rows($result) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <tr>
                                    <td><span class="badge"><?php echo str_pad($row['id'], 3, '0', STR_PAD_LEFT); ?></span></td>

                                    <td><strong><?php echo htmlspecialchars($row['name']); ?></strong></td>

                                    <td>
                                        <span class="badge" style="background: #dbeafe; color: #1e40af;">
                                            <?php echo htmlspecialchars($row['category']); ?>
                                        </span>
                                    </td>
                                    <td><span class="badge price-badge">£<?php echo number_format($row['price'], 2); ?></span>
                                    </td>
                                    <td>
                                        <span class="badge" style="background: #fef9c3; color: #854d0e;">
                                            <?php echo htmlspecialchars($row['reorder_level']); ?> units
                                        </span>
                                    </td>
                                    <td><?php echo date('M d, Y', strtotime($row['created_at'])); ?></td>
                                    <td>
                                        <div class="action-buttons">
                                            <a href="medicines.php?edit=<?php echo $row['id']; ?>" class="btn-edit">
                                                <i class="fas fa-edit"></i>
                                                Edit
                                            </a>
                                            <a href="medicines.php?delete=<?php echo $row['id']; ?>" 
                                               class="btn-delete"
                                               onclick="return confirm('Are you sure you want to delete this medicine? This action cannot be undone.');">
                                                <i class="fas fa-trash-alt"></i>
                                                Delete
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="text-align: center; padding: 3rem;">
                                    <i class="fas fa-capsules" style="font-size: 3rem; color: #94a3b8; margin-bottom: 1rem;"></i>
                                    <p style="color: #64748b;">No medicines found. Add your first medicine above.</p>
                                </td>
                            </tr>
                        <?php endif; ?>



                    <tbody>

                    </tbody>
                </table>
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



        </main>


    </div>
    
</body>
</html>