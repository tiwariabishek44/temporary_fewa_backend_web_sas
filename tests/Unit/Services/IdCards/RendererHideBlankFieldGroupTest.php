<?php

namespace Tests\Unit\Services\IdCards;

use App\Services\IdCards\Renderer;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Unit coverage for Renderer::stripBlankFieldGroups() — the generic
 * "hide this whole label+value row when its token(s) are blank" primitive
 * introduced to fix Rolpali's orphaned "सम्पर्क नं" (Contact No) label (the
 * contact_no VALUE was already blanked by RolpaliContactFieldRemoval, but the
 * static label markup kept rendering with nothing after the colon).
 *
 * Exercised directly (no driver/filesystem/DB) against synthetic SVG snippets
 * using ARBITRARY token names — never `contact_no` — specifically to prove
 * the mechanism is a generic primitive and not special-cased to the one field
 * it happens to fix today. The real contact_no wiring is covered end-to-end
 * in tests/Feature/IdCards/IdCardHideBlankFieldGroupTest.php.
 */
class RendererHideBlankFieldGroupTest extends TestCase
{
    private Renderer $renderer;

    protected function setUp(): void
    {
        parent::setUp();

        // stripBlankFieldGroups() touches none of the constructor deps.
        $this->renderer = (new ReflectionClass(Renderer::class))->newInstanceWithoutConstructor();
    }

    /**
     * @param  array<int, mixed>  $args
     */
    private function call(string $method, array $args): mixed
    {
        $ref = new \ReflectionMethod(Renderer::class, $method);
        $ref->setAccessible(true);

        return $ref->invokeArgs($this->renderer, $args);
    }

    public function test_group_is_removed_entirely_when_its_token_is_absent_from_the_map(): void
    {
        $svg = '<g font-size="20">'
            .'<g data-field="widget_serial">'
            .'<text>Widget Serial</text><text>:</text><text>{{widget_serial}}</text>'
            .'</g>'
            .'<text>Unrelated</text>'
            .'</g>';

        // widget_serial never resolved (key absent from the map entirely) —
        // mirrors Rolpali's contact_no once RolpaliContactFieldRemoval strips it.
        $result = $this->call('stripBlankFieldGroups', [$svg, []]);

        $this->assertStringNotContainsString('Widget Serial', $result);
        $this->assertStringNotContainsString('data-field="widget_serial"', $result);
        $this->assertStringNotContainsString('{{widget_serial}}', $result);
        $this->assertStringContainsString('<text>Unrelated</text>', $result, 'sibling markup outside the group must survive untouched');
    }

    public function test_group_is_removed_entirely_when_its_token_resolves_to_an_empty_string(): void
    {
        $svg = '<g data-field="badge_code"><text>Badge</text><text>{{badge_code}}</text></g>';

        // Present in the map, but resolves to '' (e.g. an optional field left blank).
        $result = $this->call('stripBlankFieldGroups', [$svg, ['{{badge_code}}' => '']]);

        $this->assertSame('', $result);
    }

    public function test_group_is_kept_and_untouched_when_its_token_has_a_value(): void
    {
        $svg = '<g data-field="badge_code"><text>Badge</text><text>{{badge_code}}</text></g>';

        $result = $this->call('stripBlankFieldGroups', [$svg, ['{{badge_code}}' => 'BX-42']]);

        // Untouched: the {{token}} placeholder is still raw here — the
        // subsequent strtr() pass (not this method) does the substitution.
        $this->assertSame($svg, $result);
    }

    /**
     * A THIRD, hypothetical tenant scenario: proves the mechanism is generic by
     * wrapping a field name that has nothing to do with contact_no/phone, and
     * showing it renders normally once its value is non-blank.
     */
    public function test_a_hypothetical_third_tenant_field_with_a_value_renders_normally(): void
    {
        $svg = '<g font-size="20">'
            .'<g data-field="chapter_code">'
            .'<text>Chapter</text><text>:</text><text>{{chapter_code}}</text>'
            .'</g>'
            .'<g data-field="contact_no">' // a sibling row for a DIFFERENT tenant, blank
            .'<text>Contact</text><text>:</text><text>{{contact_no}}</text>'
            .'</g>'
            .'</g>';

        $result = $this->call('stripBlankFieldGroups', [$svg, ['{{chapter_code}}' => 'KTM-07']]);

        // The populated, unrelated field's row survives intact...
        $this->assertStringContainsString('data-field="chapter_code"', $result);
        $this->assertStringContainsString('{{chapter_code}}', $result);
        // ...while the blank contact_no row (this task's actual fix) is hidden —
        // proving one call handles BOTH outcomes without any per-token branching.
        $this->assertStringNotContainsString('data-field="contact_no"', $result);
        $this->assertStringNotContainsString('Contact', $result);
    }

