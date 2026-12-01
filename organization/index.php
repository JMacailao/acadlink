<?php
/**
 * Organizations — its own system and entry point (v67), sharing the SIS's sign-in, database, services and look.
 * index.php?r=<route>. Student organizations in a tree (e.g. USG with BSIT and BSHM societies under it), officers,
 * members per school year, organization fees, payments and printed receipts. Student Affairs sees every organization;
 * an adviser or officer uses the same pages for their own organization and the ones under it (see Org).
 */
declare(strict_types=1);

const APP_SYSTEM = 'ORG';
const LOCAL_ROUTES = ['alerts', 'dashboard', 'org', 'orgedit', 'collect', 'receipt', 'receipts', 'notifications', 'search', 'profile', 'password', 'navstate'];
require __DIR__ . '/../sis/app/bootstrap.php';
sis_boot();

// route => [page file, required permissions (any of); [] = any signed-in user]. Which organizations: Org::requireView / requireManage.
const ROUTES = [
    'alerts'    => ['alerts', []],
    'dashboard' => [__DIR__ . '/pages/dashboard.php', ['org.view']],
    'org'       => [__DIR__ . '/pages/org.php', ['org.view']],
    'orgedit'   => [__DIR__ . '/pages/orgedit.php', ['org.view']],
    'collect'   => [__DIR__ . '/pages/collect.php', ['org.view']],
    'receipt'   => [__DIR__ . '/pages/receipt.php', ['org.view']],
    'receipts'  => [__DIR__ . '/pages/receipts.php', ['org.view']],
    // Shared with the SIS: the same pages, shown with the Organizations menu
    'notifications' => ['notifications', ['admission', 'registration', 'payments.view', 'accounting']],
    'search'    => ['search', ['students', 'admission', 'registration', 'payments.view']],
    'profile'   => ['profile', []],
    'password'  => ['password', []],
    'navstate'  => ['navstate', []],
];
const MODULE_ROUTE_FILES = [];

$route = is_string($_GET['r'] ?? null) ? $_GET['r'] : 'dashboard';
if (!isset(ROUTES[$route])) {
    $q = $_GET; $q['r'] = $route;
    header('Location: ../sis/index.php?' . http_build_query($q), true, 307); exit;
}
[$page, $perms] = ROUTES[$route];
$isPost = $_SERVER['REQUEST_METHOD'] === 'POST';

require SIS_ROOT . '/app/front.php';
