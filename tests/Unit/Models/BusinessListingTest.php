<?php

namespace Tests\Unit\Models;

use App\Models\BusinessDirectoryAuditLog;
use App\Models\BusinessListing;
use App\Models\BusinessListingFieldDefinition;
use Tests\TestCase;

/**
 * Unit tests for the Phase 1 model constants / scopes / helpers added for
 * the business directory public-discovery feature.
 */
class BusinessListingTest extends TestCase
{
    public function test_status_constants_are_defined(): void
    {
        $this->assertSame('pending', BusinessListing::STATUS_PENDING);
        $this->assertSame('active', BusinessListing::STATUS_ACTIVE);
        $this->assertSame('rejected', BusinessListing::STATUS_REJECTED);
        $this->assertSame('unlisted', BusinessListing::STATUS_UNLISTED);
    }

    public function test_all_statuses_array_lists_every_status(): void
    {
        $this->assertSame([
            'pending',
            'active',
            'rejected',
            'unlisted',
        ], BusinessListing::ALL_STATUSES);
    }

    public function test_state_helpers_reflect_status_attribute(): void
    {
        $listing = new BusinessListing();

        $listing->status = BusinessListing::STATUS_PENDING;
        $this->assertTrue($listing->isPending());
        $this->assertFalse($listing->isActive());
        $this->assertFalse($listing->isRejected());
        $this->assertFalse($listing->isUnlisted());

        $listing->status = BusinessListing::STATUS_ACTIVE;
        $this->assertTrue($listing->isActive());
        $this->assertFalse($listing->isPending());

        $listing->status = BusinessListing::STATUS_REJECTED;
        $this->assertTrue($listing->isRejected());

        $listing->status = BusinessListing::STATUS_UNLISTED;
        $this->assertTrue($listing->isUnlisted());
    }

    public function test_scope_pending_filters_by_pending_status(): void
    {
        $sql = BusinessListing::query()->pending()->toSql();
        $bindings = BusinessListing::query()->pending()->getBindings();

        $this->assertStringContainsString('`status` = ?', $sql);
        $this->assertSame(['pending'], $bindings);
    }

    public function test_scope_active_filters_by_active_status(): void
    {
        $bindings = BusinessListing::query()->active()->getBindings();

        $this->assertSame(['active'], $bindings);
    }

    public function test_field_definition_type_constants_include_new_types(): void
    {
        $this->assertSame('url', BusinessListingFieldDefinition::TYPE_URL);
        $this->assertSame('textarea', BusinessListingFieldDefinition::TYPE_TEXTAREA);
        $this->assertSame('phone', BusinessListingFieldDefinition::TYPE_PHONE);

        $this->assertSame([
            'text',
            'email',
            'number',
            'select',
            'image',
            'url',
            'textarea',
            'phone',
        ], BusinessListingFieldDefinition::ALL_TYPES);
    }

    public function test_audit_log_action_constants_include_new_actions(): void
    {
        $this->assertSame('submitted', BusinessDirectoryAuditLog::ACTION_SUBMITTED);
        $this->assertSame('approved', BusinessDirectoryAuditLog::ACTION_APPROVED);
        $this->assertSame('rejected', BusinessDirectoryAuditLog::ACTION_REJECTED);
        $this->assertSame('member_edited', BusinessDirectoryAuditLog::ACTION_MEMBER_EDITED);
        $this->assertSame('member_resubmitted', BusinessDirectoryAuditLog::ACTION_MEMBER_RESUBMITTED);
        $this->assertSame('unlisted', BusinessDirectoryAuditLog::ACTION_UNLISTED);
        $this->assertSame('relisted', BusinessDirectoryAuditLog::ACTION_RELISTED);
    }
}
