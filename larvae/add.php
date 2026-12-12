<?php
/**
 * larvae/add.php - register a new larval group (with optional photograph).
 */
require_once __DIR__ . '/../includes/auth.php';
require_login();
require_once __DIR__ . '/_lib.php';

$user      = current_user();
$pageTitle = 'Add Larval Group';
$activeNav = 'larvae';
$pdo       = db();

$lookups  = load_lookups($pdo);
$errors   = [];
$formData = ['group_name' => '', 'generation_id' => '', 'variation_id' => '', 'parent_larva_id' => '',
             'observation_date' => date('Y-m-d'), 'color' => '', 'appearance' => '',
             'physical_characteristics' => '', 'remarks' => ''];

// Coming back from "Register a new generation": select the one just created
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && ctype_digit(input_str($_GET, 'generation_id'))) {
    $formData['generation_id'] = $_GET['generation_id'];
}

if ($lookups['generations'] && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        [$raw, $clean, $errors] = validate_larva_input($pdo, $_POST, null);
        $formData = $raw;

        $photo = null;
        if (!$errors) {
            [$photo, $uploadError] = handle_image_upload($_FILES['photo'] ?? [], 'larvae');
            if ($uploadError) { $errors[] = $uploadError; }
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $code = next_record_code($pdo, 'larvae', 'group_code', 'LRV-', 4);
                $pdo->prepare(
                    'INSERT INTO larvae (group_code, group_name, generation_id, variation_id, parent_larva_id,
                                         observation_date, physical_characteristics, color, appearance,
                                         photo_path, remarks, created_by)
                     VALUES (:code, :name, :gen, :var, :par, :odate, :phys, :color, :app, :photo, :rem, :uid)'
                )->execute([
                    ':code' => $code, ':name' => $clean['group_name'], ':gen' => $clean['generation_id'],
                    ':var' => $clean['variation_id'], ':par' => $clean['parent_larva_id'],
                    ':odate' => $clean['observation_date'], ':phys' => $clean['physical_characteristics'],
                    ':color' => $clean['color'], ':app' => $clean['appearance'], ':photo' => $photo,
                    ':rem' => $clean['remarks'], ':uid' => $user['user_id'],
                ]);
                $newId = (int)$pdo->lastInsertId();
                $pdo->commit();

                log_activity('CREATE', 'larvae', $newId, "Registered larval group $code ({$clean['group_name']})");
                set_flash('success', "Larval group $code was saved.");
                redirect(url('larvae/view.php?id=' . $newId));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                delete_upload($photo);   // do not leave an orphan file behind
                error_log('Larva add failed: ' . $t->getMessage());
                $errors[] = 'The record could not be saved. Please try again.';
            }
        }
    }
}

$formAction = url('larvae/add.php');
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>Add Larval Group</h2><p>Register a larval group. Fields marked * are required.</p></div>
</div>

<?php if (!$lookups['generations']): ?>
    <div class="alert alert-warning" role="alert">
        No generations exist yet. A larval group must belong to a generation.
        <?php if (is_admin()): ?>
            <a href="<?= e(url('generations/add.php')) ?>">Register the first generation</a>.
        <?php else: ?>
            Please ask an administrator to register one first.
        <?php endif; ?>
    </div>
<?php else: ?>
    <?php include __DIR__ . '/_form.php'; ?>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
