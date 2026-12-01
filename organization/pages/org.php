<?php
/** v67: one organization: members, officers, fees, sub-organizations and receipts. Officers manage it like Student Affairs. */
declare(strict_types=1);
/** @var bool $isPost */
$id = (int) ($_GET['id'] ?? 0);
$sy = selected_sy();
$tabs = ['members' => 'Members', 'officers' => 'Officers', 'fees' => 'Fees', 'subs' => 'Sub-organizations', 'receipts' => 'Receipts'];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? (string) $_GET['tab'] : 'members';
if ($isPost) {
    $a = (string) ($_POST['action'] ?? '');
    $back = fn(string $t, array $extra = []) => redirect('org', ['id' => $id, 'tab' => $t, 'sy' => $sy] + $extra);
    if ($a === 'add_members') {
        [$added, $already, $missing] = Org::addMembers($id, $sy, preg_split('/[\s,;]+/', (string) ($_POST['numbers'] ?? '')) ?: []);
        flash($missing ? 'warning' : 'success', $added . ' member' . ($added === 1 ? '' : 's') . ' added' . ($already ? ', ' . $already . ' already a member' : '') . '.'
            . ($missing ? ' Not found: ' . implode(', ', array_slice($missing, 0, 20)) . (count($missing) > 20 ? ' and ' . (count($missing) - 20) . ' more' : '') . '. Check the Student IDs.' : ''));
        $back('members');
    }
    if ($a === 'add_section') {
        [$added, $already] = Org::addSection($id, (string) ($_POST['section'] ?? ''));
        flash('success', $added . ' student' . ($added === 1 ? '' : 's') . ' of the section added' . ($already ? ', ' . $already . ' already a member' : '') . '.');
        $back('members');
    }
    if ($a === 'remove_member') { Org::removeMember((int) ($_POST['member'] ?? 0)); flash('success', 'Member removed.'); $back('members'); }
    if ($a === 'add_officer') { Org::addOfficer($id, $_POST + ['school_year' => $sy]); flash('success', 'Officer added.'); $back('officers'); }
    if ($a === 'remove_officer') { Org::removeOfficer((int) ($_POST['officer'] ?? 0)); flash('success', 'Officer removed.'); $back('officers'); }
    if ($a === 'fee') { Org::saveFee($id, ((int) ($_POST['fee'] ?? 0)) ?: null, $_POST + ['school_year' => $sy]); flash('success', 'Fee saved.'); $back('fees'); }
    throw new AppError('Unknown action.');
}
$o = Org::requireView($id);
$manage = Org::canManage($id);
$peso = fn(int $c) => '₱' . Money::fmt($c);
$s = Org::summary([$id], $sy)[$id];
$path = Org::path($id);
$kids = array_values(array_filter(Org::all(), fn($c) => (int) $c['parent_id'] === $id));
$actions = '';
if ($manage && $o['status'] === 'ACTIVE') $actions .= '<a class="btn btn-primary" href="' . url('collect', ['org' => $id, 'sy' => $sy]) . '"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i>Collect payment</a> ';
if ($manage) $actions .= '<a class="btn btn-outline-secondary" href="' . url('orgedit', ['id' => $id]) . '"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit</a>';
layout_start($o['acronym']);
?>
<nav aria-label="Organization path" class="small mb-1"><a href="<?= url('dashboard', ['sy' => $sy]) ?>">Organizations</a><?php foreach ($path as $p): ?> <i class="bi bi-chevron-right small text-muted" aria-hidden="true"></i> <?= (int) $p['id'] === $id ? '<span>' . h($p['acronym']) . '</span>' : (Org::canView((int) $p['id']) ? '<a href="' . url('org', ['id' => $p['id'], 'sy' => $sy]) . '">' . h($p['acronym']) . '</a>' : h($p['acronym'])) ?><?php endforeach; ?></nav>
<?php page_title($o['name'], $actions, (Org::KINDS[$o['kind']] ?? '') . ($o['adviser_account_id'] ? ' · Adviser: ' . Org::accountName((int) $o['adviser_account_id']) : '') . ' · School year ' . $sy . ($o['status'] === 'ACTIVE' ? '' : ' · INACTIVE')); ?>
<?php if ($o['description'] !== ''): ?><p class="text-muted"><?= h($o['description']) ?></p><?php endif; ?>
<?php if (!$manage): ?><div class="alert alert-info py-2"><i class="bi bi-eye me-1" aria-hidden="true"></i>View only.</div><?php endif; ?>
<div class="org-stats">
  <div class="org-stat"><span>Members</span><b><?= number_format($s['members']) ?></b></div>
  <div class="org-stat"><span>Fees per member</span><b><?= $s['members'] ? $peso(intdiv($s['due'], max(1, $s['members']))) : '—' ?></b></div>
  <div class="org-stat"><span>Collected</span><b><?= $peso($s['collected']) ?></b></div>
  <div class="org-stat"><span>Still unpaid</span><b class="<?= $s['unpaid'] ? 'text-danger' : '' ?>"><?= $peso($s['unpaid']) ?></b></div>
