<?php
/**
 * RPO Portal — Research Directory & Mapping Helpers
 *
 * Shared across everything under /directory/. Requires database.php
 * and auth.php to already be included.
 */

/** All colleges/departments, ordered by name. */
function directory_colleges(): array {
    return get_db()->query('SELECT * FROM colleges ORDER BY name')->fetchAll();
}

/** All active Research Agenda items, ordered by title. */
function directory_agenda_items(): array {
    return get_db()->query('SELECT * FROM research_agenda_items WHERE is_active = 1 ORDER BY title')->fetchAll();
}

/** All 17 SDGs, ordered by number. */
function directory_sdgs(): array {
    return get_db()->query('SELECT * FROM sdgs ORDER BY sdg_number')->fetchAll();
}

/** Distinct research years currently in use, newest first. */
function directory_years(): array {
    return get_db()->query('SELECT DISTINCT research_year FROM research_works ORDER BY research_year DESC')
        ->fetchAll(PDO::FETCH_COLUMN);
}

/** Distinct free-text research fields/categories currently in use. */
function directory_field_categories(): array {
    return get_db()->query(
        "SELECT DISTINCT field_category FROM research_works
         WHERE field_category IS NOT NULL AND field_category <> '' ORDER BY field_category"
    )->fetchAll(PDO::FETCH_COLUMN);
}

/** Human label for a research_works.category enum value. */
function directory_category_label(string $category): string {
    $labels = [
        'thesis'              => 'Thesis',
        'capstone'            => 'Capstone',
        'research_paper'      => 'Research Paper',
        'journal_article'     => 'Journal Article',
        'conference_paper'    => 'Conference Paper',
        'extension_research'  => 'Extension Research',
        'ir'                  => 'IR',
        'other'               => 'Other',
    ];
    return $labels[$category] ?? ucwords(str_replace('_', ' ', $category));
}

/** Human-friendly display of a research work's specific date (falls back to the year alone). */
function directory_display_date(?string $date, $year): string {
    if ($date) {
        $ts = strtotime($date);
        if ($ts !== false) return date('M j, Y', $ts);
    }
    return (string) (int) $year;
}

/** Badge CSS class for a research_works.status value. */
function directory_status_badge_class(?string $status): string {
    $map = [
        'ongoing'   => 'badge-ongoing',
        'completed' => 'badge-completed',
        'presented' => 'badge-presented',
        'published' => 'badge-published',
    ];
    return $map[$status] ?? 'badge-pending';
}

/** Renders the Research Directory sub-navigation (tab) bar. */
function directory_tabs(string $active): string {
    $tabs = [
        'browse'      => ['label' => 'Browse Research',  'href' => '/rpo-portal/directory/index.php'],
        'researchers' => ['label' => 'Researchers',       'href' => '/rpo-portal/directory/researchers.php'],
        'mapping'     => ['label' => 'Agenda & SDG Mapping', 'href' => '/rpo-portal/directory/mapping.php'],
    ];
    if (in_array(current_role(), ['admin', 'super_admin'], true)) {
        $tabs['manage'] = ['label' => 'Manage', 'href' => '/rpo-portal/directory/manage.php'];
    }
    $html = '<div class="filter-bar mb-2">';
    foreach ($tabs as $key => $tab) {
        $cls  = $key === $active ? 'btn-primary' : 'btn-outline';
        $html .= '<a href="' . htmlspecialchars($tab['href']) . '" class="btn ' . $cls . ' btn-sm">'
               . htmlspecialchars($tab['label']) . '</a>';
    }
    $html .= '</div>';
    return $html;
}

/** Renders a single SDG chip (colored per the SDG's official color). */
function render_sdg_chip(array $sdg): string {
    $bg = htmlspecialchars($sdg['color_hex']);
    return '<span class="chip chip-sdg" style="background:' . $bg . '" title="'
        . htmlspecialchars($sdg['title']) . '">SDG ' . (int) $sdg['sdg_number'] . '</span>';
}

/** Renders a row of SDG chips for a set of SDG rows. */
function render_sdg_chips(array $sdgs): string {
    if (!$sdgs) return '<span class="text-muted text-xs">—</span>';
    $html = '<div class="chip-row">';
    foreach ($sdgs as $sdg) $html .= render_sdg_chip($sdg);
    $html .= '</div>';
    return $html;
}

/** Renders a row of Research Agenda chips. */
function render_agenda_chips(array $agendaItems): string {
    if (!$agendaItems) return '<span class="text-muted text-xs">—</span>';
    $html = '<div class="chip-row">';
    foreach ($agendaItems as $a) {
        $html .= '<span class="chip chip-agenda">' . htmlspecialchars($a['title']) . '</span>';
    }
    $html .= '</div>';
    return $html;
}

/** Fetch the agenda items linked to a research work. */
function directory_work_agenda(int $workId): array {
    $stmt = get_db()->prepare(
        'SELECT ra.* FROM research_work_agenda wa
         JOIN research_agenda_items ra ON ra.id = wa.agenda_id
         WHERE wa.research_work_id = ? ORDER BY ra.title'
    );
    $stmt->execute([$workId]);
    return $stmt->fetchAll();
}

/** Fetch the SDGs linked to a research work. */
function directory_work_sdgs(int $workId): array {
    $stmt = get_db()->prepare(
        'SELECT s.* FROM research_work_sdgs ws
         JOIN sdgs s ON s.id = ws.sdg_id
         WHERE ws.research_work_id = ? ORDER BY s.sdg_number'
    );
    $stmt->execute([$workId]);
    return $stmt->fetchAll();
}

/** Fetch the authors (individual + co-authors) linked to a research work, in order. */
function directory_work_authors(int $workId): array {
    $stmt = get_db()->prepare(
        'SELECT rwa.*, c.name AS college_name
         FROM research_work_authors rwa
         LEFT JOIN colleges c ON c.id = rwa.college_id
         WHERE rwa.research_work_id = ?
         ORDER BY rwa.is_lead DESC, rwa.author_order ASC, rwa.id ASC'
    );
    $stmt->execute([$workId]);
    return $stmt->fetchAll();
}
