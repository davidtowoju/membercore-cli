<?php

namespace membercore\cli\commands;

use WP_CLI;

/**
 * Reset and re-seed the local site in one command.
 *
 * Native port of .scripts/wp-reset-cspf.sh. Each destructive/bootstrap step
 * (db reset, core install, plugin activate) runs in its own subprocess via
 * {@see \WP_CLI::runcommand()} with 'launch' => true, so rebuilding the very
 * WordPress this command runs inside is safe.
 *
 * Because the command is also registered by the mu-plugin loader, it stays
 * available from any directory even when the membercore-cli plugin itself was
 * deactivated by the db reset.
 */
class Reset
{
    /**
     * Reset the local site: drop & reinstall the DB, activate plugins, seed products and users.
     *
     * ## OPTIONS
     *
     * [--yes]
     * : Skip the destructive-action confirmation prompt.
     *
     * [--admin-user=<user>]
     * : Admin username for the reinstall. Default: admin
     *
     * [--admin-pass=<pass>]
     * : Admin password for the reinstall. Default: pass
     *
     * [--admin-email=<email>]
     * : Admin email for the reinstall. Default: admin@example.test
     *
     * [--first-name=<name>]
     * : Admin first name. Default: Deji
     *
     * [--last-name=<name>]
     * : Admin last name. Default: Towoju
     *
     * [--plugins=<list>]
     * : Space-separated plugin slugs to activate. Defaults to the standard local set.
     *
     * [--users=<count>]
     * : Number of test users to create. Default: 20
     *
     * [--memberships=<ids>]
     * : Comma-separated membership IDs to assign. Defaults to the IDs of the products created in this run.
     *
     * [--membership-probability=<pct>]
     * : Probability (0-100) each user gets a membership. Default: 75
     *
     * [--skip-db-reset]
     * : Keep the existing database (skip db reset + core install).
     *
     * [--skip-plugins]
     * : Do not (re)activate plugins.
     *
     * [--skip-admin-name]
     * : Do not set the admin first/last name.
     *
     * [--skip-products]
     * : Do not create demo membership products.
     *
     * [--skip-users]
     * : Do not create test users.
     *
     * [--skip-stripe]
     * : Do not run stripe-setup.
     *
     * ## EXAMPLES
     *
     *     wp meco reset
     *     wp meco reset --yes
     *     wp meco reset --yes --users=50 --skip-stripe
     *     wp meco reset --yes --skip-db-reset --skip-plugins
     *
     * @when after_wp_load
     */
    public function __invoke($args, $assoc_args)
    {
        $admin_user  = $assoc_args['admin-user'] ?? 'admin';
        $admin_pass  = $assoc_args['admin-pass'] ?? 'pass';
        $admin_email = $assoc_args['admin-email'] ?? 'admin@example.test';
        $first_name  = $assoc_args['first-name'] ?? 'Deji';
        $last_name   = $assoc_args['last-name'] ?? 'Towoju';
        $user_count  = (int) ($assoc_args['users'] ?? 20);
        $probability = (int) ($assoc_args['membership-probability'] ?? 75);
        $memberships = (string) ($assoc_args['memberships'] ?? '');
        $plugins     = $assoc_args['plugins']
            ?? 'metabase-post-user-meta-editor spatie-ray user-switching code-snippets membercore membercore-cli membercore-directory';

        $skip_db_reset   = isset($assoc_args['skip-db-reset']);
        $skip_plugins    = isset($assoc_args['skip-plugins']);
        $skip_admin_name = isset($assoc_args['skip-admin-name']);
        $skip_products   = isset($assoc_args['skip-products']);
        $skip_users      = isset($assoc_args['skip-users']);
        $skip_stripe     = isset($assoc_args['skip-stripe']);

        // Capture site identity from the current install before we tear it down.
        $site_url   = trim((string) $this->run('option get siteurl', true));
        $site_title = trim((string) $this->run('option get blogname', true));

        if ($site_url === '') {
            WP_CLI::error('Could not read the current site URL. Is WordPress installed here?');
        }

        WP_CLI::log("Using site: {$site_title} ({$site_url})");

        if (!isset($assoc_args['yes']) && !$skip_db_reset) {
            WP_CLI::confirm("This will DROP and rebuild the database for {$site_url}. Continue?");
        }

        // 1. Database reset + reinstall.
        if (!$skip_db_reset) {
            WP_CLI::log('Resetting database...');
            $this->run('db reset --yes');

            WP_CLI::log('Reinstalling WordPress...');
            $this->run(sprintf(
                'core install --url=%s --title=%s --admin_user=%s --admin_password=%s --admin_email=%s --skip-email',
                escapeshellarg($site_url),
                escapeshellarg($site_title !== '' ? $site_title : 'Local'),
                escapeshellarg($admin_user),
                escapeshellarg($admin_pass),
                escapeshellarg($admin_email)
            ));
        } else {
            WP_CLI::log('DB reset skipped.');
        }

        // 2. Activate plugins (must happen before any `meco ...` subcommands below).
        if (!$skip_plugins) {
            WP_CLI::log('Activating plugins...');
            $this->run('plugin activate ' . $plugins, false, false);
        } else {
            WP_CLI::log('Plugin activation skipped.');
        }

        // 3. Admin name.
        if (!$skip_admin_name) {
            $admin_ids = explode("\n", trim((string) $this->run('user list --field=ID --role=administrator', true)));
            $admin_id  = trim($admin_ids[0] ?? '');
            if ($admin_id !== '') {
                WP_CLI::log('Setting admin name...');
                $this->run(sprintf('user meta update %s first_name %s', $admin_id, escapeshellarg($first_name)), false, false);
                $this->run(sprintf('user meta update %s last_name %s', $admin_id, escapeshellarg($last_name)), false, false);
            }
        }

        // 4. Products — capture the created IDs so users get assigned real memberships
        //    (fixes the hardcoded 9,10,11,12 in the older wp-reset.sh).
        if (!$skip_products) {
            WP_CLI::log('Creating products...');
            $products = [
                ['Basic Membership',           ['_meco_product_price' => '29.00', '_meco_product_period_type' => 'lifetime', '_meco_product_period' => '1']],
                ['Basic Membership – Monthly', ['_meco_product_price' => '9.00',  '_meco_product_period_type' => 'months',   '_meco_product_period' => '1']],
                ['Pro Membership – Yearly',    ['_meco_product_price' => '99.00', '_meco_product_period_type' => 'years',    '_meco_product_period' => '1']],
                ['Elite Membership – Monthly', ['_meco_product_price' => '19.00', '_meco_product_period_type' => 'months',   '_meco_product_period' => '1']],
            ];

            $created_ids = [];
            foreach ($products as [$title, $meta]) {
                $id = trim((string) $this->run(sprintf(
                    'post create --post_type=membercoreproduct --post_title=%s --post_status=publish --meta_input=%s --porcelain',
                    escapeshellarg($title),
                    escapeshellarg((string) wp_json_encode($meta))
                ), true));

                if ($id !== '') {
                    $created_ids[] = $id;
                }
            }

            if ($memberships === '' && !empty($created_ids)) {
                $memberships = implode(',', $created_ids);
            }

            WP_CLI::log('Created products with IDs: ' . ($memberships !== '' ? $memberships : '(none)'));
        } else {
            WP_CLI::log('Products skipped.');
        }

        // 5. Test users.
        if (!$skip_users) {
            WP_CLI::log('Creating test users...');
            $this->run(sprintf(
                'meco user bulk-create-from-json --count=%d --upload-avatars --skip-existing --memberships=%s --membership-probability=%d --confirm',
                $user_count,
                escapeshellarg($memberships),
                $probability
            ), false, false);
        } else {
            WP_CLI::log('User creation skipped.');
        }

        // 6. Stripe (optional — failure is non-fatal).
        if (!$skip_stripe) {
            WP_CLI::log('Stripe setup (optional)...');
            $this->run('meco stripe-setup', false, false);
        } else {
            WP_CLI::log('Stripe setup skipped.');
        }

        WP_CLI::success('Reset complete.');
    }

    /**
     * Run a wp subcommand in its own process.
     *
     * @param string  $command    The wp command (without the leading `wp`).
     * @param boolean $return     Capture and return stdout instead of streaming it.
     * @param boolean $exit_error Halt the whole reset if the step fails.
     * @return mixed              Captured stdout when $return is true, otherwise null.
     */
    private function run(string $command, bool $return = false, bool $exit_error = true)
    {
        return WP_CLI::runcommand($command, [
            'launch'     => true,
            'return'     => $return,
            'exit_error' => $exit_error,
        ]);
    }
}
