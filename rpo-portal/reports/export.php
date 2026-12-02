<?php
/**
 * RPO Portal — Report export (Excel .xlsx workbook or CSV)
 * Admin, Super Admin and Teacher — same audience as the Reports page.
 *
 *   ?format=xlsx            → one workbook, one sheet per report + detail sheets
 *   ?format=csv&dataset=X   → a single dataset as CSV (default: submissions detail)
 *   Optional: &from=YYYY-MM-DD &to=YYYY-MM-DD
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/report-data.php';
require_once __DIR__ . '/../includes/export.php';
require_role(['admin', 'super_admin', 'teacher']);

[$from, $to] = report_resolve_range($_GET);
$format = ($_GET['format'] ?? 'xlsx') === 'csv' ? 'csv' : 'xlsx';
$stamp  = date('Ymd');

try {
    $datasets = report_datasets(get_db(), $from, $to);
} catch (Throwable $e) {
    error_log('reports/export.php: ' . $e->getMessage());
    flash('error', 'The export could not be generated. Please try again.');
    header('Location: /rpo-portal/reports/index.php');
    exit;
}

log_activity('report_exported', 'reports');

if ($format === 'csv') {
    $key = (string) ($_GET['dataset'] ?? 'detail_submissions');
    if (!isset($datasets[$key])) $key = 'detail_submissions';
    export_csv_download("rpo-{$key}-{$stamp}.csv", $datasets[$key]['columns'], $datasets[$key]['rows']);
    exit;
}

export_xlsx_download(
    "rpo-reports-{$stamp}.xlsx",
    array_values($datasets),
    'RPO Portal · ' . report_range_label($from, $to) . ' · Generated ' . date('M j, Y g:i A')
);
exit;
