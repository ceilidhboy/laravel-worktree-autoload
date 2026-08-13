# laravel-worktree-autoload

Makes Laravel projects worktree-aware when `vendor/` is symlinked to a shared directory.

When using git worktrees with a symlinked `vendor/`, Composer's generated autoload files
contain hardcoded paths pointing to whichever worktree last ran `composer dump-autoload`.
This package detects the symlink at runtime and corrects PSR-4 prefix directories and the
classmap so that `App\`, `Tests\`, and `Database\` namespaces resolve to the current worktree.

## How it works

Two parts work together:

### 1. The Composer package (PHP)

`php artisan worktree:init` patches your project's entry points so they look for a local
`project_autoload.php` before falling back to `vendor/autoload.php`. All operations are
idempotent. Run it once per project:

```bash
composer require --dev ceilidhboy/laravel-worktree-autoload
php artisan worktree:init
git add -A && git commit -m 'Add worktree autoload support'
```

This patches:
- `public/index.php` — conditional autoload loading
- `artisan` — same
- `tests/bootstrap.php` — PHPUnit bootstrap with fallback
- `phpunit.xml` — bootstrap path
- `.gitignore` — ignores `project_autoload.php`

### 2. The bash scripts (optional, separate repo)

`gaw` and `setup-worktree` automate worktree creation and setup. They do **not** ship
with this package — the single canonical copy lives in the
[ceilidhboy/tool-scripts](https://github.com/ceilidhboy/tool-scripts) repository,
symlinked into `~/.local/bin/` via its `install.sh`:

```bash
git clone git@github.com:ceilidhboy/tool-scripts.git
cd tool-scripts && ./install.sh

# gaw + setup-worktree are now on your PATH:
gaw feat/new-thing
setup-worktree feat/new-thing
```

Keeping the scripts out of this package means exactly one copy exists — no drift
between what the package ships and what `tool-scripts` has.

## The `project_autoload.php` wrapper

This file is created in each worktree by `php artisan worktree:init`. It:

1. Loads Composer's standard autoloader
2. Detects whether `vendor/` is a symlink
3. If so, corrects PSR-4 prefix directories and the classmap to the current worktree
4. If not (standard install), passes through unchanged

The file is gitignored. Each worktree gets its own copy.

## Putting it all together

```bash
# 1. One-time project setup
cd /path/to/project
composer require --dev ceilidhboy/laravel-worktree-autoload
php artisan worktree:init
git add -A && git commit -m 'worktree autoload support'

# 2. Create worktrees (now with correct autoloading)
gaw feat/new-feature
cd feat/new-feature
php artisan worktree:init    # creates project_autoload.php
vendor/bin/pest              # ✅ tests use correct paths

# Or automate with setup-worktree:
cd /path/to/bundle-root
gaw feat/new-feature
# setup-worktree runs php artisan worktree:init automatically
```

## Requirements

- PHP 8.3+
- Laravel 11, 12, or 13