</div>
<nav class="nav nav-pills gap-2 mb-3 org-tabs" aria-label="Organization sections">
  <?php foreach ($tabs as $k => $label): ?><a class="nav-link<?= $tab === $k ? ' active' : '' ?>" href="<?= url('org', ['id' => $id, 'tab' => $k, 'sy' => $sy]) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= h($label) ?><?= $k === 'subs' && $kids ? ' <span class="badge text-bg-light">' . count($kids) . '</span>' : '' ?></a><?php endforeach; ?>
</nav>

<?php if ($tab === 'members'):
    $q = trim((string) ($_GET['q'] ?? ''));
    $rows = Org::members($id, $sy, $q);
    $sections = array_filter(GS::all('sections'), fn($x) => ($x['schoolYear'] ?? '') === $sy);
    usort($sections, fn($a, $b) => strnatcasecmp((string) $a['sectionName'], (string) $b['sectionName'])); ?>
<div class="row g-3">
  <div class="<?= $manage ? 'col-xl-8' : 'col-12' ?>">
    <form method="get" class="d-flex gap-2 mb-2"><input type="hidden" name="r" value="org"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tab" value="members"><input type="hidden" name="sy" value="<?= h($sy) ?>">
      <input class="form-control form-control-sm" style="max-width:280px" name="q" value="<?= h($q) ?>" placeholder="Name, Student ID or section" aria-label="Find a member"><button class="btn btn-sm btn-outline-secondary">Find</button></form>
    <div class="form-section p-0"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>Student</th><th class="d-none d-sm-table-cell">Section</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th></th></tr></thead><tbody>
      <?php foreach (array_slice($rows, 0, 500) as $m): $bal = max(0, (int) $m['due_cents'] - (int) $m['paid_cents']); ?>
      <tr><td><div class="fw-semibold"><?= h($m['student_name']) ?></div><div class="small text-muted font-monospace"><?= h($m['student_number']) ?></div></td>
        <td class="d-none d-sm-table-cell small"><?= h($m['section_name']) ?></td>
        <td class="text-end"><?= $peso((int) $m['paid_cents']) ?></td>
        <td class="text-end"><?= (int) $m['due_cents'] === 0 ? '<span class="text-muted">—</span>' : ($bal ? '<span class="text-danger">' . $peso($bal) . '</span>' : '<span class="badge text-bg-success">Paid</span>') ?></td>
        <td class="text-end text-nowrap"><?php if ($manage): ?>
          <?php if ($bal && $o['status'] === 'ACTIVE'): ?><a class="btn btn-sm btn-primary" href="<?= url('collect', ['org' => $id, 'sy' => $sy, 'student' => $m['student_number']]) ?>">Collect</a><?php endif; ?>
          <form method="post" class="d-inline" data-confirm="Remove <?= h($m['student_name']) ?> from <?= h($o['acronym']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="remove_member"><input type="hidden" name="member" value="<?= (int) $m['id'] ?>"><button class="btn btn-sm btn-outline-danger" aria-label="Remove <?= h($m['student_name']) ?>"><i class="bi bi-x-lg" aria-hidden="true"></i></button></form>
        <?php endif; ?></td></tr>
      <?php endforeach; if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4"><?= $q !== '' ? 'No member matches.' : 'No members for ' . h($sy) . ' yet.' ?></td></tr><?php endif; ?>
      </tbody></table></div></div>
    <?php if (count($rows) > 500): ?><p class="small text-muted mt-1">Showing the first 500 of <?= number_format(count($rows)) ?>. Use Find to narrow the list.</p><?php endif; ?>
  </div>
  <?php if ($manage): ?><div class="col-xl-4">
    <form method="post" class="form-section"><?= csrf_field() ?><input type="hidden" name="action" value="add_section">
      <h2 class="h6">Add a whole section</h2>
      <label class="form-label small" for="mSection">Section (<?= h($sy) ?>)</label>
      <select class="form-select form-select-sm mb-2" id="mSection" name="section" required><option value="">Choose a section…</option><?php foreach ($sections as $x): ?><option value="<?= h((string) $x['id']) ?>"><?= h((string) $x['sectionName']) ?></option><?php endforeach; ?></select>
      <button class="btn btn-sm btn-primary">Add the section's students</button></form>
    <form method="post" class="form-section"><?= csrf_field() ?><input type="hidden" name="action" value="add_members">
      <h2 class="h6">Add by Student ID</h2>
      <label class="form-label small" for="mNumbers">Student IDs (one per line, or separated by commas)</label>
      <textarea class="form-control form-control-sm mb-2 font-monospace" id="mNumbers" name="numbers" rows="4" required placeholder="20250001&#10;20250002"></textarea>
      <button class="btn btn-sm btn-primary">Add members</button></form>
  </div><?php endif; ?>
