<?php
/** v67: receipts of every organization this person sees: find, re-print or void. */
declare(strict_types=1);
$f = ['q' => trim((string) ($_GET['q'] ?? '')), 'org' => (int) ($_GET['org'] ?? 0), 'from' => (string) ($_GET['from'] ?? ''), 'to' => (string) ($_GET['to'] ?? '')];
foreach (['from', 'to'] as $k) if ($f[$k] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f[$k])) $f[$k] = '';
$rows = Org::payments($f, 500);
$tree = Org::tree();
$peso = fn(int $c) => '₱' . Money::fmt($c);
$posted = array_filter($rows, fn($p) => $p['status'] === 'POSTED');
layout_start('Receipts');
page_title('Receipts', '', 'Receipts of ' . (Org::seesAll() ? 'every organization' : 'your organizations') . '. Total shown: ' . $peso(array_sum(array_map(fn($p) => (int) $p['total_cents'], $posted))) . ' (voided receipts not counted).');
?>
<form method="get" class="d-flex flex-wrap gap-2 mb-2"><input type="hidden" name="r" value="receipts">
  <input class="form-control form-control-sm" style="max-width:240px" name="q" value="<?= h($f['q']) ?>" placeholder="Receipt no., name or Student ID" aria-label="Find a receipt">
  <select class="form-select form-select-sm" style="max-width:260px" name="org" aria-label="Organization"><option value="0">All organizations</option><?php foreach ($tree as $o): ?><option value="<?= (int) $o['id'] ?>"<?= $f['org'] === (int) $o['id'] ? ' selected' : '' ?>><?= str_repeat('— ', (int) $o['depth']) . h($o['acronym']) ?></option><?php endforeach; ?></select>
  <input class="form-control form-control-sm" style="max-width:160px" type="date" name="from" value="<?= h($f['from']) ?>" aria-label="From">
  <input class="form-control form-control-sm" style="max-width:160px" type="date" name="to" value="<?= h($f['to']) ?>" aria-label="To">
  <button class="btn btn-sm btn-outline-secondary">Show</button></form>
<div class="form-section p-0"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
  <thead><tr><th>Receipt</th><th class="d-none d-md-table-cell">Organization</th><th>Date</th><th>Received from</th><th class="text-end">Amount</th><th></th></tr></thead><tbody>
  <?php foreach ($rows as $p): ?>
  <tr class="<?= $p['status'] === 'VOIDED' ? 'text-muted' : '' ?>"><td class="font-monospace"><?= h($p['receipt_no']) ?><?= $p['status'] === 'VOIDED' ? ' <span class="badge text-bg-danger">Voided</span>' : '' ?></td>
    <td class="d-none d-md-table-cell"><?= h($p['acronym']) ?></td><td class="small"><?= h(date('M j, Y g:i A', strtotime((string) $p['received_at']))) ?></td>
    <td><?= h($p['student_name']) ?> <span class="small text-muted"><?= h($p['student_number']) ?></span></td><td class="text-end"><?= $peso((int) $p['total_cents']) ?></td>
    <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= url('receipt', ['id' => $p['id']]) ?>">View</a></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="6" class="text-center text-muted py-4">No receipts found.</td></tr><?php endif; ?>
  </tbody></table></div></div>
<?php if (count($rows) >= 500): ?><p class="small text-muted mt-1">Showing the latest 500. Narrow the search to see older receipts.</p><?php endif; ?>
<?php layout_end();
