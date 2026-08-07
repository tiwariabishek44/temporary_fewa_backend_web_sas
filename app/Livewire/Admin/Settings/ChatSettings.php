<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AppSetting;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class ChatSettings extends Component
{
    use InteractsWithToasts;

    public bool $memberToMember;

    public bool $adminToMember;

    public bool $adminToAdmin;

    public bool $groups;

    public int $maxGroupMembers;

    public bool $allowAttachments;

    public int $messageMaxLength;

    public function mount(): void
    {
        $this->memberToMember = (bool) Settings::get('chats.member_to_member', true);
        $this->adminToMember = (bool) Settings::get('chats.admin_to_member', true);
        $this->adminToAdmin = (bool) Settings::get('chats.admin_to_admin', true);
        $this->groups = (bool) Settings::get('chats.groups', true);
        $this->maxGroupMembers = (int) Settings::get('chats.max_group_members', 50);
        $this->allowAttachments = (bool) Settings::get('chats.allow_attachments', true);
        $this->messageMaxLength = (int) Settings::get('chats.message_max_length', 2000);
    }

    public function save(): void
    {
        $this->validate([
            'maxGroupMembers' => ['required', 'integer', 'min:2', 'max:500'],
            'messageMaxLength' => ['required', 'integer', 'min:100', 'max:10000'],
        ]);

        $boolSettings = [
            'chats.member_to_member' => $this->memberToMember,
            'chats.admin_to_member' => $this->adminToMember,
            'chats.admin_to_admin' => $this->adminToAdmin,
            'chats.groups' => $this->groups,
            'chats.allow_attachments' => $this->allowAttachments,
        ];

        foreach ($boolSettings as $key => $value) {
            $this->persist($key, ['value_bool' => $value]);
        }

        $this->persist('chats.max_group_members', ['value_int' => $this->maxGroupMembers]);
        $this->persist('chats.message_max_length', ['value_int' => $this->messageMaxLength]);

        Settings::flushCache();

        $this->toastSuccess(__('chat.settings.saved'));
    }

    private function persist(string $key, array $values): void
    {
        AppSetting::updateValue($key, $values, auth('admin')->id());
    }

    public function render(): View
    {
        return view('livewire.admin.settings.chat-settings');
    }
}
