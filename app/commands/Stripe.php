<?php

namespace membercore\cli\commands;

use MecoOptions;
use WP_CLI;

/**
 * Stripe local-development helpers for MemberCore.
 *
 * Wraps the Stripe CLI so webhooks reach this site's MemberCore Stripe endpoint
 * without hunting for the gateway id, webhook URL, or the sandbox key by hand.
 * All three are resolved from the site's own Stripe settings.
 *
 * The key gotcha this solves: `stripe listen` forwards events for whatever
 * account `stripe login` configured, which is often a *different* sandbox than
 * the site's Stripe keys point to — so site payments never reach the local
 * webhook. This scopes the CLI to the site's own secret key so they match.
 */
class Stripe
{
    /**
     * Forward Stripe webhooks to this site's MemberCore Stripe endpoint.
     *
     * Runs `stripe listen`, scoped (via STRIPE_API_KEY) to the site's own
     * Stripe secret key so delivered events match the sandbox/account the site
     * is configured with. Blocks until Ctrl+C, streaming the CLI output.
     *
     * ## OPTIONS
     *
     * [--gateway=<id>]
     * : Stripe gateway id to target. Defaults to the first configured Stripe gateway.
     *
     * [--live]
     * : Use the live secret key instead of the test key.
     *
     * [--print]
     * : Print the resolved webhook URL and equivalent command instead of running it.
     *
     * ## EXAMPLES
     *
     *     # Start forwarding webhooks to this site
     *     wp meco stripe listen
     *
     *     # Just show the webhook URL + command
     *     wp meco stripe listen --print
     *
     * @when after_wp_load
     */
    public function listen($args, $assoc_args)
    {
        $gateway = $this->resolve_gateway($assoc_args);
        $bin     = $this->stripe_bin();

        if (\WP_CLI\Utils\get_flag_value($assoc_args, 'print', false)) {
            WP_CLI::log('Webhook URL: ' . $gateway['url']);
            WP_CLI::log('Gateway:     ' . $gateway['id'] . ($gateway['live'] ? ' (live)' : ' (test)'));
            $prefix = $gateway['key'] ? ('STRIPE_API_KEY=' . $gateway['key'] . ' ') : '';
            WP_CLI::log('Command:     ' . $prefix . $bin . ' listen --skip-verify --forward-to ' . $gateway['url']);
            if (! $gateway['key']) {
                WP_CLI::warning('No stored secret key for this gateway (Connect?); the CLI will use whatever `stripe login` configured.');
            }
            return;
        }

        if ($gateway['key']) {
            // Pass the key via the environment so it never appears in the process arg list.
            putenv('STRIPE_API_KEY=' . $gateway['key']);
        } else {
            WP_CLI::warning('No stored secret key for this gateway; using the Stripe CLI\'s configured account.');
        }

        WP_CLI::log('Forwarding Stripe webhooks → ' . $gateway['url'] . ' (Ctrl+C to stop)');

        $exit = 0;
        passthru(escapeshellarg($bin) . ' listen --skip-verify --forward-to ' . escapeshellarg($gateway['url']), $exit);

        if (0 !== $exit) {
            WP_CLI::halt($exit);
        }
    }

    /**
     * Print this site's MemberCore Stripe webhook (notify) URL.
     *
     * ## OPTIONS
     *
     * [--gateway=<id>]
     * : Stripe gateway id. Defaults to the first configured Stripe gateway.
     *
     * ## EXAMPLES
     *
     *     wp meco stripe webhook-url
     *
     * @when after_wp_load
     * @subcommand webhook-url
     */
    public function webhook_url($args, $assoc_args)
    {
        $gateway = $this->resolve_gateway($assoc_args);
        WP_CLI::log($gateway['url']);
    }

    /**
     * Re-send a past Stripe event to this site, scoped to the site's key.
     *
     * Useful for replaying a payment's webhook (find the evt_... id with
     * `stripe events list`). Requires `stripe listen` to be running.
     *
     * ## OPTIONS
     *
     * <event>
     * : The evt_... id to resend.
     *
     * [--gateway=<id>]
     * : Stripe gateway id.
     *
     * [--live]
     * : Use the live secret key instead of the test key.
     *
     * ## EXAMPLES
     *
     *     wp meco stripe resend evt_3Tnfe9Bgydr26RUS0tOqhCG5
     *
     * @when after_wp_load
     */
    public function resend($args, $assoc_args)
    {
        $event = isset($args[0]) ? trim((string) $args[0]) : '';
        if ('' === $event) {
            WP_CLI::error('Provide an event id, e.g. wp meco stripe resend evt_123');
        }

        $gateway = $this->resolve_gateway($assoc_args);
        $bin     = $this->stripe_bin();

        if ($gateway['key']) {
            putenv('STRIPE_API_KEY=' . $gateway['key']);
        }

        $exit = 0;
        passthru(escapeshellarg($bin) . ' events resend ' . escapeshellarg($event), $exit);

        if (0 !== $exit) {
            WP_CLI::halt($exit);
        }
    }

    /**
     * Resolves the target Stripe gateway's id, webhook URL, and secret key.
     *
     * @param  array $assoc_args Command flags (--gateway, --live).
     * @return array{id:string,url:string,key:string,live:bool}
     */
    private function resolve_gateway($assoc_args)
    {
        if (! class_exists('MecoOptions')) {
            WP_CLI::error('MemberCore is not available.');
        }

        $options = MecoOptions::fetch();
        $wanted  = (string) \WP_CLI\Utils\get_flag_value($assoc_args, 'gateway', '');
        $live    = (bool) \WP_CLI\Utils\get_flag_value($assoc_args, 'live', false);

        $found = null;
        foreach ((array) $options->integrations as $id => $settings) {
            if (! is_array($settings) || 'MecoStripeGateway' !== ($settings['gateway'] ?? '')) {
                continue;
            }
            if ('' !== $wanted && $wanted !== $id) {
                continue;
            }
            $found = [$id, $settings];
            break;
        }

        if (null === $found) {
            WP_CLI::error(
                '' !== $wanted
                    ? "No Stripe gateway with id {$wanted}."
                    : 'No Stripe gateway is configured on this site.'
            );
        }

        list($id, $settings) = $found;

        $pm = $options->payment_method($id);
        if (! is_object($pm) || ! method_exists($pm, 'notify_url')) {
            WP_CLI::error("Could not load the Stripe gateway object for {$id}.");
        }

        $mode = $live ? 'live' : 'test';
        $key  = isset($settings['api_keys'][$mode]['secret'])
            ? trim((string) $settings['api_keys'][$mode]['secret'])
            : '';

        return [
            'id'   => $id,
            'url'  => $pm->notify_url('whk'),
            'key'  => $key,
            'live' => $live,
        ];
    }

    /**
     * Locates the Stripe CLI binary (STRIPE_BIN env, PATH, then common paths).
     *
     * @return string
     */
    private function stripe_bin()
    {
        $env = getenv('STRIPE_BIN');
        if ($env) {
            return $env;
        }

        $which = trim((string) shell_exec('command -v stripe 2>/dev/null'));
        if ('' !== $which) {
            return $which;
        }

        foreach (['/opt/homebrew/bin/stripe', '/usr/local/bin/stripe'] as $path) {
            if (is_executable($path)) {
                return $path;
            }
        }

        WP_CLI::error('Stripe CLI not found. Install it (e.g. `brew install stripe/stripe-cli/stripe`) or set STRIPE_BIN.');
    }
}
