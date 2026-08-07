<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class GuestAccessSettings extends Component
{
    use InteractsWithToasts;

    public bool $allowBrowsing;

    public bool $accessNews;

    public bool $accessNotices;

    public bool $accessEvents;

    public bool $accessPressReleases;

    public bool $accessBoardMembers;

    public bool $accessFoundingMembers;

    public bool $accessMediaGallery;

    public bool $accessDownloads;

    public bool $accessFundRaiser;

    public bool $accessMembersDirectory;

    public bool $accessAbout;

    public bool $accessContact;

    public bool $accessTerms;

    public bool $accessPrivacy;

    public bool $accessVision;

    public function mount(): void
    {
        $this->allowBrowsing = (bool) Settings::get('guest.allow_browsing', false);
        $this->accessNews = (bool) Settings::get('guest.access.news', true);
        $this->accessNotices = (bool) Settings::get('guest.access.notices', true);
        $this->accessEvents = (bool) Settings::get('guest.access.events', true);
        $this->accessPressReleases = (bool) Settings::get('guest.access.press_releases', true);
        $this->accessBoardMembers = (bool) Settings::get('guest.access.board_members', true);
        $this->accessFoundingMembers = (bool) Settings::get('guest.access.founding_members', true);
        $this->accessMediaGallery = (bool) Settings::get('guest.access.media_gallery', true);
        $this->accessDownloads = (bool) Settings::get('guest.access.downloads', true);
        $this->accessFundRaiser = (bool) Settings::get('guest.access.fund_raiser', true);
        $this->accessMembersDirectory = (bool) Settings::get('guest.access.members_directory', false);
        $this->accessAbout = (bool) Settings::get('guest.access.about', true);
        $this->accessContact = (bool) Settings::get('guest.access.contact', true);
        $this->accessTerms = (bool) Settings::get('guest.access.terms', true);
        $this->accessPrivacy = (bool) Settings::get('guest.access.privacy', true);
        $this->accessVision = (bool) Settings::get('guest.access.vision', true);
    }

    public function save(): void
    {
        $settings = [
            'guest.allow_browsing' => $this->allowBrowsing,
            'guest.access.news' => $this->accessNews,
            'guest.access.notices' => $this->accessNotices,
            'guest.access.events' => $this->accessEvents,
            'guest.access.press_releases' => $this->accessPressReleases,
            'guest.access.board_members' => $this->accessBoardMembers,
            'guest.access.founding_members' => $this->accessFoundingMembers,
            'guest.access.media_gallery' => $this->accessMediaGallery,
            'guest.access.downloads' => $this->accessDownloads,
            'guest.access.fund_raiser' => $this->accessFundRaiser,
            'guest.access.members_directory' => $this->accessMembersDirectory,
            'guest.access.about' => $this->accessAbout,
            'guest.access.contact' => $this->accessContact,
            'guest.access.terms' => $this->accessTerms,
            'guest.access.privacy' => $this->accessPrivacy,
            'guest.access.vision' => $this->accessVision,
        ];

        foreach ($settings as $key => $value) {
            $this->persist($key, ['value_bool' => $value]);
        }

        Settings::flushCache();

        $this->toastSuccess(__('settings.guest_access.saved'));
    }

    private function persist(string $key, array $values): void
    {
        AppSetting::updateValue($key, $values, auth('admin')->id());
    }

    public function render(): View
    {
        return view('livewire.admin.settings.guest-access-settings');
    }
}
