<?php

namespace App\Services\Chat;

use App\Support\Settings\Settings;

class ChatSettingsHelper
{
    public static function isMemberToMemberEnabled(): bool
    {
        return (bool) Settings::get('chats.member_to_member', true);
    }

    public static function isAdminToMemberEnabled(): bool
    {
        return (bool) Settings::get('chats.admin_to_member', true);
    }

    public static function isAdminToAdminEnabled(): bool
    {
        return (bool) Settings::get('chats.admin_to_admin', true);
    }

    public static function isGroupEnabled(): bool
    {
        return (bool) Settings::get('chats.groups', true);
    }

    public static function maxGroupMembers(): int
    {
        return (int) Settings::get('chats.max_group_members', 50);
    }

    public static function allowAttachments(): bool
    {
        return (bool) Settings::get('chats.allow_attachments', true);
    }

    public static function messageMaxLength(): int
    {
        return (int) Settings::get('chats.message_max_length', 2000);
    }

    /**
     * Check if a DM is allowed between the given participant types.
     */
    public static function isDmAllowed(string $initiatorType, string $recipientType): bool
    {
        if ($initiatorType === 'user' && $recipientType === 'user') {
            return self::isMemberToMemberEnabled();
        }

        if ($initiatorType === 'admin' && $recipientType === 'admin') {
            return self::isAdminToAdminEnabled();
        }

        return self::isAdminToMemberEnabled();
    }
}
