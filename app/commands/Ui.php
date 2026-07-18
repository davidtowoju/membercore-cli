<?php

namespace membercore\cli\commands;

use PhpSchool\CliMenu\CliMenu;
use PhpSchool\CliMenu\Builder\CliMenuBuilder;

class Ui
{
    public function __invoke($args, $assoc_args)
    {
        $this->buildMenu()->open();
    }

    private function buildMenu(): CliMenu
    {
        return (new CliMenuBuilder)
            ->setTitle('MemberCore CLI v' . MEMBERCORE_CLI_VERSION)
            ->setBackgroundColour('default')
            ->setForegroundColour('default')
            ->setWidth(80)
            ->setPadding(2)
            ->setMargin(2)
            ->modifyMenu(fn($menu) => $menu->setExitButtonText('Exit'))
            ->addSubMenu('📦 Membership', fn($b) => $this->buildSubMenu($b, 'membership'))
            ->addSubMenu('👤 User', fn($b) => $this->buildSubMenu($b, 'user'))
            ->addSubMenu('💳 Transaction', fn($b) => $this->buildSubMenu($b, 'transaction'))
            ->addSubMenu('📋 Directory', fn($b) => $this->buildSubMenu($b, 'directory'))
            ->addSubMenu('🔧 System', fn($b) => $this->buildBaseMenu($b))
            ->addSubMenu('📚 Courses', fn($b) => $this->buildSubMenu($b, 'courses'))
            ->addSubMenu('🎓 Coaching', fn($b) => $this->buildSubMenu($b, 'coaching'))
            ->addSubMenu('💬 Connect', fn($b) => $this->buildSubMenu($b, 'connect'))
            ->addSubMenu('◎ Circles', fn($b) => $this->buildSubMenu($b, 'circles'))
            ->addSubMenu('⚡ Snippets', fn($b) => $this->buildSubMenu($b, 'snippet'))
            ->addSubMenu('💳 Stripe Setup', fn($b) => $this->buildSubMenu($b, 'stripe'))
            ->addLineBreak('-')
            ->addItem('🔍 Run Custom WP-CLI Command', fn() => $this->runCustomCommand())
            ->build();
    }

    private function buildSubMenu(CliMenuBuilder $b, string $group): void
    {
        $b->setTitle("MemberCore CLI › {$group}")
          ->modifyMenu(fn($m) => $m->setExitButtonText('Back'));

        $commands = $this->getCommandsForGroup($group);
        foreach ($commands as $cmd) {
            $b->addItem($cmd['label'], fn() => $this->runCommandWizard($group, $cmd));
        }
    }

    private function buildBaseMenu(CliMenuBuilder $b): void
    {
        $b->setTitle('MemberCore CLI › System')
          ->modifyMenu(fn($m) => $m->setExitButtonText('Back'))
          ->addItem('🔄 fresh — Reset/truncate tables', fn() => $this->runCommandWizard('system', ['slug' => 'meco fresh', 'label' => 'fresh', 'args' => ['[model...]'], 'options' => ['dry-run' => 'flag', 'confirm' => 'flag', 'prefixes' => 'text', 'include-posts' => 'flag']]))
          ->addItem('ℹ️  info — System information', fn() => $this->runDirect('meco info'))
          ->addItem('📋 setup-memberships — Demo products', fn() => $this->runCommandWizard('system', ['slug' => 'meco setup_memberships', 'label' => 'setup-memberships', 'args' => [], 'options' => ['dry-run' => 'flag', 'confirm' => 'flag']]))
          ->addItem('📋 list — List all commands', fn() => $this->runDirect('meco list'));
    }

