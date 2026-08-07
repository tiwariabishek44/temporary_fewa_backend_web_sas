<?php

namespace Tests\Unit\Models;

use App\Models\NcdaBusinessDirectoryAuditLog;
use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use Tests\TestCase;

/**
 * Unit tests for the NCDA business directory fork's model constants /
 * scopes / helpers (fork of BusinessListingTest).
 */
class NcdaBusinessListingTest extends TestCase
{
    public function test_status_constants_are_defined(): void
    {
        $this->assertSame('pending', NcdaBusinessListing::STATUS_PENDING);
        $this->assertSame('active', NcdaBusinessListing::STATUS_ACTIVE);
        $this->assertSame('rejected', NcdaBusinessListing::STATUS_REJECTED);
        $this->assertSame('unlisted', NcdaBusinessListing::STATUS_UNLISTED);
    }

    public function test_all_statuses_array_lists_every_status(): void
    {
        $this->assertSame([
            'pending',
            'active',
            'rejected',
            'unlisted',
        ], NcdaBusinessListing::ALL_STATUSES);
    }

    public function test_state_helpers_reflect_status_attribute(): void
    {
        $listing = new NcdaBusinessListing;

        $listing->status = NcdaBusinessListing::STATUS_PENDING;
        $this->assertTrue($listing->isPending());
        $this->assertFalse($listing->isActive());
        $this->assertFalse($listing->isRejected());
        $this->assertFalse($listing->isUnlisted());

        $listing->status = NcdaBusinessListing::STATUS_ACTIVE;
        $this->assertTrue($listing->isActive());
        $this->assertFalse($listing->isPending());

        $listing->status = NcdaBusinessListing::STATUS_REJECTED;
        $this->assertTrue($listing->isRejected());

        $listing->status = NcdaBusinessListing::STATUS_UNLISTED;
        $this->assertTrue($listing->isUnlisted());
    }

    public function test_scope_pending_filters_by_pending_status(): void
    {
        $sql = NcdaBusinessListing::query()->pending()->toSql();
        $bindings = NcdaBusinessListing::query()->pending()->getBindings();

        $this->assertStringContainsString('`status` = ?', $sql);
        $this->assertSame(['pending'], $bindings);
    }

    public function test_scope_active_filters_by_active_status(): void
    {
        $bindings = NcdaBusinessListing::query()->active()->getBindings();

        $this->assertSame(['active'], $bindings);
    }

    public function test_field_definition_type_constants_include_new_types(): void
    {
        $this->assertSame('url', NcdaBusinessListingFieldDefinition::TYPE_URL);
        $this->assertSame('textarea', NcdaBusinessListingFieldDefinition::TYPE_TEXTAREA);
        $this->assertSame('phone', NcdaBusinessListingFieldDefinition::TYPE_PHONE);

        $this->assertSame([
            'text',
            'email',
            'number',
            'select',
            'image',
            'url',
            'textarea',
            'phone',
        ], NcdaBusinessListingFieldDefinition::ALL_TYPES);
    }

    public function test_audit_log_action_constants_include_new_actions(): void
    {
        $this->assertSame('submitted', NcdaBusinessDirectoryAuditLog::ACTION_SUBMITTED);
        $this->assertSame('approved', NcdaBusinessDirectoryAuditLog::ACTION_APPROVED);
        $this->assertSame('rejected', NcdaBusinessDirectoryAuditLog::ACTION_REJECTED);
        $this->assertSame('member_edited', NcdaBusinessDirectoryAuditLog::ACTION_MEMBER_EDITED);
        $this->assertSame('member_resubmitted', NcdaBusinessDirectoryAuditLog::ACTION_MEMBER_RESUBMITTED);
        $this->assertSame('unlisted', NcdaBusinessDirectoryAuditLog::ACTION_UNLISTED);
        $this->assertSame('relisted', NcdaBusinessDirectoryAuditLog::ACTION_RELISTED);
    }
}
