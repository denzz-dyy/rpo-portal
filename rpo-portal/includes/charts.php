<?php
/**
 * RPO Portal — Shared Chart & Widget Rendering Helpers
 *
 * Requires database.php and auth.php to already be included.
 */

/**
 * Render an SVG Donut Chart with center total, readable legend, percentages,
 * and hover tooltips.
 *
 * @param array    $rows        Rows of data (each an assoc array).
 * @param string   $labelKey    Key for the display label.
 * @param string   $countKey    Key for the numeric count.
 * @param callable $colorFn     function(row, index): css color string.
 * @param callable $labelFn     Optional function(rawLabel): display string.
 * @param string   $centerLabel Label under the total in the donut center.
 */
function render_donut_chart(
    array $rows,
    string $labelKey,
    string $countKey,
    callable $colorFn,
    ?callable $labelFn = null,
    string $centerLabel = 'Total'
): void {
    if (empty($rows)) {
        echo '<p class="report-empty">No data yet.</p>';
        return;
    }

    $total = array_sum(array_map(fn($r) => (float)$r[$countKey], $rows));
    if ($total <= 0) {
        echo '<p class="report-empty">No data yet.</p>';
        return;
    }

    // Radius and Circumference of the donut circle
    $radius = 54;
    $circumference = 2 * M_PI * $radius; // ~339.292

    $slices = [];
    $offset = 0;
    foreach ($rows as $i => $row) {
        $count = (float) $row[$countKey];
        if ($count <= 0) continue; // Skip zero-value categories in the donut ring
        $pct = ($count / $total);
        $dash = $pct * $circumference;
        $gap = $circumference - $dash;
        $rawLabel = $row[$labelKey] ?? 'Unassigned';
        $label = $labelFn ? $labelFn($rawLabel) : htmlspecialchars((string) $rawLabel);
        $color = $colorFn($row, $i);

        $slices[] = [
            'label'        => $label,
            'count'        => $count,
            'pct_label'    => round($pct * 100, 1),
            'dash'         => $dash,
            'gap'          => $gap,
            'offset'       => $offset,
            'color'        => $color,
        ];
        $offset += $dash;
    }

    if (empty($slices)) {
        echo '<p class="report-empty">No data yet.</p>';
        return;
    }

    static $donutIdCounter = 0;
    $chartId = 'donut-chart-' . (++$donutIdCounter);
    ?>
    <div class="donut-chart-container" id="<?= $chartId ?>">
      <div class="donut-chart-graphic">
        <svg class="donut-chart-svg" viewBox="0 0 160 160" aria-label="Donut Chart" role="img">
          <!-- Background track circle -->
          <circle cx="80" cy="80" r="<?= $radius ?>" fill="none" stroke="var(--color-surface-subtle)" stroke-width="20"></circle>
          
          <!-- Segments group rotated -90deg so slices start from 12 o'clock -->
          <g transform="rotate(-90 80 80)">
            <?php foreach ($slices as $idx => $s): ?>
              <circle class="donut-segment"
                      cx="80" cy="80" r="<?= $radius ?>"
                      fill="none"
                      stroke="<?= $s['color'] ?>"
                      stroke-width="20"
                      stroke-dasharray="<?= number_format($s['dash'], 3, '.', '') ?> <?= number_format($s['gap'], 3, '.', '') ?>"
                      stroke-dashoffset="<?= number_format(-$s['offset'], 3, '.', '') ?>"
                      data-slice-index="<?= $idx ?>"
                      data-label="<?= htmlspecialchars($s['label']) ?>"
                      data-count="<?= (int)$s['count'] ?>"
                      data-pct="<?= $s['pct_label'] ?>%">
                <title><?= htmlspecialchars($s['label']) ?>: <?= (int)$s['count'] ?> (<?= $s['pct_label'] ?>%)</title>
              </circle>
            <?php endforeach; ?>
          </g>

          <!-- Center total display -->
          <g class="donut-center" aria-hidden="true">
            <text class="donut-center__count" x="80" y="77" text-anchor="middle"><?= (int)$total ?></text>
            <text class="donut-center__label" x="80" y="94" text-anchor="middle"><?= htmlspecialchars($centerLabel) ?></text>
          </g>
        </svg>
      </div>

      <!-- Readable Legend displaying counts and percentages -->
      <div class="donut-legend">
        <?php foreach ($slices as $idx => $s): ?>
          <div class="donut-legend__item" data-slice-index="<?= $idx ?>" title="<?= htmlspecialchars($s['label']) ?>: <?= (int)$s['count'] ?> (<?= $s['pct_label'] ?>%)">
            <span class="donut-legend__marker">
              <span class="donut-legend__dot" style="background:<?= $s['color'] ?>"></span>
              <span class="donut-legend__label"><?= $s['label'] ?></span>
            </span>
            <span class="donut-legend__figures">
              <span class="donut-legend__count"><?= (int)$s['count'] ?></span>
              <span class="donut-legend__pct">(<?= $s['pct_label'] ?>%)</span>
            </span>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
}

