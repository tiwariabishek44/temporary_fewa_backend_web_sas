<?php

namespace Tests\Feature\Components;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class StatusBadgeTest extends TestCase
{
    public function test_published_status_uses_success_token(): void
    {
        $html = Blade::render('<x-admin.status-badge status="published" label="Published" />');

        $this->assertStringContainsString('Published', $html);
        $this->assertStringContainsString('text-status-success', $html);
        $this->assertStringContainsString('bg-status-success/10', $html);
    }

    public function test_draft_status_uses_muted_token(): void
    {
        $html = Blade::render('<x-admin.status-badge status="draft" label="Draft" />');

        $this->assertStringContainsString('Draft', $html);
        $this->assertStringContainsString('text-text-muted', $html);
        $this->assertStringContainsString('bg-surface-alt', $html);
    }

    public function test_archived_status_uses_warning_token(): void
    {
        $html = Blade::render('<x-admin.status-badge status="archived" label="Archived" />');

        $this->assertStringContainsString('text-status-warning', $html);
    }

    public function test_unknown_status_falls_back_to_muted_token(): void
    {
        $html = Blade::render('<x-admin.status-badge status="something-else" label="X" />');

        $this->assertStringContainsString('text-text-muted', $html);
    }

    public function test_label_can_be_passed_as_slot(): void
    {
        $html = Blade::render('<x-admin.status-badge status="approved">Approved</x-admin.status-badge>');

        $this->assertStringContainsString('Approved', $html);
        $this->assertStringContainsString('text-status-success', $html);
    }

    public function test_uses_sharp_edges_no_rounded_utility(): void
    {
        $html = Blade::render('<x-admin.status-badge status="draft" label="Draft" />');

        // Tenant admin convention: no rounded utilities on the badge.
        $this->assertStringNotContainsString('rounded', $html);
    }
}
