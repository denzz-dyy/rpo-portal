<?php
/**
 * RPO Portal — Research Directory: Agenda & SDG Mapping Summary
 *
 * Shows how many mapped research works connect to each Research Agenda
 * item and each Sustainable Development Goal, plus a college/department
 * breakdown, so users can see at a glance what the institution is
 * researching and which SDGs it is contributing to.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/directory.php';
require_once __DIR__ . '/../includes/charts.php';
require_auth();

$page_title = 'Agenda & SDG Mapping';
$active_nav = 'directory';
$db = get_db();

$mappedCondition = "(EXISTS (SELECT 1 FROM research_work_agenda wa WHERE wa.research_work_id = rw.id)
                     OR EXISTS (SELECT 1 FROM research_work_sdgs ws WHERE ws.research_work_id = rw.id))";

$totalMapped = (int) $db->query("SELECT COUNT(*) FROM research_works rw WHERE $mappedCondition")->fetchColumn();

$agendaCounts = $db->query(
    "SELECT ra.id, ra.title, COUNT(DISTINCT wa.research_work_id) AS total
     FROM research_agenda_items ra
     LEFT JOIN research_work_agenda wa ON wa.agenda_id = ra.id
     WHERE ra.is_active = 1
     GROUP BY ra.id, ra.title
     ORDER BY total DESC, ra.title"
)->fetchAll();

$sdgCounts = $db->query(
    "SELECT s.id, s.sdg_number, s.title, s.color_hex, COUNT(DISTINCT ws.research_work_id) AS total
     FROM sdgs s
     LEFT JOIN research_work_sdgs ws ON ws.sdg_id = s.id
     GROUP BY s.id, s.sdg_number, s.title, s.color_hex
     ORDER BY s.sdg_number"
)->fetchAll();

$collegeCounts = $db->query(
    "SELECT c.name, COUNT(DISTINCT rw.id) AS total
     FROM colleges c
     LEFT JOIN research_works rw ON rw.college_id = c.id AND $mappedCondition
     GROUP BY c.id, c.name
     ORDER BY total DESC, c.name"
)->fetchAll();

$agendaMax = max(1, ...array_map(static fn($r) => (int) $r['total'], $agendaCounts ?: [['total' => 0]]));
$sdgMax    = max(1, ...array_map(static fn($r) => (int) $r['total'], $sdgCounts ?: [['total' => 0]]));
$collegesCovered = count(array_filter($agendaCounts, static fn($r) => (int) $r['total'] > 0)) ? count(array_filter($sdgCounts, static fn($r) => (int) $r['total'] > 0)) : 0;
$agendaCovered = count(array_filter($agendaCounts, static fn($r) => (int) $r['total'] > 0));
$sdgCovered    = count(array_filter($sdgCounts, static fn($r) => (int) $r['total'] > 0));

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Agenda &amp; SDG Mapping</h1>
    <p class="page-subtitle">How mapped research works connect to the institution's Research Agenda and the SDGs.</p>
  </div>
</div>

<?= directory_tabs('mapping') ?>

<div class="card-grid mb-3">
  <div class="stat-card stat-card__accent">
    <span class="stat-card__value"><?= $totalMapped ?></span>
    <div class="stat-card__label">Mapped Research Works</div>
  </div>
  <div class="stat-card">
    <span class="stat-card__value"><?= $agendaCovered ?> / <?= count($agendaCounts) ?></span>
    <div class="stat-card__label">Research Agenda Items Covered</div>
  </div>
  <div class="stat-card">
    <span class="stat-card__value"><?= $sdgCovered ?> / 17</span>
    <div class="stat-card__label">SDGs Contributed To</div>
  </div>
</div>

<div class="card-grid" style="grid-template-columns:1.2fr 1fr;align-items:start">

  <div class="card mb-2">
    <div class="report-card__header">
      <h2 class="report-card__title">Research Agenda Coverage</h2>
      <span class="report-card__total"><?= $totalMapped ?> mapped</span>
    </div>
    <?php
    render_bar_list(
        $agendaCounts, 'title', 'total',
        fn($row, $i) => 'var(--color-primary)',
        null, null, false
    );
    ?>
  </div>

  <div class="card mb-2">
    <div class="report-card__header">
      <h2 class="report-card__title">College/Department Output</h2>
      <span class="report-card__total"><?= $totalMapped ?> mapped</span>
    </div>
    <?php
    render_bar_list(
        $collegeCounts, 'name', 'total',
        fn($row, $i) => 'var(--color-accent)',
        null, null, false
    );
    ?>
  </div>

</div>

<div class="card">
  <div class="report-card__header">
    <h2 class="report-card__title">SDG Coverage</h2>
    <span class="report-card__total"><?= $sdgCovered ?> / 17 SDGs</span>
  </div>
  <?php if (empty($sdgCounts)): ?>
    <p class="text-muted text-sm">No SDGs defined yet.</p>
  <?php else: ?>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>SDG</th><th style="width:180px">Coverage</th><th style="width:70px;text-align:right">Works</th></tr></thead>
        <tbody>
          <?php foreach ($sdgCounts as $row):
            $sdgPct = $sdgMax > 0 ? round(((int)$row['total'] / $sdgMax) * 100) : 0;
          ?>
          <tr>
            <td>
              <a href="/rpo-portal/directory/index.php?sdg=<?= (int) $row['id'] ?>" style="text-decoration:none">
                <?= render_sdg_chip($row) ?> <?= htmlspecialchars($row['title']) ?>
              </a>
            </td>
            <td>
              <div class="bar-track" style="height:6px">
                <div class="bar-fill" style="width:<?= $sdgPct ?>%;background:<?= htmlspecialchars($row['color_hex']) ?>"></div>
              </div>
            </td>
            <td class="fw-semibold" style="text-align:right"><?= (int) $row['total'] ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
