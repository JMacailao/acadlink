<?php
/** v67: an organization receipt: on screen with Print, and printed on its own (half a page, or an 80 mm slip). Managers can void it with a reason. */
declare(strict_types=1);
/** @var bool $isPost */
$id = (int) ($_GET['id'] ?? 0);
if ($isPost) {
    Org::void($id, (string) ($_POST['reason'] ?? ''));
    flash('success', 'Receipt voided. The amount is no longer counted as paid.');
    redirect('receipt', ['id' => $id]);
}
$p = Org::payment($id);
if (!$p) throw new AppError('Receipt not found.');
$o = $p['org'];
$manage = Org::canManage((int) $o['id']);
$peso = fn(int $c) => '₱' . Money::fmt($c);
$path = Org::path((int) $o['id']);
layout_start('Receipt ' . $p['receipt_no']);
?>
<div class="d-flex flex-wrap gap-2 mb-3 d-print-none">
  <button type="button" class="btn btn-primary" data-org-print><i class="bi bi-printer me-1" aria-hidden="true"></i>Print receipt</button>
  <?php if ($manage && $o['status'] === 'ACTIVE'): ?><a class="btn btn-outline-primary" href="<?= url('collect', ['org' => $o['id'], 'sy' => $p['school_year']]) ?>"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i>Collect another</a><?php endif; ?>
  <a class="btn btn-outline-secondary" href="<?= url('org', ['id' => $o['id'], 'tab' => 'receipts', 'sy' => $p['school_year']]) ?>">Receipts of <?= h($o['acronym']) ?></a>
</div>
<article class="org-receipt" aria-label="Receipt <?= h($p['receipt_no']) ?>">
  <header>
    <?php if (School::logo() !== ''): ?><img class="org-receipt-logo" src="<?= h(School::logo()) ?>" alt=""><?php endif; ?>
    <div><?php if (!in_array(School::name(), ['School Information System', 'AcadLink', ''], true)): ?><div class="org-receipt-school"><?= h(School::name()) ?></div><?php endif; ?>
      <h1><?= h($o['name']) ?></h1>
      <?php if (count($path) > 1): ?><div class="small"><?= h(implode(' › ', array_map(fn($x) => $x['acronym'], $path))) ?></div><?php endif; ?></div>
  </header>
  <div class="org-receipt-title">ACKNOWLEDGEMENT RECEIPT<span>No. <b><?= h($p['receipt_no']) ?></b></span></div>
  <?php if ($p['status'] === 'VOIDED'): ?><div class="org-receipt-void" role="status">VOIDED</div><?php endif; ?>
  <table class="org-receipt-meta">
    <tr><td>Date</td><td><?= h(date('F j, Y g:i A', strtotime((string) $p['received_at']))) ?></td></tr>
    <tr><td>Received from</td><td><b><?= h($p['student_name']) ?></b> (<?= h($p['student_number']) ?>)</td></tr>
    <tr><td>School year</td><td><?= h($p['school_year']) ?></td></tr>
  </table>
  <table class="org-receipt-lines">
    <thead><tr><th>Particulars</th><th>Amount</th></tr></thead>
    <tbody><?php foreach ($p['items'] as $it): ?><tr><td><?= h($it['name']) ?></td><td><?= $peso((int) $it['amount_cents']) ?></td></tr><?php endforeach; ?></tbody>
    <tfoot><tr><td>TOTAL</td><td><?= $peso((int) $p['total_cents']) ?></td></tr></tfoot>
  </table>
  <div class="org-receipt-pay">Paid by <?= h(Org::METHODS[$p['method']] ?? $p['method']) ?><?= $p['reference_no'] ? ' · Ref. ' . h($p['reference_no']) : '' ?><?= $p['note'] ? ' · ' . h($p['note']) : '' ?></div>
  <div class="org-receipt-sign"><div><span><?= h($p['received_name']) ?></span>Received by</div></div>
  <?php if ($o['receipt_footer'] !== ''): ?><div class="org-receipt-foot"><?= h($o['receipt_footer']) ?></div><?php endif; ?>
  <div class="org-receipt-foot small">This is an organization receipt, not an official receipt of the school.</div>
  <?php if ($p['status'] === 'VOIDED'): ?><div class="org-receipt-foot small">Voided <?= h(date('M j, Y g:i A', strtotime((string) $p['voided_at']))) ?> by <?= h((string) $p['voided_name']) ?>: <?= h((string) $p['void_reason']) ?></div><?php endif; ?>
</article>
<?php if ($manage && $p['status'] === 'POSTED'): ?>
<details class="form-section mt-3 d-print-none" style="max-width:560px"><summary class="fw-semibold text-danger">Void this receipt</summary>
  <form method="post" class="mt-2" data-confirm="Void receipt <?= h($p['receipt_no']) ?>? This cannot be undone."><?= csrf_field() ?>
    <label class="form-label small" for="vReason">Reason</label><input class="form-control form-control-sm mb-2" id="vReason" name="reason" required minlength="5" maxlength="255" placeholder="e.g. Wrong amount; issued again as the next receipt">
    <button class="btn btn-sm btn-danger">Void receipt</button>
    <p class="small text-muted mt-2 mb-0">The receipt stays in the list, marked VOIDED, and is kept in the Activity Log.</p></form></details>
<?php endif; ?>
<script src="assets/org.js?v=67" defer></script>
<?php layout_end();