</div>

<?php elseif ($tab === 'officers'): $officers = Org::officers($id); ?>
<div class="row g-3">
  <div class="<?= $manage ? 'col-xl-8' : 'col-12' ?>"><div class="form-section p-0"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Name</th><th>Position</th><th class="d-none d-sm-table-cell">Since</th><th>Access</th><th></th></tr></thead><tbody>
    <?php if ($o['adviser_account_id']): ?><tr><td class="fw-semibold"><?= h(Org::accountName((int) $o['adviser_account_id'])) ?></td><td>Adviser</td><td class="d-none d-sm-table-cell"></td><td><span class="badge text-bg-primary">Can manage</span></td><td class="text-end small text-muted">Change in Edit</td></tr><?php endif; ?>
    <?php foreach ($officers as $f): ?>
    <tr><td><div class="fw-semibold"><?= h($f['display_name']) ?></div><div class="small text-muted"><?= h((string) $f['username']) ?></div></td><td><?= h($f['position']) ?></td><td class="d-none d-sm-table-cell small"><?= h($f['school_year']) ?></td>
      <td><?= (int) $f['can_manage'] ? '<span class="badge text-bg-primary">Can manage</span>' : '<span class="badge text-bg-light">Officer only</span>' ?></td>
      <td class="text-end"><?php if ($manage): ?><form method="post" class="d-inline" data-confirm="Remove <?= h($f['display_name']) ?> as <?= h($f['position']) ?>?"><?= csrf_field() ?><input type="hidden" name="action" value="remove_officer"><input type="hidden" name="officer" value="<?= (int) $f['id'] ?>"><button class="btn btn-sm btn-outline-danger">Remove</button></form><?php endif; ?></td></tr>
    <?php endforeach; if (!$officers && !$o['adviser_account_id']): ?><tr><td colspan="5" class="text-center text-muted py-4">No officers yet.</td></tr><?php endif; ?>
    </tbody></table></div></div>
    <p class="small text-muted mt-2"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>“Can manage”: opens Organizations and does everything here for <?= h($o['acronym']) ?><?= $kids ? ' and the organizations under it' : '' ?>: members, officers, fees, payments and receipts. “Officer only”: listed, without access.</p></div>
  <?php if ($manage): ?><div class="col-xl-4"><form method="post" class="form-section"><?= csrf_field() ?><input type="hidden" name="action" value="add_officer">
    <h2 class="h6">Add an officer</h2>
    <label class="form-label small" for="fWho">Student ID or username</label><input class="form-control form-control-sm mb-2" id="fWho" name="who" required maxlength="120" placeholder="e.g. 20250001">
    <label class="form-label small" for="fPos">Position</label><input class="form-control form-control-sm mb-2" id="fPos" name="position" required maxlength="60" list="fPositions" placeholder="e.g. President">
    <datalist id="fPositions"><?php foreach (['President', 'Vice President', 'Secretary', 'Treasurer', 'Auditor', 'Public Relations Officer', 'Business Manager', 'Representative'] as $p): ?><option value="<?= h($p) ?>"><?php endforeach; ?></datalist>
    <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="can_manage" value="1" checked> Can manage (members, fees, payments and receipts)</label>
    <button class="btn btn-sm btn-primary">Add officer</button>
    <p class="small text-muted mt-2 mb-0">The person needs an AcadLink account. Students sign in with their Student ID.</p></form></div><?php endif; ?>
