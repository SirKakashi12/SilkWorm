<?php
/**
 * generations/edit.php - update a generation (Administrator only).
 * Changes (especially parent changes) are written to activity_logs so the
 * relationship history is preserved and shown on the view page.
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/_lib.php';

$user = current_user();
$pdo  = db();

$id = ctype_digit(input_str($_GET, 'id')) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare('SELECT * FROM generations WHERE generation_id = :id');
$stmt->execute([':id' => $id]);
$gen = $stmt->fetch();

if (!$gen) {
    set_flash('error', 'Generation not found.');
    redirect(url('generations/index.php'));
}

$pageTitle = 'Edit Generation';
$activeNav = 'generations';

// Parent choices: everything except itself and its own successors
[$byParent] = load_generation_tree($pdo);
$excluded = array_merge([$id], gen_descendant_ids($byParent, $id));
$parents  = array_values(array_filter(
    load_lookups($pdo)['generations'],
    fn($g) => !in_array((int)$g['generation_id'], $excluded, true)
));

$errors   = [];
$formData = [
    'generation_name'      => $gen['generation_name'],
    'start_date'           => (string)($gen['start_date'] ?? ''),
    'parent_generation_id' => (string)($gen['parent_generation_id'] ?? ''),
    'notes'                => (string)($gen['notes'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        [$raw, $clean, $errors] = validate_generation_input($pdo, $_POST, $id);
        $formData = $raw;

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $pdo->prepare(
                    'UPDATE generations SET generation_name = :name, start_date = :start,
                            parent_generation_id = :parent, notes = :notes
                      WHERE generation_id = :id'
                )->execute([
                    ':name' => $clean['generation_name'], ':start' => $clean['start_date'],
                    ':parent' => $clean['parent_generation_id'], ':notes' => $clean['notes'], ':id' => $id,
                ]);

                // Describe what changed, for the history log
                $changes = [];
                $oldParent = $gen['parent_generation_id'] !== null ? (int)$gen['parent_generation_id'] : null;
                if ($oldParent !== $clean['parent_generation_id']) {
                    $changes[] = 'parent ' . gen_code_of($pdo, $oldParent) . ' -> ' . gen_code_of($pdo, $clean['parent_generation_id']);
                }
                if ($gen['generation_name'] !== $clean['generation_name']) {
                    $changes[] = "name '{$gen['generation_name']}' -> '{$clean['generation_name']}'";
                }
                if ((string)$gen['start_date'] !== (string)$clean['start_date']) {
                    $changes[] = 'start date ' . ($gen['start_date'] ?: 'none') . ' -> ' . ($clean['start_date'] ?: 'none');
                }
                if ((string)$gen['notes'] !== (string)$clean['notes']) {
                    $changes[] = 'notes edited';
                }
                $pdo->commit();

                log_activity('UPDATE', 'generations', $id,
                    "Updated {$gen['generation_code']}: " . ($changes ? implode('; ', $changes) : 'no changes'));
                set_flash('success', "Generation {$gen['generation_code']} was updated.");
                redirect(url('generations/view.php?id=' . $id));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('Generation edit failed: ' . $t->getMessage());
                $errors[] = 'The generation could not be updated. Please try again.';
            }
        }
    }
}

$editing    = true;
$recordCode = $gen['generation_code'];
$formAction = url('generations/edit.php?id=' . $id);
$cancelUrl  = url('generations/view.php?id=' . $id);
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>Edit Generation <?= e($gen['generation_code']) ?></h2>
         <p>Previous values are kept in the generation's history, not overwritten.</p></div>
</div>

<?php include __DIR__ . '/_form.php'; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
