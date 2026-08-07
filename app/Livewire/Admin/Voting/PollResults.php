<?php

namespace App\Livewire\Admin\Voting;

use App\Models\Poll;
use App\Services\Audience\AudienceResolver;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class PollResults extends Component
{
    public int $pollId;

    public function mount(Poll|int $poll): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'voting.view_results'), 403);

        $this->pollId = $poll instanceof Poll ? $poll->id : (int) $poll;
    }

    public function render(): View
    {
        $poll = Poll::query()->with('options')->findOrFail($this->pollId);

        // ANONYMOUS: only aggregate numbers leave this method. The tally is a
        // COUNT(*) GROUP BY option — member identities are never loaded or
        // passed to the view.
        $tally = $poll->tally();
        $totalVotes = $poll->totalVotes();
        $eligibleCount = app(AudienceResolver::class)->count($poll->audience_filters ?? []);

        // Per-option aggregate rows: label, count, and share of total selections.
        // The percentage divides by the sum of selections (a multi-select poll
        // can have more selections than voters), so bars are proportional.
        $totalSelections = array_sum($tally);

        $optionRows = $poll->options->map(function ($option) use ($tally, $totalSelections): array {
            $count = (int) ($tally[$option->id] ?? 0);

            return [
                'label' => $option->label,
                'count' => $count,
                'percent' => $totalSelections > 0 ? round($count / $totalSelections * 100, 1) : 0.0,
            ];
        })->all();

        $turnout = $eligibleCount > 0 ? round($totalVotes / $eligibleCount * 100, 1) : 0.0;

        return view('livewire.admin.voting.poll-results', [
            'poll' => $poll,
            'optionRows' => $optionRows,
            'totalVotes' => $totalVotes,
            'eligibleCount' => $eligibleCount,
            'turnout' => $turnout,
        ])->layout('layouts.dashboard');
    }
}