</div>

<?php elseif ($tab === 'fees'): $fees = Org::fees($id, $sy); $edit = isset($_GET['fee']) ? array_values(array_filter($fees, fn($f) => (int) $f['id'] === (int) $_GET['fee']))[0] ?? null : null; ?>
<div class="row g-3">
  <div class="<?= $manage ? 'col-xl-8' : 'col-12' ?>"><div class="form-section p-0"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Fee</th><th class="text-end">Amount</th><th class="d-none d-sm-table-cell">Due</th><th class="text-end">Collected</th><th></th></tr></thead><tbody>
    <?php foreach ($fees as $f): ?>
    <tr class="<?= (int) $f['is_active'] ? '' : 'text-muted' ?>"><td><?= h($f['name']) ?><?= (int) $f['is_active'] ? '' : ' <span class="badge text-bg-secondary">Not charged</span>' ?></td><td class="text-end"><?= $peso((int) $f['amount_cents']) ?></td>
      <td class="d-none d-sm-table-cell small"><?= $f['due_on'] ? h(date('M j, Y', strtotime((string) $f['due_on']))) : '' ?></td><td class="text-end"><?= $peso((int) $f['collected_cents']) ?></td>
      <td class="text-end"><?php if ($manage): ?><a class="btn btn-sm btn-outline-secondary" href="<?= url('org', ['id' => $id, 'tab' => 'fees', 'sy' => $sy, 'fee' => $f['id']]) ?>">Edit</a><?php endif; ?></td></tr>
    <?php endforeach; if (!$fees): ?><tr><td colspan="5" class="text-center text-muted py-4">No fees for <?= h($sy) ?> yet.</td></tr><?php endif; ?>
    </tbody></table></div></div>
    <p class="small text-muted mt-2"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Every member of <?= h($sy) ?> is charged each fee once. Members can pay in parts.</p></div>
  <?php if ($manage): ?><div class="col-xl-4"><form method="post" class="form-section"><?= csrf_field() ?><input type="hidden" name="action" value="fee"><input type="hidden" name="fee" value="<?= (int) ($edit['id'] ?? 0) ?>">
    <h2 class="h6"><?= $edit ? 'Edit fee' : 'Add a fee for ' . h($sy) ?></h2>
    <label class="form-label small" for="feName">Name</label><input class="form-control form-control-sm mb-2" id="feName" name="name" required maxlength="100" value="<?= h((string) ($edit['name'] ?? '')) ?>" placeholder="e.g. Membership Fee">
    <label class="form-label small" for="feAmt">Amount (₱)</label><input class="form-control form-control-sm mb-2" id="feAmt" name="amount" required inputmode="decimal" value="<?= $edit ? h(Money::dec((int) $edit['amount_cents'])) : '' ?>" placeholder="e.g. 150">
    <label class="form-label small" for="feDue">Due date (optional)</label><input class="form-control form-control-sm mb-2" type="date" id="feDue" name="due_on" value="<?= h((string) ($edit['due_on'] ?? '')) ?>">
    <?php if ($edit): ?><label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_active" value="1"<?= (int) $edit['is_active'] ? ' checked' : '' ?>> Charged to members</label><?php else: ?><input type="hidden" name="is_active" value="1"><?php endif; ?>
    <button class="btn btn-sm btn-primary">Save fee</button><?php if ($edit): ?> <a class="btn btn-sm btn-link" href="<?= url('org', ['id' => $id, 'tab' => 'fees', 'sy' => $sy]) ?>">Cancel</a><?php endif; ?></form></div><?php endif; ?>
