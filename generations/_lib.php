<?php
/**
 * generations/_lib.php - helpers for the generations module:
 * validation, loop prevention, lineage (ancestors / descendants) and tree rendering.
 */
require_once __DIR__ . '/../includes/records.php';

/** Would making $parentId the parent of $selfId create a loop? */
function gen_would_cycle(PDO $pdo, int $selfId, int $parentId): bool
{
    $stmt = $pdo->prepare('SELECT parent_generation_id FROM generations WHERE generation_id = :id');
    $cur = $parentId;
    for ($guard = 0; $cur !== null && $guard < 200; $guard++) {
        if ($cur === $selfId) {
            return true;
        }
        $stmt->execute([':id' => $cur]);
        $next = $stmt->fetchColumn();
        $cur  = ($next === false || $next === null) ? null : (int)$next;
    }
    return false;
}

/** Code of a generation, or 'none' - used to describe changes in the history log. */
function gen_code_of(PDO $pdo, ?int $id): string
{
    if ($id === null) {
        return 'none';
    }
    $stmt = $pdo->prepare('SELECT generation_code FROM generations WHERE generation_id = :id');
    $stmt->execute([':id' => $id]);
    $code = $stmt->fetchColumn();
    return $code !== false ? (string)$code : 'none';
}

/** Validate the generation form. Returns [$raw, $clean, $errors]. */
function validate_generation_input(PDO $pdo, array $in, ?int $selfId = null): array
{
    $raw = [];
    foreach (['generation_name', 'start_date', 'parent_generation_id', 'notes'] as $k) {
        $raw[$k] = input_str($in, $k);
    }
    $errors = [];
    $clean  = [];

    $len = mb_strlen($raw['generation_name']);
    if ($len < 1 || $len > 100) { $errors[] = 'Generation name is required (maximum 100 characters).'; }
    $clean['generation_name'] = $raw['generation_name'];

    $clean['start_date'] = null;
    if ($raw['start_date'] !== '') {
        if (!valid_date($raw['start_date'])) {
            $errors[] = 'Please enter a valid start date.';
        } else {
            $clean['start_date'] = $raw['start_date'];
        }
    }

    $clean['parent_generation_id'] = null;
    if ($raw['parent_generation_id'] !== '') {
        if (!ctype_digit($raw['parent_generation_id'])
            || !row_exists($pdo, 'generations', (int)$raw['parent_generation_id'])) {
            $errors[] = 'The selected parent generation does not exist.';
        } elseif ($selfId !== null && gen_would_cycle($pdo, $selfId, (int)$raw['parent_generation_id'])) {
            $errors[] = 'A generation cannot be its own parent or successor (this would create a loop).';
        } else {
            $clean['parent_generation_id'] = (int)$raw['parent_generation_id'];
        }
    }

    if (mb_strlen($raw['notes']) > 2000) { $errors[] = 'Notes are limited to 2,000 characters.'; }
    $clean['notes'] = $raw['notes'] !== '' ? $raw['notes'] : null;

    return [$raw, $clean, $errors];
}

/**
 * All generations with usage counts, grouped by parent.
 * Returns [$byParent, $byId]; roots are under key 0.
 */
function load_generation_tree(PDO $pdo): array
{
    $rows = $pdo->query(
        'SELECT g.generation_id, g.generation_code, g.generation_name, g.parent_generation_id, g.start_date,
                (SELECT COUNT(*) FROM eggs e WHERE e.generation_id = g.generation_id)   AS egg_batches,
                (SELECT COUNT(*) FROM larvae l WHERE l.generation_id = g.generation_id) AS larval_groups
           FROM generations g
          ORDER BY g.start_date IS NULL, g.start_date, g.generation_id'
    )->fetchAll();

    $byParent = [];
    $byId     = [];
    foreach ($rows as $r) {
        $byId[(int)$r['generation_id']] = $r;
        $byParent[(int)($r['parent_generation_id'] ?? 0)][] = $r;
    }
    return [$byParent, $byId];
}

/** IDs of every generation below $id (successors, their successors, ...). */
function gen_descendant_ids(array $byParent, int $id, int $depth = 0): array
{
    $ids = [];
    if ($depth > 50) { return $ids; }
    foreach ($byParent[$id] ?? [] as $child) {
        $cid   = (int)$child['generation_id'];
        $ids[] = $cid;
        $ids   = array_merge($ids, gen_descendant_ids($byParent, $cid, $depth + 1));
    }
    return $ids;
}

/** Ancestors of $id, oldest first (does not include $id itself). */
function gen_ancestors(array $byId, int $id): array
{
    $chain = [];
    $cur   = $byId[$id]['parent_generation_id'] ?? null;
    for ($guard = 0; $cur !== null && isset($byId[(int)$cur]) && $guard < 100; $guard++) {
        array_unshift($chain, $byId[(int)$cur]);
        $cur = $byId[(int)$cur]['parent_generation_id'];
    }
    return $chain;
}

/** Nested list of generations starting below $parentKey (0 = roots). */
function render_generation_tree(array $byParent, int $parentKey, ?int $highlightId = null, int $depth = 0): void
{
    if (empty($byParent[$parentKey]) || $depth > 50) {
        return;
    }
    $style = $depth === 0 ? 'list-style:none;margin:0;padding:0' : 'margin:.2rem 0 .2rem 1.4rem;padding:0';
    echo '<ul style="' . $style . '">';
    foreach ($byParent[$parentKey] as $n) {
        $nid   = (int)$n['generation_id'];
        $isCur = $highlightId !== null && $nid === $highlightId;
        echo '<li style="margin:.25rem 0">'
           . '<a href="' . e(url('generations/view.php?id=' . $nid)) . '">' . e($n['generation_code']) . '</a> '
           . ($isCur ? '<strong>' . e($n['generation_name']) . '</strong>' : e($n['generation_name']))
           . ' <span class="help">&middot; ' . (int)$n['egg_batches'] . ' egg batch(es), '
           . (int)$n['larval_groups'] . ' larval group(s)</span>';
        render_generation_tree($byParent, $nid, $highlightId, $depth + 1);
        echo '</li>';
    }
    echo '</ul>';
}
