<?php

namespace App\Livewire\Superadmin\Marketing;

use App\Models\LandingPage;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class LandingPagesTable extends Component
{
    public function togglePublished(int $pageId): void
    {
        $page = LandingPage::findOrFail($pageId);
        $page->update(['is_published' => ! $page->is_published]);

        session()->flash('message', "Page '{$page->title}' " . ($page->is_published ? 'published' : 'unpublished') . '.');
    }

    public function delete(int $pageId): void
    {
        $page = LandingPage::findOrFail($pageId);

        if ($page->is_system) {
            session()->flash('error', "System page '{$page->title}' cannot be deleted.");
            return;
        }

        $title = $page->title;
        $page->delete();

        session()->flash('message', "Page '{$title}' deleted.");
    }

    public function ensureSystemPages(): void
    {
        $defaults = [
            'about' => 'About FewaOMS',
            'contact' => 'Contact',
            'terms' => 'Terms of service',
            'privacy' => 'Privacy policy',
        ];

        foreach ($defaults as $slug => $title) {
            LandingPage::query()->firstOrCreate(
                ['slug' => $slug],
                [
                    'title' => $title,
                    'is_published' => false,
                    'is_system' => true,
                    'sort_order' => 0,
                ],
            );
        }

        session()->flash('message', 'System pages ensured.');
    }

    public function render(): View
    {
        $pages = LandingPage::query()
            ->orderBy('sort_order')
            ->orderBy('slug')
            ->get();

        return view('livewire.superadmin.marketing.landing-pages-table', [
            'pages' => $pages,
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Marketing Pages',
        ]);
    }
}
