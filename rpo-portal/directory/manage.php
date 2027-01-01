<?php
/**
 * RPO Portal — Research Directory: Manage (Admin only)
 *
 * Lists every research work (including any not yet mapped to an Agenda/SDG,
 * so the admin can find and finish them) and provides small forms for
 * maintaining the colleges/departments and Research Agenda taxonomies that
 * research works are organized and mapped against.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/directory.php';
require_role(['admin', 'super_admin']);

$page_title = 'Manage Research Directory';
$active_nav = 'directory_manage';
$db = get_db();
$errors = [];

// Handle research directory management,
// including adding, editing, and updating
// research information and classifications.

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if (!csrf_is_valid('directory_manage', $_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your form session expired. Please try again.';
    } elseif ($action === 'add_college') {
        $code = strtoupper(trim($_POST['code'] ?? ''));
        $name = trim($_POST['name'] ?? '');
        if ($code === '' || $name === '') {
            $errors['general'] = 'College code and name are both required.';
        } else {
            try {
                $db->prepare('INSERT INTO colleges (code, name) VALUES (?, ?)')->execute([$code, $name]);
                flash('success', 'College/department added.');
                header('Location: /rpo-portal/directory/manage.php');
                exit;
            } catch (PDOException $e) {
                $errors['general'] = 'That college code is already in use.';
            }
        }
    } elseif ($action === 'add_agenda') {
        $code  = trim($_POST['agenda_code'] ?? '');
        $title = trim($_POST['agenda_title'] ?? '');
        $desc  = trim($_POST['agenda_description'] ?? '');
        if ($title === '') {
            $errors['general'] = 'Research Agenda title is required.';
        } else {
            $db->prepare('INSERT INTO research_agenda_items (code, title, description) VALUES (?, ?, ?)')
               ->execute([$code ?: null, $title, $desc ?: null]);
            flash('success', 'Research Agenda item added.');
            header('Location: /rpo-portal/directory/manage.php');
            exit;
        }
    } elseif ($action === 'delete_college') {
        $collegeId = (int) ($_POST['college_id'] ?? 0);
        if ($collegeId < 1) {
            $errors['general'] = 'Invalid college/department selected.';
        } else {
            $references = $db->prepare(
                'SELECT
                    (SELECT COUNT(*) FROM users WHERE college_id = ?) +
                    (SELECT COUNT(*) FROM research_works WHERE college_id = ?) +
                    (SELECT COUNT(*) FROM research_work_authors WHERE college_id = ?) AS total'
            );
            $references->execute([$collegeId, $collegeId, $collegeId]);
            if ((int) $references->fetchColumn() > 0) {
                flash('warning', 'This college/department is still assigned to accounts or research records and cannot be removed.');
            } else {
                $delete = $db->prepare('DELETE FROM colleges WHERE id = ?');
                $delete->execute([$collegeId]);
                flash($delete->rowCount() ? 'success' : 'warning', $delete->rowCount() ? 'College/department removed.' : 'That college/department was already removed.');
            }
            header('Location: /rpo-portal/directory/manage.php');
            exit;
        }
    } elseif ($action === 'delete_agenda') {
        $agendaId = (int) ($_POST['agenda_id'] ?? 0);
        if ($agendaId < 1) {
            $errors['general'] = 'Invalid Research Agenda item selected.';
        } else {
            $references = $db->prepare('SELECT COUNT(*) FROM research_work_agenda WHERE agenda_id = ?');
            $references->execute([$agendaId]);
            if ((int) $references->fetchColumn() > 0) {
                flash('warning', 'This Research Agenda item is mapped to research works and cannot be removed.');
            } else {
                $delete = $db->prepare('DELETE FROM research_agenda_items WHERE id = ?');
                $delete->execute([$agendaId]);
                flash($delete->rowCount() ? 'success' : 'warning', $delete->rowCount() ? 'Research Agenda item removed.' : 'That Research Agenda item was already removed.');
            }
            header('Location: /rpo-portal/directory/manage.php');
            exit;
        }
    }
}

$works = $db->query(
    "SELECT rw.id, rw.title, rw.research_year, rw.research_date, rw.status, c.name AS college_name,
            (EXISTS (SELECT 1 FROM research_work_agenda wa WHERE wa.research_work_id = rw.id)
             OR EXISTS (SELECT 1 FROM research_work_sdgs ws WHERE ws.research_work_id = rw.id)) AS is_mapped
     FROM research_works rw
     LEFT JOIN colleges c ON c.id = rw.college_id
     ORDER BY rw.research_year DESC, rw.title"
)->fetchAll();

$colleges    = directory_colleges();
$agendaItems = $db->query('SELECT * FROM research_agenda_items ORDER BY title')->fetchAll();

include __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
  <div>
    <h1 class="page-title">Manage Research Directory</h1>
  </div>
  <a href="/rpo-portal/directory/edit.php" class="btn btn-primary">+ Add Research Work</a>
</div>

<?= directory_tabs('manage') ?>

<?php if (isset($errors['general'])): ?><div class="alert alert-danger"><?= htmlspecialchars($errors['general']) ?></div><?php endif; ?>

<div class="card mb-3">
  <div class="d-flex justify-between align-center mb-2">
    <h2 class="fw-semibold">All Research Works</h2>
    <span class="text-sm text-muted"><?= count($works) ?> total</span>
  </div>
  <div class="table-wrapper">
    <table>
      <thead>
        <tr><th>Title</th><th>College/Department</th><th>Date</th><th>Status</th><th>Mapped</th><th>Actions</th></tr>
      </thead>
      <tbody>
        <?php if (empty($works)): ?>
        <tr><td colspan="6"><div class="empty-state"><h3>No research works yet</h3><p>Add the first entry to the Research Directory above.</p></div></td></tr>
        <?php else: ?>
          <?php foreach ($works as $w): ?>
          <tr>
            <td><a href="/rpo-portal/directory/view.php?id=<?= (int) $w['id'] ?>"><?= htmlspecialchars($w['title']) ?></a></td>
            <td class="text-sm"><?= htmlspecialchars($w['college_name'] ?? '—') ?></td>
            <td class="text-sm"><?= htmlspecialchars(directory_display_date($w['research_date'] ?? null, $w['research_year'])) ?></td>
            <td>
              <?php if ($w['status']): ?>
                <span class="badge <?= directory_status_badge_class($w['status']) ?>"><?= htmlspecialchars(ucfirst($w['status'])) ?></span>
              <?php else: ?><span class="text-muted text-xs">—</span><?php endif; ?>
            </td>
            <td>
              <?php if ($w['is_mapped']): ?>
                <span class="badge badge-approved">Mapped</span>
              <?php else: ?>
                <span class="badge badge-cancelled">Not Mapped</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="table-actions">
                <a href="/rpo-portal/directory/edit.php?id=<?= (int) $w['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                <form method="POST" action="/rpo-portal/directory/delete.php" onsubmit="return confirm('Delete this research work? This cannot be undone.');">
                  <input type="hidden" name="id" value="<?= (int) $w['id'] ?>">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('directory_delete')) ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                </form>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<div class="card-grid" style="grid-template-columns:1fr 1fr">

  <div class="card">
    <h2 class="fw-semibold mb-2">Colleges / Departments</h2>
    <form method="POST" data-validate class="mb-2">
      <input type="hidden" name="action" value="add_college">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('directory_manage')) ?>">
      <div class="form-row">
        <div class="form-group"><label for="code">Code <span class="required">*</span></label>
          <input type="text" id="code" name="code" required placeholder="e.g. CCS"></div>
        <div class="form-group"><label for="name">Name <span class="required">*</span></label>
          <input type="text" id="name" name="name" required placeholder="e.g. College of Computer Studies"></div>
      </div>
      <div class="form-actions"><button type="submit" class="btn btn-primary btn-sm">Add College</button></div>
    </form>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Code</th><th>Name</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($colleges as $c): ?>
            <tr>
              <td class="fw-semibold"><?= htmlspecialchars($c['code']) ?></td>
              <td class="text-sm"><?= htmlspecialchars($c['name']) ?></td>
              <td>
                <form method="POST" onsubmit="return confirm('Remove this college/department? This is allowed only when it is not assigned to any account or research record.');">
                  <input type="hidden" name="action" value="delete_college">
                  <input type="hidden" name="college_id" value="<?= (int) $c['id'] ?>">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('directory_manage')) ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div class="card">
    <h2 class="fw-semibold mb-2">Research Agenda</h2>
    <form method="POST" data-validate class="mb-2">
      <input type="hidden" name="action" value="add_agenda">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('directory_manage')) ?>">
      <div class="form-row">
        <div class="form-group"><label for="agenda_code">Code</label>
          <input type="text" id="agenda_code" name="agenda_code" placeholder="e.g. RA-7"></div>
        <div class="form-group"><label for="agenda_title">Title <span class="required">*</span></label>
          <input type="text" id="agenda_title" name="agenda_title" required placeholder="e.g. Disaster Risk Reduction"></div>
      </div>
      <div class="form-group"><label for="agenda_description">Description</label>
        <textarea id="agenda_description" name="agenda_description" rows="2"></textarea></div>
      <div class="form-actions"><button type="submit" class="btn btn-primary btn-sm">Add Agenda Item</button></div>
    </form>
    <div class="table-wrapper">
      <table>
        <thead><tr><th>Title</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($agendaItems as $a): ?>
            <tr>
              <td class="text-sm"><?= htmlspecialchars($a['title']) ?></td>
              <td>
                <form method="POST" onsubmit="return confirm('Remove this Research Agenda item? This is allowed only when it is not mapped to a research work.');">
                  <input type="hidden" name="action" value="delete_agenda">
                  <input type="hidden" name="agenda_id" value="<?= (int) $a['id'] ?>">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token('directory_manage')) ?>">
                  <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
