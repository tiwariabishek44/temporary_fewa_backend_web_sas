@extends('layouts.public')

@section('content')
<div class="max-w-6xl mx-auto px-4 py-10 space-y-6">
    <h1 class="text-3xl font-semibold">Professionals</h1>

    <form method="GET" class="flex gap-3 flex-wrap" role="search">
        <label for="professionals-search" class="sr-only">Search by name or license</label>
        <input id="professionals-search" type="search" name="q" value="{{ $q }}" placeholder="Search by name or license" aria-label="Search by name or license" class="border px-3 py-2 w-72">
        <label for="professionals-category" class="sr-only">Category</label>
        <select id="professionals-category" name="category" aria-label="Category" class="border px-3 py-2">
            <option value="">All categories</option>
            @foreach ($categories as $cat)
                <option value="{{ $cat->id }}" @selected($activeCategory === $cat->id)>{{ $cat->name_en }}</option>
            @endforeach
        </select>
        <button class="bg-black text-white px-4">Filter</button>
    </form>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        @forelse ($professionals as $p)
            <a href="{{ route('public.professionals.show', $p->id) }}" class="block border p-4 hover:shadow">
                <div class="text-xs uppercase text-gray-500">{{ $p->category->name_en }}</div>
                <div class="text-lg font-medium mt-1">{{ $p->full_name }}</div>
                <div class="text-sm text-gray-600">{{ $p->license_number }}</div>
                @if ($p->city) <div class="text-xs text-gray-500 mt-1">{{ $p->city }}</div> @endif
            </a>
        @empty
            <div class="col-span-3 text-center text-gray-500 py-12">No professionals listed yet.</div>
        @endforelse
    </div>

    {{ $professionals->links() }}
</div>
@endsection
