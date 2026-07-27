<?php

namespace membercore\cli\commands;

use WP_CLI;

/**
 * Activate a MemberPress / MemberCore mothership license key.
 *
 * Standalone helper: `wp meco license --key=...` / `wp mepr license --key=...`.
 * The key is never stored in this repo — pass it at invoke time.
 */
class License
{
    /**
     * Activate (or store) a MemberPress / MemberCore license key.
     *
     * Tries a real mothership activation when the suite is loaded. If the API
     * call fails, the key is still written to options so the admin UI shows it.
     *
     * ## OPTIONS
     *
     * --key=<key>
     * : License key to apply (required).
     *
     * ## EXAMPLES
     *
     *     wp meco license --key=xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx
     *     wp mepr license --key=xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx
     *
     * @when after_wp_load
     */
    public function __invoke($args, $assoc_args)
    {
        $key = (string) ($assoc_args['key'] ?? '');
        if ($key === '') {
            WP_CLI::error('Missing required --key=<license-key>.');
        }

        $applied = false;

        if (function_exists('memberpress') && class_exists('MeprOptions')) {
            $this->apply_suite(
                'MemberPress',
                $key,
                static function () {
                    return memberpress()->container()->get(
                        \MemberPress\GroundLevel\Mothership\Manager\LicenseManager::class
                    );
                },
                static function () {
                    return \MeprUtils::site_domain();
                },
                static function ($license_key) {
                    $opts                     = \MeprOptions::fetch();
                    $opts->mothership_license = $license_key;
                    $opts->store(false);
                    update_option('mepr_activated', true);
                }
            );
            $applied = true;
        }

        if (function_exists('membercore') && class_exists('MecoOptions')) {
            $this->apply_suite(
                'MemberCore',
                $key,
                static function () {
                    return membercore()->container()->get(
                        \MemberCore\GroundLevel\Mothership\Manager\LicenseManager::class
                    );
                },
                static function () {
                    return \MecoUtils::site_domain();
                },
                static function ($license_key) {
                    $opts                     = \MecoOptions::fetch();
                    $opts->mothership_license = $license_key;
                    $opts->store(false);
                    update_option('meco_activated', true);
                }
            );
            $applied = true;
        }

        if (!$applied) {
            WP_CLI::error('Neither MemberPress nor MemberCore is active.');
        }

        WP_CLI::success('License step complete.');
    }

    /**
     * Activate via LicenseManager, falling back to a local options write.
     *
     * @param string   $label      Suite label for log lines.
     * @param string   $key        License key.
     * @param callable $get_lm     Returns LicenseManager.
     * @param callable $get_domain Returns activation domain.
     * @param callable $store      Stores the key locally on failure.
     */
    private function apply_suite(string $label, string $key, callable $get_lm, callable $get_domain, callable $store): void
    {
        try {
            $result = $get_lm()->activateLicense($key, $get_domain());
            if ($result->isSuccess()) {
                WP_CLI::log("{$label} license activated.");
                return;
            }

            $store($key);
            WP_CLI::warning("{$label} license stored locally (activation failed: {$result->getMessage()}).");
        } catch (\Throwable $e) {
            $store($key);
            WP_CLI::warning("{$label} license stored locally (activation error: {$e->getMessage()}).");
        }
    }
}
