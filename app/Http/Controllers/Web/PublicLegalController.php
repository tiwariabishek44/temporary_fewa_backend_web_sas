<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\LegalCategory;
use Illuminate\Contracts\View\View;

class PublicLegalController extends Controller
{
    public function __invoke(): View
    {
        $categories = LegalCategory::query()
            ->where('is_active', true)
            ->with(['documents' => fn ($q) => $q->published()->orderByDesc('published_at')])
            ->orderBy('sort_order')
            ->orderBy('name_en')
            ->get()
            ->filter(fn ($c) => $c->documents->isNotEmpty())
            ->values();

        return view('public.legal.index', ['categories' => $categories]);
    }
}
