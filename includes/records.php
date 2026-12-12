<?php
/**
 * includes/records.php
 * Helpers shared by the record modules (eggs, larvae, generations, variations):
 * input cleaning, code generation, validation, lookups and pagination.
 */

require_once __DIR__ . '/functions.php';

/** Trimmed string from $_GET/$_POST style arrays (arrays and missing keys become ''). */
function input_str(array $src, string $key): string
{
    $v = $src[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

function valid_date(string $s): bool
{
    $d = DateTime::createFromFormat('Y-m-d', $s);
    return $d !== false && $d->format('Y-m-d') === $s;
}

/** True if a row with this primary key exists (table names are whitelisted). */
function row_exists(PDO $pdo, string $table, int $id): bool
{
    $map = ['generations' => 'generation_id', 'variations' => 'variation_id',
            'larvae' => 'larva_id', 'eggs' => 'egg_id'];
    if (!isset($map[$table])) {
        throw new InvalidArgumentException('Unknown table');
    }
    $stmt = $pdo->prepare("SELECT 1 FROM $table WHERE {$map[$table]} = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    return (bool)$stmt->fetchColumn();
}

/**
 * Next human-readable record code, e.g. EGG-0001, GEN-001.
 * Call inside a transaction; the UNIQUE key is the final safety net.
 */
function next_record_code(PDO $pdo, string $table, string $column, string $prefix, int $pad): string
{
    $allowed = ['eggs' => 'record_code', 'larvae' => 'group_code',
                'generations' => 'generation_code', 'variations' => 'variation_code'];
    if (!isset($allowed[$table]) || $allowed[$table] !== $column) {
        throw new InvalidArgumentException('Bad table/column');
    }
    $start = strlen($prefix) + 1;
    $stmt  = $pdo->prepare(
        "SELECT COALESCE(MAX(CAST(SUBSTRING($column, $start) AS UNSIGNED)), 0)
           FROM $table WHERE $column LIKE :p"
    );
    $stmt->execute([':p' => $prefix . '%']);
    $n = (int)$stmt->fetchColumn() + 1;
    return $prefix . str_pad((string)$n, $pad, '0', STR_PAD_LEFT);
}

/** Dropdown data for generation / variation / larval-group selects. */
function load_lookups(PDO $pdo): array
{
    return [
        'generations' => $pdo->query(
            'SELECT generation_id, generation_code, generation_name FROM generations
              ORDER BY start_date IS NULL, start_date, generation_id')->fetchAll(),
        'variations'  => $pdo->query(
            'SELECT variation_id, variation_code, variation_name FROM variations
              ORDER BY variation_name')->fetchAll(),
        'larvae'      => $pdo->query(
            'SELECT larva_id, group_code, group_name FROM larvae
              ORDER BY group_code')->fetchAll(),
    ];
}

/**
 * Validate the egg form. Returns [$raw, $clean, $errors]:
 *   $raw   = cleaned strings, for re-filling the form
 *   $clean = typed values ready for the database
 */
function validate_egg_input(PDO $pdo, array $in): array
{
    $raw = [];
    foreach (['batch_name', 'egg_count', 'collection_date', 'generation_id',
              'variation_id', 'parent_larva_id', 'observations'] as $k) {
        $raw[$k] = input_str($in, $k);
    }
    $errors = [];
    $clean  = [];

    // Batch name
    $len = mb_strlen($raw['batch_name']);
    if ($len < 1 || $len > 100) {
        $errors[] = 'Egg batch name is required (maximum 100 characters).';
    }
    $clean['batch_name'] = $raw['batch_name'];

    // Egg count (manual entry)
    if (!preg_match('/^\d+$/', $raw['egg_count']) || (int)$raw['egg_count'] > 10000000) {
        $errors[] = 'Egg count must be a whole number from 0 to 10,000,000.';
        $clean['egg_count'] = 0;
    } else {
        $clean['egg_count'] = (int)$raw['egg_count'];
    }

    // Collection date
    if (!valid_date($raw['collection_date'])) {
        $errors[] = 'Please enter a valid collection date.';
    } elseif ($raw['collection_date'] > date('Y-m-d')) {
        $errors[] = 'Collection date cannot be in the future.';
    }
    $clean['collection_date'] = $raw['collection_date'];

    // Generation (required)
    if ($raw['generation_id'] === '' || !ctype_digit($raw['generation_id'])
        || !row_exists($pdo, 'generations', (int)$raw['generation_id'])) {
        $errors[] = 'Please select a valid generation.';
        $clean['generation_id'] = 0;
    } else {
        $clean['generation_id'] = (int)$raw['generation_id'];
    }

    // Variation (optional)
    $clean['variation_id'] = null;
    if ($raw['variation_id'] !== '') {
        if (!ctype_digit($raw['variation_id']) || !row_exists($pdo, 'variations', (int)$raw['variation_id'])) {
            $errors[] = 'The selected variation does not exist.';
        } else {
            $clean['variation_id'] = (int)$raw['variation_id'];
        }
    }

    // Parent larval group (optional)
    $clean['parent_larva_id'] = null;
    if ($raw['parent_larva_id'] !== '') {
        if (!ctype_digit($raw['parent_larva_id']) || !row_exists($pdo, 'larvae', (int)$raw['parent_larva_id'])) {
            $errors[] = 'The selected parent larval group does not exist.';
        } else {
            $clean['parent_larva_id'] = (int)$raw['parent_larva_id'];
        }
    }

    // Observations (optional)
    if (mb_strlen($raw['observations']) > 2000) {
        $errors[] = 'Observations are limited to 2,000 characters.';
    }
    $clean['observations'] = $raw['observations'] !== '' ? $raw['observations'] : null;

    return [$raw, $clean, $errors];
}

/* ---------- Pagination ---------- */

function paginate(int $total, int $perPage, int $page): array
{
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = min(max(1, $page), $pages);
    return ['total' => $total, 'per' => $perPage, 'page' => $page,
            'pages' => $pages, 'offset' => ($page - 1) * $perPage];
}

/** $query = current filters/sort (without "page"); $base = page URL. */
function render_pagination(array $pg, array $query, string $base): void
{
    if ($pg['pages'] <= 1) {
        return;
    }
    $link = function (int $p, string $label) use ($query, $base): string {
        $q = $query;
        $q['page'] = $p;
        return '<a href="' . e($base . '?' . http_build_query($q)) . '">' . e($label) . '</a>';
    };
    echo '<nav class="pagination" aria-label="Pagination">';
    if ($pg['page'] > 1) {
        echo $link($pg['page'] - 1, '« Prev');
    }
    $from = max(1, $pg['page'] - 2);
    $to   = min($pg['pages'], $pg['page'] + 2);
    if ($from > 1) {
        echo $link(1, '1');
        if ($from > 2) { echo '<span>…</span>'; }
    }
    for ($i = $from; $i <= $to; $i++) {
        echo $i === $pg['page'] ? '<span class="current">' . $i . '</span>' : $link($i, (string)$i);
    }
    if ($to < $pg['pages']) {
        if ($to < $pg['pages'] - 1) { echo '<span>…</span>'; }
        echo $link($pg['pages'], (string)$pg['pages']);
    }
    if ($pg['page'] < $pg['pages']) {
        echo $link($pg['page'] + 1, 'Next »');
    }
    echo '</nav>';
}
