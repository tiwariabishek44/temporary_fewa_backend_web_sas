<?php

namespace App\Services\Mailbox;

use App\Models\AdminUser;
use App\Models\MailContact;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Collection;

class ContactService
{
    /**
     * Auto-add external recipients (not in the User table) to the contact list.
     */
    public function autoAddFromRecipients(AdminUser $admin, ?array $toJson, ?array $ccJson = null): void
    {
        $allRecipients = collect($toJson ?? [])
            ->merge($ccJson ?? [])
            ->filter(fn (array $r) => ! empty($r['email']))
            ->unique('email');

        // Get all system user emails in one query
        $systemEmails = User::query()
            ->whereIn('email', $allRecipients->pluck('email'))
            ->pluck('email')
            ->all();

        foreach ($allRecipients as $recipient) {
            // Skip system users — they're already in the member directory
            if (in_array($recipient['email'], $systemEmails, true)) {
                continue;
            }

            MailContact::updateOrCreate(
                [
                    'admin_user_id' => $admin->id,
                    'email' => $recipient['email'],
                ],
                [
                    'name' => $recipient['name'] ?? null,
                    'source' => 'auto',
                ]
            );
        }
    }

    /**
     * Search contacts and members for autocomplete.
     *
     * @return Collection<int, array{email: string, name: string|null, type: string}>
     */
    public function search(AdminUser $admin, string $query): Collection
    {
        $query = trim($query);

        if (strlen($query) < 2) {
            return collect();
        }

        $searchTerm = $query;

        // Search admin's contacts
        $contacts = MailContact::query()
            ->where('admin_user_id', $admin->id)
            ->where(function ($q) use ($searchTerm) {
                $q->where('email', 'like', "%{$searchTerm}%")
                    ->orWhere('name', 'like', "%{$searchTerm}%");
            })
            ->limit(10)
            ->get()
            ->map(fn (MailContact $c) => [
                'email' => $c->email,
                'name' => $c->name,
                'type' => 'contact',
            ])
            ->values();

        // Search system members/users
        $members = User::query()
            ->whereNotNull('email')
            ->where(function ($q) use ($searchTerm) {
                $q->where('email', 'like', "%{$searchTerm}%")
                    ->orWhere('name', 'like', "%{$searchTerm}%");
            })
            ->limit(10)
            ->get()
            ->map(fn (User $u) => [
                'email' => $u->email,
                'name' => $u->name,
                'type' => $u->is_member ? 'member' : 'user',
            ])
            ->values();

        return collect([...$contacts->all(), ...$members->all()])
            ->unique('email')
            ->take(15)
            ->values();
    }
}