    public function test_multi_token_group_is_kept_when_at_least_one_token_has_a_value(): void
    {
        $svg = '<g data-field="line1,line2"><text>{{line1}}</text><text>{{line2}}</text></g>';

        $result = $this->call('stripBlankFieldGroups', [$svg, [
            '{{line1}}' => '',
            '{{line2}}' => 'Ward 5',
        ]]);

        $this->assertSame($svg, $result, 'a composite row with ONE non-blank token must be left to render as-is');
    }

    public function test_multi_token_group_is_hidden_only_when_every_token_is_blank(): void
    {
        $svg = '<g data-field="line1,line2"><text>{{line1}}</text><text>{{line2}}</text></g>';

        $result = $this->call('stripBlankFieldGroups', [$svg, [
            '{{line1}}' => '',
            '{{line2}}' => '',
        ]]);

        $this->assertSame('', $result);
    }

    public function test_markup_with_no_data_field_groups_is_returned_unchanged(): void
    {
        $svg = '<rect fill="#12284C"/><text>{{name}}</text>';

        $this->assertSame($svg, $this->call('stripBlankFieldGroups', [$svg, ['{{name}}' => 'Someone']]));
    }

    /**
     * DOCUMENTS A KNOWN LIMITATION (not a bug fix): the matcher is a single
     * non-greedy `.*?` that stops at the FIRST `</g>` it encounters, so a
     * `data-field` group that nests ANOTHER `<g>` inside it (e.g. an icon
     * wrapper next to a label — plausible on a richer card layout) is matched
     * only up to that inner group's closing tag. When the token is blank, this
     * corrupts the markup instead of cleanly hiding the row: the inner
     * `<g>...</g>` is deleted, but the outer wrapped `<text>` elements are left
     * behind OUTSIDE any group, with an orphaned extra `</g>` after them — the
     * row does NOT actually disappear, and the tag balance breaks.
     *
     * The constraint this places on every SVG layout — `data-field` groups must
     * stay FLAT, leaf markup only, never a nested `<g>` — is enforced instead as
     * a structural contract test over the real shipped layouts, see
     * tests/Feature/IdCards/LayoutSvgContractTest::test_data_field_groups_never_nest_another_group().
     * This test exists so the mechanism's actual behaviour on a nested input is
     * pinned and understood, not silently relied upon.
     */
    public function test_a_nested_group_inside_a_data_field_group_is_not_correctly_hidden(): void
    {
        $svg = '<g data-field="widget_serial">'
            .'<g><text>icon</text></g>'
            .'<text>{{widget_serial}}</text>'
            .'</g>';

        $result = $this->call('stripBlankFieldGroups', [$svg, ['{{widget_serial}}' => '']]);

        // The KNOWN-BAD outcome: the non-greedy `.*?` stops at the FIRST </g> —
        // the INNER icon group's — so the match consumed is
        // `<g data-field="widget_serial"><g><text>icon</text></g>` and THAT is
        // what gets deleted. What's left behind is the sibling <text> (still
        // carrying its unresolved {{widget_serial}} token — the row's value is
        // NOT hidden, merely left to blank out via the later strtr() pass) plus
        // a DANGLING, now-unbalanced closing </g> with no opening tag of its
        // own — the row is not hidden, and the markup is malformed.
        $this->assertStringNotContainsString(
            '<g data-field="widget_serial">',
            $result,
            'the wrapper tag itself is consumed by the non-greedy match, not preserved'
        );
        $this->assertStringContainsString(
            '{{widget_serial}}',
            $result,
            'the row is NOT actually hidden when the group nests another <g> — the token survives, unresolved'
        );
        $this->assertSame(
            0,
            substr_count($result, '<g'),
            'both the outer wrapper AND the inner icon group are consumed by the single non-greedy match'
        );
        $this->assertSame(
            1,
            substr_count($result, '</g>'),
            'the OUTER closing tag survives with no matching opening tag left — a dangling, unbalanced </g>'
        );
    }
}
