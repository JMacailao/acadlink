<?php
/** v67: the organizations this person sees, as a tree (USG, and under it BSIT Society, BSHM Society, ...), with members and money per school year. */
declare(strict_types=1);
$sy = selected_sy();
$tree = Org::tree();
$sum = Org::summary(array_map(fn($o) => (int) $o['id'], $tree), $sy);
$managed = Org::managedIds();
$peso = fn(int $c) => '₱' . Money::fmt($c);
$total = ['members' => 0, 'collected' => 0, 'unpaid' => 0];
foreach ($sum as $s) { $total['members'] += $s['members']; $total['collected'] += $s['collected']; $total['unpaid'] += $s['unpaid']; }
$add = Org::isAdmin() ? '<a class="btn btn-primary" href="' . url('orgedit') . '"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add an organization</a>'
    : ($managed ? '<a class="btn btn-primary" href="' . url('orgedit') . '"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add a sub-organization</a>' : '');
layout_start('Organizations');
page_title('Organizations', $add, Org::isAdmin() ? 'Every student organization and the ones under it. School year ' . $sy . '.'
    : (Org::seesAll() ? 'Every student organization (view only). School year ' . $sy . '.' : 'Your organization and the ones under it. School year ' . $sy . '.'));
?>
<div class="org-stats">
  <div class="org-stat"><span>Organizations</span><b><?= count($tree) ?></b></div>
  <div class="org-stat"><span>Members <?= h($sy) ?></span><b><?= number_format($total['members']) ?></b></div>
  <div class="org-stat"><span>Collected</span><b><?= $peso($total['collected']) ?></b></div>
  <div class="org-stat"><span>Still unpaid</span><b class="<?= $total['unpaid'] ? 'text-danger' : '' ?>"><?= $peso($total['unpaid']) ?></b></div>
</div>
<?php if (!$tree): ?>
<div class="form-section text-center py-5">
  <i class="bi bi-diagram-3 display-6 text-primary" aria-hidden="true"></i>
  <p class="mt-2 mb-1 fw-semibold">No organizations yet.</p>
  <p class="text-muted small mb-3"><?= Org::isAdmin() ? 'Start with the top organization, e.g. the University Student Government (USG). Then add the organizations under it, like the BSIT Society and the BSHM Society.' : 'Student Affairs adds the organizations and their officers.' ?></p>
  <?= $add ?>
</div>
<?php else: ?>
<div class="form-section p-0"><div class="table-responsive"><table class="table align-middle mb-0 org-tree">
  <thead><tr><th>Organization</th><th class="d-none d-md-table-cell">Kind</th><th class="text-end">Members</th><th class="text-end d-none d-sm-table-cell">Collected</th><th class="text-end">Unpaid</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($tree as $o): $s = $sum[(int) $o['id']]; ?>
  <tr class="<?= $o['status'] === 'ACTIVE' ? '' : 'text-muted' ?>">
    <td><div class="org-name" style="--depth:<?= (int) $o['depth'] ?>">
      <?php if ($o['depth']): ?><i class="bi bi-arrow-return-right org-branch" aria-hidden="true"></i><?php endif; ?>
      <span class="org-badge"><?= h($o['acronym']) ?></span>
      <a href="<?= url('org', ['id' => $o['id'], 'sy' => $sy]) ?>" class="fw-semibold"><?= h($o['name']) ?></a>
      <?= $o['status'] === 'ACTIVE' ? '' : ' <span class="badge text-bg-secondary">Inactive</span>' ?></div></td>
    <td class="d-none d-md-table-cell small text-muted"><?= h(Org::KINDS[$o['kind']] ?? $o['kind']) ?></td>
    <td class="text-end"><?= number_format($s['members']) ?></td>
    <td class="text-end d-none d-sm-table-cell"><?= $peso($s['collected']) ?></td>
    <td class="text-end<?= $s['unpaid'] ? ' text-danger' : '' ?>"><?= $peso($s['unpaid']) ?></td>
    <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-primary" href="<?= url('org', ['id' => $o['id'], 'sy' => $sy]) ?>">Open</a></td>
  </tr>
  <?php endforeach; ?>
  </tbody></table></div></div>
<p class="small text-muted mt-2 mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Officers marked “Can manage” and the adviser use these same pages for their organization and every organization under it. Change the school year at the top right.</p>
<?php endif; ?>
<?php layout_end();
