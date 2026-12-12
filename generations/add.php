<?php
/**
 * generations/add.php - register a generation (Administrator only).
 */
require_once __DIR__ . '/../includes/auth.php';
require_admin();
require_once __DIR__ . '/_lib.php';

$user      = current_user();
$pageTitle = 'Register Generation';
$activeNav = 'generations';
$pdo       = db();

// Where to go after saving / cancelling (whitelisted)
$returnKey = input_str($_POST + $_GET, 'return');
$returnMap = ['eggs' => 'eggs/add.php', 'larvae' => 'larvae/add.php'];
$return    = $returnMap[$returnKey] ?? 'generations/index.php';

$parents  = load_lookups($pdo)['generations'];
$errors   = [];
$formData = ['generation_name' => '', 'start_date' => '', 'parent_generation_id' => '', 'notes' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } else {
        [$raw, $clean, $errors] = validate_generation_input($pdo, $_POST, null);
        $formData = $raw;

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $code = next_record_code($pdo, 'generations', 'generation_code', 'GEN-', 3);
                $pdo->prepare(
                    'INSERT INTO generations (generation_code, generation_name, start_date,
                                              parent_generation_id, notes, created_by)
                     VALUES (:code, :name, :start, :parent, :notes, :uid)'
                )->execute([
                    ':code' => $code, ':name' => $clean['generation_name'], ':start' => $clean['start_date'],
                    ':parent' => $clean['parent_generation_id'], ':notes' => $clean['notes'],
                    ':uid' => $user['user_id'],
                ]);
                $newId = (int)$pdo->lastInsertId();
                $parentCode = gen_code_of($pdo, $clean['parent_generation_id']);
                $pdo->commit();

                log_activity('CREATE', 'generations', $newId,
                    "Registered generation $code ({$clean['generation_name']}); parent: $parentCode");
                set_flash('success', "Generation $code was registered.");
                // Back to the egg/larva form with the new generation already selected
                redirect(url($return . (isset($returnMap[$returnKey]) ? '?generation_id=' . $newId : '')));
            } catch (Throwable $t) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                error_log('Generation add failed: ' . $t->getMessage());
                $errors[] = 'The generation could not be saved. Please try again.';
            }
        }
    }
}

$formAction = url('generations/add.php');
$cancelUrl  = url($return);
include __DIR__ . '/../includes/header.php';
?>

<div class="page-head">
    <div><h2>Register Generation</h2>
         <p>Each generation can point to the generation it came from (e.g. Generation 1 &rarr; Generation 2).</p></div>
</div>

<?php include __DIR__ . '/_form.php'; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>
