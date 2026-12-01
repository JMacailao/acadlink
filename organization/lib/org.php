<?php
declare(strict_types=1);

/**
 * v67 Organizations: student organizations in a tree (e.g. USG at the top, BSIT Society and BSHM Society under it),
 * their officers, members per school year, organization fees, payments and printed receipts.
 *
 * Who may do what:
 *  - Student Affairs (central permission org.manage.all, group ORG_ADMIN, and the Power User) manage every organization
 *    and create the top-level ones. org.view.all only looks.
 *  - An organization's adviser, and each officer ticked "Can manage", use the same pages as Student Affairs, but only
 *    for that organization and the organizations under it. They can add organizations under theirs.
 * Amounts are whole centavos (BIGINT). Fees and balances always come from the database, never from the browser.
 */
final class Org
{
    public const KINDS = ['COUNCIL' => 'Student council / government', 'ACADEMIC' => 'Academic / departmental', 'CULTURAL' => 'Arts and culture',
        'SPORTS' => 'Sports', 'RELIGIOUS' => 'Religious', 'SERVICE' => 'Service / volunteer', 'OTHER' => 'Other'];
    public const METHODS = ['CASH' => 'Cash', 'GCASH' => 'GCash', 'MAYA' => 'Maya', 'BANK' => 'Bank transfer'];
    public const MAX_DEPTH = 4; // e.g. USG → College council → Program society → Year-level chapter

    // ------------------------------------------------------------------ install

