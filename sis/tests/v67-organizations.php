<?php
/**
 * php sis/tests/v67-organizations.php — Organizations: the workspace and Student Affairs group, organizations under
 * organizations (USG → BSIT Society), officers and advisers who manage only their own branch (students too), members
 * by Student ID and by section, fees, partial payments, receipts with their own numbering, voids. Disposable database only.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/bootstrap.php';
$cfg = sis_config(); $name = 'sis_v67_org_test';
if ($name === $cfg['db_name']) exit("Unsafe database name.\n");
$dsn = !empty($cfg['db_socket']) ? 'mysql:unix_socket=' . $cfg['db_socket'] . ';charset=utf8mb4' : sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $cfg['db_host'], $cfg['db_port']);
$server = new PDO($dsn, $cfg['db_user'], $cfg['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS `$name`"); $server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$cfg['db_name'] = $name; Db::connect($cfg);
foreach ([dirname(SIS_ROOT) . '/api/install.sql', SIS_ROOT . '/database/schema.sql', SIS_ROOT . '/database/seed.sql', SIS_ROOT . '/database/seed_accounting.sql'] as $file) {
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
    foreach (array_filter(array_map('trim', explode(";\n", $sql))) as $stmt) Db::q($stmt);
}
$c = Auth::central(); $c->install(); AccountingWorkflow::install(); Org::install(Db::pdo()); Org::install(Db::pdo());
$pass = 0; $fail = 0;
function ok(bool $v, string $m): void { if (!$v) throw new RuntimeException($m); }
function test(string $label, callable $fn): void { global $pass, $fail; try { $fn(); $pass++; echo "PASS $label\n"; } catch (Throwable $e) { $fail++; echo "FAIL $label: " . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine() . "\n"; } }
function denied(callable $fn, string $text = ''): void { try { $fn(); } catch (AppError|Forbidden $e) { if ($text !== '' && stripos($e->getMessage(), $text) === false) throw new RuntimeException('Wrong error: ' . $e->getMessage()); return; } throw new RuntimeException('Expected a refusal' . ($text ? " ($text)" : '')); }
function account(string $user, string $group, ?int $actor = null, array $extra = []): int {
    $c = Auth::central(); $id = $c->save($actor, $extra + ['full_name' => ucwords(str_replace('.', ' ', $user)), 'username' => $user, 'group' => $group, 'status' => 'ACTIVE', 'temp_password' => 'Temporary12345'], $actor === null);
    $c->q('UPDATE central_accounts SET must_change_password=0 WHERE id=?', [$id]); $c->clearCache(); return $id;
}
function as_user(int $id): void { $c = Auth::central(); $c->clearCache(); Auth::actAs(null); $c->establish($id); Auth::actAs(null); Org::forget(); }
$idem = fn() => bin2hex(random_bytes(16));
$sys = function (int $id) use ($c) { $c->clearCache(); return ModuleAccess::systems($c->permissions($id)); };

$power = account('org.power', 'POWER_USER'); $osa = account('org.osa', 'ORG_ADMIN', $power); $teacherless = account('org.registrar', 'REGISTRAR', $power);
as_user($power);
$secIT = GS::saveSection(null, '2026-2027', '1st Year', 'BSIT 1A'); $secHM = GS::saveSection(null, '2026-2027', '1st Year', 'BSHM 1A');
GS::saveStudent(null, ['studentId' => 'ORG001', 'studentName' => 'Reyes, Ana', 'sectionId' => $secIT]);
GS::saveStudent(null, ['studentId' => 'ORG002', 'studentName' => 'Cruz, Ben', 'sectionId' => $secIT]);
GS::saveStudent(null, ['studentId' => 'ORG003', 'studentName' => 'Lim, Carl', 'sectionId' => $secHM]);
$ana = account('org001', 'STUDENT', $power, ['student_number' => 'ORG001']);
$carl = account('org003', 'STUDENT', $power, ['student_number' => 'ORG003']);
$sy = '2026-2027'; $GLOBALS['osa_id'] = $osa; $GLOBALS['secIT_id'] = $secIT; $GLOBALS['secHM_id'] = $secHM;

test('install is repeatable; Student Affairs group; workspace for Student Affairs and the Power User only', function () use ($sys, $osa, $power, $ana, $teacherless) {
    ok((int) Db::val("SELECT COUNT(*) FROM central_groups WHERE code='ORG_ADMIN'") === 1, 'group');
    ok($sys($osa) === ['ORG'], 'Student Affairs systems: ' . implode(',', $sys($osa)));
    ok(in_array('ORG', $sys($power), true), 'power user');
    ok(!in_array('ORG', $sys($ana), true) && !in_array('ORG', $sys($teacherless), true), 'students and other staff do not get it by default');
    ok(isset(ModuleAccess::catalog()['org.all']) && in_array('ORG', ModuleAccess::systemsFor('REGISTRAR'), true), 'module can be given in Users and Groups');
});

as_user($osa);
test('Student Affairs adds USG at the top and BSIT and BSHM societies under it; names and short names are unique', function () use ($sy) {
    $GLOBALS['usg'] = Org::save(null, ['name' => 'University Student Government', 'acronym' => 'usg', 'kind' => 'COUNCIL']);
    $GLOBALS['bsit'] = Org::save(null, ['name' => 'BSIT Society', 'acronym' => 'BSIT', 'kind' => 'ACADEMIC', 'parent_id' => $GLOBALS['usg']]);
    $GLOBALS['bshm'] = Org::save(null, ['name' => 'BSHM Society', 'acronym' => 'BSHM', 'kind' => 'ACADEMIC', 'parent_id' => $GLOBALS['usg']]);
    ok(Org::all()[$GLOBALS['usg']]['acronym'] === 'USG', 'short name upper-cased');
    denied(fn() => Org::save(null, ['name' => 'BSIT Society', 'acronym' => 'X1']), 'already has the name');
    denied(fn() => Org::save(null, ['name' => 'Other', 'acronym' => 'BSIT']), 'already uses the short name');
    denied(fn() => Org::save(null, ['name' => 'Bad', 'acronym' => 'a b']), 'short name');
    $tree = array_map(fn($o) => $o['acronym'] . ':' . $o['depth'], Org::tree());
    ok($tree === ['USG:0', 'BSHM:1', 'BSIT:1'], 'tree ' . implode(',', $tree));
    denied(fn() => Org::save($GLOBALS['usg'], ['name' => 'University Student Government', 'acronym' => 'USG', 'parent_id' => $GLOBALS['bsit']]), 'under itself');
});

test('officers: a USG officer manages USG and everything under it; a BSIT officer only BSIT; students too', function () use ($sys, $ana, $carl) {
    as_user($GLOBALS['osa_id']);
    Org::addOfficer($GLOBALS['bsit'], ['who' => 'ORG001', 'position' => 'President', 'can_manage' => 1]); // a student, found by Student ID
    Org::addOfficer($GLOBALS['usg'], ['who' => 'org003', 'position' => 'Treasurer', 'can_manage' => 1]);
    denied(fn() => Org::addOfficer($GLOBALS['bsit'], ['who' => 'ORG001', 'position' => 'Secretary']), 'already an officer');
    denied(fn() => Org::addOfficer($GLOBALS['bsit'], ['who' => 'nobody.here', 'position' => 'Secretary']), 'No AcadLink account');
    ok($sys($ana) === ['PORTAL', 'LMS', 'ORG'] || (in_array('ORG', $sys($ana), true) && in_array('PORTAL', $sys($ana), true)), 'student officer opens Organizations and keeps the Portal: ' . implode(',', $sys($ana)));
    as_user($ana);
    ok(Auth::can('org.view') && !Auth::can('org.all') && !Auth::can('org.admin'), 'officer permissions');
    ok(Org::managedIds() === [$GLOBALS['bsit']], 'BSIT president manages only BSIT: ' . json_encode(Org::managedIds()));
    denied(fn() => Org::requireView($GLOBALS['bshm']), 'own organization');
    denied(fn() => Org::requireView($GLOBALS['usg']), 'own organization');
    denied(fn() => Org::save(null, ['name' => 'Top Club', 'acronym' => 'TOP']), 'Student Affairs');
    $GLOBALS['webdev'] = Org::save(null, ['name' => 'BSIT Web Developers Guild', 'acronym' => 'BSIT-WEB', 'parent_id' => $GLOBALS['bsit']]);
    Org::forget(); ok(in_array($GLOBALS['webdev'], Org::managedIds(), true), 'manages the sub-organization it made');
    denied(fn() => Org::save($GLOBALS['bsit'], ['name' => 'BSIT Society', 'acronym' => 'BSIT', 'parent_id' => $GLOBALS['bshm']]), 'under your own');
    denied(fn() => Org::save($GLOBALS['bsit'], ['name' => 'BSIT Society', 'acronym' => 'BSIT', 'parent_id' => $GLOBALS['usg'], 'status' => 'INACTIVE']), 'inactive');
    as_user($carl);
    $ids = Org::managedIds(); sort($ids);
    $want = [$GLOBALS['usg'], $GLOBALS['bsit'], $GLOBALS['bshm'], $GLOBALS['webdev']]; sort($want);
    ok($ids === $want, 'USG treasurer manages the whole USG branch: ' . json_encode($ids));
    denied(fn() => Org::removeOfficer((int) Db::val('SELECT id FROM org_officers WHERE account_id = ?', [$carl])), 'cannot remove yourself');
});

test('members: by Student ID (unknown IDs reported) and by section; once per school year', function () use ($sy, $ana) {
    as_user($ana);
    [$added, $already, $missing] = Org::addMembers($GLOBALS['bsit'], $sy, ['ORG001', 'ORG002', 'NOPE99', 'ORG001']);
    ok($added === 2 && $already === 0 && $missing === ['NOPE99'], "added $added already $already missing " . json_encode($missing));
    [$added, $already] = Org::addSection($GLOBALS['bsit'], $GLOBALS['secIT_id']);
    ok($added === 0 && $already === 2, 'section again: nothing new');
    denied(fn() => Org::addSection($GLOBALS['bshm'], $GLOBALS['secHM_id']), 'own organization');
    as_user($GLOBALS['osa_id']);
    [$added] = Org::addSection($GLOBALS['bshm'], $GLOBALS['secHM_id']); ok($added === 1, 'BSHM section');
    ok(count(Org::members($GLOBALS['bsit'], $sy)) === 2 && count(Org::members($GLOBALS['bsit'], '2027-2028')) === 0, 'per school year');
});

test('fees and payments: partial payment, no overpaying, receipt numbers per organization, double submit is one payment', function () use ($sy, $ana, $idem) {
    as_user($ana);
    $GLOBALS['feeA'] = Org::saveFee($GLOBALS['bsit'], null, ['name' => 'Membership Fee', 'amount' => '150', 'school_year' => $sy]);
    $GLOBALS['feeB'] = Org::saveFee($GLOBALS['bsit'], null, ['name' => 'Intramurals Fee', 'amount' => '100.50', 'school_year' => $sy]);
    denied(fn() => Org::saveFee($GLOBALS['bsit'], null, ['name' => 'Membership Fee', 'amount' => '10', 'school_year' => $sy]), 'already has a fee');
    denied(fn() => Org::saveFee($GLOBALS['bsit'], null, ['name' => 'Zero', 'amount' => '0', 'school_year' => $sy]), 'greater than zero');
    denied(fn() => Org::collect($GLOBALS['bsit'], $sy, 'ORG002', [$GLOBALS['feeA'] => '151'], 'CASH', '', '', bin2hex(random_bytes(16))), 'only ₱150.00 is left');
    denied(fn() => Org::collect($GLOBALS['bsit'], $sy, 'ORG002', [$GLOBALS['feeA'] => '50'], 'GCASH', '', '', bin2hex(random_bytes(16))), 'reference number');
    denied(fn() => Org::collect($GLOBALS['bsit'], $sy, 'ORG003', [$GLOBALS['feeA'] => '50'], 'CASH', '', '', bin2hex(random_bytes(16))), 'not a member');
    $k = $idem();
    $p1 = Org::collect($GLOBALS['bsit'], $sy, 'ORG002', [$GLOBALS['feeA'] => '100', $GLOBALS['feeB'] => ''], 'CASH', '', 'first part', $k);
    ok(Org::collect($GLOBALS['bsit'], $sy, 'ORG002', [$GLOBALS['feeA'] => '100'], 'CASH', '', '', $k) === $p1, 'double submit returns the same payment');
    $p2 = Org::collect($GLOBALS['bsit'], $sy, 'ORG002', [$GLOBALS['feeA'] => '50', $GLOBALS['feeB'] => '100.50'], 'GCASH', 'GC-123', '', $idem());
    $r1 = Org::payment($p1); $r2 = Org::payment($p2);
    ok($r1['receipt_no'] === 'BSIT-000001' && $r2['receipt_no'] === 'BSIT-000002', 'numbers ' . $r1['receipt_no'] . ' ' . $r2['receipt_no']);
    ok((int) $r2['total_cents'] === 15050 && count($r2['items']) === 2 && $r1['received_name'] !== '', 'receipt lines and who received');
    ok(array_sum(array_column(Org::dues($GLOBALS['bsit'], $sy, 'ORG002'), 'left_cents')) === 0, 'Ben fully paid');
    denied(fn() => Org::saveFee($GLOBALS['bsit'], $GLOBALS['feeA'], ['name' => 'Membership Fee', 'amount' => '120', 'is_active' => 1]), 'cannot be lower');
    $s = Org::summary([$GLOBALS['bsit']], $sy)[$GLOBALS['bsit']];
    ok($s['members'] === 2 && $s['collected'] === 25050 && $s['unpaid'] === 25050, json_encode($s));
    as_user($GLOBALS['osa_id']);
    $h = Org::collect($GLOBALS['bshm'], $sy, 'ORG003', [Org::saveFee($GLOBALS['bshm'], null, ['name' => 'Membership Fee', 'amount' => '75', 'school_year' => $sy]) => '75'], 'CASH', '', '', $idem());
    ok(Org::payment($h)['receipt_no'] === 'BSHM-000001', 'BSHM has its own numbering');
    as_user($ana);
    ok(Org::payment($p1) !== null && count(Org::payments()) === 2, 'BSIT officer sees only BSIT receipts');
    denied(fn() => Org::payment($h), 'own organization');
});

test('void: reason required, only once, no longer counted; members with receipts cannot be removed', function () use ($sy, $ana) {
    as_user($ana);
    $pid = (int) Db::val("SELECT id FROM org_payments WHERE receipt_no = 'BSIT-000002'");
    denied(fn() => Org::removeMember((int) Db::val("SELECT id FROM org_members WHERE org_id = ? AND student_number = 'ORG002'", [$GLOBALS['bsit']])), 'Void those receipts first');
    denied(fn() => Org::void($pid, 'no'), 'reason');
    Org::void($pid, 'Wrong amount entered');
    denied(fn() => Org::void($pid, 'Wrong amount entered'), 'already voided');
    ok(Org::payment($pid)['status'] === 'VOIDED' && Org::summary([$GLOBALS['bsit']], $sy)[$GLOBALS['bsit']]['collected'] === 10000, 'voided not counted');
    ok((int) Db::val("SELECT COUNT(*) FROM sis_audit_logs WHERE action IN ('org_payment','org_payment_voided','org_added','org_officer_added')") >= 6, 'in the Activity Log');
    ok(count(Org::ofStudent('ORG001')) === 1 && Org::ofStudent('ORG001')[0]['positions'] === 'President', 'student sees membership and position');
});

test('removing the officer or marking the organization inactive takes the workspace away', function () use ($sys, $ana, $carl) {
    as_user($GLOBALS['osa_id']);
    Org::removeOfficer((int) Db::val('SELECT id FROM org_officers WHERE account_id = ? AND removed_at IS NULL', [$carl]));
    ok(!in_array('ORG', $sys($carl), true), 'removed officer loses the workspace');
    Org::save($GLOBALS['bsit'], ['name' => 'BSIT Society', 'acronym' => 'BSIT', 'parent_id' => $GLOBALS['usg'], 'status' => 'INACTIVE']);
    ok(!in_array('ORG', $sys($ana), true), 'officer of an inactive organization loses the workspace');
    denied(fn() => Org::collect($GLOBALS['bsit'], '2026-2027', 'ORG001', [$GLOBALS['feeA'] => '10'], 'CASH', '', '', bin2hex(random_bytes(16))), 'inactive');
    as_user($ana); ok(!Auth::can('org.view') && Org::managedIds() === [], 'no access left');
});

echo "\n$pass passed, $fail failed\n";
$server->exec("DROP DATABASE IF EXISTS `$name`");
exit($fail ? 1 : 0);
