<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\Definition;
use App\Support\Medicines\TerminologySource;
use Illuminate\Contracts\View\View;

/**
 * The public medicine glossary — /medicines/definitions.
 *
 * ROUTE ORDER: this MUST be registered before `/medicines/{slug}` in
 * routes/tenant-web.php or the catch-all swallows it as a brand slug and the
 * page 404s. See the comment on the route itself.
 *
 * NO ALPINE: the public layout ships only @vite(app.js); Alpine arrives via
 * Livewire, and this page renders none. The view's accordion is CSS-only
 * <details>/<summary>. An x-data/x-show accordion here would silently do
 * nothing — the terms would render permanently collapsed and unopenable.
 */
class MedicineDefinitionsController extends Controller
{
    public function __invoke(): View
    {
        $groups = Definition::grouped();

        return view('frontend.medicines.definitions', [
            'ladder' => $groups[Definition::GROUP_LADDER],
            'otherWords' => $groups[Definition::GROUP_OTHER_WORDS],
            'medicalDetails' => $groups[Definition::GROUP_MEDICAL_DETAILS],

            // The intro / lead-in / closing prose. Not in `definitions` (its
            // group enum admits only the three TERM groups), so it is read
            // straight from the shipped source. Degrades to empty strings if the
            // data file is absent — the terms still render.
            'prose' => TerminologySource::prose(),
        ]);
    }
}
