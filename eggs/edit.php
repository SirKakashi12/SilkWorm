<?php
/**
 * eggs/edit.php - update an egg record. A changed egg count also adds a history entry.
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/records.php';

$user = current_user();
$pdo  = db();

$id = ctype_digit(input_str($_GET, 'id')) ? (int)$_GET['id'] : 0;
$stmt = $pdo->prepare('SELECT * FROM eggs WHERE egg_id = :id');
$stmt->execute([':id' => $id]);
$egg = $stmt->fetch();

if (!$egg) {
    set_flash('error', 'Egg record not found.');
    redirect(url('eggs/index.php'));
}

$pageTitle = 'Edit Egg Record';
$activeNav = 'eggs';
$lookups   = load_lookups($pdo);
$errors    = [];
$formData  = [
    'batch_name'      => $egg['batch_name'],
    'egg_count'       => (string)$egg['egg_count'],
    'collection_date' => $egg['collection_date'],
    'generation_id'   => (string)$egg['generation_id'],
    'variation_id'    => (string)($egg['variation_id'] ?? ''),
    'parent_larva_id' => (string)($egg['parent_larva_id'] ?? ''),
    'observations'    => (string)($egg['observations'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        [$raw, $clean, $errors] = validate_egg_input($pdo, $_POST);
        $formData = $raw;

        if (!$errors) {
            try {
                $pdo->beginTransaction();

                $pdo->prepare(
                    'UPDATE eggs SET batch_name = :batch, egg_count = :cnt, collection_date = :cdate,
                            generation_id = :gen, variation_id = :var, parent_larva_id = :par,
                            observations = :obs
                      WHERE egg_id = :id'
                )->execute([
                    ':batch' => $clean['batch_name'], ':cnt' => $clean['egg_count'],
                    ':cdate' => $clean['collection_date'], ':gen' => $clean['generation_id'],
                    ':var' => $clean['variation_id'], ':par' => $clean['parent_larva_id'],
                    ':obs' => $clean['observations'], ':id' => $id,
                ]);

                $oldCount = (int)$egg['egg_count'];
                if ($oldCount !== $clean['egg_count']) {
                    $pdo->prepare(
                        'INSERT INTO egg_observations (egg_id, observation_date, egg_count, notes, recorded_by)
                         VALUES (:id, CURDATE(), :c, :n, :uid)'
                    )->execute([
                        ':id' => $id, ':c' => $clean['egg_count'],
                        ':n' => "Count changed from $oldCount to {$clean['egg_count']} (record edited)",
                        ':uid' => $user['user_id'],
                    ]);
                }

                $pdo->commit();
                log_activity('UPDATE', 'eggs', $id, "Updated egg record {$egg['record_code']}");
                set_flash('success', "Egg record {$egg['record_code']} was updated.");
                redirect(url('eggs/view.php?id=' . $id));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('Egg edit failed: ' . $t->getMessage());
                $errors[] = 'The record could not be updated. Please try again.';
            }
        }
    }
}

$editing    = true;
$recordCode = $egg['record_code'];
$formAction = url('eggs/edit.php?id=' . $id);
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>Edit Egg Record <?= e($egg['record_code']) ?></h2>
         <p>Changing the egg count adds an entry to the count history.</p></div>
</div>

<?php include __DIR__ . '/_form.php'; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
