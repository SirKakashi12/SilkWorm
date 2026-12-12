<?php
/**
 * variations/_lib.php - validation helpers for the variations module.
 */
require_once __DIR__ . '/../includes/records.php';
require_once __DIR__ . '/../includes/uploads.php';

/** Validate the variation form. Returns [$raw, $clean, $errors]. */
function validate_variation_input(PDO $pdo, array $in, ?int $selfId = null): array
{
    $raw = [];
    foreach (['variation_name', 'color', 'appearance', 'description', 'physical_characteristics', 'notes'] as $k) {
        $raw[$k] = input_str($in, $k);
    }
    $errors = [];
    $clean  = [];

    $len = mb_strlen($raw['variation_name']);
    if ($len < 1 || $len > 100) {
        $errors[] = 'Variation name is required (maximum 100 characters).';
    } else {
        $stmt = $pdo->prepare('SELECT 1 FROM variations WHERE variation_name = :n AND variation_id <> :id LIMIT 1');
        $stmt->execute([':n' => $raw['variation_name'], ':id' => $selfId ?? 0]);
        if ($stmt->fetchColumn()) {
            $errors[] = 'A variation with this name already exists.';
        }
    }
    $clean['variation_name'] = $raw['variation_name'];

    if (mb_strlen($raw['color']) > 60)       { $errors[] = 'Color is limited to 60 characters.'; }
    if (mb_strlen($raw['appearance']) > 255) { $errors[] = 'Appearance is limited to 255 characters.'; }
    foreach (['description' => 'Description', 'physical_characteristics' => 'Physical characteristics', 'notes' => 'Notes'] as $k => $label) {
        if (mb_strlen($raw[$k]) > 2000) { $errors[] = "$label is limited to 2,000 characters."; }
    }
    foreach (['color', 'appearance', 'description', 'physical_characteristics', 'notes'] as $k) {
        $clean[$k] = $raw[$k] !== '' ? $raw[$k] : null;
    }
    return [$raw, $clean, $errors];
}