/**
 * Render an SVG Vertical Bar Chart for time-based comparisons (e.g. monthly trends).
 * Displays dates/months along the horizontal axis, values on the vertical axis,
 * subtle horizontal grid lines, and interactive tooltips.
 *
 * @param array    $rows        Rows of data (each an assoc array).
 * @param string   $labelKey    Key for display label (e.g. "Jun 2026").
 * @param string   $countKey    Key for numeric count (e.g. hours or submissions).
 * @param callable $colorFn     function(row, index): css color string.
 * @param callable $labelFn     Optional function(rawLabel): display string.
 * @param callable $valueFn     Optional function(number): display string (e.g. "12.5 h").
 */
function render_vertical_bar_chart(
    array $rows,
    string $labelKey,
    string $countKey,
    callable $colorFn,
    ?callable $labelFn = null,
    ?callable $valueFn = null
): void {
    if (empty($rows)) {
        echo '<p class="report-empty">No data yet.</p>';
        return;
    }

    $rawVals = array_map(fn($r) => (float)$r[$countKey], $rows);
    $maxVal = max($rawVals);
    if ($maxVal <= 0) $maxVal = 1;

    // Determine a clean upper boundary for the Y-axis
    if ($maxVal <= 5) $yTop = 5;
    elseif ($maxVal <= 10) $yTop = 10;
    elseif ($maxVal <= 20) $yTop = 20;
    elseif ($maxVal <= 50) $yTop = 50;
    elseif ($maxVal <= 100) $yTop = 100;
    else $yTop = ceil($maxVal / 50) * 50;

    // SVG coordinates
    $svgW = 480;
    $svgH = 210;
    $padLeft = 44;
    $padRight = 16;
    $padTop = 24;
    $padBottom = 34;
    $chartW = $svgW - $padLeft - $padRight; // 420
    $chartH = $svgH - $padTop - $padBottom; // 152

    $n = count($rows);
    $slotW = $chartW / max(1, $n);
    $barW = min(36, max(14, $slotW * 0.54));

    static $vbarIdCounter = 0;
    $chartId = 'vbar-chart-' . (++$vbarIdCounter);
    ?>
    <div class="vbar-chart-container" id="<?= $chartId ?>">
      <svg class="vbar-chart-svg" viewBox="0 0 <?= $svgW ?> <?= $svgH ?>" aria-label="Vertical Bar Chart" role="img">
        <!-- Horizontal Gridlines & Y-axis labels -->
        <?php for ($g = 0; $g <= 3; $g++):
            $ratio = $g / 3;
            $lineVal = round($ratio * $yTop, 1);
            $lineY = $padTop + $chartH * (1 - $ratio);
            $yLabel = $valueFn ? $valueFn($lineVal) : (string)(int)$lineVal;
        ?>
          <line class="vbar-grid-line" x1="<?= $padLeft ?>" y1="<?= round($lineY, 1) ?>" x2="<?= $svgW - $padRight ?>" y2="<?= round($lineY, 1) ?>"></line>
          <text class="vbar-y-label" x="<?= $padLeft - 8 ?>" y="<?= round($lineY + 3.5, 1) ?>" text-anchor="end"><?= $yLabel ?></text>
        <?php endfor; ?>

        <!-- Bottom baseline -->
        <line class="vbar-axis-line" x1="<?= $padLeft ?>" y1="<?= $padTop + $chartH ?>" x2="<?= $svgW - $padRight ?>" y2="<?= $padTop + $chartH ?>"></line>

        <!-- Vertical Bars & X-axis labels -->
        <?php foreach ($rows as $i => $row):
            $count = (float) $row[$countKey];
            $pctOfMax = min(1, $count / $yTop);
            $barH = max($count > 0 ? 3 : 0, $pctOfMax * $chartH);
            $barX = $padLeft + $i * $slotW + ($slotW - $barW) / 2;
            $barY = $padTop + ($chartH - $barH);
            $rawLabel = $row[$labelKey] ?? '';
            $label = $labelFn ? $labelFn($rawLabel) : htmlspecialchars((string) $rawLabel);
            $formatted = $valueFn ? $valueFn($count) : (string)(int)$count;
            $color = $colorFn($row, $i);
        ?>
          <g class="vbar-group" data-label="<?= $label ?>" data-value="<?= $formatted ?>">
            <!-- Background hover hit target -->
            <rect class="vbar-hit-area" x="<?= round($padLeft + $i * $slotW, 1) ?>" y="<?= $padTop ?>" width="<?= round($slotW, 1) ?>" height="<?= $chartH ?>" fill="transparent"></rect>
            
            <!-- Value label above bar -->
            <?php if ($count > 0): ?>
              <text class="vbar-val-label" x="<?= round($barX + $barW / 2, 1) ?>" y="<?= round($barY - 6, 1) ?>" text-anchor="middle"><?= $formatted ?></text>
            <?php endif; ?>

            <!-- The Bar -->
            <rect class="vbar-rect"
                  x="<?= round($barX, 1) ?>"
                  y="<?= round($barY, 1) ?>"
                  width="<?= round($barW, 1) ?>"
                  height="<?= round($barH, 1) ?>"
                  rx="4"
                  fill="<?= $color ?>">
              <title><?= $label ?>: <?= $formatted ?></title>
            </rect>

            <!-- X-axis label -->
            <text class="vbar-x-label" x="<?= round($barX + $barW / 2, 1) ?>" y="<?= $svgH - 12 ?>" text-anchor="middle"><?= $label ?></text>
          </g>
        <?php endforeach; ?>
      </svg>
    </div>
    <?php
}

