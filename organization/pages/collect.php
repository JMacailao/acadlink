<?php
/** v67: collect a member's organization fees (in full or in part), then print the receipt. */
declare(strict_types=1);
/** @var bool $isPost */
$orgId = (int) ($_GET['org'] ?? 0);
$sy = selected_sy();
$student = trim((string) ($_GET['student'] ?? ''));
if ($isPost) {
    $pid = Org::collect($orgId, $sy, $student, (array) ($_POST['amount'] ?? []), (string) ($_POST['method'] ?? ''), (string) ($_POST['reference'] ?? ''), (string) ($_POST['note'] ?? ''), (string) ($_POST['idem'] ?? ''));
    flash('success', 'Payment recorded. Print the receipt for the member.');
    redirect('receipt', ['id' => $pid]);
}
$o = Org::requireManage($orgId);
if ($o['status'] !== 'ACTIVE') throw new AppError($o['name'] . ' is inactive, so it cannot receive payments.');
$peso = fn(int $c) => '₱' . Money::fmt($c);
$m = $student !== '' ? Org::member($orgId, $sy, $student) : null;
layout_start('Collect payment');
page_title('Collect payment · ' . $o['acronym'], '<a class="btn btn-outline-secondary" href="' . url('org', ['id' => $orgId, 'sy' => $sy]) . '">Back to ' . h($o['acronym']) . '</a>', $o['name'] . ' · School year ' . $sy);
if (!$m):
    $q = trim((string) ($_GET['q'] ?? ($student !== '' ? $student : '')));
    $found = $q !== '' ? array_slice(Org::members($orgId, $sy, $q), 0, 30) : []; ?>
<?php if ($student !== ''): ?><div class="alert alert-warning py-2"><?= h($student) ?> is not a member of <?= h($o['acronym']) ?> for <?= h($sy) ?>. Add them in Members first.</div><?php endif; ?>
<form method="get" class="form-section" style="max-width:620px"><input type="hidden" name="r" value="collect"><input type="hidden" name="org" value="<?= $orgId ?>"><input type="hidden" name="sy" value="<?= h($sy) ?>">
  <label class="form-label" for="cQ">Find the member</label>
  <div class="d-flex gap-2"><input class="form-control" id="cQ" name="q" value="<?= h($q) ?>" required autofocus placeholder="Name or Student ID"><button class="btn btn-primary">Find</button></div></form>
<?php if ($q !== ''): ?><div class="list-group" style="max-width:620px">
  <?php foreach ($found as $f): $bal = max(0, (int) $f['due_cents'] - (int) $f['paid_cents']); ?>
  <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center" href="<?= url('collect', ['org' => $orgId, 'sy' => $sy, 'student' => $f['student_number']]) ?>">
    <span><b><?= h($f['student_name']) ?></b> <span class="small text-muted"><?= h($f['student_number']) ?> · <?= h($f['section_name']) ?></span></span>
    <span class="<?= $bal ? 'text-danger' : 'text-success' ?>"><?= $bal ? $peso($bal) . ' to pay' : 'Paid' ?></span></a>
  <?php endforeach; if (!$found): ?><div class="list-group-item text-muted">No member matches “<?= h($q) ?>”.</div><?php endif; ?>
</div><?php endif; ?>
<?php else:
    $dues = Org::dues($orgId, $sy, $student);
    $left = array_sum(array_column($dues, 'left_cents')); ?>
<form method="post" class="form-section" style="max-width:720px"><?= csrf_field() ?><input type="hidden" name="idem" value="<?= bin2hex(random_bytes(16)) ?>">
  <div class="d-flex justify-content-between flex-wrap gap-2 mb-3"><div><div class="small text-muted">Received from</div><div class="fs-5 fw-semibold"><?= h($m['student_name']) ?></div><div class="small text-muted"><?= h($m['student_number']) ?> · <?= h($m['section_name']) ?></div></div>
    <div class="text-end"><div class="small text-muted">Still to pay</div><div class="fs-5 fw-semibold <?= $left ? 'text-danger' : 'text-success' ?>"><?= $peso($left) ?></div></div></div>
  <?php if (!$dues): ?><div class="alert alert-info">No fees are charged for <?= h($sy) ?> yet. Add them in the Fees tab.</div>
  <?php elseif (!$left): ?><div class="alert alert-success">All fees are paid.</div>
  <?php else: ?>
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr><th>Fee</th><th class="text-end">Amount</th><th class="text-end">Paid</th><th class="text-end" style="width:9rem">Pay now (₱)</th></tr></thead><tbody>
    <?php foreach ($dues as $d): ?>
    <tr><td><?= h($d['name']) ?><?= $d['due_on'] ? '<div class="small text-muted">Due ' . h(date('M j, Y', strtotime((string) $d['due_on']))) . '</div>' : '' ?></td><td class="text-end"><?= $peso((int) $d['amount_cents']) ?></td><td class="text-end"><?= $peso((int) $d['paid_cents']) ?></td>
      <td class="text-end"><?php if ((int) $d['left_cents']): ?><input class="form-control form-control-sm text-end" name="amount[<?= (int) $d['id'] ?>]" inputmode="decimal" value="<?= h(Money::dec((int) $d['left_cents'])) ?>" aria-label="Pay now for <?= h($d['name']) ?>"><?php else: ?><span class="badge text-bg-success">Paid</span><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <div class="row g-2">
    <div class="col-sm-4"><label class="form-label small" for="cMethod">Paid by</label><select class="form-select form-select-sm" id="cMethod" name="method"><?php foreach (Org::METHODS as $k => $label): ?><option value="<?= h($k) ?>"><?= h($label) ?></option><?php endforeach; ?></select></div>
    <div class="col-sm-8"><label class="form-label small" for="cRef">Reference no. (GCash, Maya, bank)</label><input class="form-control form-control-sm" id="cRef" name="reference" maxlength="60"></div>
    <div class="col-12"><label class="form-label small" for="cNote">Note (optional)</label><input class="form-control form-control-sm" id="cNote" name="note" maxlength="255"></div>
  </div>
  <div class="mt-3 d-flex gap-2"><button class="btn btn-primary"><i class="bi bi-printer me-1" aria-hidden="true"></i>Record payment &amp; print receipt</button>
    <a class="btn btn-outline-secondary" href="<?= url('collect', ['org' => $orgId, 'sy' => $sy]) ?>">Another member</a></div>
  <p class="small text-muted mt-2 mb-0">Change an amount to accept a partial payment. Clear it (or type 0) to skip a fee.</p>
  <?php endif; ?>
</form>
<?php endif; ?>
<?php layout_end();
