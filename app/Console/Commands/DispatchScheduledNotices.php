<?php

namespace App\Console\Commands;

use App\Events\NoticePublished;
use App\Models\Notice;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class DispatchScheduledNotices extends Command
{
    protected $signature = 'notices:dispatch-scheduled';

    protected $description = 'Dispatch notices that were scheduled for delivery';

    public function handle(): int
    {
        $now = Carbon::now();

        $notices = Notice::query()
            ->where('publish_status', 'published')
            ->whereNotNull('scheduled_for')
            ->where('scheduled_for', '<=', $now)
            ->orderBy('scheduled_for')
            ->limit(50)
            ->get();

        if ($notices->isEmpty()) {
            $this->info('No scheduled notices ready for dispatch.');

            return self::SUCCESS;
        }

        foreach ($notices as $notice) {
            $notice->forceFill([
                'scheduled_for' => null,
                'published_at' => $notice->published_at ?? $now,
            ])->save();

            NoticePublished::dispatch($notice->fresh());

            $this->info(sprintf('Dispatched notice #%d (%s)', $notice->id, $notice->title_en));
        }

        return self::SUCCESS;
    }
}

