<?php

namespace App\Livewire\Public\Recalls;

use App\Models\RecallNotice;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Show extends Component
{
    public RecallNotice $recall;

    public function mount(RecallNotice $recall): void
    {
        if (! $recall->isPublished()) {
            abort(404);
        }

        $this->recall = $recall->load(['items', 'attachment']);
    }

    public function render(): View
    {
        $title = app()->getLocale() === 'ne' && $this->recall->title_ne
            ? $this->recall->title_ne
            : $this->recall->title_en;

        return view('livewire.public.recalls.show')
            ->layout('layouts.public', ['title' => $title]);
    }
}