    public static function install(PDO $db): void
    {
        $db->exec("CREATE TABLE IF NOT EXISTS org_orgs (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, parent_id INT UNSIGNED NULL,
            name VARCHAR(120) NOT NULL, acronym VARCHAR(20) NOT NULL, kind VARCHAR(20) NOT NULL DEFAULT 'OTHER',
            description VARCHAR(500) NOT NULL DEFAULT '', adviser_account_id BIGINT UNSIGNED NULL,
            status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE', receipt_footer VARCHAR(200) NOT NULL DEFAULT '',
            created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY u_org_name (name), UNIQUE KEY u_org_acronym (acronym), KEY k_org_parent (parent_id),
            CONSTRAINT fk_org_parent FOREIGN KEY (parent_id) REFERENCES org_orgs (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS org_officers (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, org_id INT UNSIGNED NOT NULL, account_id BIGINT UNSIGNED NOT NULL,
            display_name VARCHAR(200) NOT NULL DEFAULT '', position VARCHAR(60) NOT NULL, school_year VARCHAR(9) NOT NULL,
            can_manage TINYINT(1) NOT NULL DEFAULT 1, added_by INT UNSIGNED NULL, added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            removed_at DATETIME NULL, removed_by INT UNSIGNED NULL,
            active_flag TINYINT GENERATED ALWAYS AS (IF(removed_at IS NULL, 1, NULL)) STORED,
            UNIQUE KEY u_org_officer_active (org_id, account_id, active_flag), KEY k_org_officer_account (account_id),
            CONSTRAINT fk_org_officer_org FOREIGN KEY (org_id) REFERENCES org_orgs (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS org_members (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, org_id INT UNSIGNED NOT NULL, student_number VARCHAR(30) NOT NULL,
            student_name VARCHAR(150) NOT NULL DEFAULT '', section_name VARCHAR(60) NOT NULL DEFAULT '', school_year VARCHAR(9) NOT NULL,
            added_by INT UNSIGNED NULL, added_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, removed_at DATETIME NULL, removed_by INT UNSIGNED NULL,
            active_flag TINYINT GENERATED ALWAYS AS (IF(removed_at IS NULL, 1, NULL)) STORED,
            UNIQUE KEY u_org_member_active (org_id, school_year, student_number, active_flag), KEY k_org_member_student (student_number),
            CONSTRAINT fk_org_member_org FOREIGN KEY (org_id) REFERENCES org_orgs (id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS org_fees (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, org_id INT UNSIGNED NOT NULL, school_year VARCHAR(9) NOT NULL,
            name VARCHAR(100) NOT NULL, amount_cents BIGINT NOT NULL, due_on DATE NULL, is_active TINYINT(1) NOT NULL DEFAULT 1,
            created_by INT UNSIGNED NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY u_org_fee_name (org_id, school_year, name),
            CONSTRAINT fk_org_fee_org FOREIGN KEY (org_id) REFERENCES org_orgs (id), CONSTRAINT ck_org_fee_amount CHECK (amount_cents > 0)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS org_payments (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, org_id INT UNSIGNED NOT NULL, receipt_no VARCHAR(30) NOT NULL, idempotency_key CHAR(32) NOT NULL,
            student_number VARCHAR(30) NOT NULL, student_name VARCHAR(150) NOT NULL DEFAULT '', school_year VARCHAR(9) NOT NULL,
            total_cents BIGINT NOT NULL, method VARCHAR(10) NOT NULL DEFAULT 'CASH', reference_no VARCHAR(60) NULL, note VARCHAR(255) NULL,
            received_by INT UNSIGNED NULL, received_name VARCHAR(200) NOT NULL DEFAULT '', received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            status ENUM('POSTED','VOIDED') NOT NULL DEFAULT 'POSTED', voided_at DATETIME NULL, voided_by INT UNSIGNED NULL, voided_name VARCHAR(200) NULL, void_reason VARCHAR(255) NULL,
            UNIQUE KEY u_org_receipt (receipt_no), UNIQUE KEY u_org_pay_idem (idempotency_key), KEY k_org_pay_org (org_id, received_at), KEY k_org_pay_student (student_number),
            CONSTRAINT fk_org_pay_org FOREIGN KEY (org_id) REFERENCES org_orgs (id), CONSTRAINT ck_org_pay_total CHECK (total_cents > 0)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $db->exec("CREATE TABLE IF NOT EXISTS org_payment_items (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, payment_id INT UNSIGNED NOT NULL, fee_id INT UNSIGNED NOT NULL,
            name VARCHAR(100) NOT NULL, amount_cents BIGINT NOT NULL,
            KEY k_org_item_pay (payment_id), KEY k_org_item_fee (fee_id),
            CONSTRAINT fk_org_item_pay FOREIGN KEY (payment_id) REFERENCES org_payments (id), CONSTRAINT fk_org_item_fee FOREIGN KEY (fee_id) REFERENCES org_fees (id),
            CONSTRAINT ck_org_item_amount CHECK (amount_cents > 0)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    // ------------------------------------------------------------------ who may do what

    private static array $memo = [];
    public static function forget(): void { self::$memo = []; }

    /** Student Affairs: manages every organization and creates the top-level ones. */
    public static function isAdmin(): bool { return Auth::can('org.admin'); }
    /** Sees every organization (Student Affairs, or view-only access). */
    public static function seesAll(): bool { return Auth::can('org.all'); }

    /** Every organization: id => row (small table; read once per request). */
    public static function all(): array
    {
        return self::$memo['all'] ??= array_column(Db::all('SELECT o.*, p.name AS parent_name FROM org_orgs o LEFT JOIN org_orgs p ON p.id = o.parent_id ORDER BY o.name'), null, 'id');
    }

    /** The organization and every organization under it, at any depth. */
    public static function withChildren(array $ids): array
    {
        $kids = [];
        foreach (self::all() as $o) if ($o['parent_id'] !== null) $kids[(int) $o['parent_id']][] = (int) $o['id'];
        $out = []; $todo = array_map('intval', $ids);
        while ($todo) { $id = array_pop($todo); if (isset($out[$id])) continue; $out[$id] = true; foreach ($kids[$id] ?? [] as $k) $todo[] = $k; }
        return array_keys($out);
    }

    /** Organizations an account runs directly: as adviser, or as an officer ticked "Can manage". */
    public static function ledBy(int $accountId): array
    {
        if ($accountId <= 0) return [];
        try {
            return array_map('intval', Db::col('SELECT id FROM org_orgs WHERE adviser_account_id = ? AND status = \'ACTIVE\'
                UNION SELECT f.org_id FROM org_officers f JOIN org_orgs o ON o.id = f.org_id AND o.status = \'ACTIVE\' WHERE f.account_id = ? AND f.removed_at IS NULL AND f.can_manage = 1', [$accountId, $accountId]));
        } catch (PDOException $e) { if ($e->getCode() === '42S02') return []; throw $e; } // before the upgrade made the tables
    }

    /** Ids this person may manage: all for Student Affairs; otherwise the ones they lead and everything under them. */
    public static function managedIds(): array
    {
        if (self::isAdmin()) return array_keys(self::all());
        return self::$memo['managed'][(int) Auth::centralId()] ??= self::withChildren(self::ledBy((int) Auth::centralId()));
    }

    public static function visibleIds(): array { return self::seesAll() ? array_keys(self::all()) : self::managedIds(); }
    public static function canManage(int $orgId): bool { return in_array($orgId, self::managedIds(), true); }
    public static function canView(int $orgId): bool { return in_array($orgId, self::visibleIds(), true); }

    public static function requireManage(int $orgId): array
    {
        Auth::require('org.view');
        $o = self::all()[$orgId] ?? null;
        if (!$o) throw new AppError('Organization not found.');
        if (!self::canManage($orgId)) throw new Forbidden('You can only manage your own organization and the organizations under it.');
        return $o;
    }

    public static function requireView(int $orgId): array
    {
        Auth::require('org.view');
        $o = self::all()[$orgId] ?? null;
        if (!$o || !self::canView($orgId)) throw new Forbidden('You can only open your own organization and the organizations under it.');
        return $o;
    }

    // ------------------------------------------------------------------ organizations

    /** The visible organizations as a tree: [row + depth], parents before their children, A-Z within a level. */
    public static function tree(?array $only = null): array
    {
        $ids = array_flip($only ?? self::visibleIds()); $all = self::all();
        $kids = []; $roots = [];
        foreach ($all as $id => $o) {
            if (!isset($ids[$id])) continue;
            $p = $o['parent_id'] === null ? null : (int) $o['parent_id'];
            if ($p !== null && isset($ids[$p])) $kids[$p][] = $id; else $roots[] = $id; // a sub-organization officer sees theirs as a top
        }
        $out = [];
        $walk = function (array $list, int $depth) use (&$walk, &$out, $all, $kids) {
            foreach ($list as $id) { $out[] = $all[$id] + ['depth' => $depth]; $walk($kids[$id] ?? [], $depth + 1); }
        };
        $walk($roots, 0);
        return $out;
    }

    /** Names from the top down to this organization, e.g. ['USG', 'BSIT Society']. */
    public static function path(int $orgId): array
    {
        $all = self::all(); $out = []; $seen = [];
        while ($orgId && isset($all[$orgId]) && !isset($seen[$orgId])) { $seen[$orgId] = true; array_unshift($out, $all[$orgId]); $orgId = (int) $all[$orgId]['parent_id']; }
        return $out;
    }

    private static function depth(int $orgId): int { return count(self::path($orgId)); }

    /** The deepest level below this organization (0: no sub-organizations). */
    private static function height(int $orgId): int
    {
        $h = 0;
        foreach (self::all() as $o) if ((int) $o['parent_id'] === $orgId) $h = max($h, 1 + self::height((int) $o['id']));
        return $h;
    }

    /** Adds or edits an organization. Returns its id. */
    public static function save(?int $id, array $in): int
    {
        Auth::require('org.view');
        $name = trim(preg_replace('/\s+/', ' ', (string) ($in['name'] ?? '')));
        if ($name === '' || mb_strlen($name) > 120) throw new AppError('Enter the organization\'s name (up to 120 characters).');
        $acr = strtoupper(trim((string) ($in['acronym'] ?? '')));
        if (!preg_match('/^[A-Z0-9][A-Z0-9-]{0,19}$/', $acr)) throw new AppError('Enter a short name of letters and numbers, up to 20 (e.g. USG, BSIT-SOC). It starts each receipt number.');
        $kind = (string) ($in['kind'] ?? 'OTHER'); if (!isset(self::KINDS[$kind])) $kind = 'OTHER';
        $status = ($in['status'] ?? 'ACTIVE') === 'INACTIVE' ? 'INACTIVE' : 'ACTIVE';
        $desc = mb_substr(trim((string) ($in['description'] ?? '')), 0, 500);
        $footer = mb_substr(trim((string) ($in['receipt_footer'] ?? '')), 0, 200);
        $parent = (int) ($in['parent_id'] ?? 0) ?: null;
        $adviser = self::accountFor(trim((string) ($in['adviser'] ?? '')), true);

        $before = $id ? (self::all()[$id] ?? null) : null;
        if ($id && !$before) throw new AppError('Organization not found.');
        if ($id) self::requireManage($id);
        $oldParent = $before && $before['parent_id'] !== null ? (int) $before['parent_id'] : null;
        if (!$id || $parent !== $oldParent) {
            if ($parent === null) { if (!self::isAdmin()) throw new Forbidden('Only Student Affairs can add or move an organization to the top level. Choose the organization it belongs under.'); }
            else {
                if (!isset(self::all()[$parent])) throw new AppError('Choose the organization it belongs under.');
                if (!self::canManage($parent)) throw new Forbidden('You can only add or move organizations under your own organization.');
                if ($id && in_array($parent, self::withChildren([$id]), true)) throw new AppError('An organization cannot be placed under itself or under one of its own sub-organizations.');
                if (self::depth($parent) + 1 + ($id ? self::height($id) : 0) > self::MAX_DEPTH) throw new AppError('Organizations can be at most ' . self::MAX_DEPTH . ' levels deep.');
            }
            // An officer may not lift their own organization out from under them (they would lose it)
            if ($id && !self::isAdmin() && !in_array($id, self::withChildren(self::ledBy((int) Auth::centralId())), true)) throw new Forbidden('You cannot move this organization.');
        }
        if ($id && !self::isAdmin() && $status === 'INACTIVE' && in_array($id, self::ledBy((int) Auth::centralId()), true))
            throw new Forbidden('Only Student Affairs or the officers of the organization above can mark your own organization inactive.');

        $row = ['parent_id' => $parent, 'name' => $name, 'acronym' => $acr, 'kind' => $kind, 'description' => $desc, 'status' => $status,
            'receipt_footer' => $footer, 'adviser_account_id' => $adviser['id'] ?? null];
        $saved = Db::tx(function () use ($id, $row) {
            if (Db::val('SELECT id FROM org_orgs WHERE name = ? AND id <> ?', [$row['name'], (int) $id])) throw new AppError('Another organization already has the name "' . $row['name'] . '".');
            if (Db::val('SELECT id FROM org_orgs WHERE acronym = ? AND id <> ?', [$row['acronym'], (int) $id])) throw new AppError('Another organization already uses the short name ' . $row['acronym'] . '. Receipt numbers start with it, so it must be unique.');
            if ($id) { Db::update('org_orgs', $row, $id); Audit::log('org_saved', 'org', $id, $row); return $id; }
            $new = Db::insert('org_orgs', $row + ['created_by' => Auth::id()]);
            Audit::log('org_added', 'org', $new, $row);
            return $new;
        });
        self::forget();
        return $saved;
    }

    // ------------------------------------------------------------------ accounts (advisers and officers)

    /**
     * The AcadLink account with this username or Student ID: ['id', 'name', 'username'], null when $q is empty and
     * $optional. Students sign in with their Student ID, so both find the same student account.
     */
    public static function accountFor(string $q, bool $optional = false): ?array
    {
        if ($q === '') { if ($optional) return null; throw new AppError('Enter the person\'s username or Student ID.'); }
        $r = Db::one("SELECT a.id, a.display_name, a.status, i.identifier AS username FROM central_accounts a LEFT JOIN central_login_identifiers i ON i.account_id = a.id AND i.is_primary = 1
            WHERE i.identifier = ? OR a.id IN (SELECT account_id FROM central_person_links WHERE student_number = ? AND verified_at IS NOT NULL) ORDER BY i.identifier = ? DESC LIMIT 1", [$q, $q, $q]);
        if (!$r) throw new AppError('No AcadLink account has the username or Student ID "' . $q . '". The person needs an account first (Users and Groups).');
        if ($r['status'] !== 'ACTIVE') throw new AppError($r['display_name'] . '\'s account is not active.');
        return ['id' => (int) $r['id'], 'name' => (string) $r['display_name'], 'username' => (string) $r['username']];
    }

    public static function accountName(?int $accountId): string
    {
        if (!$accountId) return '';
        return (string) Db::val('SELECT display_name FROM central_accounts WHERE id = ?', [$accountId]);
    }

    public static function accountUsername(?int $accountId): string
    {
        if (!$accountId) return '';
        return (string) Db::val('SELECT identifier FROM central_login_identifiers WHERE account_id = ? AND is_primary = 1', [$accountId]);
    }

    // ------------------------------------------------------------------ officers

    public static function officers(int $orgId, bool $current = true): array
    {
        self::requireView($orgId);
        return Db::all('SELECT f.*, i.identifier AS username FROM org_officers f LEFT JOIN central_login_identifiers i ON i.account_id = f.account_id AND i.is_primary = 1
            WHERE f.org_id = ?' . ($current ? ' AND f.removed_at IS NULL' : '') . ' ORDER BY f.removed_at IS NOT NULL, f.can_manage DESC, f.id', [$orgId]);
    }

    public static function addOfficer(int $orgId, array $in): int
    {
        self::requireManage($orgId);
        $acct = self::accountFor(trim((string) ($in['who'] ?? '')));
        $pos = trim(preg_replace('/\s+/', ' ', (string) ($in['position'] ?? '')));
        if ($pos === '' || mb_strlen($pos) > 60) throw new AppError('Enter the position, e.g. President, Treasurer, Secretary.');
        $sy = self::year((string) ($in['school_year'] ?? ''));
        $manage = !empty($in['can_manage']) ? 1 : 0;
        $id = Db::tx(function () use ($orgId, $acct, $pos, $sy, $manage) {
            if (Db::val('SELECT id FROM org_officers WHERE org_id = ? AND account_id = ? AND removed_at IS NULL', [$orgId, $acct['id']]))
                throw new AppError($acct['name'] . ' is already an officer of this organization. Remove the old entry first to change the position.');
            $id = Db::insert('org_officers', ['org_id' => $orgId, 'account_id' => $acct['id'], 'display_name' => $acct['name'], 'position' => $pos, 'school_year' => $sy, 'can_manage' => $manage, 'added_by' => Auth::id()]);
            Audit::log('org_officer_added', 'org', $orgId, ['officer' => $id, 'account' => $acct['id'], 'name' => $acct['name'], 'position' => $pos, 'can_manage' => $manage]);
            return $id;
        });
        self::forget();
        return $id;
    }

    public static function removeOfficer(int $officerId): void
    {
        $f = Db::one('SELECT * FROM org_officers WHERE id = ? AND removed_at IS NULL', [$officerId]);
        if (!$f) throw new AppError('Officer not found.');
        self::requireManage((int) $f['org_id']);
        if (!self::isAdmin() && (int) $f['account_id'] === (int) Auth::centralId() && in_array((int) $f['org_id'], self::ledBy((int) Auth::centralId()), true)
            && !in_array((int) $f['org_id'], self::withChildren(array_diff(self::ledBy((int) Auth::centralId()), [(int) $f['org_id']])), true))
            throw new AppError('You cannot remove yourself: you would lose access. Ask another officer, the adviser or Student Affairs.');
        Db::tx(function () use ($f) {
            Db::q('UPDATE org_officers SET removed_at = NOW(), removed_by = ? WHERE id = ?', [Auth::id(), (int) $f['id']]);
            Audit::log('org_officer_removed', 'org', (int) $f['org_id'], ['officer' => (int) $f['id'], 'name' => $f['display_name'], 'position' => $f['position']]);
        });
        self::forget();
    }

    // ------------------------------------------------------------------ members

    /** A school year like 2026-2027 (default: the current one). */
    public static function year(string $sy): string
    {
        $sy = trim($sy);
        if ($sy === '') return function_exists('selected_sy') ? selected_sy() : (GS::schoolYears()[0] ?? date('Y') . '-' . (date('Y') + 1));
        if (!preg_match('/^(\d{4})-(\d{4})$/', $sy, $m) || (int) $m[2] !== (int) $m[1] + 1) throw new AppError('Choose a school year like 2026-2027.');
        return $sy;
    }

    public static function members(int $orgId, string $sy, string $q = ''): array
    {
        self::requireView($orgId);
        $args = [$orgId, $sy]; $where = '';
        if (trim($q) !== '') { $where = ' AND (m.student_name LIKE ? OR m.student_number LIKE ? OR m.section_name LIKE ?)'; $like = '%' . trim($q) . '%'; array_push($args, $like, $like, $like); }
        return Db::all("SELECT m.*,
                (SELECT COALESCE(SUM(f.amount_cents), 0) FROM org_fees f WHERE f.org_id = m.org_id AND f.school_year = m.school_year AND f.is_active = 1) AS due_cents,
                (SELECT COALESCE(SUM(i.amount_cents), 0) FROM org_payment_items i JOIN org_payments p ON p.id = i.payment_id AND p.status = 'POSTED'
                   WHERE p.org_id = m.org_id AND p.school_year = m.school_year AND p.student_number = m.student_number) AS paid_cents
            FROM org_members m WHERE m.org_id = ? AND m.school_year = ? AND m.removed_at IS NULL$where ORDER BY m.student_name", $args);
    }

    public static function member(int $orgId, string $sy, string $studentNumber): ?array
    {
        return Db::one('SELECT * FROM org_members WHERE org_id = ? AND school_year = ? AND student_number = ? AND removed_at IS NULL', [$orgId, $sy, $studentNumber]);
    }

    /** Adds students by Student ID (one per line, or separated by commas or spaces). Returns [added, already, notFound[]]. */
    public static function addMembers(int $orgId, string $sy, array $numbers): array
    {
        self::requireManage($orgId);
        $sy = self::year($sy);
        $numbers = array_values(array_unique(array_filter(array_map('trim', $numbers), fn($n) => $n !== '')));
        if (!$numbers) throw new AppError('Enter at least one Student ID.');
        if (count($numbers) > 2000) throw new AppError('Add at most 2,000 students at a time.');
        $found = []; $missing = [];
        foreach ($numbers as $n) { $s = GS::studentByNumber($n); if ($s) $found[] = $s; else $missing[] = $n; }
        [$added, $already] = self::insertMembers($orgId, $sy, $found);
        return [$added, $already, $missing];
    }

    /** Adds every student of a section (the section's own school year is used). Returns [added, already]. */
    public static function addSection(int $orgId, string $sectionId): array
    {
        self::requireManage($orgId);
        $sec = GS::get('sections', $sectionId);
        if (!$sec) throw new AppError('Choose a section.');
        $students = array_map(fn($r) => ['id' => $r['id']] + (json_decode((string) $r['data'], true) ?: []),
            Db::all("SELECT id, data FROM docs WHERE col = 'students' AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.sectionId')) = ?", [$sectionId]));
        if (!$students) throw new AppError('Section ' . ($sec['sectionName'] ?? '') . ' has no students yet.');
        return self::insertMembers($orgId, (string) $sec['schoolYear'], $students);
    }

    private static function insertMembers(int $orgId, string $sy, array $students): array
    {
        if (!$students) return [0, 0];
        return Db::tx(function () use ($orgId, $sy, $students) {
            $added = 0; $already = 0; $ids = [];
            foreach ($students as $s) {
                $no = (string) ($s['studentId'] ?? '');
                if ($no === '' || isset($ids[$no])) continue;
                $ids[$no] = true;
                if (self::member($orgId, $sy, $no)) { $already++; continue; }
                Db::insert('org_members', ['org_id' => $orgId, 'student_number' => $no, 'student_name' => mb_substr((string) ($s['studentName'] ?? ''), 0, 150),
                    'section_name' => mb_substr((string) ($s['sectionName'] ?? ''), 0, 60), 'school_year' => $sy, 'added_by' => Auth::id()]);
                $added++;
            }
            if ($added) Audit::log('org_members_added', 'org', $orgId, ['school_year' => $sy, 'added' => $added]);
            return [$added, $already];
        });
    }

    public static function removeMember(int $memberId): void
    {
        $m = Db::one('SELECT * FROM org_members WHERE id = ? AND removed_at IS NULL', [$memberId]);
        if (!$m) throw new AppError('Member not found.');
        self::requireManage((int) $m['org_id']);
        if ((int) Db::val("SELECT COUNT(*) FROM org_payments WHERE org_id = ? AND school_year = ? AND student_number = ? AND status = 'POSTED'", [(int) $m['org_id'], $m['school_year'], $m['student_number']]))
            throw new AppError($m['student_name'] . ' has receipts in this organization for ' . $m['school_year'] . '. Void those receipts first, or keep the member.');
        Db::tx(function () use ($m) {
            Db::q('UPDATE org_members SET removed_at = NOW(), removed_by = ? WHERE id = ?', [Auth::id(), (int) $m['id']]);
            Audit::log('org_member_removed', 'org', (int) $m['org_id'], ['student' => $m['student_number'], 'name' => $m['student_name'], 'school_year' => $m['school_year']]);
        });
    }

    // ------------------------------------------------------------------ fees

    public static function fees(int $orgId, string $sy, bool $activeOnly = false): array
    {
        self::requireView($orgId);
        return Db::all("SELECT f.*, (SELECT COALESCE(SUM(i.amount_cents), 0) FROM org_payment_items i JOIN org_payments p ON p.id = i.payment_id AND p.status = 'POSTED' WHERE i.fee_id = f.id) AS collected_cents
            FROM org_fees f WHERE f.org_id = ? AND f.school_year = ?" . ($activeOnly ? ' AND f.is_active = 1' : '') . ' ORDER BY f.is_active DESC, f.due_on IS NULL, f.due_on, f.name', [$orgId, $sy]);
    }

    public static function saveFee(int $orgId, ?int $feeId, array $in): int
    {
        self::requireManage($orgId);
        $name = trim(preg_replace('/\s+/', ' ', (string) ($in['name'] ?? '')));
        if ($name === '' || mb_strlen($name) > 100) throw new AppError('Enter the fee\'s name, e.g. Membership Fee or Intramurals Fee.');
        $amount = Money::cents((string) ($in['amount'] ?? ''));
        if ($amount <= 0) throw new AppError('Enter an amount greater than zero.');
        $due = trim((string) ($in['due_on'] ?? ''));
        if ($due !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) throw new AppError('Enter the due date as a date.');
        $active = !empty($in['is_active']) ? 1 : 0;
        return Db::tx(function () use ($orgId, $feeId, $in, $name, $amount, $due, $active) {
            if ($feeId) {
                $f = Db::one('SELECT * FROM org_fees WHERE id = ? AND org_id = ? FOR UPDATE', [$feeId, $orgId]);
                if (!$f) throw new AppError('Fee not found.');
                $paid = (int) Db::val("SELECT COALESCE(MAX(t.s), 0) FROM (SELECT SUM(i.amount_cents) s FROM org_payment_items i JOIN org_payments p ON p.id = i.payment_id AND p.status = 'POSTED' WHERE i.fee_id = ? GROUP BY p.student_number) t", [$feeId]);
                if ($amount < $paid) throw new AppError('A member already paid ₱' . Money::fmt($paid) . ' of this fee, so the amount cannot be lower than that.');
                if (Db::val('SELECT id FROM org_fees WHERE org_id = ? AND school_year = ? AND name = ? AND id <> ?', [$orgId, $f['school_year'], $name, $feeId])) throw new AppError('This organization already has a fee named "' . $name . '" for ' . $f['school_year'] . '.');
                Db::update('org_fees', ['name' => $name, 'amount_cents' => $amount, 'due_on' => $due ?: null, 'is_active' => $active], $feeId);
                Audit::log('org_fee_saved', 'org', $orgId, ['fee' => $feeId, 'name' => $name, 'amount' => [(int) $f['amount_cents'], $amount], 'active' => $active]);
                return $feeId;
            }
            $sy = self::year((string) ($in['school_year'] ?? ''));
            if (Db::val('SELECT id FROM org_fees WHERE org_id = ? AND school_year = ? AND name = ?', [$orgId, $sy, $name])) throw new AppError('This organization already has a fee named "' . $name . '" for ' . $sy . '.');
            $id = Db::insert('org_fees', ['org_id' => $orgId, 'school_year' => $sy, 'name' => $name, 'amount_cents' => $amount, 'due_on' => $due ?: null, 'is_active' => 1, 'created_by' => Auth::id()]);
            Audit::log('org_fee_added', 'org', $orgId, ['fee' => $id, 'name' => $name, 'amount' => $amount, 'school_year' => $sy]);
            return $id;
        });
    }

    // ------------------------------------------------------------------ payments and receipts

    /** One member's fees for a school year: each fee with what is paid and what is left. */
    public static function dues(int $orgId, string $sy, string $studentNumber): array
    {
        $rows = Db::all("SELECT f.id, f.name, f.amount_cents, f.due_on,
                (SELECT COALESCE(SUM(i.amount_cents), 0) FROM org_payment_items i JOIN org_payments p ON p.id = i.payment_id AND p.status = 'POSTED' WHERE i.fee_id = f.id AND p.student_number = ?) AS paid_cents
            FROM org_fees f WHERE f.org_id = ? AND f.school_year = ? AND f.is_active = 1 ORDER BY f.due_on IS NULL, f.due_on, f.name", [$studentNumber, $orgId, $sy]);
        foreach ($rows as &$r) $r['left_cents'] = max(0, (int) $r['amount_cents'] - (int) $r['paid_cents']);
        return $rows;
    }

    /**
     * Records a payment of a member and returns its id (then print the receipt). $amounts: fee id => pesos as typed.
     * A double click or a reload sends the same $idem and returns the first payment instead of a second one.
     */
    public static function collect(int $orgId, string $sy, string $studentNumber, array $amounts, string $method, string $reference, string $note, string $idem): int
    {
        $org = self::requireManage($orgId);
        if ($org['status'] !== 'ACTIVE') throw new AppError($org['name'] . ' is inactive, so it cannot receive payments.');
        if (!preg_match('/^[a-f0-9]{32}$/', $idem)) throw new AppError('The payment form expired. Reload the page and try again.');
        if (!isset(self::METHODS[$method])) throw new AppError('Choose how the member paid.');
        $reference = mb_substr(trim($reference), 0, 60);
        if ($method !== 'CASH' && $reference === '') throw new AppError('Enter the reference number of the ' . self::METHODS[$method] . ' payment.');
        $want = [];
        foreach ($amounts as $feeId => $v) { $c = Money::cents(is_scalar($v) ? (string) $v : ''); if ($c < 0) throw new AppError('Amounts cannot be negative.'); if ($c > 0) $want[(int) $feeId] = $c; }
        if (!$want) throw new AppError('Enter the amount paid for at least one fee.');
        return Db::tx(function () use ($org, $orgId, $sy, $studentNumber, $want, $method, $reference, $note, $idem) {
            if ($done = Db::val('SELECT id FROM org_payments WHERE idempotency_key = ?', [$idem])) return (int) $done;
            $m = Db::one('SELECT * FROM org_members WHERE org_id = ? AND school_year = ? AND student_number = ? AND removed_at IS NULL FOR UPDATE', [$orgId, $sy, $studentNumber]);
            if (!$m) throw new AppError('This student is not a member of ' . $org['name'] . ' for ' . $sy . '. Add them as a member first.');
            $left = array_column(self::dues($orgId, $sy, $studentNumber), null, 'id');
            $lines = []; $total = 0;
            foreach ($want as $feeId => $c) {
                if (!isset($left[$feeId])) throw new AppError('A fee in the form is no longer charged. Reload the page.');
                if ($c > (int) $left[$feeId]['left_cents']) throw new AppError($left[$feeId]['name'] . ': only ₱' . Money::fmt((int) $left[$feeId]['left_cents']) . ' is left to pay.');
                $lines[] = [$feeId, $left[$feeId]['name'], $c]; $total += $c;
            }
            $no = $org['acronym'] . '-' . str_pad((string) Seq::next('org_receipt_' . $orgId), 6, '0', STR_PAD_LEFT);
            $u = Auth::user();
            $id = Db::insert('org_payments', ['org_id' => $orgId, 'receipt_no' => $no, 'idempotency_key' => $idem, 'student_number' => $studentNumber, 'student_name' => $m['student_name'],
                'school_year' => $sy, 'total_cents' => $total, 'method' => $method, 'reference_no' => $reference !== '' ? $reference : null,
                'note' => trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null, 'received_by' => Auth::id(), 'received_name' => (string) ($u['full_name'] ?? '')]);
            foreach ($lines as [$feeId, $name, $c]) Db::insert('org_payment_items', ['payment_id' => $id, 'fee_id' => $feeId, 'name' => $name, 'amount_cents' => $c]);
            Audit::log('org_payment', 'org_payment', $id, ['org' => $orgId, 'receipt' => $no, 'student' => $studentNumber, 'total' => $total, 'method' => $method]);
            return $id;
        });
    }

    public static function payment(int $id): ?array
    {
        $p = Db::one('SELECT * FROM org_payments WHERE id = ?', [$id]);
        if (!$p) return null;
        self::requireView((int) $p['org_id']);
        $p['items'] = Db::all('SELECT * FROM org_payment_items WHERE payment_id = ? ORDER BY id', [$id]);
        $p['org'] = self::all()[(int) $p['org_id']];
        return $p;
    }

    /** Receipts of the organizations this person sees (or one organization). */
    public static function payments(array $f = [], int $limit = 300): array
    {
        $ids = isset($f['org']) && (int) $f['org'] ? array_values(array_intersect([(int) $f['org']], self::visibleIds())) : self::visibleIds();
        if (!$ids) return [];
        $where = ['p.org_id IN (' . implode(',', array_map('intval', $ids)) . ')']; $args = [];
        if (!empty($f['sy'])) { $where[] = 'p.school_year = ?'; $args[] = $f['sy']; }
        if (!empty($f['q'])) { $where[] = '(p.receipt_no LIKE ? OR p.student_name LIKE ? OR p.student_number LIKE ?)'; $like = '%' . $f['q'] . '%'; array_push($args, $like, $like, $like); }
        if (!empty($f['from'])) { $where[] = 'p.received_at >= ?'; $args[] = $f['from'] . ' 00:00:00'; }
        if (!empty($f['to'])) { $where[] = 'p.received_at <= ?'; $args[] = $f['to'] . ' 23:59:59'; }
        return Db::all('SELECT p.*, o.acronym, o.name AS org_name FROM org_payments p JOIN org_orgs o ON o.id = p.org_id WHERE ' . implode(' AND ', $where) . ' ORDER BY p.id DESC LIMIT ' . max(1, $limit), $args);
    }

    public static function void(int $paymentId, string $reason): void
    {
        $p = Db::one('SELECT * FROM org_payments WHERE id = ?', [$paymentId]);
        if (!$p) throw new AppError('Receipt not found.');
        self::requireManage((int) $p['org_id']);
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) throw new AppError('Give the reason for voiding this receipt (at least 5 characters).');
        Db::tx(function () use ($p, $reason) {
            $now = Db::one('SELECT status FROM org_payments WHERE id = ? FOR UPDATE', [(int) $p['id']]);
            if ($now['status'] !== 'POSTED') throw new AppError('This receipt is already voided.');
            Db::update('org_payments', ['status' => 'VOIDED', 'voided_at' => date('Y-m-d H:i:s'), 'voided_by' => Auth::id(), 'voided_name' => (string) (Auth::user()['full_name'] ?? ''), 'void_reason' => mb_substr($reason, 0, 255)], (int) $p['id']);
            Audit::log('org_payment_voided', 'org_payment', (int) $p['id'], ['receipt' => $p['receipt_no'], 'total' => (int) $p['total_cents'], 'reason' => $reason]);
        });
    }

    // ------------------------------------------------------------------ summaries

    /** Per organization for a school year: members, fees charged, collected, still unpaid. */
    public static function summary(array $orgIds, string $sy): array
    {
        if (!$orgIds) return [];
        $in = implode(',', array_map('intval', $orgIds));
        $members = array_column(Db::all("SELECT org_id, COUNT(*) n FROM org_members WHERE school_year = ? AND removed_at IS NULL AND org_id IN ($in) GROUP BY org_id", [$sy]), 'n', 'org_id');
        $perHead = array_column(Db::all("SELECT org_id, SUM(amount_cents) c FROM org_fees WHERE school_year = ? AND is_active = 1 AND org_id IN ($in) GROUP BY org_id", [$sy]), 'c', 'org_id');
        $paid = array_column(Db::all("SELECT p.org_id, SUM(i.amount_cents) c FROM org_payments p JOIN org_payment_items i ON i.payment_id = p.id JOIN org_fees f ON f.id = i.fee_id AND f.is_active = 1
            JOIN org_members m ON m.org_id = p.org_id AND m.school_year = p.school_year AND m.student_number = p.student_number AND m.removed_at IS NULL
            WHERE p.status = 'POSTED' AND p.school_year = ? AND p.org_id IN ($in) GROUP BY p.org_id", [$sy]), 'c', 'org_id');
        $collected = array_column(Db::all("SELECT org_id, SUM(total_cents) c, COUNT(*) n FROM org_payments WHERE status = 'POSTED' AND school_year = ? AND org_id IN ($in) GROUP BY org_id", [$sy]), null, 'org_id');
        $out = [];
        foreach ($orgIds as $id) {
            $n = (int) ($members[$id] ?? 0); $due = $n * (int) ($perHead[$id] ?? 0);
            $out[$id] = ['members' => $n, 'due' => $due, 'collected' => (int) ($collected[$id]['c'] ?? 0), 'receipts' => (int) ($collected[$id]['n'] ?? 0),
                'unpaid' => max(0, $due - (int) ($paid[$id] ?? 0))];
        }
        return $out;
    }

    /** The organizations a student belongs to (Student Portal). */
    public static function ofStudent(string $studentNumber): array
    {
        return Db::all("SELECT m.school_year, o.id, o.name, o.acronym, o.parent_id,
                (SELECT COALESCE(SUM(f.amount_cents), 0) FROM org_fees f WHERE f.org_id = o.id AND f.school_year = m.school_year AND f.is_active = 1) AS due_cents,
                (SELECT COALESCE(SUM(i.amount_cents), 0) FROM org_payment_items i JOIN org_payments p ON p.id = i.payment_id AND p.status = 'POSTED'
                   WHERE p.org_id = o.id AND p.school_year = m.school_year AND p.student_number = m.student_number) AS paid_cents,
                (SELECT GROUP_CONCAT(f2.position SEPARATOR ', ') FROM org_officers f2 JOIN central_person_links l ON l.account_id = f2.account_id AND l.student_number = m.student_number
                   WHERE f2.org_id = o.id AND f2.removed_at IS NULL) AS positions
            FROM org_members m JOIN org_orgs o ON o.id = m.org_id WHERE m.student_number = ? AND m.removed_at IS NULL ORDER BY m.school_year DESC, o.name", [$studentNumber]);
    }
}
