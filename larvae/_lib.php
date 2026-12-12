<?php
/**
 * larvae/_lib.php - validation helpers for the larvae module.
 */
require_once __DIR__ . '/../includes/records.php';
require_once __DIR__ . '/../includes/uploads.php';

const GROWTH_STAGES = ['Newly hatched', '1st instar', '2nd instar', '3rd instar', '4th instar',
                       '5th instar', 'Spinning', 'Cocoon', 'Pupa', 'Moth', 'Other'];

/** Would making $parentId the parent of $selfId create a loop? */
function larva_would_cycle(PDO $pdo, int $selfId, int $parentId): bool
{
    $stmt = $pdo->prepare('SELECT parent_larva_id FROM larvae WHERE larva_id = :id');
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

/**
 * Validate the larval group form. Returns [$raw, $clean, $errors].
 * $selfId is the larva being edited (null when adding).
 */
function validate_larva_input(PDO $pdo, array $in, ?int $selfId = null): array
{
    $raw = [];
    foreach (['group_name', 'generation_id', 'variation_id', 'parent_larva_id', 'observation_date',
              'color', 'appearance', 'physical_characteristics', 'remarks'] as $k) {
        $raw[$k] = input_str($in, $k);
    }
    $errors = [];
    $clean  = [];

    $len = mb_strlen($raw['group_name']);
    if ($len < 1 || $len > 100) { $errors[] = 'Larval group name is required (maximum 100 characters).'; }
    $clean['group_name'] = $raw['group_name'];

    if ($raw['generation_id'] === '' || !ctype_digit($raw['generation_id'])
        || !row_exists($pdo, 'generations', (int)$raw['generation_id'])) {
        $errors[] = 'Please select a valid generation.';
        $clean['generation_id'] = 0;
    } else {
        $clean['generation_id'] = (int)$raw['generation_id'];
    }

    $clean['variation_id'] = null;
    if ($raw['variation_id'] !== '') {
        if (!ctype_digit($raw['variation_id']) || !row_exists($pdo, 'variations', (int)$raw['variation_id'])) {
            $errors[] = 'The selected variation does not exist.';
        } else {
            $clean['variation_id'] = (int)$raw['variation_id'];
        }
    }

    $clean['parent_larva_id'] = null;
    if ($raw['parent_larva_id'] !== '') {
        if (!ctype_digit($raw['parent_larva_id']) || !row_exists($pdo, 'larvae', (int)$raw['parent_larva_id'])) {
            $errors[] = 'The selected parent group does not exist.';
        } elseif ($selfId !== null && larva_would_cycle($pdo, $selfId, (int)$raw['parent_larva_id'])) {
            $errors[] = 'A larval group cannot be its own parent or descendant.';
        } else {
            $clean['parent_larva_id'] = (int)$raw['parent_larva_id'];
        }
    }

    if (!valid_date($raw['observation_date'])) {
        $errors[] = 'Please enter a valid observation date.';
    } elseif ($raw['observation_date'] > date('Y-m-d')) {
        $errors[] = 'Observation date cannot be in the future.';
    }
    $clean['observation_date'] = $raw['observation_date'];

    if (mb_strlen($raw['color']) > 60)       { $errors[] = 'Color is limited to 60 characters.'; }
    if (mb_strlen($raw['appearance']) > 255) { $errors[] = 'Appearance is limited to 255 characters.'; }
    if (mb_strlen($raw['physical_characteristics']) > 2000) { $errors[] = 'Physical characteristics are limited to 2,000 characters.'; }
    if (mb_strlen($raw['remarks']) > 2000)   { $errors[] = 'Remarks are limited to 2,000 characters.'; }

    foreach (['color', 'appearance', 'physical_characteristics', 'remarks'] as $k) {
        $clean[$k] = $raw[$k] !== '' ? $raw[$k] : null;
    }
    return [$raw, $clean, $errors];
}