/**
 * Render a list of horizontal bar-chart rows.
 * (Shared by the Dashboard, Reports, and Bookings pages so all stay visually identical.)
 *
 * @param array    $rows     Rows of data (each an assoc array).
 * @param string   $labelKey Key for the display label.
 * @param string   $countKey Key for the numeric count.
 * @param callable $colorFn  function(row, index): css color string.
 * @param callable $labelFn  Optional function(rawLabel): display string.
 * @param callable $valueFn  Optional function(number): display string for the figure (e.g. "12.5 h").
 * @param bool     $sort     Sort rows largest-first (default). Pass false to keep the given order (e.g. months).
 */
function render_bar_list(array $rows, string $labelKey, string $countKey, callable $colorFn, ?callable $labelFn = null, ?callable $valueFn = null, bool $sort = true): void {
    if (empty($rows)) {
        echo '<p class="report-empty">No data yet.</p>';
        return;
    }
    if ($sort) {
        usort($rows, fn($a, $b) => (float)$b[$countKey] <=> (float)$a[$countKey]);
    }
    $max = max(array_map(fn($r) => (float)$r[$countKey], $rows)) ?: 1;
    $total = array_sum(array_map(fn($r) => (float)$r[$countKey], $rows)) ?: 1;

    echo '<div class="bar-list">';
    foreach ($rows as $i => $row) {
        $count = (float) $row[$countKey];
        $widthPct = round(($count / $max) * 100);
        $sharePct = round(($count / $total) * 100);
        $rawLabel = $row[$labelKey] ?? 'Unassigned';
        $label = $labelFn ? $labelFn($rawLabel) : htmlspecialchars((string) $rawLabel);
        $color = $colorFn($row, $i);
        $displayVal = $valueFn ? $valueFn($count) : (int) $count;
        ?>
        <div class="bar-row" data-label="<?= $label ?>" data-count="<?= $displayVal ?>" data-pct="<?= $sharePct ?>%" title="<?= $label ?>: <?= $displayVal ?> (<?= $sharePct ?>%)">
          <div class="bar-row__top">
            <span class="bar-row__label">
              <span class="bar-row__dot" style="background:<?= $color ?>"></span>
              <span class="bar-row__name"><?= $label ?></span>
            </span>
            <span class="bar-row__figures">
              <span class="bar-row__count"><?= $displayVal ?></span>
              <span class="bar-row__pct">(<?= $sharePct ?>%)</span>
            </span>
          </div>
          <div class="bar-track">
            <div class="bar-fill" style="width:<?= $widthPct ?>%;background:<?= $color ?>"></div>
          </div>
        </div>
        <?php
    }
    echo '</div>';
}

