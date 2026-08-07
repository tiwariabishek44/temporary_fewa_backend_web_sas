@extends('layouts.public')

@section('content')
<div class="max-w-3xl mx-auto px-4 py-10 space-y-6">
    <a href="{{ route('public.professionals.index') }}" class="text-sm text-gray-500">&larr; Back</a>
    <div class="border p-6">
        <div class="text-xs uppercase text-gray-500">{{ $professional->category->name_en }}</div>
        <h1 class="text-2xl font-semibold mt-1">{{ $professional->full_name }}</h1>
        <div class="text-sm text-gray-600 mt-1">License: {{ $professional->license_number }}</div>

        <dl class="grid grid-cols-2 gap-4 mt-6 text-sm">
            @if ($professional->city) <div><dt class="text-gray-500">City</dt><dd>{{ $professional->city }}</dd></div> @endif
            @if ($professional->district) <div><dt class="text-gray-500">District</dt><dd>{{ $professional->district }}</dd></div> @endif
            @foreach ($professional->category->fieldDefinitions->where('public_visible', true) as $f)
                @php $val = data_get($professional->custom_fields, $f->key); @endphp
                @if ($val)
                    <div>
                        <dt class="text-gray-500">{{ $f->label_en }}</dt>
                        <dd>{{ is_array($val) ? implode(', ', $val) : $val }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
    </div>
</div>
@endsection
