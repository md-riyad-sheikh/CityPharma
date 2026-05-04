<?php
session_start();
include("config.php");

if(!isset($_SESSION['role']) || $_SESSION['role'] != 'manager'){
    header("Location:index.php");
    exit();
}

//Declearing Variables

$totalMedicinesQuery = mysqli_query($conn, "SELECT COUNT(*) AS total FROM products");
$totalMEdicinesData = mysqli_fetch_assoc($totalMedicinesQuery);
$totalMedicines = $totalMEdicinesData['total'];


$totalSuppliersQuery = mysqli_query($conn, "SELECT COUNT(*) AS total FROM suppliers");
$totalSuppliersData = mysqli_fetch_assoc($totalSuppliersQuery);
$totalSuppliers = $totalSuppliersData['total'];

//Low Stock Query
$lowStockQuery = mysqli_query($conn,
"
SELECT products.id
FROM products 
JOIN batches ON products.id = batches.medicine_id
GROUP BY products.id, products.reorder_level
HAVING SUM(batches.quantity) < products.reorder_level
");

$lowStockCount = mysqli_num_rows($lowStockQuery);

//Expiry Query
$expiryQuery = mysqli_query($conn,"

SELECT COUNT(id) AS total
FROM batches
WHERE batches.expiry_date
BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
");

$row = mysqli_fetch_assoc($expiryQuery);
$expiryCount = $row['total'];
?>



<!DOCTYPE html>
<html>
    <head>
        <title>Dashboard-CityPharma</title>
        <link rel="stylesheet" href="manager_dashboard.css">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">   <!--Icon link -->
        <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet"> <!--Font link -->
    </head>
    
    <body>
        <div class="container">
            <!--Sidebar -->
            <div class="sidebar">
                <h2>
                    <i class="fas fa-pills"></i>
                    CityPharma                
                </h2>
                

                <a href="manager_dashboard.php" class="active">
                    <i class="fa-solid fa-house"></i>
                    Dashboard
                </a>

                <a href="medicines.php" >
                    <i class="fas fa-capsules"></i>
                    Medicines
                </a>

                <a href="batches.php">
                <i class="fa-solid fa-barcode"></i>    
                Batches</a>

                <a href="suppliers.php">
                    <i class="fa-solid fa-truck-fast"></i>
                Suppliers</a>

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

                <a href="logout.php" class="logout">
                    <i class="fas fa-sign-out-alt"></i>
                    Logout
                </a>
            </div>

            <!-- Main Sect0on-->
            <div class="main-content">

                <!-- Header Section-->
                <div class="topbar">
                    <h1>Manager <span>Dashboard</span></h1>
                    <p id="clock"></p>
                    
                </div>

                <hr> 

                <!--CARDS ROW -->
                <div class="cards">

                    <div class="card totalmed">
                        <h3>
                            <?php echo $totalMedicines; ?>
                        </h3>
                        
                        <i class="fas fa-capsules"></i>
                        <p>Total Medicines</p>
                    </div>

                    <div class="card totalsupp">
                        
                        <h3>
                            <?php echo $totalSuppliers; ?>
                        </h3>
                        <i class="fa-solid fa-truck-fast"></i>
                        <p>Total Suppliers</p>
                    </div>

                    <div class="card warning">
                        <h3>
                            <?php echo $lowStockCount; ?>
                        </h3>
                        <i class="fas fa-exclamation-triangle"></i>
                        <p>Low Stock Medicines</p>
                    </div>

                    <div class="card danger">
                        <h3>
                            <?php echo $expiryCount; ?>
                        </h3>
                        <i class="fas fa-times-circle"></i>
                        <p>Expiring Within 30 Days</p>
                    </div>

                </div>

                


                <!--Expiry Table -->
                <div class = "table_1">
                    <h2>Medcines Nearing Expiry</h2>
                    <table>
                        <tr>
                            <th>Medicine Name</th>
                            <th>Batch Number</th>
                            <th>Expiry Date</th>
                        </tr>

                        <?php
                        $expiryList = mysqli_query($conn, "
                        SELECT products.name, batches.batch_number, batches.expiry_date
                        FROM batches
                        JOIN products ON batches.medicine_id = products.id
                        WHERE batches.expiry_date 
                        BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
                        ");

                        while ($row = mysqli_fetch_assoc($expiryList)) {
                            echo "<tr>
                                    <td>" . $row['name'] . "</td>
                                    <td>" . $row['batch_number'] . "</td>
                                    <td>" . $row['expiry_date'] . "</td>
                                </tr>";
                        }
                        ?>
                    </table>
                </div>

                <div class="table_2">
                    <h2>Low Stock Medicines</h2>
                    <table>
                        <tr>
                            <th>Medicine Name</th>
                            <th>Batch Number</th>
                            <th>Total Stock</th>
                        </tr>

                        <?php 
                            $lowStockList = mysqli_query($conn,
                            "
                            SELECT products.name, batches.batch_number, SUM(batches.quantity) AS total_quantity
                            FROM products
                            JOIN batches ON products.id = batches.medicine_id
                            GROUP BY products.id, products.reorder_level
                            HAVING SUM(batches.quantity) < products.reorder_level
                            ");

                            while($row = mysqli_fetch_assoc($lowStockList)){
                                echo "
                                    <tr>
                                        <td>" .$row['name'] . "</td>
                                        <td>" .$row['batch_number'] ."</td>
                                        <td>" .$row['total_quantity'] . "</td>
                                    </tr

                                ";
                            }
                        ?>
                    </table>
                </div>
            </div>
        <script>
            function updateClock() {
            var now = new Date();
            document.getElementById("clock").innerHTML =
            now.toLocaleDateString() + " " + now.toLocaleTimeString();
            }
            setInterval(updateClock, 1000);
            updateClock();
        </script>

    </body>

</html>


