<?php
require_once '../../config/config.php';
requireRoles([1]);
require_once '../../modules/service_requests/_schema.php';

$page_title = 'View Attachment';
$db = (new Database())->getConnection();
ensureServiceRequestAttachmentsSchema($db);

$rawReturnUrl = trim((string)($_GET['return'] ?? 'list.php'));
$returnUrl = 'list.php';
if ($rawReturnUrl !== '') {
    $lower = strtolower($rawReturnUrl);
    $hasScheme = strpos($rawReturnUrl, '://') !== false;
    $startsProtocolRelative = strpos($rawReturnUrl, '//') === 0;
    $isJs = strpos($lower, 'javascript:') === 0;
    if (!$hasScheme && !$startsProtocolRelative && !$isJs) {
        $returnUrl = $rawReturnUrl;
    }
}

$attachmentId = isset($_GET['attachment_id']) ? (int)$_GET['attachment_id'] : 0;
if ($attachmentId <= 0) {
    $_SESSION['error_message'] = 'Attachment not found.';
    header('Location: ' . $returnUrl);
    exit();
}

$stmt = $db->prepare("
    SELECT id, service_request_id, original_name, file_path, mime_type, file_size, uploaded_at
    FROM service_request_attachments
    WHERE id = ?
    LIMIT 1
");
$stmt->execute([$attachmentId]);
$attachment = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$attachment) {
    $_SESSION['error_message'] = 'Attachment not found.';
    header('Location: ' . $returnUrl);
    exit();
}

$path = trim((string)($attachment['file_path'] ?? ''));
$relativePath = ltrim($path, '/\\');
$absolutePath = ROOT_PATH . $relativePath;
$fileExists = $relativePath !== '' && is_file($absolutePath);

$fileUrl = $fileExists ? (BASE_URL . $relativePath) : '';
$mimeType = strtolower((string)($attachment['mime_type'] ?? ''));
$isImage = strpos($mimeType, 'image/') === 0;
$isVideo = strpos($mimeType, 'video/') === 0;
$displayName = trim((string)($attachment['original_name'] ?? 'attachment'));
$returnJsUrl = $returnUrl;

include '../../includes/header.php';
?>

<div class="row">
    <div class="col-lg-10 mx-auto">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-paperclip"></i> View Attachment</h5>
                <a href="<?php echo htmlspecialchars($returnUrl); ?>" class="btn btn-sm btn-outline-secondary">
                    <i class="fas fa-arrow-left"></i> Back
                </a>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <div class="fw-semibold"><?php echo htmlspecialchars($displayName !== '' ? $displayName : 'attachment'); ?></div>
                    <?php if (!empty($attachment['mime_type'])): ?>
                        <div class="small text-muted"><?php echo htmlspecialchars((string)$attachment['mime_type']); ?></div>
                    <?php endif; ?>
                </div>

                <?php if (!$fileExists): ?>
                    <div class="alert alert-warning mb-0">
                        File is missing on server storage.
                    </div>
                <?php elseif ($isImage): ?>
                    <p class="text-muted mb-2">Click the photo to go back.</p>
                    <img
                        id="attachment-image"
                        src="<?php echo htmlspecialchars($fileUrl); ?>"
                        alt="Attachment"
                        class="img-fluid rounded border"
                        style="cursor:pointer; max-height:75vh;"
                    >
                <?php elseif ($isVideo): ?>
                    <video controls class="w-100 rounded border" style="max-height:75vh;">
                        <source src="<?php echo htmlspecialchars($fileUrl); ?>" type="<?php echo htmlspecialchars((string)($attachment['mime_type'] ?? 'video/mp4')); ?>">
                    </video>
                <?php else: ?>
                    <a href="<?php echo htmlspecialchars($fileUrl); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-primary">
                        <i class="fas fa-download"></i> Download File
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($fileExists && $isImage): ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var img = document.getElementById('attachment-image');
    if (!img) return;
    img.addEventListener('click', function () {
        if (window.history.length > 1) {
            window.history.back();
            return;
        }
        window.location.href = <?php echo json_encode($returnJsUrl); ?>;
    });
});
</script>
<?php endif; ?>

<?php include '../../includes/footer.php'; ?>
