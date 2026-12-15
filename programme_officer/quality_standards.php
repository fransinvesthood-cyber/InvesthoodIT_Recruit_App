<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_role('programme_officer');
require_once __DIR__ . '/_helpers.php';

$user = current_user();
$conn = Database::getConnection();
$officerId = (int) ($user['id'] ?? $user['user_id'] ?? 0);
if ($officerId <= 0) {
    http_response_code(403);
    exit('Invalid Programme Officer account.');
}

$currentPage = 'quality_standards';
$pageTitle = 'Quality Standards';
$flashes = render_flashes();
$errors = [];

$scope = po_scope($conn, 'p', 'c');
$scopeMode = po_scope_mode($scope);
$scopeCondition = po_scope_condition($scope);
$moduleReady = po_qa_tables_exist($conn);
$ready = $moduleReady && $scopeMode !== 'none';
$categories = po_qa_categories();

$programmes = [];
if ($ready) {
    $stmt = $conn->prepare("
        SELECT DISTINCT p.id, p.name FROM programmes p
        LEFT JOIN cohorts c ON c.programme_id = p.id
        WHERE {$scopeCondition} ORDER BY p.name
    ");
    if ($stmt) {
        $stmt->bind_param('i', $officerId);
        $stmt->execute();
        $programmes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}
$programmeIds = array_map('intval', array_column($programmes, 'id'));

$programmeId = (int) ($_GET['programme_id'] ?? 0);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $programmeId = (int) ($_POST['programme_id'] ?? 0);
}
if ($programmeId <= 0 && $programmes) {
    $programmeId = (int) $programmes[0]['id'];
}
$self = 'programme_officer/quality_standards.php?programme_id=' . $programmeId;

$form = ['id' => 0, 'title' => '', 'description' => '', 'category' => 'delivery', 'is_critical' => 0, 'sort_order' => 0];

if ($ready && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if (!validate_csrf()) {
        $errors[] = 'Your session validation failed. Refresh the page and try again.';
    }
    if (!in_array($programmeId, $programmeIds, true)) {
        $errors[] = 'Select a programme in your permitted scope.';
    }

    if (!$errors && $action === 'save') {
        $form['id'] = (int) ($_POST['standard_id'] ?? 0);
        $form['title'] = trim((string) ($_POST['title'] ?? ''));
        $form['description'] = trim((string) ($_POST['description'] ?? ''));
        $form['category'] = (string) ($_POST['category'] ?? '');
        $form['is_critical'] = !empty($_POST['is_critical']) ? 1 : 0;
        $form['sort_order'] = (int) ($_POST['sort_order'] ?? 0);
        if ($form['title'] === '' || mb_strlen($form['title']) > 190) {
            $errors[] = 'Enter a standard title (maximum 190 characters).';
        }
        if (mb_strlen($form['description']) > 5000) {
            $errors[] = 'The description must be 5,000 characters or fewer.';
        }
        if (!isset($categories[$form['category']])) {
            $errors[] = 'Choose a valid category.';
        }
        if ($form['sort_order'] < 0 || $form['sort_order'] > 9999) {
            $errors[] = 'Sort order must be between 0 and 9999.';
        }
        if (!$errors) {
            $desc = $form['description'] !== '' ? $form['description'] : null;
            if ($form['id'] > 0) {
                $stmt = $conn->prepare("
                    UPDATE programme_qa_standards SET title = ?, description = ?, category = ?, is_critical = ?, sort_order = ?
                    WHERE id = ? AND programme_id = ?
                ");
                $ok = false;
                if ($stmt) {
                    $stmt->bind_param('sssiiii', $form['title'], $desc, $form['category'], $form['is_critical'], $form['sort_order'], $form['id'], $programmeId);
                    $ok = $stmt->execute();
                    $stmt->close();
                }
                $label = 'updated';
            } else {
                $stmt = $conn->prepare("
                    INSERT INTO programme_qa_standards (programme_id, title, description, category, is_critical, sort_order, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $ok = false;
                if ($stmt) {
                    $stmt->bind_param('isssiii', $programmeId, $form['title'], $desc, $form['category'], $form['is_critical'], $form['sort_order'], $officerId);
                    $ok = $stmt->execute();
                    if ($ok) {
                        $form['id'] = (int) $conn->insert_id;
                    }
                    $stmt->close();
                }
                $label = 'created';
            }
            if ($ok) {
                po_qa_audit($conn, $officerId, 'qa_standard_' . $label, 'Standard ' . $label . ': ' . $form['title'], (int) $form['id'], 'programme_qa_standard');
                set_flash('success', 'Standard ' . $label, 'It applies to checks started from now on; past checks are unchanged.');
                safe_redirect($self);
            }
            $errors[] = 'The standard could not be saved.';
        }
    } elseif (!$errors && $action === 'toggle') {
        $id = (int) ($_POST['standard_id'] ?? 0);
        $stmt = $conn->prepare('UPDATE programme_qa_standards SET is_active = 1 - is_active WHERE id = ? AND programme_id = ?');
        $ok = false;
        if ($stmt) {
            $stmt->bind_param('ii', $id, $programmeId);
            $ok = $stmt->execute() && $stmt->affected_rows > 0;
            $stmt->close();
        }
        if ($ok) {
            po_qa_audit($conn, $officerId, 'qa_standard_toggled', 'Toggled quality standard #' . $id, $id, 'programme_qa_standard');
            set_flash('success', 'Standard updated', 'The active status was changed.');
            safe_redirect($self);
        }
        $errors[] = 'The standard could not be updated.';
    } elseif (!$errors && $action === 'load_defaults') {
        $count = 0;
        $r = $conn->prepare('SELECT COUNT(*) AS total FROM programme_qa_standards WHERE programme_id = ?');
        if ($r) {
            $r->bind_param('i', $programmeId);
            $r->execute();
            $count = (int) ($r->get_result()->fetch_assoc()['total'] ?? 0);
            $r->close();
        }
        if ($count > 0) {
            $errors[] = 'This programme already has standards. Defaults can only be loaded into an empty programme.';
        } else {
            $conn->begin_transaction();
            try {
                $q = $conn->prepare("
                    INSERT INTO programme_qa_standards (programme_id, title, description, category, is_critical, sort_order, created_by)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                if (!$q) {
                    throw new RuntimeException($conn->error);
                }
                foreach (po_qa_default_standards() as $i => [$t, $d, $c, $crit]) {
                    $order = ($i + 1) * 10;
                    $q->bind_param('isssiii', $programmeId, $t, $d, $c, $crit, $order, $officerId);
                    if (!$q->execute()) {
                        throw new RuntimeException($q->error);
                    }
                }
                $q->close();
                $conn->commit();
                po_qa_audit($conn, $officerId, 'qa_standards_defaults', 'Loaded default quality standards for programme #' . $programmeId, $programmeId, 'programme');
                set_flash('success', 'Default standards loaded', 'Edit, add or deactivate them to suit this programme.');
                safe_redirect($self);
            } catch (Throwable $ex) {
                $conn->rollback();
                error_log('[QA] load defaults failed: ' . $ex->getMessage());
                $errors[] = 'The default standards could not be loaded.';
            }
        }
    } elseif (!$errors) {
        $errors[] = 'Unknown action.';
    }
}

$standards = [];
if ($ready && in_array($programmeId, $programmeIds, true)) {
    $stmt = $conn->prepare('SELECT * FROM programme_qa_standards WHERE programme_id = ? ORDER BY is_active DESC, sort_order, id');
    if ($stmt) {
        $stmt->bind_param('i', $programmeId);
        $stmt->execute();
        $standards = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
    $editId = (int) ($_GET['edit'] ?? 0);
    if ($editId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
        foreach ($standards as $s) {
            if ((int) $s['id'] === $editId) {
                $form = ['id' => (int) $s['id'], 'title' => $s['title'], 'description' => (string) $s['description'], 'category' => $s['category'], 'is_critical' => (int) $s['is_critical'], 'sort_order' => (int) $s['sort_order']];
            }
        }
    }
}
$activeCount = count(array_filter($standards, static fn(array $s): bool => (int) $s['is_active'] === 1));

require __DIR__ . '/_layout_start.php';
?>
<link rel="stylesheet" href="<?= url('programme_officer/quality.css') ?>?v=1">

<div class="po-breadcrumb"><a href="<?= url('programme_officer/quality.php') ?>">Quality Assurance</a><i class="fas fa-chevron-right"></i><span>Standards</span></div>

<div class="po-page-header">
    <div>
        <span class="po-page-header__eyebrow">Assurance &amp; Delivery</span>
        <h2>Quality standards</h2>
        <p>Define the criteria every quality check is measured against. A failed critical standard makes the whole check Unsatisfactory.</p>
    </div>
</div>

<?php foreach ($errors as $error): ?>
    <div class="po-alert"><i class="fas fa-circle-exclamation"></i><div><?= e($error) ?></div></div>
<?php endforeach; ?>
<?php if (!$moduleReady): ?>
    <div class="po-alert"><i class="fas fa-database"></i><div><strong>Database setup required.</strong><span>Import <code>database/programme_quality_assurance.sql</code>.</span></div></div>
<?php endif; ?>

<?php if ($ready): ?>
<form class="po-filter" method="get">
    <div class="po-field po-field--grow"><label for="sProgramme">Programme</label>
        <select id="sProgramme" name="programme_id" onchange="this.form.submit()">
            <?php foreach ($programmes as $p): ?><option value="<?= (int) $p['id'] ?>" <?= $programmeId === (int) $p['id'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
        </select></div>
    <noscript><div class="po-filter__actions"><button class="po-btn po-btn--primary" type="submit">Show</button></div></noscript>
</form>

<div class="po-issue-layout">
    <div class="po-issue-main">
        <section class="po-card">
            <div class="po-card__header"><div><h3>Standards for this programme</h3><p><?= $activeCount ?> active of <?= count($standards) ?>. Changes apply to new checks only; completed checks keep the standards they were rated against.</p></div></div>
            <?php if (!$standards): ?>
                <div class="po-empty"><div class="po-empty__icon"><i class="fas fa-ruler-combined"></i></div><strong>No standards defined</strong>
                    <span>Add your own, or start from a recommended set.</span>
                    <form method="post" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="load_defaults"><input type="hidden" name="programme_id" value="<?= $programmeId ?>"><button class="po-btn po-btn--primary" type="submit"><i class="fas fa-wand-magic-sparkles"></i> Load recommended standards</button></form>
                </div>
            <?php else: ?>
                <div class="po-table-wrap"><table class="po-table po-att-table">
                    <thead><tr><th>Standard</th><th>Category</th><th>Order</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php foreach ($standards as $s): ?>
                        <tr style="<?= (int) $s['is_active'] ? '' : 'opacity:.55' ?>">
                            <td><strong><?= e($s['title']) ?></strong><?php if ((int) $s['is_critical']): ?><span class="po-qa-crit">CRITICAL</span><?php endif; ?><?php if (!empty($s['description'])): ?><span class="po-table-sub"><?= e($s['description']) ?></span><?php endif; ?></td>
                            <td><?= e($categories[$s['category']] ?? $s['category']) ?></td>
                            <td><?= (int) $s['sort_order'] ?></td>
                            <td><span class="po-status po-status--<?= (int) $s['is_active'] ? 'active' : 'neutral' ?>"><?= (int) $s['is_active'] ? 'Active' : 'Inactive' ?></span></td>
                            <td class="po-table__action">
                                <a class="po-icon-btn" href="<?= url($self . '&edit=' . (int) $s['id'] . '#standardForm') ?>" aria-label="Edit standard"><i class="fas fa-pen"></i></a>
                                <form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="programme_id" value="<?= $programmeId ?>"><input type="hidden" name="standard_id" value="<?= (int) $s['id'] ?>"><button class="po-btn po-btn--secondary po-btn--sm" type="submit"><?= (int) $s['is_active'] ? 'Deactivate' : 'Activate' ?></button></form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </section>
    </div>
    <aside class="po-issue-side">
        <section class="po-card" id="standardForm">
            <div class="po-card__header"><div><h3><?= $form['id'] > 0 ? 'Edit standard' : 'Add a standard' ?></h3><p>One measurable criterion per standard.</p></div></div>
            <form method="post" class="po-issue-form" action="<?= url($self) ?>">
                <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="programme_id" value="<?= $programmeId ?>"><input type="hidden" name="standard_id" value="<?= (int) $form['id'] ?>">
                <label for="stTitle">Title</label>
                <input id="stTitle" name="title" maxlength="190" required value="<?= e($form['title']) ?>" placeholder="e.g. Facilitator prepared and competent">
                <label for="stDesc">What good looks like <span>(optional)</span></label>
                <textarea id="stDesc" name="description" rows="3" maxlength="5000"><?= e($form['description']) ?></textarea>
                <label for="stCat">Category</label>
                <select id="stCat" name="category"><?php foreach ($categories as $k => $l): ?><option value="<?= e($k) ?>" <?= $form['category'] === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
                <label for="stOrder">Sort order</label>
                <input id="stOrder" type="number" name="sort_order" min="0" max="9999" value="<?= (int) $form['sort_order'] ?>">
                <label class="po-att-check"><input type="checkbox" name="is_critical" value="1" <?= $form['is_critical'] ? 'checked' : '' ?>> Critical (failing it fails the whole check)</label>
                <button class="po-btn po-btn--primary" type="submit"><i class="fas fa-floppy-disk"></i> <?= $form['id'] > 0 ? 'Save changes' : 'Add standard' ?></button>
                <?php if ($form['id'] > 0): ?><a class="po-btn po-btn--secondary" href="<?= url($self) ?>">Cancel</a><?php endif; ?>
            </form>
        </section>
    </aside>
</div>
<?php endif; ?>
<?php require __DIR__ . '/_layout_end.php'; ?>
