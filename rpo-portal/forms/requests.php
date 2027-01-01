<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_role(['admin', 'super_admin']);
$db = get_db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['request_id'] ?? 0); $decision = $_POST['decision'] ?? '';
    if (csrf_is_valid('form_request_review', $_POST['csrf_token'] ?? null) && $id && in_array($decision, ['approved','rejected'], true)) {
        try {
            $db->beginTransaction();
            $lookup = $db->prepare("SELECT fdr.user_id, fdr.status, f.form_code, f.name AS form_name
                                    FROM form_download_requests fdr
                                    JOIN forms f ON f.id = fdr.form_id
                                    WHERE fdr.id = ? FOR UPDATE");
            $lookup->execute([$id]);
            $reqRow = $lookup->fetch();

            if (!$reqRow) {
                $db->rollBack();
                flash('warning', 'Request not found.');
            } elseif ($reqRow['status'] !== 'pending') {
                $db->rollBack();
                flash('warning', 'Request already reviewed.');
            } else {
                $stmt = $db->prepare("UPDATE form_download_requests SET status=?, reviewed_by=?, reviewed_at=NOW() WHERE id=? AND status='pending'");
                $stmt->execute([$decision, current_user_id(), $id]);
                if ($stmt->rowCount() === 1) {
                    $db->commit();
                    log_activity('form_request_' . $decision, 'form_download_requests', $id);
                    notify_user(
                        (int) $reqRow['user_id'],
                        $decision === 'approved' ? 'Form Access Approved' : 'Form Access Denied',
                        $decision === 'approved'
                            ? 'Your request to access "' . $reqRow['form_code'] . ' — ' . $reqRow['form_name'] . '" was approved. You can now download it.'
                            : 'Your request to access "' . $reqRow['form_code'] . ' — ' . $reqRow['form_name'] . '" was denied.',
                        '/rpo-portal/forms/index.php'
                    );
                    flash('success', 'Request ' . $decision . '.');
                } else {
                    $db->rollBack();
                    flash('warning', 'Request already reviewed.');
                }
            }
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            error_log('forms/requests.php failed: ' . $e->getMessage());
            flash('error', 'Could not process the request. Please try again.');
        }
    } else { flash('error', 'Invalid request.'); }
    header('Location: /rpo-portal/forms/requests.php'); exit;
}
$requests = $db->query("SELECT fdr.*, f.form_code, f.name form_name, u.full_name, u.email FROM form_download_requests fdr JOIN forms f ON f.id=fdr.form_id JOIN users u ON u.id=fdr.user_id WHERE fdr.status='pending' ORDER BY fdr.created_at")->fetchAll();
$page_title='Form Access Requests'; $active_nav='form_manage'; include __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1 class="page-title">Form Access Requests</h1><p class="page-subtitle">Approve teacher access before downloading.</p></div><a href="/rpo-portal/forms/manage.php" class="btn btn-outline">Manage Forms</a></div>
<div class="card"><div class="table-wrapper"><table><thead><tr><th>Teacher</th><th>Form</th><th>Requested</th><th>Actions</th></tr></thead><tbody>
<?php if (!$requests): ?><tr><td colspan="4"><div class="empty-state"><h3>No pending requests</h3></div></td></tr><?php endif; ?>
<?php foreach ($requests as $request): ?><tr><td><?= htmlspecialchars($request['full_name']) ?><div class="text-xs text-muted"><?= htmlspecialchars($request['email']) ?></div></td><td><?= htmlspecialchars($request['form_code']) ?> — <?= htmlspecialchars($request['form_name']) ?></td><td class="text-sm text-muted"><?= htmlspecialchars($request['created_at']) ?></td><td><div class="table-actions"><form method="POST"><input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>"><input type="hidden" name="decision" value="approved"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('form_request_review')) ?>"><button class="btn btn-primary btn-sm">Approve</button></form><form method="POST"><input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>"><input type="hidden" name="decision" value="rejected"><input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('form_request_review')) ?>"><button class="btn btn-danger btn-sm">Reject</button></form></div></td></tr><?php endforeach; ?>
</tbody></table></div></div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
