<?php

namespace Tests\Unit\Services\Chat;

use App\Exceptions\Chat\ChatMessageBlockedException;
use App\Services\Chat\ChatContentModerationService;
use PHPUnit\Framework\TestCase;

/**
 * Pure-unit coverage of the server-side chat content filter (AC-UGC-1,
 * Apple Guideline 1.2 UGC requirement). No database — the service only
 * inspects the message body against a config-driven blocklist.
 */
class ChatContentModerationServiceTest extends TestCase
{
    private function service(array $config = []): ChatContentModerationService
    {
        // Self-contained config so the test does not depend on a booted
        // Laravel container or the real config/chat.php defaults.
        $blocklist = $config['blocklist'] ?? ['fuck', 'shit', 'cunt'];
        $enabled = $config['enabled'] ?? true;

        return new ChatContentModerationService($blocklist, $enabled);
    }

    public function test_clean_text_passes(): void
    {
        $this->service()->assertClean('Hello there, how are you today?');

        // No exception thrown == pass.
        $this->expectNotToPerformAssertions();
    }

    public function test_banned_term_is_detected(): void
    {
        $this->expectException(ChatMessageBlockedException::class);

        $this->service()->assertClean('you are a shit person');
    }

    public function test_banned_term_is_case_insensitive(): void
    {
        $this->expectException(ChatMessageBlockedException::class);

        $this->service()->assertClean('What the FuCk');
    }

    public function test_banned_term_with_surrounding_punctuation_is_detected(): void
    {
        $this->expectException(ChatMessageBlockedException::class);

        $this->service()->assertClean('stop it, shit!');
    }

    public function test_substring_of_innocent_word_does_not_trigger(): void
    {
        // "Scunthorpe" contains "cunt" as a substring; word-boundary matching
        // must not flag it. Same for "shitake"/"shiitake"-style innocents.
        $this->service()->assertClean('I visited Scunthorpe and ate shiitake mushrooms.');

        $this->expectNotToPerformAssertions();
    }

    public function test_disabled_config_bypasses_filter(): void
    {
        // With the filter disabled, even an obviously banned term passes.
        $this->service(['enabled' => false])->assertClean('total shit');

        $this->expectNotToPerformAssertions();
    }

    public function test_contains_returns_boolean_without_throwing(): void
    {
        $this->assertTrue($this->service()->contains('this is shit'));
        $this->assertFalse($this->service()->contains('this is fine'));
    }

    public function test_blocklist_terms_with_internal_spaces_match(): void
    {
        // Multi-word phrases in the blocklist should still match on a
        // word-boundary basis around the whole phrase.
        $service = $this->service(['blocklist' => ['go away']]);

        $this->expectException(ChatMessageBlockedException::class);

        $service->assertClean('Please go away now');
    }
}
