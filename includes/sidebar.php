<?php
/**
 * includes/sidebar.php
 * Included by header.php. Expects $user and $activeNav.
 */
?>
<aside class="sidebar" id="sidebar" aria-label="Main navigation">
    <div class="brand">
        <span class="brand-mark" aria-hidden="true">S</span>
        <span class="brand-text">Silkworm DBMS<small>PTRI</small></span>
    </div>
    <nav>
        <ul class="nav-list">
            <?php foreach (nav_items() as $item): ?>
                <?php if ($item['admin_only'] && $user['role'] !== 'admin') continue; ?>
                <?php $isActive = ($item['key'] === $activeNav); ?>
                <li>
                    <a href="<?= e(url($item['path'])) ?>"
                       class="nav-link<?= $isActive ? ' active' : '' ?><?= $item['key'] === 'logout' ? ' nav-logout' : '' ?>"
                       <?= $isActive ? 'aria-current="page"' : '' ?>>
                        <?= nav_icon($item['icon']) ?>
                        <span><?= e($item['label']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </nav>
</aside>
<div class="sidebar-overlay" id="sidebarOverlay"></div>