/**
 * Render a small SVG radial gauge for utilization rate (0–100%).
 */
function render_utilization_gauge(float $pct, int $size = 46): string {
    $pctClamped = min(100, max(0, $pct));
    // Semi-circle arc: radius = 18, circumference = pi * 18 = 56.548
    $circ = M_PI * 18;
    $dash = ($pctClamped / 100) * $circ;
    $gap = $circ;
    $color = $pctClamped >= 80 ? 'var(--color-danger)' : ($pctClamped >= 40 ? 'var(--color-accent)' : 'var(--color-success)');
    return '<svg class="utilization-gauge-svg" width="' . $size . '" height="' . round($size * 0.6) . '" viewBox="0 0 44 26" aria-hidden="true" style="vertical-align:middle;margin-right:6px">'
         . '<path d="M 4 22 A 18 18 0 0 1 40 22" fill="none" stroke="var(--color-surface-subtle)" stroke-width="4" stroke-linecap="round"/>'
         . '<path d="M 4 22 A 18 18 0 0 1 40 22" fill="none" stroke="' . $color . '" stroke-width="4" stroke-linecap="round" '
         . 'stroke-dasharray="' . number_format($dash, 2, '.', '') . ' ' . number_format($gap, 2, '.', '') . '"/>'
         . '</svg>';
}

/** Standard status → CSS variable color map, reused anywhere a submission status chart appears. */
function submission_status_colors(): array {
    return [
        'submitted'        => 'var(--status-submitted)',
        'under_review'     => 'var(--status-under-review)',
        'revisions_needed' => 'var(--status-revisions)',
        'approved'         => 'var(--status-approved)',
        'published'        => 'var(--status-published)',
        'rejected'         => 'var(--color-danger)',
    ];
}

/** Generic categorical palette for charts with no fixed semantic color (category, college, adviser, agenda...). */
function chart_palette(): array {
    return ['var(--color-primary)', 'var(--color-accent)', 'var(--color-info)', 'var(--color-success)', 'var(--status-published)', 'var(--status-under-review)'];
}

/**
 * Build a human-readable activity-log sentence + icon key for the dashboard timeline.
 * Falls back gracefully for any action_type not explicitly mapped.
 */
