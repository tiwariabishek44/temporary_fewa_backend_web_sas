<?php

namespace Tests\Feature\Medicines;

use Tests\TestCase;

/**
 * Regression guard for the Wave-1 live prod 500.
 *
 * An inline `@php(...)` directive in a medicines view mis-compiled to a bare
 * `<?php(` — no `;`, no closing `?>` — so PHP kept parsing into the following
 * HTML and choked on the next `class="..."` attribute (ParseError: unexpected
 * token "class"). The failure is POSITIONAL: Blade's single-pass directive
 * argument-matcher desyncs across a document, so once one complex inline
 * `@php(...)` is present, even a *simple* `@php($x = $y->z())` later in the
 * same file can mis-compile. The block form `@php ... @endphp` is matched by a
 * separate mechanism that never touches the argument-paren matcher, so it is
 * immune.
 *
 * House rule (see reference_blade_inline_php_mispair): medicines views use the
 * block form only.
 */
class MedicineViewsBladeFormTest extends TestCase
{
    public function test_medicines_views_use_block_php_not_inline(): void
    {
        $dirs = [
            resource_path('views/frontend/medicines'),
            resource_path('views/admin/medicines'),
            resource_path('views/livewire/admin/medicines'),
        ];

        $offenders = [];
        foreach ($dirs as $dir) {
            if (! is_dir($dir)) {
                continue;
            }
            foreach (glob($dir.'/*.blade.php') as $file) {
                $src = file_get_contents($file);
                if (preg_match_all('/@php\s*\(/', $src, $matches, PREG_OFFSET_CAPTURE)) {
                    foreach ($matches[0] as $hit) {
                        $line = substr_count(substr($src, 0, $hit[1]), "\n") + 1;
                        $offenders[] = basename($file).':'.$line;
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'Medicines Blade views must use the block form `@php ... @endphp`, never inline '
            .'`@php(...)` — the inline form mis-compiles to a bare `<?php(` and 500s the page '
            .'(Wave-1 prod incident). Offenders: '.implode(', ', $offenders)
        );
    }
}
