<?php
/**
 * Plugin Name: MemberCore CLI Loader
 * Description: Keeps the MemberCore CLI (`wp meco ...`) commands available in WP-CLI even when the membercore-cli plugin is not active — e.g. right after `wp db reset` wipes the active_plugins option. Lets `wp meco ui`, `wp meco reset`, etc. run from any directory regardless of plugin state.
 * Author:      MemberCore
 * Version:     1.1.0
 */

// Only relevant in WP-CLI; the CLI plugin registers nothing on the web request.
if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

$cli_plugin_dir = WP_CONTENT_DIR . '/plugins/membercore-cli';
$main_file      = $cli_plugin_dir . '/main.php';

// Plugin not installed: warn in the admin and bail (nothing to load).
if (!file_exists($main_file)) {
    add_action('admin_notices', function () {
        echo '<div class="notice notice-warning"><p><strong>MemberCore CLI:</strong> the membercore-cli plugin was not found in wp-content/plugins/membercore-cli.</p></div>';
    });
    return;
}

// When the plugin is ACTIVE, WordPress loads main.php itself and registers every
// command. Loading it here too would double-register commands (WP-CLI errors on
// duplicates), so step aside and let the active plugin do its job.
//
// When the plugin is INACTIVE (the post-`wp db reset` state, or simply not
// activated), WordPress will not load it — so we require main.php here to keep
// the full `wp meco ...` command set available. main.php is guarded against
// double-loading, so this is safe even in edge cases (e.g. --skip-plugins).
$active = (array) get_option('active_plugins', []);

if (in_array('membercore-cli/main.php', $active, true)) {
    return;
}

require_once $main_file;