</div>

<?php elseif ($tab === 'subs'): $ksum = Org::summary(array_map(fn($k) => (int) $k['id'], $kids), $sy); ?>
<div class="d-flex justify-content-between align-items-center mb-2"><p class="text-muted small mb-0">Organizations under <?= h($o['acronym']) ?>. Its officers can manage them too.</p>
  <?php if ($manage): ?><a class="btn btn-sm btn-primary" href="<?= url('orgedit', ['parent' => $id]) ?>"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add a sub-organization</a><?php endif; ?></div>
<div class="form-section p-0"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
  <thead><tr><th>Organization</th><th class="text-end">Members</th><th class="text-end">Collected</th><th class="text-end">Unpaid</th><th></th></tr></thead><tbody>
  <?php foreach ($kids as $k): $ks = $ksum[(int) $k['id']]; ?>
  <tr class="<?= $k['status'] === 'ACTIVE' ? '' : 'text-muted' ?>"><td><span class="org-badge"><?= h($k['acronym']) ?></span> <?= h($k['name']) ?></td><td class="text-end"><?= number_format($ks['members']) ?></td><td class="text-end"><?= $peso($ks['collected']) ?></td><td class="text-end<?= $ks['unpaid'] ? ' text-danger' : '' ?>"><?= $peso($ks['unpaid']) ?></td>
    <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="<?= url('org', ['id' => $k['id'], 'sy' => $sy]) ?>">Open</a></td></tr>
  <?php endforeach; if (!$kids): ?><tr><td colspan="5" class="text-center text-muted py-4">No sub-organizations. Example: under USG, add the BSIT Society and the BSHM Society.</td></tr><?php endif; ?>
  </tbody></table></div></div>

<?php else: $rows = Org::payments(['org' => $id, 'sy' => $sy], 200); ?>
<div class="form-section p-0"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
  <thead><tr><th>Receipt</th><th>Date</th><th>Received from</th><th class="text-end">Amount</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $p): ?>
  <tr class="<?= $p['status'] === 'VOIDED' ? 'text-muted' : '' ?>"><td class="font-monospace"><?= h($p['receipt_no']) ?><?= $p['status'] === 'VOIDED' ? ' <span class="badge text-bg-danger">Voided</span>' : '' ?></td><td class="small"><?= h(date('M j, Y g:i A', strtotime((string) $p['received_at']))) ?></td>
    <td><?= h($p['student_name']) ?> <span class="small text-muted"><?= h($p['student_number']) ?></span></td><td class="text-end"><?= $peso((int) $p['total_cents']) ?></td>
    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= url('receipt', ['id' => $p['id']]) ?>">View</a></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="5" class="text-center text-muted py-4">No receipts for <?= h($sy) ?> yet.</td></tr><?php endif; ?>
  </tbody></table></div></div>
<?php endif; ?>
<?php layout_end();