    private function getCommandsForGroup(string $group): array
    {
        $map = [
            'membership' => [
                ['slug' => 'meco membership list', 'label' => '📋 list — List memberships', 'args' => [], 'options' => ['format' => 'text', 'fields' => 'text']],
                ['slug' => 'meco membership assign', 'label' => '➕ assign — Assign membership', 'args' => ['<user_id>', '<membership_id>'], 'options' => ['random' => 'flag', 'amount' => 'text', 'expires' => 'text', 'gateway' => 'text', 'dry-run' => 'flag']],
                ['slug' => 'meco membership remove', 'label' => '➖ remove — Remove membership', 'args' => ['<user_id>', '<membership_id>'], 'options' => ['dry-run' => 'flag']],
                ['slug' => 'meco membership remove-all', 'label' => '🗑️ remove-all — Remove all from user', 'args' => ['<user_id>'], 'options' => ['dry-run' => 'flag']],
                ['slug' => 'meco membership info', 'label' => 'ℹ️  info — Membership details', 'args' => ['<membership_id>'], 'options' => ['users' => 'flag']],
                ['slug' => 'meco membership bulk-assign', 'label' => '📦 bulk-assign — Bulk assign', 'args' => ['<membership_id>'], 'options' => ['users' => 'text', 'role' => 'text', 'dry-run' => 'flag']],
            ],
            'user' => [
                ['slug' => 'meco user info', 'label' => 'ℹ️  info — User info', 'args' => ['<user_id>'], 'options' => ['memberships' => 'flag', 'transactions' => 'flag']],
                ['slug' => 'meco user create', 'label' => '➕ create — Create user', 'args' => ['<username>', '<email>'], 'options' => ['password' => 'text', 'role' => 'text', 'membership' => 'text', 'first-name' => 'text', 'last-name' => 'text', 'display-name' => 'text', 'send-email' => 'flag']],
                ['slug' => 'meco user bulk-create', 'label' => '📦 bulk-create — Bulk create', 'args' => ['<count>'], 'options' => ['prefix' => 'text', 'domain' => 'text', 'role' => 'text', 'memberships' => 'text', 'membership-probability' => 'text', 'batch-size' => 'text', 'start-from' => 'text', 'dry-run' => 'flag', 'send-emails' => 'flag']],
                ['slug' => 'meco user bulk-create-from-json', 'label' => '📄 bulk-create-from-json', 'args' => [], 'options' => ['json-file' => 'text', 'count' => 'text', 'domain' => 'text', 'role' => 'text', 'memberships' => 'text', 'membership-probability' => 'text', 'batch-size' => 'text', 'dry-run' => 'flag', 'send-emails' => 'flag', 'upload-avatars' => 'flag', 'skip-existing' => 'flag', 'randomize' => 'flag', 'confirm' => 'flag']],
                ['slug' => 'meco user update-from-json', 'label' => '🔄 update-from-json', 'args' => [], 'options' => ['json-file' => 'text', 'match-by' => 'text', 'upload-avatars' => 'flag', 'dry-run' => 'flag', 'confirm' => 'flag']],
                ['slug' => 'meco user list', 'label' => '📋 list — List users', 'args' => [], 'options' => ['role' => 'text', 'membership' => 'text', 'format' => 'text', 'fields' => 'text', 'limit' => 'text']],
                ['slug' => 'meco user delete', 'label' => '🗑️ delete — Delete user', 'args' => ['<user_id>'], 'options' => ['reassign' => 'text', 'yes' => 'flag']],
            ],
            'transaction' => [
                ['slug' => 'meco transaction expire', 'label' => '⏰ expire — Expire transactions', 'args' => ['<transaction_id>...'], 'options' => []],
            ],
            'directory' => [
                ['slug' => 'meco directory enroll', 'label' => '📋 enroll — Enroll users', 'args' => ['<directory_id>'], 'options' => ['dry-run' => 'flag']],
                ['slug' => 'meco directory sync', 'label' => '🔄 sync — Sync directory', 'args' => ['<directory_id>'], 'options' => ['dry-run' => 'flag']],
                ['slug' => 'meco directory sync-all', 'label' => '🔄 sync-all — Sync all', 'args' => [], 'options' => ['dry-run' => 'flag']],
                ['slug' => 'meco directory unenroll-all', 'label' => '🗑️ unenroll-all', 'args' => ['[<directory_id>]'], 'options' => ['dry-run' => 'flag', 'confirm' => 'flag']],
                ['slug' => 'meco directory stats', 'label' => '📊 stats — Enrollment stats', 'args' => [], 'options' => []],
                ['slug' => 'meco directory users', 'label' => '👥 users — List enrolled users', 'args' => ['<directory_id>'], 'options' => ['status' => 'text', 'format' => 'text']],
                ['slug' => 'meco directory update-enrollment-counts', 'label' => '🔢 update-enrollment-counts', 'args' => [], 'options' => []],
                ['slug' => 'meco jobs status', 'label' => '📊 jobs status — Queue status', 'args' => [], 'options' => ['status' => 'text', 'class' => 'text', 'format' => 'text']],
                ['slug' => 'meco jobs watch', 'label' => '👁️ jobs watch — Watch queue', 'args' => [], 'options' => ['interval' => 'text', 'changes-only' => 'flag', 'status' => 'text', 'class' => 'text']],
                ['slug' => 'meco jobs inspect', 'label' => '🔍 jobs inspect — Inspect job', 'args' => ['<job_id>'], 'options' => ['table' => 'text']],
                ['slug' => 'meco jobs clear', 'label' => '🧹 jobs clear — Clear queue', 'args' => [], 'options' => ['status' => 'text', 'class' => 'text', 'older-than' => 'text', 'dry-run' => 'flag']],
                ['slug' => 'meco jobs retry', 'label' => '🔄 jobs retry — Retry failed', 'args' => ['[<job_id>]'], 'options' => ['class' => 'text', 'limit' => 'text', 'dry-run' => 'flag']],
            ],
            'courses' => [
                ['slug' => 'mpcs create_courses', 'label' => '📚 create-courses', 'args' => [], 'options' => ['count' => 'text']],
                ['slug' => 'mpcs create_sections', 'label' => '📖 create-sections', 'args' => ['<course_id>'], 'options' => ['count' => 'text', 'lessons' => 'text']],
            ],
            'coaching' => [
                ['slug' => 'mcch seed', 'label' => '🌱 seed — Seed programs', 'args' => [], 'options' => ['programs' => 'text', 'assign-memberships' => 'flag', 'memberships-per-program' => 'text']],
                ['slug' => 'mcch sync-enrollments', 'label' => '🔄 sync-enrollments', 'args' => [], 'options' => ['membership' => 'text', 'dry-run' => 'flag']],
                ['slug' => 'mcch toggle-rl', 'label' => '🔁 toggle-rl — Toggle ReadyLaunch', 'args' => [], 'options' => []],
                ['slug' => 'mcch reset', 'label' => '🔄 reset progress — Reset tables', 'args' => [], 'options' => []],
                ['slug' => 'mcch reset-programs', 'label' => '🗑️ reset-programs', 'args' => [], 'options' => ['id' => 'text']],
                ['slug' => 'mcch reset-options', 'label' => '⚙️ reset-options', 'args' => [], 'options' => []],
                ['slug' => 'mcch backup_messages', 'label' => '💾 backup-messages', 'args' => [], 'options' => ['file' => 'text']],
                ['slug' => 'mcch restore_messages', 'label' => '📂 restore-messages', 'args' => [], 'options' => ['file' => 'text', 'truncate' => 'flag']],
            ],
            'connect' => [
                ['slug' => 'mccon seed', 'label' => '🌱 seed — Seed messaging data', 'args' => [], 'options' => ['rooms' => 'text', 'messages-per-room' => 'text', 'participants-per-room' => 'text', 'source-type' => 'text', 'user-id' => 'text', 'with-coachkit' => 'flag']],
                ['slug' => 'mccon clear', 'label' => '🗑️ clear — Clear all data', 'args' => [], 'options' => ['confirm' => 'flag']],
                ['slug' => 'mccon sync-names', 'label' => '🔄 sync-names — Sync display names', 'args' => [], 'options' => ['source-type' => 'text']],
                ['slug' => 'mccon populate-messages', 'label' => '💬 populate-messages', 'args' => [], 'options' => ['messages-per-user' => 'text', 'context' => 'text', 'scope' => 'text']],
                ['slug' => 'mccon migrate', 'label' => '🚚 migrate — Migrate from CoachKit', 'args' => [], 'options' => ['force' => 'flag', 'dry-run' => 'flag']],
            ],
            'circles' => [
                ['slug' => 'mccirc create', 'label' => '➕ create — Create circle', 'args' => [], 'options' => ['title' => 'text', 'description' => 'text', 'creator' => 'text', 'status' => 'text', 'members' => 'text']],
                ['slug' => 'mccirc add-member', 'label' => '👤 add-member', 'args' => ['<circle_id>', '<user_id>'], 'options' => ['role' => 'text', 'status' => 'text']],
                ['slug' => 'mccirc list', 'label' => '📋 list — List circles', 'args' => [], 'options' => ['format' => 'text', 'fields' => 'text']],
                ['slug' => 'mccirc list-members', 'label' => '👥 list-members', 'args' => ['<circle_id>'], 'options' => ['format' => 'text']],
                ['slug' => 'mccirc delete', 'label' => '🗑️ delete — Delete circle', 'args' => ['<circle_id>'], 'options' => ['force' => 'flag']],
                ['slug' => 'mccirc truncate', 'label' => '💥 truncate — Delete all circles', 'args' => [], 'options' => ['confirm' => 'flag']],
                ['slug' => 'mccirc seed', 'label' => '🌱 seed — Seed circles', 'args' => [], 'options' => ['count' => 'text', 'members' => 'text']],
            ],
            'snippet' => [
                ['slug' => 'mcdir snippet create', 'label' => '➕ create — Create snippet', 'args' => ['<title>'], 'options' => ['code' => 'text', 'scope' => 'text', 'active' => 'text', 'description' => 'text', 'priority' => 'text', 'tags' => 'text']],
                ['slug' => 'mcdir snippet list', 'label' => '📋 list — List snippets', 'args' => [], 'options' => ['format' => 'text', 'fields' => 'text', 'limit' => 'text', 'scope' => 'text', 'active' => 'text']],
                ['slug' => 'mcdir snippet delete', 'label' => '🗑️ delete — Delete snippet', 'args' => ['<snippet_id>'], 'options' => ['yes' => 'flag']],
            ],
            'stripe' => [
                ['slug' => 'meco stripe-setup', 'label' => '💳 stripe-setup', 'args' => [], 'options' => []],
            ],
        ];

        return $map[$group] ?? [];
    }

