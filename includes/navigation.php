<?php
/**
 * includes/navigation.php
 * Single source of truth for the sidebar menu.
 * 'admin_only' items are hidden from Staff users.
 */

function nav_items(): array
{
    return [
        ['key' => 'dashboard',   'label' => 'Dashboard',         'path' => 'admin/dashboard.php',         'icon' => 'dashboard',   'admin_only' => false],
        ['key' => 'live',        'label' => 'Live Egg',          'path' => 'live/index.php',              'icon' => 'live',        'admin_only' => false],
        ['key' => 'search',      'label' => 'Search Records',    'path' => 'search.php',                  'icon' => 'search',      'admin_only' => false],
        ['key' => 'eggs',        'label' => 'Egg Management',    'path' => 'eggs/index.php',              'icon' => 'egg',         'admin_only' => false],
        ['key' => 'larvae',      'label' => 'Larvae Management', 'path' => 'larvae/index.php',            'icon' => 'larvae',      'admin_only' => false],
        ['key' => 'generations', 'label' => 'Generations',       'path' => 'generations/index.php',       'icon' => 'generations', 'admin_only' => false],
        ['key' => 'variations',  'label' => 'Variations',        'path' => 'variations/index.php',        'icon' => 'variations',  'admin_only' => false],
        ['key' => 'reference',   'label' => 'Reference Library', 'path' => 'reference_library/index.php', 'icon' => 'reference',   'admin_only' => false],
        ['key' => 'reports',     'label' => 'Reports',           'path' => 'reports/index.php',           'icon' => 'reports',     'admin_only' => false],
        ['key' => 'profile',     'label' => 'My Profile',        'path' => 'admin/profile.php',           'icon' => 'profile',     'admin_only' => false],
        ['key' => 'users',       'label' => 'User Management',   'path' => 'admin/users.php',             'icon' => 'users',       'admin_only' => true],
        ['key' => 'logs',        'label' => 'Activity Logs',     'path' => 'admin/activity_logs.php',     'icon' => 'logs',        'admin_only' => true],
        ['key' => 'logout',      'label' => 'Logout',            'path' => 'auth/logout.php',             'icon' => 'logout',      'admin_only' => false],
    ];
}

/**
 * Small inline SVG icons (stroke style, inherit text colour).
 */
function nav_icon(string $name): string
{
    $paths = [
        'dashboard'   => '<rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/>',
        'live'        => '<path d="M3 12h4l3-8 4 16 3-8h4"/>',
        'search'      => '<circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/>',
        'egg'         => '<path d="M12 3c-4 0-7 6-7 11a7 7 0 0014 0c0-5-3-11-7-11z"/>',
        'larvae'      => '<circle cx="5" cy="12" r="2.5"/><circle cx="12" cy="12" r="2.5"/><circle cx="19" cy="12" r="2.5"/>',
        'generations' => '<circle cx="12" cy="5" r="2"/><circle cx="6" cy="19" r="2"/><circle cx="18" cy="19" r="2"/><path d="M12 7v4M12 11l-6 6M12 11l6 6"/>',
        'variations'  => '<path d="M12 3l9 5-9 5-9-5 9-5z"/><path d="M3 13l9 5 9-5"/>',
        'reference'   => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M21 16l-5-5-8 9"/>',
        'reports'     => '<path d="M5 3h10l4 4v14H5z"/><path d="M9 13h6M9 17h6"/>',
        'profile'     => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.4 3.6-7 8-7s8 2.6 8 7"/>',
        'users'       => '<circle cx="9" cy="8" r="3"/><path d="M3 20c0-4 3-6 6-6s6 2 6 6"/><circle cx="17" cy="9" r="2"/>',
        'logs'        => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'logout'      => '<path d="M9 4H5v16h4M16 8l4 4-4 4M20 12H9"/>',
    ];
    $inner = $paths[$name] ?? '';
    return '<svg class="nav-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" '
         . 'stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $inner . '</svg>';
}
