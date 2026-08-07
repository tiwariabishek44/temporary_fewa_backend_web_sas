<?php

namespace Tests\Feature\View;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Compile every Blade view and assert the generated PHP is syntactically
 * valid (via `php -l`).
 *
 * Why this exists: Blade's `storePhpBlocks` matches raw-PHP blocks with the
 * regex `/(?<!@)@php(.*?)@endphp/s`, which has NO guard against the INLINE
 * `@php(...)` directive. When a file contains an inline `@php(expr)` that is
 * FOLLOWED somewhere below by a block `@endphp`, the inline `@php` mis-pairs
 * with that later `@endphp` and the compiler swallows everything in between
 * as a bogus raw-PHP block — producing malformed compiled PHP (e.g.
 * "syntax error, unexpected token class"). That is exactly the bug that took
 * down /admin/members/{id} (member-form.blade.php). The fix is to use the
 * block form `@php ... @endphp` (which carries its own `@endphp` and cannot
 * mis-pair), and THIS test guards the whole class of regression going
 * forward — not just that one file.
 *
 * No database is required: this test only touches Blade::compileString, the
 * filesystem, and a `php -l` subprocess.
 */
class BladeViewsCompileTest extends TestCase
{
    public function test_all_blade_views_compile_to_valid_php(): void
    {
        // Broadest scope that compiles cleanly: every Blade view under
        // resources/views. compileString is a pure string transform (no view
        // resolution / no rendering), so vendor/package views are excluded
        // naturally because they live outside resource_path('views').
        //
        // If some unrelated view ever legitimately fails static compilation
        // (e.g. a deliberately partial fragment), narrow this to the
        // admin-facing trees that matter most:
        //   resource_path('views/livewire/admin') and resource_path('views/admin')
        $viewRoot = resource_path('views');

        $files = collect(File::allFiles($viewRoot))
            ->filter(fn ($file) => str_ends_with($file->getFilename(), '.blade.php'))
            ->map(fn ($file) => $file->getPathname())
            ->values();

        $this->assertNotEmpty($files, "No Blade views found under {$viewRoot}.");

        $failures = [];
        $tmpDir = sys_get_temp_dir().'/blade-compile-'.getmypid();
        File::ensureDirectoryExists($tmpDir);

        try {
            foreach ($files as $file) {
                try {
                    $compiled = Blade::compileString(File::get($file));
                } catch (\Throwable $e) {
                    // A throw during compilation is itself a hard failure for
                    // the view; record it and move on.
                    $failures[] = sprintf(
                        "%s\n    compile threw: %s",
                        $this->relativePath($file, $viewRoot),
                        $e->getMessage()
                    );

                    continue;
                }

                $tmpFile = $tmpDir.'/'.md5($file).'.php';
                File::put($tmpFile, $compiled);

                $result = Process::run([PHP_BINARY, '-l', $tmpFile]);

                File::delete($tmpFile);

                if (! $result->successful()) {
                    // `php -l` writes the parse error to stderr (sometimes
                    // stdout); capture whichever is non-empty, and scrub the
                    // temp path so the message points at the real view.
                    $lintOutput = trim($result->errorOutput() ?: $result->output());
                    $lintOutput = str_replace($tmpFile, '<compiled output>', $lintOutput);

                    $failures[] = sprintf(
                        "%s\n    %s",
                        $this->relativePath($file, $viewRoot),
                        $lintOutput
                    );
                }
            }
        } finally {
            File::deleteDirectory($tmpDir);
        }

        $this->assertSame(
            [],
            $failures,
            'Blade views that compiled to INVALID PHP ('.count($failures)."):\n\n"
                .implode("\n\n", $failures)
        );
    }

    private function relativePath(string $file, string $root): string
    {
        return ltrim(str_replace($root, '', $file), DIRECTORY_SEPARATOR);
    }
}
