<?php
/**
 * eggs/add.php - register a new egg record (creates the first count-history entry too).
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/../includes/records.php';

$user      = current_user();
$pageTitle = 'Add Egg Record';
$activeNav = 'eggs';
$pdo       = db();

$lookups  = load_lookups($pdo);
$errors   = [];
$formData = ['batch_name' => '', 'egg_count' => '', 'collection_date' => date('Y-m-d'),
             'generation_id' => '', 'variation_id' => '', 'parent_larva_id' => '', 'observations' => ''];

// Coming back from "Register a new generation": select the one just created
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && ctype_digit(input_str($_GET, 'generation_id'))) {
    $formData['generation_id'] = $_GET['generation_id'];
}

if ($lookups['generations'] && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        [$raw, $clean, $errors] = validate_egg_input($pdo, $_POST);
        $formData = $raw;

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $code = next_record_code($pdo, 'eggs', 'record_code', 'EGG-', 4);

                $stmt = $pdo->prepare(
                    'INSERT INTO eggs (record_code, batch_name, egg_count, collection_date, generation_id,
                                       variation_id, parent_larva_id, observations, created_by)
                     VALUES (:code, :batch, :cnt, :cdate, :gen, :var, :par, :obs, :uid)'
                );
                $stmt->execute([
                    ':code' => $code, ':batch' => $clean['batch_name'], ':cnt' => $clean['egg_count'],
                    ':cdate' => $clean['collection_date'], ':gen' => $clean['generation_id'],
                    ':var' => $clean['variation_id'], ':par' => $clean['parent_larva_id'],
                    ':obs' => $clean['observations'], ':uid' => $user['user_id'],
                ]);
                $eggId = (int)$pdo->lastInsertId();

                $pdo->prepare(
                    'INSERT INTO egg_observations (egg_id, observation_date, egg_count, notes, recorded_by)
                     VALUES (:id, :d, :c, :n, :uid)'
                )->execute([
                    ':id' => $eggId, ':d' => $clean['collection_date'], ':c' => $clean['egg_count'],
                    ':n' => 'Initial count at registration', ':uid' => $user['user_id'],
                ]);

                $pdo->commit();
                log_activity('CREATE', 'eggs', $eggId, "Created egg record $code ({$clean['batch_name']})");
                set_flash('success', "Egg record $code was saved.");
                redirect(url('eggs/view.php?id=' . $eggId));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('Egg add failed: ' . $t->getMessage());
                $errors[] = 'The record could not be saved. Please try again.';
            }
        }
    }
}

$formAction = url('eggs/add.php');
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>Add Egg Record</h2><p>Record a batch of silkworm eggs. Fields marked * are required.</p></div>
</div>

<?php if (!$lookups['generations']): ?>
    <div class="alert alert-warning" role="alert">
        No generations exist yet. An egg record must belong to a generation.
        <?php if (is_admin()): ?>
            <a href="<?= e(url('generations/add.php?return=eggs')) ?>">Register the first generation</a>.
        <?php else: ?>
            Please ask an administrator to register one first.
        <?php endif; ?>
    </div>
<?php else: ?>
    <?php include __DIR__ . '/_form.php'; ?>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
