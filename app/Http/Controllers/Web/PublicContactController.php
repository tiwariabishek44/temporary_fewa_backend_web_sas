<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Support\Content\StaticPageRepository;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PublicContactController extends Controller
{
    public function show(): View
    {
        $locale = app()->getLocale();
        $page = StaticPageRepository::contact($locale);

        abort_unless($page, 404);

        $hasCoordinates = filled($page['map']['latitude']) && filled($page['map']['longitude']);
        $zoom = $page['map']['zoom'] ?? 15;

        $page['map']['is_enabled'] = $hasCoordinates;
        $page['map']['embed_url'] = $hasCoordinates
            ? sprintf(
                'https://www.google.com/maps?q=%s,%s&z=%s&output=embed',
                $page['map']['latitude'],
                $page['map']['longitude'],
                $zoom
            )
            : null;

        return view('public.contact', [
            'page' => $page,
        ]);
    }

    public function submit(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'string', 'email', 'max:160'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        ContactMessage::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'message' => $data['message'],
            'ip_address' => $request->ip(),
            'submitted_at' => now(),
        ]);

        return redirect()
            ->route('public.contact')
            ->with('status', trans('cms.contact.api_thank_you', [], app()->getLocale()));
    }
}
