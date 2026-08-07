<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Professional;
use App\Models\ProfessionalCategory;
use Illuminate\Http\Request;

class ProfessionalsPublicController extends Controller
{
    public function index(Request $request)
    {
        $query = Professional::query()->approved()->with('category')->orderByDesc('id');

        if ($cat = $request->query('category')) {
            $query->byCategory((int) $cat);
        }
        if ($q = $request->query('q')) {
            $query->search($q);
        }

        return view('public.professionals.index', [
            'professionals' => $query->paginate(24)->withQueryString(),
            'categories' => ProfessionalCategory::active()->get(),
            'activeCategory' => (int) $request->query('category'),
            'q' => (string) $request->query('q'),
        ]);
    }

    public function show(int $id)
    {
        $pro = Professional::query()
            ->approved()
            ->with('category.fieldDefinitions')
            ->findOrFail($id);

        return view('public.professionals.show', ['professional' => $pro]);
    }
}
