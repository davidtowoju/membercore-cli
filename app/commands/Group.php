<?php

namespace membercore\cli\commands;

use WP_CLI;
use MeprGroup;
use MeprProduct;

/**
 * MemberPress group fixtures for local testing.
 *
 * Creates a `memberpressgroup` and attaches memberships to it — a one-shot
 * fixture for testing group-scoped features (e.g. the Referral Program, which is
 * configured per group). Standalone by design: it is NOT part of `meco reset`.
 */
class Group
{
    /**
     * Allowed billing period types for generated memberships.
     *
     * @var string[]
     */
    private const PERIOD_TYPES = ['lifetime', 'months', 'years'];

    /**
     * Create a MemberPress group and attach memberships to it.
     *
     * Either attach existing memberships with --memberships, or let the command
     * generate a set of demo memberships with --count. A membership belongs to
     * only one group at a time, so attaching an existing membership moves it out
     * of any group it was previously in.
     *
     * ## OPTIONS
     *
     * [--name=<name>]
     * : Title for the new group. Default: "Referral Test Group".
     *
     * [--memberships=<ids>]
     * : Comma-separated existing membership (product) IDs to attach. When set,
     * --count is ignored.
     *
     * [--count=<n>]
     * : Number of demo memberships to create and attach when --memberships is
     * not given. Default: 3.
     *
     * [--price=<price>]
     * : Base price for the first generated membership; each subsequent tier adds
     * this amount. Default: 99.00.
     *
     * [--period-type=<type>]
     * : Billing period for generated memberships: lifetime, months, or years.
     * Default: years.
     *
     * [--yes]
     * : Skip the confirmation prompt.
     *
     * [--porcelain]
     * : Output only the new group ID.
     *
     * ## EXAMPLES
     *
     *     wp mepr group create
     *     wp mepr group create --name="Pro Tiers" --count=2 --period-type=months
     *     wp mepr group create --memberships=12,15 --yes
     *
     * @when after_wp_load
     */
    public function create($args, $assoc_args)
    {
        if (!class_exists('MeprGroup') || !class_exists('MeprProduct')) {
            WP_CLI::error('MemberPress is not active; cannot create a group.');
            return;
        }

        $name        = (string) ($assoc_args['name'] ?? 'Referral Test Group');
        $porcelain   = isset($assoc_args['porcelain']);
        $confirm     = isset($assoc_args['yes']);
        $period_type = (string) ($assoc_args['period-type'] ?? 'years');
        $price       = (float) ($assoc_args['price'] ?? 99.00);

        if (!in_array($period_type, self::PERIOD_TYPES, true)) {
            WP_CLI::error('Invalid --period-type. Allowed: ' . implode(', ', self::PERIOD_TYPES) . '.');
            return;
        }

        // Resolve the memberships to attach: existing IDs, or a demo set to create.
        $existing_ids = [];
        $create_count = 0;

        if (!empty($assoc_args['memberships'])) {
            $existing_ids = array_filter(array_map('intval', explode(',', (string) $assoc_args['memberships'])));
            foreach ($existing_ids as $id) {
                if (get_post_type($id) !== MeprProduct::$cpt) {
                    WP_CLI::error("ID {$id} is not a MemberPress membership.");
                    return;
                }
            }
        } else {
            $create_count = max(1, (int) ($assoc_args['count'] ?? 3));
        }

        if (!$confirm && !$porcelain) {
            $what = $existing_ids
                ? count($existing_ids) . ' existing membership(s)'
                : "{$create_count} new demo membership(s)";
            WP_CLI::confirm("Create group \"{$name}\" and attach {$what}?");
        }

        // 1. Create the group.
        $group             = new MeprGroup();
        $group->post_title = $name;
        $group->post_status = 'publish';
        $group->store();

        if (empty($group->ID)) {
            WP_CLI::error('Failed to create the group.');
            return;
        }

        if (!$porcelain) {
            WP_CLI::log("Created group \"{$name}\" (ID: {$group->ID}).");
        }

        // 2. Generate demo memberships if none were supplied.
        if (!$existing_ids) {
            $tiers = ['Silver', 'Gold', 'Platinum', 'Diamond', 'Titanium'];
            for ($i = 0; $i < $create_count; ++$i) {
                $tier              = $tiers[$i] ?? ('Tier ' . ($i + 1));
                $product           = new MeprProduct();
                $product->post_title = "{$name} – {$tier}";
                $product->post_status = 'publish';
                $product->price      = $price * ($i + 1);
                $product->period     = 1;
                $product->period_type = $period_type;
                $product->store();
                $existing_ids[] = (int) $product->ID;

                if (!$porcelain) {
                    WP_CLI::log("  Created membership \"{$product->post_title}\" (ID: {$product->ID}) - \${$product->price}.");
                }
            }
        }

        // 3. Attach each membership to the group (product-side linkage).
        $order = 0;
        foreach ($existing_ids as $product_id) {
            $product              = new MeprProduct($product_id);
            $product->group_id    = $group->ID;
            $product->group_order = $order;
            $product->store();
            ++$order;

            if (!$porcelain) {
                WP_CLI::log("  Attached membership \"{$product->post_title}\" (ID: {$product_id}) to the group.");
            }
        }

        if ($porcelain) {
            WP_CLI::line((string) $group->ID);
            return;
        }

        WP_CLI::log('Edit: ' . admin_url("post.php?post={$group->ID}&action=edit"));
        WP_CLI::success("Group ready with " . count($existing_ids) . ' membership(s).');
    }
}
