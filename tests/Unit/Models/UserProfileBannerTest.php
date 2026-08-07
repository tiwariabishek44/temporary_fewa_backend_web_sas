<?php

namespace Tests\Unit\Models;

use App\Models\File;
use App\Models\User;
use Tests\TestCase;

class UserProfileBannerTest extends TestCase
{
    public function test_profile_banner_url_uses_linked_file_when_available(): void
    {
        $user = new User();
        $user->id = 42;

        $file = new File([
            'disk' => 'private',
            'path' => 'profile/banners/example.jpg',
        ]);

        $user->setRelation('profileBannerFile', $file);

        $url = $user->profileBannerUrl();

        $this->assertNotNull($url);
        $this->assertStringContainsString('files/private', $url);
        $this->assertStringContainsString('signature=', $url);
        $this->assertStringContainsString('profile/banners/example.jpg', $url);
        $this->assertStringContainsString('uid=42', $url);
    }

    public function test_profile_banner_url_uses_custom_path_when_no_file_relation(): void
    {
        $user = new User([
            'profile_banner_path' => 'uploads/banner-from-import.jpg',
        ]);
        $user->unsetRelation('profileBannerFile');

        $this->assertSame(asset('uploads/banner-from-import.jpg'), $user->profileBannerUrl());
    }

    public function test_profile_banner_url_is_null_when_no_file_or_path(): void
    {
        $user = new User();
        $user->unsetRelation('profileBannerFile');

        $this->assertNull($user->profileBannerUrl());
    }

    public function test_profile_banner_url_accessor_matches_method(): void
    {
        $user = new User();
        $user->unsetRelation('profileBannerFile');

        $this->assertSame($user->profileBannerUrl(), $user->profile_banner_url);
    }
}
