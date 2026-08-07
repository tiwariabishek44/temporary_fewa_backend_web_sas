<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\AvailabilityNetwork;
use App\Models\Event;
use App\Models\Notice;
use App\Services\PublicSite\DownloadCenter;
use App\Services\PublicSite\PressRoom;
use App\Support\Content\HomePageRepository;
use App\Support\Settings\Settings;
use App\Support\Theme\PageSectionLayout;
use App\Support\Theme\Theme;
use Illuminate\Contracts\View\View;

class PublicHomeController extends Controller
{
    public function __construct(
        private readonly DownloadCenter $downloadCenter,
        private readonly PressRoom $pressRoom,
    ) {}

    public function __invoke(): View
    {
        $locale = app()->getLocale();

        if (! Settings::isModuleEnabled('cms_pages')) {
            $theme = Theme::all();

            return view('public.minimal-home', [
                'logoUrl' => $theme['theme.logo.primary_path'] ?? asset('icons/logo.png'),
                'orgName' => Settings::get("org.name_{$locale}", Settings::get('org.name_en')),
            ]);
        }

        $latestDownloads = Settings::isModuleEnabled('downloads')
            ? $this->downloadCenter->listLatest($locale, 10)
            : [];

        $latestPressReleases = Settings::isModuleEnabled('press_releases')
            ? $this->pressRoom->listLatest($locale, 10)
            : [];

        $latestNotices = Notice::query()
            ->published()
            ->currentlyValid()
            ->with('attachments')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->take(10)
            ->get()
            ->map(fn (Notice $notice) => [
                'id' => $notice->id,
                'title' => $notice->localizedTitle($locale),
                'published_at' => optional($notice->published_at)->toIso8601String(),
                'web_url' => route('public.notices.show', $notice),
                'has_attachments' => $notice->attachments->isNotEmpty(),
            ])
            ->values()
            ->all();

        $upcomingEvents = Event::query()
            ->published()
            ->upcoming()
            ->with('heroMedia')
            ->orderBy('starts_at')
            ->orderBy('id')
            ->take(10)
            ->get()
            ->map(fn (Event $event) => [
                'id' => $event->id,
                'title' => $event->localizedTitle($locale),
                'summary' => $event->localizedSummary($locale),
                'slug' => $event->slug,
                'venue' => $event->localizedVenue($locale),
                'starts_at' => optional($event->starts_at)->toIso8601String(),
                'ends_at' => optional($event->ends_at)->toIso8601String(),
                'web_url' => route('public.events.show', $event),
            ])
            ->values()
            ->all();

        // NCDA Network — published availability networks (Medicine Availability
        // module). Kept as a small, self-contained block so parallel edits to
        // this controller rebase cleanly. Only "published" networks are active.
        $networks = Settings::isModuleEnabled('availability_networks')
            ? AvailabilityNetwork::query()
                ->where('status', 'published')
                ->with('banner')
                ->latest('id')
                ->take(8)
                ->get()
                ->map(fn (AvailabilityNetwork $n) => [
                    'title' => $n->{'title_'.$locale} ?: $n->title_en,
                    'description' => $n->{'description_'.$locale} ?: ($n->description_en ?? ''),
                    'slug' => $n->slug,
                    'banner_url' => $n->banner?->url(),
                    'web_url' => route('public.availability.show', $n->slug),
                ])
                ->all()
            : [];

        // Newest active (published, not withdrawn) recall notice — surfaced as an
        // auto-opening homepage modal when the recall_reporting module is enabled.
        // Self-contained block: keep it additive so it rebases cleanly.
        $activeRecall = null;
        if (Settings::isModuleEnabled('recall_reporting')) {
            $recall = \App\Models\RecallNotice::query()
                ->where('status', 'published')
                ->whereNull('withdrawn_at')
                ->with('medicine')
                ->latest('published_at')
                ->latest('id')
                ->first();

            if ($recall) {
                $activeRecall = [
                    'id' => $recall->id,
                    'title' => $recall->{'title_'.$locale} ?: $recall->title_en,
                    'description' => $recall->{'description_'.$locale} ?: ($recall->description_en ?? ''),
                    'reason' => $recall->{'reason_'.$locale} ?: ($recall->reason_en ?? ''),
                    // Medicine has a single (non-translatable) `name` column.
                    'medicine' => optional($recall->medicine)->name,
                    'web_url' => route('public.recalls.show', $recall),
                ];
            }
        }

        return view('public.home', [
            'home' => HomePageRepository::forWeb($locale),
            'locale' => $locale,
            'latestDownloads' => $latestDownloads,
            'latestPressReleases' => $latestPressReleases,
            'latestNotices' => $latestNotices,
            'upcomingEvents' => $upcomingEvents,
            'networks' => $networks,
            'sections' => PageSectionLayout::resolve('home'),
            'activeRecall' => $activeRecall,
        ]);
    }
}
