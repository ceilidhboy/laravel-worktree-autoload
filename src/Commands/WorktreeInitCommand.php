<?php

declare(strict_types=1);

namespace Ceilidhboy\WorktreeAutoload\Commands;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

class WorktreeInitCommand extends Command
{
    protected $signature = 'worktree:init
        {--force : Overwrite existing files without checking}';

    protected $description = 'Bootstrap the project for symlinked-vendor worktree support';

    /** Patches that could not be applied, surfaced in the summary (fail fast). */
    protected array $skips = [];

    /**
     * All patching operations are idempotent — they check whether the
     * change has already been applied before modifying anything.
     * Safe to run repeatedly on the same project.
     */
    public function handle(Filesystem $filesystem): int
    {
        $this->components->info('Bootstrapping worktree autoload support...');

        $patched = 0;

        if ($this->patchIndexPhp($filesystem)) {
            $patched++;
        }

        if ($this->patchArtisan($filesystem)) {
            $patched++;
        }

        if ($this->createTestsBootstrap($filesystem)) {
            $patched++;
        }

        if ($this->patchPhpunitXml($filesystem)) {
            $patched++;
        }

        if ($this->updateGitignore($filesystem)) {
            $patched++;
        }

        $this->publishProjectAutoload($filesystem);

        // Fail fast: never let a silently-skipped patch read as success.
        foreach ($this->skips as $skip) {
            $this->components->warn("Skipped patch: {$skip}");
        }

        if ($this->skips !== []) {
            $this->components->warn('The bootstrap may be incomplete — review the skipped patches above.');
        }

        if ($patched > 0) {
            $this->components->info("Made {$patched} change(s). project_autoload.php is up to date.");
        } else {
            $this->components->info('Already up to date. project_autoload.php refreshed.');
        }

        return self::SUCCESS;
    }

    private function patchIndexPhp(Filesystem $filesystem): bool
    {
        $path = base_path('public/index.php');

        if (!$filesystem->exists($path)) {
            $this->components->warn('public/index.php not found — skipping');

            return false;
        }

        $content = $filesystem->get($path);

        if (str_contains($content, 'project_autoload.php')) {
            return false;
        }

        // Laravel emits the autoload require line with or without spaces around
        // the concatenation dots depending on version (e.g. Laravel 13 omits
        // them); match both so the patch never silently fails to apply.
        // (The ~ delimiter means / needs no escaping.)
        $search = "~require __DIR__\s*\.\s*'\/\.\.\/vendor\/autoload\.php';~";
        $replace = <<<'PHP'
$projectAutoload = __DIR__ . '/../project_autoload.php';
$autoload = file_exists($projectAutoload)
    ? $projectAutoload
    : __DIR__ . '/../vendor/autoload.php';
$loader = require $autoload;
PHP;

        if (!preg_match($search, $content)) {
            $this->skips[] = 'public/index.php (expected autoload require line not found)';
            $this->components->warn('public/index.php: expected line not found — skipping');

            return false;
        }

        $filesystem->put($path, preg_replace_callback($search, fn () => $replace, $content, 1));
        $this->components->info('Patched public/index.php');

        return true;
    }

    private function patchArtisan(Filesystem $filesystem): bool
    {
        $path = base_path('artisan');

        if (!$filesystem->exists($path)) {
            $this->components->warn('artisan not found — skipping');

            return false;
        }

        $content = $filesystem->get($path);

        if (str_contains($content, 'project_autoload.php')) {
            return false;
        }

        // Match both spaced and unspaced variants, as with public/index.php.
        $search = "~require __DIR__\s*\.\s*'/vendor\/autoload\.php';~";
        $replace = <<<'PHP'
$projectAutoload = __DIR__.'/project_autoload.php';
$autoload = file_exists($projectAutoload)
    ? $projectAutoload
    : __DIR__.'/vendor/autoload.php';
$loader = require $autoload;
PHP;

        if (!preg_match($search, $content)) {
            $this->skips[] = 'artisan (expected autoload require line not found)';
            $this->components->warn('artisan: expected line not found — skipping');

            return false;
        }

        $filesystem->put($path, preg_replace_callback($search, fn () => $replace, $content, 1));
        $this->components->info('Patched artisan');

        return true;
    }

    private function createTestsBootstrap(Filesystem $filesystem): bool
    {
        $target = base_path('tests/bootstrap.php');

        if ($filesystem->exists($target) && !$this->option('force')) {
            return false;
        }

        $stub = __DIR__ . '/../../stubs/tests.bootstrap.php';

        if (!$filesystem->exists($stub)) {
            $this->components->warn('tests/bootstrap.php stub not found — skipping');

            return false;
        }

        $filesystem->copy($stub, $target);
        $this->components->info('Created tests/bootstrap.php');

        return true;
    }

    private function patchPhpunitXml(Filesystem $filesystem): bool
    {
        $path = base_path('phpunit.xml');

        if (!$filesystem->exists($path)) {
            $this->components->warn('phpunit.xml not found — skipping');

            return false;
        }

        $content = $filesystem->get($path);

        if (str_contains($content, 'tests/bootstrap.php')) {
            return false;
        }

        $search = 'bootstrap="vendor/autoload.php"';
        $replace = 'bootstrap="tests/bootstrap.php"';

        if (!str_contains($content, $search)) {
            $this->components->warn('phpunit.xml: expected bootstrap attribute not found — skipping');

            return false;
        }

        $filesystem->put($path, str_replace($search, $replace, $content));
        $this->components->info('Patched phpunit.xml');

        return true;
    }

    private function updateGitignore(Filesystem $filesystem): bool
    {
        $path = base_path('.gitignore');

        if (!$filesystem->exists($path)) {
            $this->components->warn('.gitignore not found — skipping');

            return false;
        }

        $content = $filesystem->get($path);

        if (str_contains($content, 'project_autoload.php')) {
            return false;
        }

        $filesystem->append($path, "\n/project_autoload.php\n");
        $this->components->info('Updated .gitignore');

        return true;
    }

    private function publishProjectAutoload(Filesystem $filesystem): void
    {
        $target = base_path('project_autoload.php');
        $stub = __DIR__ . '/../../stubs/project_autoload.php';

        if (!$filesystem->exists($stub)) {
            $this->components->warn('project_autoload.php stub not found — skipping');

            return;
        }

        $filesystem->copy($stub, $target);
        $this->components->info('Published project_autoload.php');
    }
}