function describe_activity(array $log): array {
    $map = [
        'submission_created'     => ['label' => 'submitted a research proposal',       'icon' => 'doc'],
        'status_changed'         => ['label' => 'updated a submission status',         'icon' => 'refresh'],
        'form_downloaded'        => ['label' => 'downloaded a form',                   'icon' => 'download'],
        'form_access_requested'  => ['label' => 'requested access to a form',          'icon' => 'lock'],
        'form_uploaded'          => ['label' => 'uploaded a new form version',         'icon' => 'upload'],
        'booking_requested'      => ['label' => 'requested a lab booking',             'icon' => 'calendar'],
        'booking_approved'       => ['label' => 'approved a lab booking',              'icon' => 'check'],
        'booking_rejected'       => ['label' => 'rejected a lab booking',              'icon' => 'x'],
        'booking_cancelled'      => ['label' => 'cancelled a lab booking',             'icon' => 'x'],
        'login'                  => ['label' => 'logged in',                          'icon' => 'user'],
        'submission_downloaded'  => ['label' => 'downloaded a submission document',   'icon' => 'download'],
        'submission_updated'     => ['label' => 'updated a submission',               'icon' => 'refresh'],
        'report_exported'        => ['label' => 'exported a report',                  'icon' => 'download'],
        'account_created'        => ['label' => 'created a user account',             'icon' => 'user'],
        'account_terminated'     => ['label' => 'terminated a user account',          'icon' => 'x'],
        'account_reactivated'    => ['label' => 'reactivated a user account',         'icon' => 'check'],
        'account_role_changed'   => ['label' => 'changed a user account role',        'icon' => 'refresh'],
        'account_password_reset' => ['label' => 'reset a user password',              'icon' => 'lock'],
    ];
    $meta = $map[$log['action_type']] ?? ['label' => str_replace('_', ' ', $log['action_type']), 'icon' => 'dot'];
    $ref  = $log['ref_id'] ? ' #' . (int) $log['ref_id'] : '';
    return [
        'text' => htmlspecialchars($log['actor_name']) . ' ' . htmlspecialchars($meta['label']) . htmlspecialchars($ref),
        'icon' => $meta['icon'],
        'time' => $log['created_at'],
    ];
}

/** Tiny inline SVG for a given describe_activity() icon key. */
function activity_icon_svg(string $icon): string {
    $icons = [
        'doc'      => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>',
        'refresh'  => '<polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/>',
        'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
        'lock'     => '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'upload'   => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
        'calendar' => '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'check'    => '<polyline points="20 6 9 17 4 12"/>',
        'x'        => '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'user'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'dot'      => '<circle cx="12" cy="12" r="3"/>',
    ];
    $path = $icons[$icon] ?? $icons['dot'];
    return '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">' . $path . '</svg>';
}


/* ══════════════════════════════════════════════════════════════
 * Laboratory Usage Summary (Lab Booking Calendar)
 * ══════════════════════════════════════════════════════════════ */

/** Lab operating schedule used to compute the utilization rate. Adjust to the real lab hours. */
const LAB_HOURS_PER_DAY = 9;              // e.g. 8:00 AM – 5:00 PM
const LAB_OPEN_WEEKDAYS = [1, 2, 3, 4, 5]; // ISO weekdays: 1 = Mon … 7 = Sun
const LAB_OPEN_TIME     = '08:00';          // earliest bookable start
const LAB_CLOSE_TIME    = '17:00';          // latest bookable end
const LAB_MAX_HOURS     = 4;                // longest single booking

/** Booking status → CSS color (same tokens as the status badges). */
function booking_status_colors(): array {
    return [
        'pending'   => 'var(--status-under-review)',
        'approved'  => 'var(--status-approved)',
        'rejected'  => 'var(--status-revisions)',
        'cancelled' => 'var(--color-text-muted)',
    ];
}

/** Format a number of hours for display: 12.5 → "12.5 h", 8 → "8 h". */
function fmt_hours(float $hours): string {
    return rtrim(rtrim(number_format($hours, 1), '0'), '.') . ' h';
}

/** Count lab operating days between two dates (inclusive). */
function lab_open_days(DateTimeImmutable $from, DateTimeImmutable $to): int {
    $n = 0;
    for ($d = $from; $d <= $to; $d = $d->modify('+1 day')) {
        if (in_array((int) $d->format('N'), LAB_OPEN_WEEKDAYS, true)) $n++;
    }
    return $n;
}

/**
 * Build every figure shown in the "Laboratory Usage Summary" section.
 *
 * "Used" = approved bookings whose date is today or earlier.
 * The status chart also includes upcoming/pending requests in the period.
 *
 * @param string $period month | 30 | year | all
 */
