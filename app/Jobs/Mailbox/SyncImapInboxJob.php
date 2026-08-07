<?php

namespace App\Jobs\Mailbox;

use App\Models\AdminMailAccount;
use App\Services\Mailbox\ImapService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncImapInboxJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    /**
     * Unique lock lasts 5 minutes — prevents duplicate sync jobs for the same account+folder.
     */
    public int $uniqueFor = 300;

    public function __construct(
        private readonly int $adminMailAccountId,
        private readonly string $folder = 'INBOX',
    ) {
        $this->onQueue('default');
    }

    /**
     * Unique ID = account + folder so only one sync per account/folder at a time.
     */
    public function uniqueId(): string
    {
        return "imap-sync-{$this->adminMailAccountId}-{$this->folder}";
    }

    public function handle(ImapService $imapService): void
    {
        $account = AdminMailAccount::find($this->adminMailAccountId);

        if (! $account || ! $account->is_verified) {
            return;
        }

        try {
            $synced = $imapService->syncFolder($account, $this->folder);

            Log::info('IMAP sync completed', [
                'admin_user_id' => $account->admin_user_id,
                'folder' => $this->folder,
                'synced' => $synced,
            ]);
        } catch (Throwable $e) {
            Log::error('IMAP sync failed', [
                'admin_user_id' => $account->admin_user_id,
                'folder' => $this->folder,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
