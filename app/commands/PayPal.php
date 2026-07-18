<?php

namespace membercore\cli\commands;

use WP_CLI;

/**
 * PayPal IPN helpers for local development (MemberPress / MemberCore).
 *
 * Replays a PayPal IPN to this site's own MemberPress PayPal notify URL so IPNs
 * can be fired on demand instead of waiting for PayPal to deliver them (which
 * often does not happen promptly against a local/ngrok endpoint). The notify URL
 * is resolved from the site's own PayPal gateway, so there is no need to hunt
 * for the gateway id or hand-build the curl request.
 *
 * Suite-agnostic: resolves `MeprOptions`/`MecoOptions` and the PayPal Standard
 * gateway from whichever suite is active, so it registers as both
 * `wp mepr paypal` and `wp meco paypal`.
 */
class PayPal
{
    /**
     * Send (replay) a PayPal IPN to this site's PayPal notify URL.
     *
     * The IPN body is the raw URL-encoded form data PayPal posts (e.g. copied
     * from the PayPal IPN history / simulator, or a prior request). It is sent
     * verbatim, with PayPal's Content-Type and User-Agent, to the resolved
     * `/mepr/notify/<gateway>/ipn` endpoint.
     *
     * ## OPTIONS
     *
     * [--body=<data>]
     * : The raw IPN body (URL-encoded form data). If omitted, read from --file or STDIN.
     *
     * [--file=<path>]
     * : Read the IPN body from a file instead of --body.
     *
     * [--gateway=<id>]
     * : PayPal gateway id to target. Defaults to the first configured PayPal gateway.
     *
     * [--to=<url>]
     * : Post to this exact URL instead of the gateway's resolved notify URL. Use
     *   this to hit a public tunnel (e.g. an ngrok URL) rather than the local site.
     *   (Named --to because --url is a reserved WP-CLI global flag.)
     *
     * [--print]
     * : Print the resolved notify URL and an equivalent curl command instead of sending.
     *
     * ## EXAMPLES
     *
     *     # Interactive: run it, paste the IPN body at the prompt, press Enter
     *     wp mepr paypal ipn
     *
     *     # Send an IPN body directly
     *     wp mepr paypal ipn --body='txn_type=subscr_payment&subscr_id=I-...&payment_status=Completed&...'
     *
     *     # Pipe a body in (e.g. from the clipboard on macOS)
     *     pbpaste | wp mepr paypal ipn
     *
     *     # From a saved file
     *     wp mepr paypal ipn --file=ipn.txt
     *
     *     # Post to the public tunnel (ngrok) instead of the local site
     *     wp mepr paypal ipn --to=https://xxxx.ngrok-free.dev/mepr/notify/thioe1-3j0/ipn
     *
     *     # Just show the URL + curl command
     *     wp mepr paypal ipn --print
     *
     * @when after_wp_load
     */
    public function ipn($args, $assoc_args)
    {
        $override = (string) \WP_CLI\Utils\get_flag_value($assoc_args, 'to', '');
        $gateway  = '' !== $override
            ? ['id' => '(custom url)', 'url' => $override]
            : $this->resolve_gateway($assoc_args);

        if (\WP_CLI\Utils\get_flag_value($assoc_args, 'print', false)) {
            $body = $this->read_body($assoc_args, false);
            WP_CLI::log('IPN URL: ' . $gateway['url']);
            WP_CLI::log('Gateway: ' . $gateway['id']);
            WP_CLI::log(
                'curl -X POST ' . escapeshellarg($gateway['url'])
                . " -H 'Content-Type: application/x-www-form-urlencoded'"
                . " -H 'User-Agent: PayPal/AU-1.0-1'"
                . ' --data-raw ' . escapeshellarg($body !== '' ? $body : '<IPN body>')
            );
            return;
        }

        $body = $this->read_body($assoc_args, true);

        WP_CLI::log('POSTing IPN → ' . $gateway['url'] . ' (gateway ' . $gateway['id'] . ')');

        $response = wp_remote_post($gateway['url'], [
            'timeout'   => 30,
            'headers'   => [
                'Content-Type' => 'application/x-www-form-urlencoded',
                'User-Agent'   => 'PayPal/AU-1.0-1',
            ],
            // A pre-encoded string body is sent as-is (WP does not re-encode it).
            'body'      => $body,
            // Local dev endpoints commonly use a self-signed certificate.
            'sslverify' => false,
        ]);

        if (is_wp_error($response)) {
            WP_CLI::error($response->get_error_message());
        }

        $code = wp_remote_retrieve_response_code($response);
        $out  = trim((string) wp_remote_retrieve_body($response));

        WP_CLI::log('HTTP ' . $code);
        if ('' !== $out) {
            WP_CLI::log($out);
        }

        if ((int) $code >= 400) {
            WP_CLI::error('IPN endpoint returned HTTP ' . $code . '.');
        }

        WP_CLI::success('IPN sent.');
    }

