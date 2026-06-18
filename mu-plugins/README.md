# MemberCore CLI — mu-plugin loader

`membercore-cli-ui.php` is a **must-use plugin** loader. It keeps the
`wp meco ...` commands (including `wp meco ui` and `wp meco reset`) available in
WP-CLI **even when the membercore-cli plugin is not active** — e.g. right after
`wp db reset` wipes the `active_plugins` option, or before the plugin has been
activated on a fresh install.

When the membercore-cli plugin *is* active it steps aside, so commands are never
registered twice.

## Install (fresh site)

Copy (or symlink) the file into `wp-content/mu-plugins/`:

```bash
# from wp-content/
cp plugins/membercore-cli/mu-plugins/membercore-cli-ui.php mu-plugins/

# or symlink so it tracks the repo copy automatically
ln -s ../plugins/membercore-cli/mu-plugins/membercore-cli-ui.php mu-plugins/membercore-cli-ui.php
```

mu-plugins do not load from subdirectories, so the file must sit directly in
`wp-content/mu-plugins/`.
