@props(['page' => null, 'limit' => 1])

@php
    use App\Models\AdBanner;
    use Illuminate\Support\Facades\Storage;

    $page = (string) $page;
    $banners = collect();

    if (in_array($page, AdBanner::PAGES, true)) {
        $banners = AdBanner::query()
            ->with('image')
            ->activeAt()
            ->forTargetPage($page)
            ->where('show_on_web', true)
            ->orderByDesc('updated_at')
            ->limit((int) $limit)
            ->get();
    }
@endphp

@if ($banners->isNotEmpty())
    <div class="ad-banner-inline space-y-3" data-ad-banner-page="{{ $page }}">
        @foreach ($banners as $banner)
            @php
                $imgUrl = $banner->image
                    ? Storage::disk($banner->image->disk)->url($banner->image->path)
                    : null;
            @endphp

            @if ($imgUrl)
                <a
                    href="{{ $banner->redirect_url }}"
                    target="_blank"
                    rel="nofollow noopener sponsored"
                    class="ad-banner-inline__link block overflow-hidden rounded-lg shadow-sm"
                    style="aspect-ratio: 3 / 2;"
                    data-ad-banner-id="{{ $banner->id }}"
                    data-ad-banner-page="{{ $page }}"
                    data-ad-banner-track-click="{{ route('api.v1.ad-banners.click', ['id' => $banner->id]) }}"
                    data-ad-banner-track-impression="{{ route('api.v1.ad-banners.impression', ['id' => $banner->id]) }}"
                    onclick="window.__adBannerTrackClick && window.__adBannerTrackClick(this, event);"
                >
                    <img
                        src="{{ $imgUrl }}"
                        alt="{{ $banner->title ?: 'Sponsored' }}"
                        class="h-full w-full object-cover"
                        loading="lazy"
                    >
                </a>
            @endif
        @endforeach
    </div>

    @once
        @push('scripts')
            <script>
                (function () {
                    if (window.__adBannerTrackerLoaded) return;
                    window.__adBannerTrackerLoaded = true;

                    function ensureDeviceId() {
                        var key = 'fewa_ad_banner_device_id';
                        var existing = localStorage.getItem(key);
                        if (existing) return existing;
                        var fresh = (crypto && crypto.randomUUID) ? crypto.randomUUID() : ('dev-' + Date.now() + '-' + Math.random());
                        localStorage.setItem(key, fresh);
                        return fresh;
                    }

                    window.__adBannerTrackImpression = function (el) {
                        var url = el.dataset.adBannerTrackImpression;
                        if (!url) return;
                        var fd = new FormData();
                        fd.append('device_id', ensureDeviceId());
                        fd.append('page', el.dataset.adBannerPage || '');
                        if (navigator.sendBeacon) {
                            navigator.sendBeacon(url, fd);
                        } else {
                            fetch(url, { method: 'POST', body: fd, keepalive: true });
                        }
                    };

                    window.__adBannerTrackClick = function (el) {
                        var url = el.dataset.adBannerTrackClick;
                        if (!url) return true;
                        var fd = new FormData();
                        fd.append('device_id', ensureDeviceId());
                        fd.append('page', el.dataset.adBannerPage || '');
                        try {
                            if (navigator.sendBeacon) navigator.sendBeacon(url, fd);
                            else fetch(url, { method: 'POST', body: fd, keepalive: true });
                        } catch (e) { /* swallow — never block navigation */ }
                        return true;
                    };

                    function fireImpressionsInView() {
                        var nodes = document.querySelectorAll('[data-ad-banner-track-impression]');
                        nodes.forEach(function (el) {
                            if (el.__impressed) return;
                            var rect = el.getBoundingClientRect();
                            if (rect.top < window.innerHeight && rect.bottom > 0) {
                                el.__impressed = true;
                                window.__adBannerTrackImpression(el);
                            }
                        });
                    }

                    document.addEventListener('DOMContentLoaded', fireImpressionsInView);
                    window.addEventListener('scroll', fireImpressionsInView, { passive: true });
                })();
            </script>
        @endpush
    @endonce
@endif
