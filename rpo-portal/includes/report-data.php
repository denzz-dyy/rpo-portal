<?php
/**
 * RPO Portal — Report data (shared by the Reports page and its exports)
 *
 * Every dataset honours the same optional date range so the page, the
 * Excel workbook and the CSV all show identical numbers.
 */

/** Validate a Y-m-d string; returns it, or null when empty/invalid. */
function report_parse_date(?string $value): ?string {
    $value = trim((string) $value);
    if ($value === '') return null;
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return ($d && $d->format('Y-m-d') === $value) ? $value : null;
}

/** Resolve ?range= preset or ?from=&to= into [from, to] (either may be null). */
function report_resolve_range(array $query): array {
    $today  = new DateTimeImmutable('today');
    $preset = (string) ($query['range'] ?? '');
    switch ($preset) {
        case '30':     return [$today->modify('-29 days')->format('Y-m-d'), $today->format('Y-m-d')];
        case 'month':  return [$today->modify('first day of this month')->format('Y-m-d'), $today->format('Y-m-d')];
        case 'year':   return [$today->format('Y-01-01'), $today->format('Y-m-d')];
        case 'all':    return [null, null];
    }
    $from = report_parse_date($query['from'] ?? null);
    $to   = report_parse_date($query['to']   ?? null);
    if ($from && $to && $from > $to) { [$from, $to] = [$to, $from]; }
    return [$from, $to];
}

/**
 * Build all report datasets.
 *
 * @return array<string, array{title:string, columns:array, rows:array}>
 */
function report_datasets(PDO $db, ?string $from, ?string $to): array {
    $fromDt = $from ? $from . ' 00:00:00' : null;
    $toDt   = $to   ? $to   . ' 23:59:59' : null;

    // Helper: WHERE fragment + params for a datetime/date column.
    $range = function (string $col, bool $isDate = false) use ($from, $to, $fromDt, $toDt): array {
        $sql = ''; $p = [];
        if ($from) { $sql .= " AND $col >= ?"; $p[] = $isDate ? $from : $fromDt; }
        if ($to)   { $sql .= " AND $col <= ?"; $p[] = $isDate ? $to   : $toDt; }
        return [$sql, $p];
    };
    $run = function (string $sql, array $params) use ($db): array {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    };

    [$subW, $subP]   = $range('rs.created_at');
    [$bookW, $bookP] = $range('lb.booking_date', true);

    // Research Directory: filter on the specific date when present, else Jan 1 of its year.
    $rwDate = 'COALESCE(rw.research_date, MAKEDATE(rw.research_year, 1))';
    [$rwW, $rwP] = $range($rwDate, true);

    $data = [];

    $data['by_status'] = [
        'title' => 'Submissions by Status', 'columns' => ['Status', 'Total'],
        'rows'  => $run("SELECT rs.status AS status, COUNT(*) AS total
                         FROM research_submissions rs WHERE 1=1 $subW
                         GROUP BY rs.status ORDER BY total DESC", $subP),
    ];
    $data['by_category'] = [
        'title' => 'Submissions by Category', 'columns' => ['Category', 'Total'],
        'rows'  => $run("SELECT rs.category AS category, COUNT(*) AS total
                         FROM research_submissions rs WHERE 1=1 $subW
                         GROUP BY rs.category ORDER BY total DESC", $subP),
    ];
    $data['by_adviser'] = [
        'title' => 'Submissions by Adviser', 'columns' => ['Adviser', 'Total'],
        'rows'  => $run("SELECT u.full_name AS adviser, COUNT(rs.id) AS total
                         FROM research_submissions rs LEFT JOIN users u ON u.id = rs.adviser_id
                         WHERE 1=1 $subW
                         GROUP BY rs.adviser_id, u.full_name ORDER BY total DESC", $subP),
    ];
    $data['bookings_by_status'] = [
        'title' => 'Lab Bookings by Status', 'columns' => ['Status', 'Total'],
        'rows'  => $run("SELECT lb.status AS status, COUNT(*) AS total
                         FROM lab_bookings lb WHERE 1=1 $bookW
                         GROUP BY lb.status ORDER BY total DESC", $bookP),
    ];
    $data['by_college'] = [
        'title' => 'Research by College', 'columns' => ['College', 'Total'],
        'rows'  => $run("SELECT COALESCE(c.name, 'Unassigned') AS college, COUNT(rw.id) AS total
                         FROM research_works rw LEFT JOIN colleges c ON c.id = rw.college_id
                         WHERE 1=1 $rwW
                         GROUP BY rw.college_id, c.name ORDER BY total DESC", $rwP),
    ];
    $data['by_sdg'] = [
        'title' => 'SDG Coverage', 'columns' => ['SDG', 'Total'],
        'rows'  => $run("SELECT CONCAT('SDG ', s.sdg_number, ' — ', s.title) AS sdg, COUNT(rw.id) AS total
                         FROM sdgs s
                         JOIN research_work_sdgs ws ON ws.sdg_id = s.id
                         JOIN research_works rw ON rw.id = ws.research_work_id
                         WHERE 1=1 $rwW
                         GROUP BY s.id, s.sdg_number, s.title ORDER BY s.sdg_number", $rwP),
    ];

    // Row-level detail sheets for the exports (not shown as charts on the page).
    $data['detail_submissions'] = [
        'title' => 'Submissions (detail)',
        'columns' => ['ID', 'Title', 'Category', 'Status', 'Student', 'Adviser', 'Submitted', 'Last Updated'],
        'rows'  => $run("SELECT rs.id, rs.title, rs.category, rs.status, st.full_name AS student,
                                ad.full_name AS adviser, rs.created_at, rs.updated_at
                         FROM research_submissions rs
                         JOIN users st ON st.id = rs.student_id
                         LEFT JOIN users ad ON ad.id = rs.adviser_id
                         WHERE 1=1 $subW ORDER BY rs.created_at DESC", $subP),
    ];
    $data['detail_bookings'] = [
        'title' => 'Lab Bookings (detail)',
        'columns' => ['ID', 'Date', 'Start', 'End', 'Room', 'Status', 'Student', 'Purpose'],
        'rows'  => $run("SELECT lb.id, lb.booking_date, lb.time_start, lb.time_end, lb.room_label,
                                lb.status, st.full_name AS student, lb.purpose
                         FROM lab_bookings lb JOIN users st ON st.id = lb.student_id
                         WHERE 1=1 $bookW ORDER BY lb.booking_date DESC, lb.time_start DESC", $bookP),
    ];

    return $data;
}

/** "Mar 3, 2026 – Apr 9, 2026" style label for the active range. */
function report_range_label(?string $from, ?string $to): string {
    if (!$from && !$to) return 'All time';
    $fmt = fn($d) => date('M j, Y', strtotime($d));
    if ($from && $to) return $fmt($from) . ' – ' . $fmt($to);
    return $from ? 'From ' . $fmt($from) : 'Up to ' . $fmt($to);
}
