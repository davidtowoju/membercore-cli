<?php
/**
 * Plugin Name:     MemberCore CLI
 * Plugin URI:      https://membercore.com/
 * Description:     Extended WP-CLI commands for MemberCore management including membership assignment, user management, and more.
 * Author:          MemberCore
 * Author URI:      https://membercore.com/
 * Text Domain:     membercore-cli
 * Domain Path:     /languages
 * Version:         1.0.0
 *
 * @package         membercore/cli
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Make this file safe to load more than once. The mu-plugin loader
// (mu-plugins/membercore-cli-ui.php) require()s this file when the plugin is
// inactive; if WordPress later loads the active plugin too, this guard prevents
// a fatal "constant already defined" and double command registration.
if (defined('MEMBERCORE_CLI_VERSION')) {
    return;
}

// Define plugin constants
define('MEMBERCORE_CLI_VERSION', '1.0.0');
define('MEMBERCORE_CLI_PLUGIN_FILE', __FILE__);
define('MEMBERCORE_CLI_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('MEMBERCORE_CLI_PLUGIN_URL', plugin_dir_url(__FILE__));

// Only run if WP-CLI is available.
if (!defined('WP_CLI') || !WP_CLI) {
    return;
}

// Autoload dependencies (CLI only — avoids loading tightenco/collect on web requests).
if (file_exists(MEMBERCORE_CLI_PLUGIN_DIR . '/vendor/autoload.php')) {
    require MEMBERCORE_CLI_PLUGIN_DIR . '/vendor/autoload.php';
} else {
    // Fallback: require files manually if no autoloader
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/helpers/UserHelper.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/helpers/MembershipHelper.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Base.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Membership.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/User.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Transaction.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Coaching.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Courses.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Directory.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Snippet.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/StripeSetup.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/MeprStripeSetup.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Group.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Stripe.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/PayPal.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Connect.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Circles.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/CoreLaunch.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Reset.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/License.php';
    require_once MEMBERCORE_CLI_PLUGIN_DIR . '/app/commands/Ui.php';
}

/**
 * Initialize MemberCore CLI commands
 */
