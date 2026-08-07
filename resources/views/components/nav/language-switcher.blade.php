@props(['supported' => [], 'active' => 'en'])

@if (count($supported) > 1)
    <div class="flex items-center gap-2">
        @foreach($supported as $locale)
            <form method="POST" action="{{ route('locale.store') }}" class="inline-flex" data-language-form>
                @csrf
                <input type="hidden" name="locale" value="{{ $locale }}">
                <button type="submit" class="border px-3 py-1 text-xs uppercase tracking-[0.2em] transition @if($active === $locale) bg-brand-primary text-white border-brand-primary @else text-white/70 border-white/20 hover:bg-white/10 hover:text-white @endif">
                    {{ strtoupper($locale) }}
                </button>
            </form>
        @endforeach
    </div>
@endif