    private function runCommandWizard(string $group, array $cmd): void
    {
        \WP_CLI::line('');
        \WP_CLI::line('── ' . $cmd['slug'] . ' ─────────────────────────────────');
        \WP_CLI::line('');

        $args = [];
        foreach ($cmd['args'] as $arg) {
            $optional = substr($arg, 0, 1) === '[';
            $label = trim($arg, '[]<>...');
            $hint = $arg;

            if ($optional) {
                $val = readline("  {$hint} (optional, press Enter to skip): ");
            } else {
                $val = readline("  {$hint}: ");
            }

            if ($val !== '') {
                $args[] = $val;
            }
        }

        $options = [];
        foreach ($cmd['options'] as $opt => $type) {
            if ($type === 'flag') {
                $val = readline("  --{$opt} (y/N): ");
                if (strtolower(trim($val)) === 'y') {
                    $options[] = "--{$opt}";
                }
            } else {
                $default = $this->getDefaultValue($cmd['slug'], $opt);
                $hint = $default ? " (default: {$default})" : '';
                $val = readline("  --{$opt}={$hint}: ");
                if ($val !== '') {
                    $options[] = "--{$opt}={$val}";
                }
            }
        }

        $command = $cmd['slug'] . ' ' . implode(' ', $args) . ' ' . implode(' ', $options);
        $command = trim(preg_replace('/\s+/', ' ', $command));

        \WP_CLI::line('');
        \WP_CLI::line("  \$ wp {$command}");
        \WP_CLI::line('');

        $confirm = readline('  Run this command? (Y/n): ');
        if (strtolower(trim($confirm)) === 'n') {
            \WP_CLI::line('  Cancelled.');
            return;
        }

        $this->executeInWpCli($command);

        \WP_CLI::line('');
        readline('  Press Enter to go back...');
    }

