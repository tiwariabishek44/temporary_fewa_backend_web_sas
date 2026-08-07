    {{-- Hero Banner --}}
    @if (!empty($home['banner']['image_url']))
        <div data-section="banner">
            <picture>
                @if (!empty($home['banner']['mobile_image_url']))
                    <source media="(max-width: 767px)" srcset="{{ $home['banner']['mobile_image_url'] }}">
                @endif
                <source media="(min-width: 768px)" srcset="{{ $home['banner']['image_url'] }}">
                <img src="{{ $home['banner']['image_url'] }}"
                     alt="{{ $home['banner']['image_alt'] ?? '' }}"
                     class="block w-full object-cover md:aspect-[5/2] {{ !empty($home['banner']['mobile_image_url']) ? 'aspect-[3/4]' : 'aspect-[5/2]' }}"
                     loading="eager">
            </picture>
        </div>
    @endif
