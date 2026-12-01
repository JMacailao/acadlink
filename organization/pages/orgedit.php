<?php
/** v67: add or edit an organization. A new one goes under an organization you manage (Student Affairs may also add top-level ones). */
declare(strict_types=1);
/** @var bool $isPost */
$id = (int) ($_GET['id'] ?? 0) ?: null;
if ($isPost) {
    $saved = Org::save($id, $_POST);
    flash('success', $id ? 'Organization saved.' : 'Organization added. Now add its officers, members and fees.');
    redirect('org', ['id' => $saved]);
}
$o = $id ? Org::requireManage($id) : null;
if (!$id && !Org::isAdmin() && !Org::managedIds()) throw new Forbidden('Only Student Affairs, and the officers and advisers of an organization, can add organizations.');
$v = $o ?? ['name' => '', 'acronym' => '', 'kind' => 'ACADEMIC', 'description' => '', 'status' => 'ACTIVE', 'receipt_footer' => '', 'adviser_account_id' => null,
    'parent_id' => isset($_GET['parent']) ? (int) $_GET['parent'] : (Org::isAdmin() ? null : (Org::managedIds()[0] ?? null))];
// Where it can go: organizations this person manages, except itself and its own sub-organizations
$skip = $id ? Org::withChildren([$id]) : [];
$parents = array_values(array_filter(Org::tree(Org::managedIds()), fn($p) => !in_array((int) $p['id'], $skip, true)));
$adviser = Org::accountUsername(isset($v['adviser_account_id']) ? (int) $v['adviser_account_id'] : null);
layout_start($o ? 'Edit ' . $o['acronym'] : 'Add an organization');
page_title($o ? 'Edit ' . $o['name'] : 'Add an organization', '<a class="btn btn-outline-secondary" href="' . ($o ? url('org', ['id' => $o['id']]) : url('dashboard')) . '">Cancel</a>');
?>
<form method="post" class="form-section" style="max-width:760px"><?= csrf_field() ?>
  <div class="row g-3">
    <div class="col-md-8"><label class="form-label" for="oName">Name</label>
      <input class="form-control" id="oName" name="name" required maxlength="120" value="<?= h((string) $v['name']) ?>" placeholder="e.g. Bachelor of Science in Information Technology Society"></div>
    <div class="col-md-4"><label class="form-label" for="oAcr">Short name</label>
      <input class="form-control text-uppercase" id="oAcr" name="acronym" required maxlength="20" pattern="[A-Za-z0-9][A-Za-z0-9-]*" value="<?= h((string) $v['acronym']) ?>" placeholder="e.g. BSIT-SOC" aria-describedby="oAcrHelp">
      <div class="form-text" id="oAcrHelp">Letters and numbers. Receipt numbers start with it (<?= h(($v['acronym'] ?: 'USG')) ?>-000001).</div></div>
    <div class="col-md-6"><label class="form-label" for="oParent">Belongs under</label>
      <select class="form-select" id="oParent" name="parent_id">
        <?php if (Org::isAdmin()): ?><option value="">— None: a top-level organization (e.g. USG) —</option><?php endif; ?>
        <?php foreach ($parents as $p): ?><option value="<?= (int) $p['id'] ?>"<?= (int) ($v['parent_id'] ?? 0) === (int) $p['id'] ? ' selected' : '' ?>><?= str_repeat('— ', (int) $p['depth']) . h($p['acronym'] . ' · ' . $p['name']) ?></option><?php endforeach; ?>
      </select>
      <div class="form-text">The officers of the organization above can also manage this one.</div></div>
    <div class="col-md-6"><label class="form-label" for="oKind">Kind</label>
      <select class="form-select" id="oKind" name="kind"><?php foreach (Org::KINDS as $k => $label): ?><option value="<?= h($k) ?>"<?= $v['kind'] === $k ? ' selected' : '' ?>><?= h($label) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label" for="oAdviser">Adviser (optional)</label>
      <input class="form-control" id="oAdviser" name="adviser" maxlength="120" value="<?= h($adviser) ?>" placeholder="Username of a teacher or staff account">
      <div class="form-text">The adviser can manage this organization like its officers.</div></div>
    <div class="col-md-6"><label class="form-label" for="oStatus">Status</label>
      <select class="form-select" id="oStatus" name="status"><option value="ACTIVE"<?= $v['status'] === 'ACTIVE' ? ' selected' : '' ?>>Active</option><option value="INACTIVE"<?= $v['status'] === 'INACTIVE' ? ' selected' : '' ?>>Inactive (no new payments; officers lose access)</option></select></div>
    <div class="col-12"><label class="form-label" for="oDesc">Description (optional)</label>
      <textarea class="form-control" id="oDesc" name="description" rows="2" maxlength="500"><?= h((string) $v['description']) ?></textarea></div>
    <div class="col-12"><label class="form-label" for="oFooter">Receipt note (optional)</label>
      <input class="form-control" id="oFooter" name="receipt_footer" maxlength="200" value="<?= h((string) $v['receipt_footer']) ?>" placeholder="e.g. Thank you for supporting the BSIT Society!"></div>
  </div>
  <div class="mt-3"><button class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i><?= $o ? 'Save' : 'Add organization' ?></button></div>
</form>
<?php layout_end();
