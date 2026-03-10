<?php
require_once '../../config/config.php';
requireLogin();

$id = $_GET['id'] ?? 0;

$db = (new Database())->getConnection();

// Get project with client details
$stmt = $db->prepare("SELECT p.*, c.name as client_name, c.address as client_address, c.email as client_email, c.phone as client_phone FROM projects p LEFT JOIN clients c ON p.client_id = c.id WHERE p.id = ?");
$stmt->execute([$id]);
$project = $stmt->fetch();

if (!$project) {
    $_SESSION['error_message'] = 'Job order not found';
    header('Location: list.php');
    exit();
}

$page_title = 'Job Order Contract - ' . $project['name'];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8f9fa;
            padding: 2rem;
        }
        .contract-container {
            max-width: 900px;
            margin: 0 auto;
            background-color: #fff;
            padding: 2.5rem 3rem;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
        }
        .contract-header {
            border-bottom: 3px solid #0d6efd;
            margin-bottom: 1.5rem;
            padding-bottom: 1rem;
        }
        .contract-brand {
            display: flex;
            align-items: flex-start;
            gap: 0.9rem;
        }
        .contract-logo-card {
            width: 138px;
            height: 82px;
            border: 1px solid #dbe5f1;
            border-radius: 8px;
            background: #fff;
            overflow: hidden;
            flex: 0 0 auto;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.06);
        }
        .contract-logo {
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center 26%;
            display: block;
        }
        .company-meta {
            padding-top: 0.15rem;
        }
        .company-name {
            font-size: 1.75rem;
            font-weight: 700;
            color: #0d6efd;
            line-height: 1.05;
            margin-bottom: 0.15rem;
        }
        .company-tagline {
            font-size: 0.74rem;
            letter-spacing: 0.15em;
            text-transform: uppercase;
            font-weight: 600;
            color: #284f84;
            margin-bottom: 0.35rem;
        }
        .contract-title {
            text-transform: uppercase;
            letter-spacing: 2px;
            font-weight: 600;
        }
        .section-title {
            font-weight: 600;
            margin-top: 1.5rem;
            margin-bottom: 0.5rem;
            text-transform: uppercase;
            font-size: 0.9rem;
            color: #6c757d;
        }
        .signature-line {
            border-top: 1px solid #000;
            margin-top: 2.5rem;
            padding-top: 0.5rem;
        }
        .signature-block {
            margin-top: 3rem;
        }
        .watermark {
            position: fixed;
            top: 40%;
            left: 50%;
            transform: translate(-50%, -50%);
            font-size: 4rem;
            color: rgba(13, 110, 253, 0.08);
            text-transform: uppercase;
            font-weight: 700;
            pointer-events: none;
            z-index: 0;
        }
        .no-print {
            margin-bottom: 1rem;
        }
        @media print {
            body {
                background-color: #fff;
                padding: 0;
            }
            .contract-container {
                box-shadow: none;
                padding: 1.5rem 2rem;
            }
            .no-print {
                display: none !important;
            }
            .contract-logo-card {
                width: 124px;
                height: 74px;
            }
        }
    </style>
</head>
<body>
<div class="no-print mb-3 d-flex justify-content-between align-items-center">
    <a href="list.php" class="btn btn-secondary">
        <i class="fas fa-arrow-left"></i> Back to Job Orders
    </a>
    <button onclick="window.print()" class="btn btn-primary">
        <i class="fas fa-print"></i> Print Contract
    </button>
</div>

<div class="watermark">WRPlumb</div>

