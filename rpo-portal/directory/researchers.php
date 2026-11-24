<?php
/**
 * RPO Portal — Research Directory: Researcher Organization
 *
 * Groups Faculty Researchers by college/department, lists Student
 * Researchers, and makes every individual author clickable through to
 * their filtered list of research works in the directory.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/directory.php';
require_auth();

$page_title = 'Researchers';
$active_nav = 'directory';
$db = get_db();

$rows = $db->query(
    "SELECT rwa.researcher_type, rwa.college_id, c.name AS college_name, rwa.user_id, rwa.author_name,
            COUNT(DISTINCT rwa.research_work_id) AS work_count
     FROM research_work_authors rwa
     JOIN research_works rw ON rw.id = rwa.research_work_id
     LEFT JOIN colleges c ON c.id = rwa.college_id
     WHERE (EXISTS (SELECT 1 FROM research_work_agenda wa WHERE wa.research_work_id = rw.id)
            OR EXISTS (SELECT 1 FROM research_work_sdgs ws WHERE ws.research_work_id = rw.id))
     GROUP BY rwa.researcher_type, rwa.college_id, rwa.user_id, rwa.author_name
     ORDER BY rwa.researcher_type, c.name, rwa.author_name"
)->fetchAll();

$faculty = [];
$students = [];
foreach ($rows as $r) {
    $college = $r['college_name'] ?? 'Unassigned College/Department';
    if ($r['researcher_type'] === 'faculty') {
        $faculty[$college][] = $r;
    } else {
        $students[$college][] = $r;
    }
}
ksort($faculty);
ksort($students);

include __DIR__ . '/../includes/header.php';

$renderGroup = static function (array $groups) {
    foreach ($groups as $collegeName => $people) {
        echo '<div class="researcher-college-group">';
        echo '<div class="researcher-college-group__header"><h2>' . htmlspecialchars($collegeName) . '</h2>'
           . '<span class="text-muted text-sm">' . count($people) . ' researcher' . (count($people) === 1 ? '' : 's') . '</span></div>';
        echo '<div class="researcher-grid">';
        foreach ($people as $p) {
            $authorParam = urlencode($p['author_name']);
            echo '<a class="researcher-card" href="/rpo-portal/directory/index.php?author=' . $authorParam . '" style="display:block;text-decoration:none;color:inherit">';
            echo '<div class="researcher-card__name">' . htmlspecialchars($p['author_name']) . '</div>';
            echo '<div class="researcher-card__meta">' . ($p['researcher_type'] === 'faculty' ? 'Faculty Researcher' : 'Student Researcher') . '</div>';
            echo '<div class="researcher-card__count">' . (int) $p['work_count'] . ' research work' . ((int) $p['work_count'] === 1 ? '' : 's') . '</div>';
            echo '</a>';
        }
        echo '</div></div>';
    }
};
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Researchers</h1>
    <p class="page-subtitle">Faculty and student researchers organized by college/department.</p>
  </div>
</div>

<?= directory_tabs('researchers') ?>

<div class="card mb-3">
  <h2 class="fw-semibold mb-2">Faculty Researchers</h2>
  <?php if (empty($faculty)): ?>
    <p class="text-muted text-sm">No faculty researchers linked to mapped research works yet.</p>
  <?php else: $renderGroup($faculty); endif; ?>
</div>

<div class="card">
  <h2 class="fw-semibold mb-2">Student Researchers</h2>
  <?php if (empty($students)): ?>
    <p class="text-muted text-sm">No student researchers linked to mapped research works yet.</p>
  <?php else: $renderGroup($students); endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