    /**
     * Reads the IPN body from --body, --file, or STDIN.
     *
     * @param  array   $assoc_args Command flags.
     * @param  boolean $required   Whether to error when no body is found.
     * @return string
     */
    private function read_body($assoc_args, $required)
    {
        $body = (string) \WP_CLI\Utils\get_flag_value($assoc_args, 'body', '');

        if ('' === $body) {
            $file = (string) \WP_CLI\Utils\get_flag_value($assoc_args, 'file', '');
            if ('' !== $file) {
                if (!is_readable($file)) {
                    WP_CLI::error("Cannot read file: {$file}");
                }
                $body = (string) file_get_contents($file);
            } elseif (defined('STDIN') && !stream_isatty(STDIN)) {
                // Piped input (e.g. `pbpaste | wp mepr paypal ipn`).
                $body = (string) stream_get_contents(STDIN);
            } elseif ($required && defined('STDIN')) {
                // Interactive: prompt for a pasted body on one line.
                WP_CLI::log('Paste the IPN body, then press Enter:');
                $body = (string) fgets(STDIN);
            }
        }

        $body = trim($body);

        if ('' === $body && $required) {
            WP_CLI::error('No IPN body provided. Use --body=<data>, --file=<path>, or pipe it via STDIN.');
        }

        return $body;
    }

    /**
     * Resolves the target PayPal gateway's id and IPN notify URL.
     *
     * @param  array $assoc_args Command flags (--gateway).
     * @return array{id:string,url:string}
     */
    private function resolve_gateway($assoc_args)
    {
        $options_class = $this->options_class();
        $options       = $options_class::fetch();
        $wanted        = (string) \WP_CLI\Utils\get_flag_value($assoc_args, 'gateway', '');

        $found = null;
        foreach ((array) $options->integrations as $id => $settings) {
            if (!is_array($settings) || stripos((string) ($settings['gateway'] ?? ''), 'PayPal') === false) {
                continue;
            }
            if ('' !== $wanted && $wanted !== $id) {
                continue;
            }
            $found = $id;
            // Prefer the Standard gateway (the one that receives classic IPNs).
            if (stripos((string) $settings['gateway'], 'Standard') !== false) {
                break;
            }
        }

        if (null === $found) {
            WP_CLI::error(
                '' !== $wanted
                    ? "No PayPal gateway with id {$wanted}."
                    : 'No PayPal gateway is configured on this site.'
            );
        }

        $pm = $options->payment_method($found);
        if (!is_object($pm) || !method_exists($pm, 'notify_url')) {
            WP_CLI::error("Could not load the PayPal gateway object for {$found}.");
        }

        return [
            'id'  => $found,
            'url' => $pm->notify_url('ipn'),
        ];
    }

    /**
     * Resolves the active suite's options class (MemberPress or MemberCore).
     *
     * @return string
     */
    private function options_class()
    {
        foreach (['MeprOptions', 'MecoOptions'] as $class) {
            if (class_exists($class)) {
                return $class;
            }
        }

        WP_CLI::error('Neither MemberPress nor MemberCore is available.');
    }
}
