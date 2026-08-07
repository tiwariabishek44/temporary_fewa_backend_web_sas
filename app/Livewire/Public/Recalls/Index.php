<?php

namespace App\Livewire\Public\Recalls;

use App\Models\RecallNotice;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    protected $queryString = [
        'search' => ['except' => ''],
    ];

    public function render(): View
    {
        $recalls = RecallNotice::query()
            ->where('status', 'published')
            ->when($this->search, fn ($q) => $q->where(function ($inner) {
                $inner->where('title_en', 'like', '%'.$this->search.'%')
                    ->orWhere('title_ne', 'like', '%'.$this->search.'%');
            }))
            ->withCount('items')
            ->orderByDesc('published_at')
            ->paginate(15);

        $title = app()->getLocale() === 'ne' ? 'रिकल सूचनाहरू' : 'Recall Notices';

        return view('livewire.public.recalls.index', compact('recalls'))
            ->layout('layouts.public', ['title' => $title]);
    }
}
