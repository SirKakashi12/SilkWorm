<?php
/**
 * includes/header.php
 * Start of every protected page. Before including it, a page may set:
 *   $pageTitle  - heading shown in the top bar and <title>
 *   $activeNav  - key from navigation.php to highlight in the sidebar
 * For admin-only pages call require_admin() BEFORE including this file.
 */
require_once __DIR__ . '/auth.php';
require_login();
require_once __DIR__ . '/navigation.php';

$user      = current_user();
$pageTitle = $pageTitle ?? 'Silkworm Database Management System';
$activeNav = $activeNav ?? '';
$flash     = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | Silkworm DBMS</title>
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<div class="app">
    <?php include __DIR__ . '/sidebar.php'; ?>

    <div class="main-wrap">
        <header class="topbar">
            <button type="button" class="menu-toggle" id="menuToggle" aria-label="Toggle navigation" aria-controls="sidebar">
                <span></span><span></span><span></span>
            </button>
            <h1 class="topbar-title"><?= e($pageTitle) ?></h1>
            <div class="topbar-user">
                <span class="user-name"><?= e($user['full_name']) ?></span>
                <span class="badge badge-<?= e($user['role']) ?>"><?= e(ucfirst($user['role'])) ?></span>
                <a class="btn btn-sm btn-outline" href="<?= e(url('auth/logout.php')) ?>">Logout</a>
            </div>
        </header>

        <main class="content" id="main">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="status" data-autohide>
                    <?= e($flash['message']) ?>
                    <button type="button" class="alert-close" aria-label="Dismiss">&times;</button>
                </div>
            <?php endif; ?>
