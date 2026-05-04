<?php
session_start();
include("config.php");

if (!isset($_SESSION['role']) || $_SESSION['role'] != 'staff') {
    header("Location: login.php");
    exit();
}

// Check if prescription ID is provided
if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: prescriptions.php");
    exit();
}

$prescription_id = intval($_GET['id']);

// Fetch prescription details
$query = "SELECT * FROM prescriptions WHERE prescription_id = ?";
$stmt = $conn->prepare($query);
$stmt->bind_param("i", $prescription_id);
$stmt->execute();
$prescription = $stmt->get_result()->fetch_assoc();

if (!$prescription) {
    header("Location: prescriptions.php?error=Prescription not found");
    exit();
}

// Fetch prescription items
$items_query = "SELECT pi.*, p.name as product_name, p.price 
               FROM prescription_items pi
               JOIN products p ON pi.product_id = p.id
               WHERE pi.prescription_id = ?";
$items_stmt = $conn->prepare($items_query);
$items_stmt->bind_param("i", $prescription_id);
$items_stmt->execute();
$items = $items_stmt->get_result();

// Calculate total
$total_amount = 0;
$items_array = [];
while ($item = mysqli_fetch_assoc($items)) {
    $item['subtotal'] = $item['quantity'] * $item['unit_price'];
    $total_amount += $item['subtotal'];
    $items_array[] = $item;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Prescription Details #<?php echo str_pad($prescription_id, 3, '0', STR_PAD_LEFT); ?> - CityPharma</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="get_prescriptions_details.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf-autotable/3.5.28/jspdf.plugin.autotable.min.js"></script>
    
</head>
<body>
    <div class="container">
        <!-- Action Bar -->
        <div class="actions-bar">
            <div>
                <a href="prescriptions.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Back to List
                </a>
            </div>
            <div style="display: flex; gap: 1rem; flex-wrap: wrap;">
                <button onclick="generatePDF()" class="btn btn-primary">
                    <i class="fas fa-file-pdf"></i> Download PDF
                </button>
            
                <?php if ($prescription['status'] == 'pending'): ?>
                    <a href="dispense.php?prescription=<?php echo $prescription_id; ?>" class="btn btn-success">
                        <i class="fas fa-hand-holding-medical"></i> Dispense Now
                    </a>
                    <a href="prescriptions.php?edit=<?php echo $prescription_id; ?>" class="btn btn-primary">
                        <i class="fas fa-edit"></i> Edit
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Prescription Card -->
        <div class="prescription-card" id="prescriptionCard">
            <!-- Header -->
            <div class="prescription-header">
                <div class="prescription-title">
                    <h1>
                        <i class="fas fa-prescription"></i> Prescription Details
                    </h1>
                    <div class="prescription-id">
                        <?php echo str_pad($prescription_id, 3, '0', STR_PAD_LEFT); ?>
                    </div>
                </div>

                <div class="info-grid">
                    <div class="info-item">
                        <div class="info-label">Patient Name</div>
                        <div class="info-value">
                            <i class="fas fa-user"></i> 
                            <?php echo htmlspecialchars($prescription['patient_name']); ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Age</div>
                        <div class="info-value">
                            <i class="fas fa-calendar-alt"></i> 
                            <?php echo $prescription['patient_age'] ? $prescription['patient_age'] . ' years' : 'Not specified'; ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Doctor Name</div>
                        <div class="info-value">
                            <i class="fas fa-user-md"></i> 
                            <?php echo $prescription['doctor_name'] ? htmlspecialchars($prescription['doctor_name']) : 'Not specified'; ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Created By</div>
                        <div class="info-value">
                            <i class="fas fa-user-circle"></i> 
                            <?php echo htmlspecialchars($prescription['created_by']); ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Created Date</div>
                        <div class="info-value">
                            <i class="fas fa-calendar"></i> 
                            <?php echo date('F d, Y h:i A', strtotime($prescription['created_at'])); ?>
                        </div>
                    </div>
                    
                    <div class="info-item">
                        <div class="info-label">Status</div>
                        <div class="info-value">
                            <span class="status-badge status-<?php echo $prescription['status']; ?>">
                                <i class="fas <?php echo $prescription['status'] == 'pending' ? 'fa-clock' : 'fa-check-circle'; ?>"></i>
                                <?php echo ucfirst($prescription['status']); ?>
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Body -->
            <div class="prescription-body">
                <h3 style="margin-bottom: 1rem; color: #1e293b;">
                    <i class="fas fa-capsules"></i> Prescribed Medicines
                </h3>
                
                <table class="items-table" id="medicinesTable">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Medicine Name</th>
                            <th>Quantity</th>
                            <th>Unit Price</th>
                            <th>Subtotal</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (count($items_array) > 0): ?>
                            <?php foreach ($items_array as $index => $item): ?>
                                <tr>
                                    <td><?php echo str_pad($prescription_id, 3, '0', STR_PAD_LEFT); ?></td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($item['product_name']); ?></strong>
                                    </dc>
                                    <td><?php echo $item['quantity']; ?></td>
                                    <td>£<?php echo number_format($item['unit_price'], 2); ?></dc>
                                    <td>£<?php echo number_format($item['subtotal'], 2); ?></dc>
                                    <td>
                                        <?php echo $item['notes'] ? htmlspecialchars($item['notes']) : '<span style="color: #94a3b8;">-</span>'; ?>
                                    </dc>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" style="text-align: center; padding: 2rem;">
                                    <i class="fas fa-box-open" style="font-size: 2rem; color: #94a3b8;"></i>
                                    <p style="color: #64748b; margin-top: 0.5rem;">No medicines found for this prescription.</p>
                                </dc>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>

                <div class="total-section">
                    <div class="total-label">Total Amount</div>
                    <div class="total-amount">£<?php echo number_format($total_amount, 2); ?></div>
                </div>

                <?php if ($prescription['notes'] && !empty(trim($prescription['notes']))): ?>
                    <div class="notes-section">
                        <div class="notes-label">
                            <i class="fas fa-sticky-note"></i> Prescription Notes
                        </div>
                        <div class="notes-content">
                            <?php echo nl2br(htmlspecialchars($prescription['notes'])); ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Footer -->
            <div class="prescription-footer">
                <div class="signature">
                    <div class="signature-line"></div>
                    <div class="signature-text">Pharmacist's Signature</div>
                </div>
                <div class="signature">
                    <div class="signature-line"></div>
                    <div class="signature-text">Patient's Signature</div>
                </div>
                <div style="font-size: 0.85rem; color: #94a3b8;">
                    Prescription ID: <?php echo str_pad($prescription_id, 3, '0', STR_PAD_LEFT); ?>
                </div>
            </div>
        </div>
    </div>

    <script>
        function generatePDF() {
            const { jsPDF } = window.jspdf;
            const doc = new jsPDF();
            
            // Get prescription data
            const prescriptionId = '<?php echo str_pad($prescription_id, 3, '0', STR_PAD_LEFT); ?>';
            const patientName = '<?php echo addslashes($prescription['patient_name']); ?>';
            const patientAge = '<?php echo $prescription['patient_age'] ? $prescription['patient_age'] . " years" : "Not specified"; ?>';
            const doctorName = '<?php echo addslashes($prescription['doctor_name'] ?: "Not specified"); ?>';
            const createdBy = '<?php echo addslashes($prescription['created_by']); ?>';
            const createdDate = '<?php echo date("F d, Y h:i A", strtotime($prescription["created_at"])); ?>';
            const status = '<?php echo ucfirst($prescription["status"]); ?>';
            const totalAmount = <?php echo $total_amount; ?>;
            const notes = '<?php echo addslashes($prescription["notes"] ?: ""); ?>';
            
            // Title
            doc.setFontSize(20);
            doc.setTextColor(0,0,0);
            doc.text('CityPharma - Prescription Details', 14, 20);
            
            // Prescription ID
            doc.setFontSize(14);
            doc.setTextColor(0, 0, 0);
            doc.text(`Prescription ID:${prescriptionId}`, 14, 32);
            
            // Patient Information Section
            doc.setFontSize(12);
            doc.setTextColor(0, 0, 0);
            doc.text('Patient Information', 14, 45);
            
            const patientData = [
                ['Patient Name', patientName],
                ['Age', patientAge],
                ['Doctor Name', doctorName],
                ['Created By', createdBy],
                ['Created Date', createdDate],
                ['Status', status]
            ];
            
            doc.autoTable({
                startY: 48,
                head: [['Record', 'Value']],
                body: patientData,
                theme: 'grid',
                headStyles: { fillColor: [41, 128, 185] },
                columnStyles: {
                    0: { cellWidth: 50 },
                    1: { cellWidth: 130 }
                }
            });
            
            // Medicines Section
            let finalY = doc.lastAutoTable.finalY + 10;
            doc.setFontSize(12);
            doc.text('Prescribed Medicines', 14, finalY);
            
            // Get medicines data
            const medicinesData = [
                <?php foreach ($items_array as $index => $item): ?>
                ['<?php echo $index + 1; ?>', 
                 '<?php echo addslashes($item["product_name"]); ?>', 
                 '<?php echo $item["quantity"]; ?>', 
                 '£<?php echo number_format($item["unit_price"], 2); ?>', 
                 '£<?php echo number_format($item["subtotal"], 2); ?>',
                 '<?php echo addslashes($item["notes"] ?: "-"); ?>'],
                <?php endforeach; ?>
            ];
            
            doc.autoTable({
                startY: finalY + 4,
                head: [['ID', 'Medicine Name', 'Quantity', 'Unit Price', 'Subtotal', 'Notes']],
                body: medicinesData,
                theme: 'striped',
                headStyles: { fillColor: [41, 128, 185] },
                columnStyles: {
                    0: { cellWidth: 15 },
                    1: { cellWidth: 60 },
                    2: { cellWidth: 20 },
                    3: { cellWidth: 30 },
                    4: { cellWidth: 30 },
                    5: { cellWidth: 35 }
                }
            });
            
            // Total Amount
            finalY = doc.lastAutoTable.finalY + 10;
            doc.setFontSize(12);
            doc.setTextColor(0, 0, 0);
            doc.text('Total Amount:', 120, finalY);
            doc.setFontSize(14);
            doc.setTextColor(41, 128, 185);
            doc.text(`£${totalAmount.toFixed(2)}`, 180, finalY);
            
            // Notes Section (if exists)
            if (notes && notes.trim() !== '') {
                finalY += 10;
                doc.setFontSize(12);
                doc.setTextColor(0, 0, 0);
                doc.text('Prescription Notes:', 14, finalY);
                doc.setFontSize(10);
                doc.setTextColor(100, 100, 100);
                
                // Split long notes into multiple lines
                const splitNotes = doc.splitTextToSize(notes, 180);
                doc.text(splitNotes, 14, finalY + 6);
                finalY += 10 + (splitNotes.length * 5);
            } else {
                finalY += 5;
            }
            
            // Footer with signatures
            finalY = Math.max(finalY + 20, 250);
            
            // Draw signature lines
            doc.setDrawColor(200, 200, 200);
            doc.setLineWidth(0.5);
            
            // Pharmacist Signature
            doc.line(20, finalY, 80, finalY);
            doc.setFontSize(9);
            doc.setTextColor(100, 100, 100);
            doc.text('Pharmacist Signature', 30, finalY + 5);
            
            // Patient Signature
            doc.line(120, finalY, 180, finalY);
            doc.text('Patient Signature', 135, finalY + 5);
            
            // Footer text
            doc.setFontSize(8);
            doc.setTextColor(150, 150, 150);
            doc.text(`Generated on: ${new Date().toLocaleString()}`, 14, finalY + 15);
            doc.text('CityPharma - Your Trusted Pharmacy Partner', 70, finalY + 15);
            
            // Save PDF
            doc.save(`prescription_${prescriptionId}_${patientName}.pdf`);
        }
    </script>
</body>
</html>