function lab_usage_summary(PDO $db, string $period): array {
    $today = new DateTimeImmutable('today');
    switch ($period) {
        case '30':
            $start = $today->modify('-29 days');
            $label = 'Last 30 days';
            break;
        case 'year':
            $start = $today->setDate((int) $today->format('Y'), 1, 1);
            $label = 'This year';
            break;
        case 'all':
            $min   = $db->query('SELECT MIN(booking_date) FROM lab_bookings')->fetchColumn();
            $start = $min ? new DateTimeImmutable($min) : $today;
            $label = 'All time';
            break;
        default:
            $period = 'month';
            $start  = $today->modify('first day of this month');
            $label  = 'This month';
    }
    $s = $start->format('Y-m-d');
    $e = $today->format('Y-m-d');
    $hoursSql = 'SUM(TIME_TO_SEC(TIMEDIFF(lb.time_end, lb.time_start))) / 3600';

    // Status breakdown (includes upcoming + pending requests in the period)
    $st = $db->prepare('SELECT lb.status, COUNT(*) AS total FROM lab_bookings lb
                        WHERE lb.booking_date >= ? GROUP BY lb.status');
    $st->execute([$s]);
    $by_status = $st->fetchAll();

    // Used bookings + hours in the period
    $us = $db->prepare("SELECT COUNT(*) AS n, COALESCE($hoursSql, 0) AS hrs FROM lab_bookings lb
                        WHERE lb.status = 'approved' AND lb.booking_date BETWEEN ? AND ?");
    $us->execute([$s, $e]);
    $used = $us->fetch();
    $used_hours = round((float) $used['hrs'], 1);

    $available_hours = lab_open_days($start, $today) * LAB_HOURS_PER_DAY;
    $utilization = $available_hours > 0 ? min(100, round(($used_hours / $available_hours) * 100)) : 0;

    $pending = 0;
    foreach ($by_status as $r) if ($r['status'] === 'pending') $pending = (int) $r['total'];

    // Hours used per month — always the last 6 months, oldest → newest
    $first = $today->modify('first day of this month')->modify('-5 months');
    $ms = $db->prepare("SELECT DATE_FORMAT(lb.booking_date, '%Y-%m') AS ym, $hoursSql AS hrs
                        FROM lab_bookings lb
                        WHERE lb.status = 'approved' AND lb.booking_date BETWEEN ? AND ?
                        GROUP BY ym");
    $ms->execute([$first->format('Y-m-d'), $e]);
    $monthly = array_column($ms->fetchAll(), 'hrs', 'ym');
    $by_month = [];
    for ($i = 0; $i < 6; $i++) {
        $m = $first->modify("+$i months");
        $by_month[] = ['label' => $m->format('M Y'), 'hours' => round((float) ($monthly[$m->format('Y-m')] ?? 0), 1)];
    }

    // Hours used per weekday (busiest days)
    $ws = $db->prepare("SELECT WEEKDAY(lb.booking_date) AS wd, $hoursSql AS hrs FROM lab_bookings lb
                        WHERE lb.status = 'approved' AND lb.booking_date BETWEEN ? AND ?
                        GROUP BY wd");
    $ws->execute([$s, $e]);
    $wk = array_column($ws->fetchAll(), 'hrs', 'wd');
    $names = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    $by_weekday = [];
    foreach ($names as $i => $n) {
        $h = round((float) ($wk[$i] ?? 0), 1);
        if ($i < 5 || $h > 0) $by_weekday[] = ['label' => $n, 'hours' => $h];
    }

    // Hours used per adviser / subject (top 5)
    $as = $db->prepare("SELECT COALESCE(u.full_name, 'No adviser') AS label, $hoursSql AS hours
                        FROM lab_bookings lb LEFT JOIN users u ON u.id = lb.adviser_id
                        WHERE lb.status = 'approved' AND lb.booking_date BETWEEN ? AND ?
                        GROUP BY lb.adviser_id, u.full_name ORDER BY hours DESC LIMIT 5");
    $as->execute([$s, $e]);
    $by_adviser = array_map(fn($r) => ['label' => $r['label'], 'hours' => round((float) $r['hours'], 1)], $as->fetchAll());

    return compact('period', 'label', 'by_status', 'used_hours', 'available_hours', 'utilization',
                   'pending', 'by_month', 'by_weekday', 'by_adviser') + ['used_bookings' => (int) $used['n']];
}
