<?php

namespace Tests\Unit\Models;

use App\Models\File;
use App\Models\Member;
use Tests\TestCase;

class MemberProfilePhotoTest extends TestCase
{
    public function test_profile_photo_url_uses_linked_file_when_available(): void
    {
        $member = new Member();
        $file = new File([
            'disk' => 'private',
            'path' => 'avatars/example.jpg',
        ]);

        $member->setRelation('profilePhotoFile', $file);

        $url = $member->profilePhotoUrl();

        // The implementation returns a temporary signed URL routed through the
        // private-file controller — assert it contains the route name fragment
        // and the file path, not a plain storage URL.
        $this->assertStringContainsString('files/private', $url);
        $this->assertStringContainsString('signature=', $url);
        $this->assertStringContainsString('avatars/example.jpg', $url);
    }

    public function test_profile_photo_url_uses_custom_path_when_no_file_relation(): void
    {
        $member = new Member([
            'profile_photo_path' => 'uploads/custom-photo.jpg',
        ]);

        // Ensure the file relation is absent.
        $member->unsetRelation('profilePhotoFile');

        $this->assertSame(asset('uploads/custom-photo.jpg'), $member->profilePhotoUrl());
    }

    public function test_profile_photo_url_is_null_when_no_real_photo(): void
    {
        // A3: no real uploaded photo → null (NOT a baked placeholder) so
        // clients render initials from the member's name.
        $member = new Member();
        $member->unsetRelation('profilePhotoFile');

        $this->assertNull($member->profilePhotoUrl());
    }
}
