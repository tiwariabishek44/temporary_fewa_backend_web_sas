@extends('layouts.public')

@section('title', $form->title())

@section('content')
    @php($locale = app()->getLocale())
    {{-- Page header --}}
    <section class="bg-surface px-4 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-2xl">
            @if ($form->bannerUrl())
                <div class="mb-6 overflow-hidden rounded-lg border border-border shadow-sm">
                    <img src="{{ $form->bannerUrl() }}" alt="{{ $form->title() }}"
                         class="aspect-[3/2] w-full object-cover">
                </div>
            @endif
            <h1 class="font-display text-3xl font-bold text-text sm:text-4xl">{{ $form->title() }}</h1>
            @php($description = ($locale === 'ne' ? $form->description_ne : null) ?: $form->description_en)
            @if (filled($description))
                {{-- Rich-text description (cleaned-on-write via Purifier `richtext`,
                     so unescaped output is safe). --}}
                <div class="prose mt-4 max-w-none leading-relaxed text-text prose-img:mx-auto prose-img:rounded-lg">
                    {!! $description !!}
                </div>
            @endif
        </div>
    </section>

    {{-- Form --}}
    <section class="relative bg-surface px-4 py-14 sm:px-6 lg:px-8">
        <div class="relative mx-auto max-w-2xl">
            @if (session('form_success'))
                <div class="mb-6 rounded border border-brand-secondary/30 bg-brand-secondary/10 px-4 py-3 text-sm text-brand-secondary">
                    {{ session('form_success') }}
                </div>
            @endif

            @if (session('form_closed'))
                <div class="mb-6 rounded border border-warning/30 bg-warning/10 px-4 py-3 text-sm text-text">
                    {{ __('This form is no longer accepting responses.') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-6 rounded border border-danger/30 bg-danger/10 px-4 py-3 text-sm text-danger">
                    <p class="font-semibold">{{ __('Please correct the errors below.') }}</p>
                    <ul class="mt-2 list-disc space-y-1 pl-5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="border border-border bg-white p-6 sm:p-8">
                <form action="{{ route('public.forms.submit', ['form' => $form->slug]) }}"
                      method="POST" enctype="multipart/form-data" class="space-y-6" data-forms-public>
                    @csrf

                    {{-- Honeypot: hidden from humans, tempting to bots. Not aria-hidden=false; --}}
                    {{-- absolutely positioned off-canvas + autocomplete off + tabindex -1. --}}
                    <div aria-hidden="true" style="position:absolute;left:-9999px;top:-9999px;height:0;width:0;overflow:hidden;">
                        <label for="website">{{ __('Website') }}</label>
                        <input type="text" name="website" id="website" tabindex="-1" autocomplete="off" value="">
                    </div>

                    {{-- Render-time timestamp trap (server compares elapsed seconds). --}}
                    <input type="hidden" name="form_ts" value="{{ $formTs }}">

                    {{-- Each field is wrapped in a keyed container. A conditional
                         field also carries data-condition-* hooks that the vanilla
                         JS engine (resources/js/forms-public.js) reads to show/hide
                         it live as its source control changes. Server-side authority
                         still excludes hidden fields from validation; the JS only
                         drives the live UX. --}}
                    @foreach ($form->fields as $field)
                        @php($condition = is_array($field->conditional_json) ? $field->conditional_json : null)
                        <div data-form-field
                             data-field-key="{{ $field->key }}"
                             @if ($condition && filled($condition['source_key'] ?? null))
                                 data-condition-source="{{ $condition['source_key'] }}"
                                 data-condition-operator="{{ $condition['operator'] ?? 'filled' }}"
                                 @if (($condition['operator'] ?? null) === 'equals')
                                     data-condition-value="{{ $condition['value'] ?? '' }}"
                                 @endif
                             @endif>
                            @include('public.forms.partials.field-' . $field->type, ['field' => $field, 'locale' => $locale])
                        </div>
                    @endforeach

                    <button type="submit"
                            class="hero-gradient inline-flex w-full items-center justify-center gap-2 rounded px-6 py-3.5 font-semibold text-white shadow transition-all hover:-translate-y-0.5 hover:shadow-lg">
                        {{ __('Submit') }}
                    </button>
                </form>
            </div>
        </div>
    </section>
@endsection
