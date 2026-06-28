<?php

namespace membercore\cli\commands;

use MecoCoreLaunchRollout;
use WP_CLI;

/**
 * CoreLaunch pipeline toggle commands.
 *
 * Quick way to flip a Local site between the legacy CoreLaunch chrome and
 * the new unified pipeline for visual comparison. Writes to the same option
 * (meco_corelaunch_unified_decision) the admin notice + switch-back button
 * use, so the CLI and the admin UI stay in sync.
 */
class CoreLaunch
{
    /**
     * Show the current CoreLaunch pipeline state.
     *
     * Prints one of: `unified`, `legacy`, or `null` (no decision recorded —
     * site falls back to whatever the rollout default is).
     *
     * ## EXAMPLES
     *
     *     wp meco corelaunch status
     *
     * @when after_wp_load
     */
    public function status($args, $assoc_args)
    {
        if (! $this->require_rollout()) {
            return;
        }

        $decision = MecoCoreLaunchRollout::decision();
        $label    = null === $decision ? 'null (no decision)' : $decision;

        WP_CLI::log('CoreLaunch pipeline: ' . $label);
    }

    /**
     * Switch the site to the unified CoreLaunch pipeline.
     *
     * ## EXAMPLES
     *
     *     wp meco corelaunch unified
     *
     * @when after_wp_load
     */
    public function unified($args, $assoc_args)
    {
        if (! $this->require_rollout()) {
            return;
        }

        MecoCoreLaunchRollout::record_unified();
        WP_CLI::success('CoreLaunch is now on the UNIFIED pipeline.');
    }

    /**
     * Switch the site back to the legacy CoreLaunch chrome.
     *
     * ## EXAMPLES
     *
     *     wp meco corelaunch legacy
     *
     * @when after_wp_load
     */
    public function legacy($args, $assoc_args)
    {
        if (! $this->require_rollout()) {
            return;
        }

        MecoCoreLaunchRollout::record_legacy();
        WP_CLI::success('CoreLaunch is now on the LEGACY pipeline.');
    }

    /**
     * Turn the new CoreLaunch architecture ON (alias of `unified`).
     *
     * Records the unified decision directly, bypassing the admin opt-in
     * notice. Provided because the decision is sticky — once recorded,
     * toggling the per-template settings will not re-show the opt-in notice
     * (the notice only arms while no decision is recorded), so this is the
     * quickest way to switch a site on.
     *
     * ## EXAMPLES
     *
     *     wp meco corelaunch on
     *
     * @when after_wp_load
     */
    public function on($args, $assoc_args)
    {
        $this->unified($args, $assoc_args);
    }

    /**
     * Turn the new CoreLaunch architecture OFF (alias of `legacy`).
     *
     * Records the legacy decision, routing the site back through the legacy
     * CoreLaunch chrome. To instead clear the decision entirely (and let the
     * opt-in notice re-arm when all per-template toggles are off), use
     * `wp meco corelaunch reset`.
     *
     * ## EXAMPLES
     *
     *     wp meco corelaunch off
     *
     * @when after_wp_load
     */
    public function off($args, $assoc_args)
    {
        $this->legacy($args, $assoc_args);
    }

    /**
     * Flip the CoreLaunch pipeline between unified and legacy.
     *
     * If currently `unified` → switches to `legacy`. Anything else
     * (legacy or null) → switches to `unified`. Designed for fast back-
     * and-forth visual comparison during development.
     *
     * ## EXAMPLES
     *
     *     wp meco corelaunch toggle
     *
     * @when after_wp_load
     */
    public function toggle($args, $assoc_args)
    {
        if (! $this->require_rollout()) {
            return;
        }

        $current = MecoCoreLaunchRollout::decision();

        if (MecoCoreLaunchRollout::UNIFIED === $current) {
            MecoCoreLaunchRollout::record_legacy();
            WP_CLI::success('CoreLaunch flipped: unified → LEGACY.');
            return;
        }

        MecoCoreLaunchRollout::record_unified();
        $previous_label = null === $current ? 'null' : 'legacy';
        WP_CLI::success(sprintf('CoreLaunch flipped: %s → UNIFIED.', $previous_label));
    }

    /**
     * Clear the recorded CoreLaunch decision.
     *
     * Returns the site to the no-decision state — the rollout logic on the
     * next request decides automatically (fresh-install detection, etc.).
     *
     * ## EXAMPLES
     *
     *     wp meco corelaunch reset
     *
     * @when after_wp_load
     */
    public function reset($args, $assoc_args)
    {
        if (! $this->require_rollout()) {
            return;
        }

        MecoCoreLaunchRollout::reset();
        WP_CLI::success('CoreLaunch decision cleared. Next request will auto-decide.');
    }

    /**
     * Guard that MecoCoreLaunchRollout is available — i.e. MemberCore is
     * loaded and at a version that ships the unified pipeline. Without it,
     * every other command in this class would fatal on the static call.
     *
     * @return boolean True when the dependency is available.
     */
    private function require_rollout()
    {
        if (! class_exists('MecoCoreLaunchRollout')) {
            WP_CLI::error(
                'MecoCoreLaunchRollout is not available. '
                . 'Ensure MemberCore is active and includes the unified-pipeline build.'
            );
            return false;
        }

        return true;
    }
}