<div class="contract-container position-relative">
    <div class="contract-header d-flex justify-content-between align-items-start">
        <div class="contract-brand">
            <div class="contract-logo-card">
                <img
                    src="<?php echo BASE_URL; ?>image/294539416_407599744767669_1937739510480713048_n.jpg"
                    alt="WRPlumb Plumbing and Construction Logo"
                    class="contract-logo"
                >
            </div>
            <div class="company-meta">
                <div class="company-name">WRPlumb</div>
                <div class="company-tagline">Plumbing &amp; Construction</div>
                <div class="text-muted small">123 Plumbing Street, Metro City, Philippines</div>
                <div class="text-muted small">Phone: (000) 000-0000 | Email: info@wrplumb.com</div>
            </div>
        </div>
        <div class="text-end">
            <div class="contract-title">Job Order Agreement</div>
            <div class="small text-muted">Contract No: PRJ-<?php echo str_pad($project['id'], 5, '0', STR_PAD_LEFT); ?></div>
            <div class="small text-muted">Date: <?php echo date('F d, Y'); ?></div>
        </div>
    </div>

    <div class="mb-3">
        <p>To:</p>
        <p class="mb-1"><strong><?php echo htmlspecialchars($project['client_name'] ?? 'Client Name'); ?></strong></p>
        <p class="mb-1">Address: <?php echo htmlspecialchars($project['client_address'] ?? ''); ?></p>
        <p class="mb-1">Email: <?php echo htmlspecialchars($project['client_email'] ?? ''); ?></p>
        <p class="mb-1">Contact No.: <?php echo htmlspecialchars($project['client_phone'] ?? ''); ?></p>
    </div>

    <p>Dear Sir/Madam,</p>

    <p>This Job Order Agreement (the "Agreement") is made between <strong>WRPlumb</strong> (the "Contractor") and <strong><?php echo htmlspecialchars($project['client_name'] ?? 'the Client'); ?></strong> (the "Client") for the plumbing works described below.</p>

    <div class="section-title">Job Order Details</div>
    <table class="table table-sm">
        <tr>
            <th width="180">Job Order Title</th>
            <td><?php echo htmlspecialchars($project['name']); ?></td>
        </tr>
        <tr>
            <th>Job Order #</th>
            <td>PRJ-<?php echo str_pad($project['id'], 5, '0', STR_PAD_LEFT); ?></td>
        </tr>
        <tr>
            <th>Start Date</th>
            <td><?php echo $project['start_date'] ? date('F d, Y', strtotime($project['start_date'])) : 'To be agreed'; ?></td>
        </tr>
        <tr>
            <th>Completion Date</th>
            <td><?php echo $project['end_date'] ? date('F d, Y', strtotime($project['end_date'])) : 'To be agreed'; ?></td>
        </tr>
        <tr>
            <th>Current Status</th>
            <td><?php echo htmlspecialchars(ucfirst($project['status'])); ?></td>
        </tr>
    </table>

    <div class="section-title">Scope of Work</div>
    <p>The Contractor agrees to perform the following works for the Client:</p>
    <div class="border rounded p-3 mb-3" style="min-height: 120px;">
        <?php if (!empty($project['description'])): ?>
            <?php echo nl2br(htmlspecialchars($project['description'])); ?>
        <?php else: ?>
            <em>Describe here the detailed scope of plumbing works, materials, fixtures, and any special instructions agreed with the client.</em>
        <?php endif; ?>
    </div>

    <div class="section-title">Terms and Conditions</div>
    <ol>
        <li>All works shall be carried out in accordance with local building codes and safety regulations.</li>
        <li>The Contractor shall provide qualified personnel, tools, and equipment necessary to complete the project.</li>
        <li>Any variation or additional work requested by the Client shall be subject to a separate quotation and approval.</li>
        <li>Payment terms, including down payment and progress billing, shall follow the approved quotation and invoice schedule.</li>
        <li>The Client agrees to provide access to the site and ensure that the working area is safe and free from obstructions.</li>
        <li>Warranty on workmanship and installed materials shall be as specified in the final invoice or warranty document.</li>
        <li>Either party may terminate this Agreement in writing subject to payment for completed works and materials already procured.</li>
    </ol>

    <div class="section-title">Job Order Value and Payment</div>
    <p>
        The total job order value shall be based on the approved quotation(s) and subsequent invoices issued for this job order.
        A detailed breakdown of costs will be attached to this agreement as a separate document (Quotation and/or Bill of Quantities).
    </p>

    <div class="section-title">Acceptance</div>
    <p>
        By signing below, the Contractor, Project Engineer, and Client agree to the terms and conditions stated in this Agreement and confirm their intention to proceed with the job order.
    </p>

    <div class="row signature-block g-4">
        <div class="col-md-4">
            <p><strong>For the Contractor:</strong></p>
            <div class="signature-line"></div>
            <p class="mb-0"><strong>Authorized Representative</strong></p>
            <p class="mb-0">WRPlumb</p>
            <p class="mb-0 small text-muted">Date: _______________________</p>
        </div>
        <div class="col-md-4">
            <p><strong>For the Project Engineer:</strong></p>
            <div class="signature-line"></div>
            <p class="mb-0"><strong>Project Engineer</strong></p>
            <p class="mb-0 small text-muted">License No.: _______________________</p>
            <p class="mb-0 small text-muted">Date: _______________________</p>
        </div>
        <div class="col-md-4">
            <p><strong>For the Client:</strong></p>
            <div class="signature-line"></div>
            <p class="mb-0"><strong><?php echo htmlspecialchars($project['client_name'] ?? 'Client Name'); ?></strong></p>
            <p class="mb-0 small text-muted">Date: _______________________</p>
        </div>
    </div>

    <div class="mt-4 small text-muted">
        <p class="mb-0">Generated by WRPlumb on <?php echo date('F d, Y h:i A'); ?>.</p>
        <p class="mb-0">This document is system-generated and may not require a physical company seal.</p>
    </div>
</div>

</body>
</html>