add_action('plugins_loaded', function() {
    // Command configuration
    $commands = [
        [
            'slug'       => 'meco',
            'class'      => 'Base',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'MecoTransaction',
            'description' => 'Base MemberCore commands for system management',
        ],
        [
            'slug'       => 'meco membership',
            'class'      => 'Membership',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'MecoTransaction',
            'description' => 'Membership assignment and management commands',
        ],
        [
            'slug'       => 'meco user',
            'class'      => 'User',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'MecoTransaction',
            'description' => 'User management commands with membership integration',
        ],
        [
            'slug'       => 'meco transaction',
            'class'      => 'Transaction',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'MecoTransaction',
            'description' => 'Transaction management commands',
        ],
        [
            'slug'       => 'mpcs',
            'class'      => 'Courses',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'membercore\\courses\\models\\Course',
            'description' => 'MemberCore Courses management commands',
        ],
        [
            'slug'       => 'mcch',
            'class'      => 'Coaching',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'membercore\\coachkit\\models\\Program',
            'description' => 'MemberCore Coaching management commands',
        ],
        [
            'slug'       => 'meco directory',
            'class'      => 'Directory',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'membercore\\directory\\models\\Directory',
            'description' => 'Directory enrollment management commands',
        ],
        [
            'slug'       => 'meco jobs',
            'class'      => 'Directory',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'membercore\\directory\\models\\Directory',
            'description' => 'Directory job management commands',
        ],
        // Backwards compatibility for old mcdir commands
        [
            'slug'       => 'mcdir directory',
            'class'      => 'Directory',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'membercore\\directory\\models\\Directory',
            'description' => 'Directory enrollment management commands (legacy)',
        ],
        [
            'slug'       => 'mcdir jobs',
            'class'      => 'Directory',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => null,
            'description' => 'Directory job management commands (legacy)',
        ],
        [
            'slug'       => 'mcdir snippet',
            'class'      => 'Snippet',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => null,
            'description' => 'Code Snippets management commands (requires Code Snippets plugin)',
        ],
        [
            'slug'       => 'meco stripe-setup',
            'class'      => 'StripeSetup',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'MecoTransaction',
            'description' => 'Configure Stripe settings from wp-config.php constants',
        ],
        [
            'slug'        => 'mepr stripe-setup',
            'class'       => 'MeprStripeSetup',
            'namespace'   => 'membercore\\cli\\commands',
            'dependency'  => 'MeprStripeGateway',
            'description' => 'Configure MemberPress Stripe settings from wp-config.php constants',
        ],
        [
            'slug'        => 'mepr group',
            'class'       => 'Group',
            'namespace'   => 'membercore\\cli\\commands',
            'dependency'  => 'MeprGroup',
            'description' => 'Create a MemberPress group and attach memberships to it',
        ],
        [
            'slug'        => 'meco stripe',
            'class'       => 'Stripe',
            'namespace'   => 'membercore\\cli\\commands',
            'dependency'  => 'MecoStripeGateway',
            'description' => 'Stripe CLI helpers: forward webhooks locally, print the webhook URL, resend events',
        ],
        [
            'slug'        => 'mepr stripe',
            'class'       => 'Stripe',
            'namespace'   => 'membercore\\cli\\commands',
            'dependency'  => 'MeprStripeGateway',
            'description' => 'Stripe CLI helpers: forward webhooks locally, print the webhook URL, resend events',
        ],
        [
            'slug'        => 'meco paypal',
            'class'       => 'PayPal',
            'namespace'   => 'membercore\\cli\\commands',
            'dependency'  => 'MecoPayPalStandardGateway',
            'description' => 'PayPal IPN helpers: replay an IPN to this site\'s notify URL',
        ],
        [
            'slug'        => 'mepr paypal',
            'class'       => 'PayPal',
            'namespace'   => 'membercore\\cli\\commands',
            'dependency'  => 'MeprPayPalStandardGateway',
            'description' => 'PayPal IPN helpers: replay an IPN to this site\'s notify URL',
        ],
        [
            'slug'       => 'mccon',
            'class'      => 'Connect',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'membercore\\connect\\Models\\Room',
            'description' => 'MemberCore Connect messaging system commands',
        ],
        [
            'slug'       => 'mccirc',
            'class'      => 'Circles',
            'namespace'  => 'membercore\\cli\\commands',
            'dependency' => 'membercore\\circles\\models\\Circle',
            'description' => 'MemberCore Circles management commands',
        ],
        [
            'slug'        => 'meco corelaunch',
            'class'       => 'CoreLaunch',
            'namespace'   => 'membercore\\cli\\commands',
            'dependency'  => 'MecoCoreLaunchRollout',
            'description' => 'Toggle the CoreLaunch unified pipeline on/off',
        ],
        [
            'slug'        => 'meco reset',
            'class'       => 'Reset',
            'namespace'   => 'membercore\\cli\\commands',
            'dependency'  => null,
            'description' => 'Reset and re-seed the local site (db reset, reinstall, plugins, products, users)',
        ],
        [
            'slug'        => 'meco license',
            'class'       => 'License',
            'namespace'   => 'membercore\\cli\\commands',
            'dependency'  => null,
            'description' => 'Activate a MemberPress/MemberCore mothership license (--key required)',
        ],
        [
            'slug'        => 'mepr license',
            'class'       => 'License',
            'namespace'   => 'membercore\\cli\\commands',
            'dependency'  => null,
            'description' => 'Activate a MemberPress/MemberCore mothership license (--key required)',
        ],
    ];

    // Register the interactive TUI
    WP_CLI::add_command('meco ui', 'membercore\\cli\\commands\\Ui');

    // Register commands
    foreach ($commands as $command) {
        $class_name = $command['namespace'] . '\\' . $command['class'];

        // Check if command class exists
        if (!class_exists($class_name)) {
            WP_CLI::debug("Command class {$class_name} not found", 'membercore-cli');
            continue;
        }

        // Check if dependency exists (if specified)
        if (isset($command['dependency']) && !class_exists($command['dependency'])) {
            WP_CLI::debug("Dependency {$command['dependency']} not found for {$command['slug']}", 'membercore-cli');
            continue;
        }

        // Register the command
        try {
            WP_CLI::add_command($command['slug'], $class_name);
            WP_CLI::debug("Registered command: {$command['slug']}", 'membercore-cli');
        } catch (Exception $e) {
            WP_CLI::debug("Failed to register command {$command['slug']}: " . $e->getMessage(), 'membercore-cli');
        }
    }

    // Add success message for debugging
    WP_CLI::debug('MemberCore CLI commands initialized', 'membercore-cli');

}, 10);

/**
 * Show warning if MemberCore is not active
 */
add_action('admin_notices', function() {
    if (!class_exists('MecoTransaction') && current_user_can('activate_plugins')) {
        ?>
        <div class="notice notice-warning">
            <p>
                <strong>MemberCore CLI:</strong> 
                MemberCore plugin is not active. Some CLI commands may not work properly.
            </p>
        </div>
        <?php
    }
});

/**
 * Add plugin action links
 */
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function($links) {
    $plugin_links = [
        '<a href="' . admin_url('admin.php?page=membercore-options') . '">Settings</a>',
    ];
    
    return array_merge($plugin_links, $links);
});

/**
 * Plugin activation hook
 */
register_activation_hook(__FILE__, function() {
    // Check if WP-CLI is available
    if (!defined('WP_CLI')) {
        wp_die(
            'MemberCore CLI requires WP-CLI to be installed and available. ' .
            'Please install WP-CLI first: https://wp-cli.org/'
        );
    }

    // Check if MemberCore is active
    if (!class_exists('MecoTransaction')) {
        // Create admin notice for missing MemberCore
        set_transient('membercore_cli_missing_membercore', true, 60);
    }
});

/**
 * Show admin notice if MemberCore is missing on activation
 */
add_action('admin_notices', function() {
    if (get_transient('membercore_cli_missing_membercore')) {
        ?>
        <div class="notice notice-error is-dismissible">
            <p>
                <strong>MemberCore CLI:</strong> 
                MemberCore plugin is required but not active. 
                Please install and activate MemberCore first.
            </p>
        </div>
        <?php
        delete_transient('membercore_cli_missing_membercore');
    }
});

/**
 * Plugin deactivation hook
 */
register_deactivation_hook(__FILE__, function() {
    // Clean up any transients
    delete_transient('membercore_cli_missing_membercore');
});

/**
 * Load text domain for translations
 */
add_action('init', function() {
    load_plugin_textdomain(
        'membercore-cli',
        false,
        dirname(plugin_basename(__FILE__)) . '/languages/'
    );
});
