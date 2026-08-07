@php $locale = app()->getLocale(); @endphp

<div class="container mx-auto px-4 py-8 max-w-3xl">
    <a href="{{ route('public.recalls.index') }}" class="text-sm text-text-muted hover:text-text mb-4 inline-flex items-center gap-1">
        ← {{ $locale === 'ne' ? 'फिर्ता' : 'Back to Recalls' }}
    </a>

    <article class="mt-4">
        <header class="mb-6">
            <h1 class="text-2xl font-semibold text-text">
                {{ $locale === 'ne' && $recall->title_ne ? $recall->title_ne : $recall->title_en }}
            </h1>
            <p class="text-sm text-text-muted mt-1">
                {{ $locale === 'ne' ? 'प्रकाशित:' : 'Published:' }}
                {{ $recall->published_at?->format('d M Y') }}
            </p>
        </header>

        @if ($recall->description_en || $recall->description_ne)
            <section class="mb-6 text-text">
                <h2 class="font-medium mb-1">{{ $locale === 'ne' ? 'विवरण' : 'Description' }}</h2>
                <p class="text-sm">
                    {{ $locale === 'ne' && $recall->description_ne ? $recall->description_ne : $recall->description_en }}
                </p>
            </section>
        @endif

        @if ($recall->reason_en || $recall->reason_ne)
            <section class="mb-6 text-text">
                <h2 class="font-medium mb-1">{{ $locale === 'ne' ? 'रिकलको कारण' : 'Reason for Recall' }}</h2>
                <p class="text-sm">
                    {{ $locale === 'ne' && $recall->reason_ne ? $recall->reason_ne : $recall->reason_en }}
                </p>
            </section>
        @endif

        @if ($recall->items->isNotEmpty())
            <section class="mb-6">
                <h2 class="font-medium text-text mb-3">
                    {{ $locale === 'ne' ? 'प्रभावित उत्पादनहरू' : 'Affected Products' }}
                </h2>
                <div class="overflow-x-auto">
                    <table class="admin-table--cards w-full text-sm border border-border">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="text-left px-3 py-2 text-text-muted font-medium border-b border-border">
                                    {{ $locale === 'ne' ? 'औषधि नाम' : 'Medicine Name' }}
                                </th>
                                <th class="text-left px-3 py-2 text-text-muted font-medium border-b border-border">
                                    {{ $locale === 'ne' ? 'ब्याच नम्बर' : 'Batch No.' }}
                                </th>
                                <th class="text-left px-3 py-2 text-text-muted font-medium border-b border-border">
                                    {{ $locale === 'ne' ? 'उत्पादक' : 'Manufacturer' }}
                                </th>
                                <th class="text-left px-3 py-2 text-text-muted font-medium border-b border-border">
                                    {{ $locale === 'ne' ? 'म्याद समाप्ति' : 'Expiry' }}
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recall->items as $item)
                                <tr class="border-b border-border last:border-0">
                                    <td data-label="{{ $locale === 'ne' ? 'औषधि नाम' : 'Medicine Name' }}" class="px-3 py-2 text-text">{{ $item->medicine_name }}</td>
                                    <td data-label="{{ $locale === 'ne' ? 'ब्याच नम्बर' : 'Batch No.' }}" class="px-3 py-2 text-text font-mono">{{ $item->batch_number }}</td>
                                    <td data-label="{{ $locale === 'ne' ? 'उत्पादक' : 'Manufacturer' }}" class="px-3 py-2 text-text">{{ $item->manufacturer_name ?? '—' }}</td>
                                    <td data-label="{{ $locale === 'ne' ? 'म्याद समाप्ति' : 'Expiry' }}" class="px-3 py-2 text-text">{{ $item->exp_date?->format('d M Y') ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif

        @if ($recall->attachment)
            <section class="mb-6">
                <a
                    href="{{ route('files.private', $recall->attachment) }}"
                    target="_blank"
                    class="inline-flex items-center gap-2 text-sm text-brand-primary hover:underline"
                >
                    📄 {{ $locale === 'ne' ? 'संलग्नक डाउनलोड गर्नुहोस्' : 'Download Attachment' }}
                </a>
            </section>
        @endif
    </article>
</div>
