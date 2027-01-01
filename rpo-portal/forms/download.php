<?php
/** Protected, single-use form download endpoint. */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_auth();

$formId = (int) ($_GET['id'] ?? 0);
$db = get_db();
$role = current_role();
$filePath = null;

$versionId = (int) ($_GET['version'] ?? 0);
if ($formId > 0 && in_array($role, ['admin', 'super_admin'], true)) {
    if ($versionId > 0) {
        // Admins can fetch any archived version from the version-history page.
        $stmt = $db->prepare('SELECT file_path FROM form_versions WHERE id=? AND form_id=?');
        $stmt->execute([$versionId, $formId]);
    } else {
        $stmt = $db->prepare('SELECT fv.file_path FROM forms f JOIN form_versions fv ON fv.id=f.current_version_id WHERE f.id=?');
        $stmt->execute([$formId]);
    }
    $filePath = $stmt->fetchColumn() ?: null;
} elseif ($formId > 0 && $role === 'teacher') {
    try {
        $db->beginTransaction();
        $stmt = $db->prepare('SELECT fv.file_path, fdr.id AS request_id
                              FROM forms f
                              JOIN form_versions fv ON fv.id = f.current_version_id
                              JOIN form_download_requests fdr ON fdr.form_id = f.id
                              WHERE f.id = ? AND fdr.user_id = ?
                                AND fdr.status = "approved" AND fdr.downloaded_at IS NULL
                              FOR UPDATE');
        $stmt->execute([$formId, current_user_id()]);
        $request = $stmt->fetch();
        if ($request) {
            // Confirm the file actually exists on disk before consuming the one-time approval.
            $candidatePath = __DIR__ . '/../uploads/forms/' . basename($request['file_path']);
            if (is_file($candidatePath)) {
                $consume = $db->prepare('UPDATE form_download_requests
                                         SET downloaded_at = NOW()
                                         WHERE id = ? AND status = "approved" AND downloaded_at IS NULL');
                $consume->execute([$request['request_id']]);
                if ($consume->rowCount() === 1) {
                    $db->commit();
                    $filePath = $request['file_path'];
                    log_activity('form_downloaded', 'forms', $formId);
                } else {
                    $db->rollBack();
                }
            } else {
                $db->rollBack();
            }
        } else {
            $db->rollBack();
        }
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        error_log('forms/download.php failed: ' . $e->getMessage());
    }
}

$path = $filePath ? __DIR__ . '/../uploads/forms/' . basename($filePath) : '';
if (!$filePath || !is_file($path)) {
    flash('error', 'This download is not available. Request access again if needed.');
    header('Location: /rpo-portal/forms/index.php');
    exit;
}

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
// Admins may preview inline (their access isn't single-use); teacher downloads
// always force a real attachment since that request is consumed on download.
$disposition = (in_array($role, ['admin', 'super_admin'], true) && ($_GET['mode'] ?? '') === 'preview') ? 'inline' : 'attachment';
header('Content-Disposition: ' . $disposition . '; filename="' . basename($filePath) . '"');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
