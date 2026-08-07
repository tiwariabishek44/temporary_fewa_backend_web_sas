<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\SavingScheme;
use App\Models\SavingSchemeCategory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class SavingSchemesPublicController extends Controller
{
    public function index(Request $request): View
    {
        $query = SavingScheme::query()->publicVisible()->with('category')->ordered();

        $activeCategory = (int) $request->query('category', 0);
        if ($activeCategory > 0) {
            $query->byCategory($activeCategory);
        }

        return view('public.saving-schemes.index', [
            'schemes' => $query->paginate(12)->withQueryString(),
            'categories' => SavingSchemeCategory::query()->active()->get(),
            'activeCategory' => $activeCategory,
        ]);
    }

    public function show(int $id): View
    {
        $scheme = SavingScheme::query()
            ->publicVisible()
            ->with('category')
            ->whereKey($id)
            ->first();

        abort_if($scheme === null, 404);

        return view('public.saving-schemes.show', ['scheme' => $scheme]);
    }
}