    private function runDirect(string $slug): void
    {
        $confirm = readline("  Run `wp {$slug}`? (Y/n): ");
        if (strtolower(trim($confirm)) === 'n') {
            return;
        }

        $this->executeInWpCli($slug);
        \WP_CLI::line('');
        readline('  Press Enter to go back...');
    }

    private function runCustomCommand(): void
    {
        \WP_CLI::line('');
        $cmd = readline('  Enter WP-CLI command (without wp prefix): ');
        if (empty(trim($cmd))) {
            return;
        }

        \WP_CLI::line('');
        \WP_CLI::line("  Running: wp {$cmd}");
        \WP_CLI::line('');

        $this->executeInWpCli($cmd);

        \WP_CLI::line('');
        readline('  Press Enter to go back...');
    }

    private function executeInWpCli(string $command): void
    {
        \WP_CLI::line('');
        \WP_CLI::line(str_repeat('─', 70));

        try {
            \WP_CLI::runcommand($command, ['return' => false, 'exit_error' => false]);
        } catch (\Throwable $e) {
            \WP_CLI::error('Command failed: ' . $e->getMessage());
        }

        \WP_CLI::line(str_repeat('─', 70));
    }

    private function getDefaultValue(string $slug, string $opt): ?string
    {
        $defaults = [
            'meco membership list' => ['format' => 'table', 'fields' => 'id,title,slug,status'],
            'meco membership assign' => ['amount' => '0.00', 'gateway' => 'manual'],
            'meco user create' => ['role' => 'subscriber'],
            'meco user bulk-create' => ['prefix' => 'testuser', 'domain' => 'example.com', 'role' => 'subscriber', 'batch-size' => '50', 'membership-probability' => '50'],
            'meco user list' => ['format' => 'table', 'fields' => 'ID,user_login,user_email,roles,memberships', 'limit' => '50'],
            'meco directory users' => ['status' => 'active', 'format' => 'table'],
            'meco jobs status' => ['format' => 'table'],
            'meco jobs watch' => ['interval' => '5'],
            'meco jobs retry' => ['limit' => '10'],
            'meco jobs clear' => ['older-than' => '24'],
            'meco directory unenroll-all' => ['confirm' => 'flag'],
            'mcco seed' => ['rooms' => '5'],
            'mccirc seed' => ['count' => '5'],
            'mpcs create_courses' => ['count' => '5'],
            'mpcs create_sections' => ['count' => '5'],
            'mcch seed' => ['programs' => 'random (1-7)', 'memberships-per-program' => 'random (1-3)'],
            'mcco populate-messages' => ['context' => 'coachkit', 'scope' => 'group'],
            'mcdir snippet create' => ['scope' => 'global', 'active' => '1', 'priority' => '10'],
            'mcdir snippet list' => ['format' => 'table', 'fields' => 'id,name,scope,active,priority', 'limit' => '50'],
        ];

        return $defaults[$slug][$opt] ?? null;
    }
}
