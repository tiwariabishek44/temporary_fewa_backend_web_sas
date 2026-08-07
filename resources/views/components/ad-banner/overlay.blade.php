@php
    use App\Models\AdBanner;
    use Illuminate\Support\Facades\Storage;

    $banner = AdBanner::query()
        ->with('image')
        ->activeAt()
        ->forOverlay()
        ->where('show_on_web', true)
        ->orderByDesc('updated_at')
        ->first();
@endphp

@if ($banner && $banner->image)
    @php
        $imgUrl = Storage::disk($banner->image->disk)->url($banner->image->path);
    @endphp

    <div
        id="ad-banner-overlay-root"
        data-ad-banner-id="{{ $banner->id }}"
        data-track-impression="{{ route('api.v1.ad-banners.impression', ['id' => $banner->id]) }}"
        data-track-click="{{ route('api.v1.ad-banners.click', ['id' => $banner->id]) }}"
        data-track-dismiss="{{ route('api.v1.ad-banners.dismiss', ['id' => $banner->id]) }}"
        class="hidden"
    >
        <div class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/60 p-4" id="ad-banner-overlay-inner">
            <div class="relative w-full max-w-2xl">
                <button
                    type="button"
                    id="ad-banner-overlay-close"
                    class="absolute -top-3 -right-3 z-10 flex h-9 w-9 items-center justify-center rounded-full bg-white text-2xl text-gray-800 shadow-lg hover:bg-gray-100"
                    aria-label="Dismiss"
                >×</button>
                <a
                    id="ad-banner-overlay-link"
                    href="{{ $banner->redirect_url }}"
                    target="_blank"
                    rel="nofollow noopener sponsored"
                    class="block overflow-hidden rounded-lg shadow-2xl"
                    style="aspect-ratio: 3 / 2;"
                >
                    <img src="{{ $imgUrl }}" alt="{{ $banner->title ?: 'Sponsored' }}" class="h-full w-full object-cover">
                </a>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            (function () {
                var root = document.getElementById('ad-banner-overlay-root');
                if (!root) return;

                var bannerId = root.dataset.adBannerId;
                var dismissedKey = 'fewa_ad_banner_overlay_dismissed_' + bannerId;
                if (localStorage.getItem(dismissedKey)) {
                    root.remove();
                    return;
                }

                var deviceKey = 'fewa_ad_banner_device_id';
                var deviceId = localStorage.getItem(deviceKey);
                if (!deviceId) {
                    deviceId = (crypto && crypto.randomUUID) ? crypto.randomUUID() : ('dev-' + Date.now() + '-' + Math.random());
                    localStorage.setItem(deviceKey, deviceId);
                }

                root.classList.remove('hidden');

                function send(url) {
                    var fd = new FormData();
                    fd.append('device_id', deviceId);
                    fd.append('page', 'overlay');
                    try {
                        if (navigator.sendBeacon) navigator.sendBeacon(url, fd);
                        else fetch(url, { method: 'POST', body: fd, keepalive: true });
                    } catch (e) { /* swallow */ }
                }

                send(root.dataset.trackImpression);

                var link = document.getElementById('ad-banner-overlay-link');
                if (link) {
                    link.addEventListener('click', function () {
                        send(root.dataset.trackClick);
                    });
                }

                document.getElementById('ad-banner-overlay-close').addEventListener('click', function () {
                    localStorage.setItem(dismissedKey, '1');
                    send(root.dataset.trackDismiss);
                    root.remove();
                });
            })();
        </script>
    @endpush
@endif
