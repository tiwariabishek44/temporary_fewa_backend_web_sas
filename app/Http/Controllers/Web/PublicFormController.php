<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\PublicFormSubmitRequest;
use App\Models\Form;
use App\Services\Forms\FormSubmissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Public, anonymous form page + submit. Mirrors PublicRemovalRequestController:
 * a GET renders the form (or a friendly closed state), a POST validates against
 * the form's own field definitions and writes a FormSubmission.
 *
 * The route is module-gated (module:form_generator) and the POST is throttled.
 * Gating decisions:
 *   - unknown slug or module disabled → 404 (route binding / middleware),
 *   - draft form → 404 (never publicly addressable),
 *   - published but closed / not-yet-open / over-cap → the closed view (GET) or
 *     a redirect to the closed view (POST) — symmetric, never a 404.
 *
 * Spam: a hidden honeypot field + a render-time timestamp trap let an obvious
 * bot submit be dropped silently (redirect to success without persisting) so it
 * can't distinguish a drop from a real success. The detection lives in
 * PublicFormSubmitRequest so it runs before field validation.
 */
class PublicFormController extends Controller
{
    public function __construct(
        private readonly FormSubmissionService $submissionService,
    ) {}

    public function show(Form $form): View
    {
        // A draft form is never publicly addressable.
        abort_if($form->status === 'draft', 404);

        $form->loadMissing('fields');
        // Eager-load the banner so the show view's two bannerUrl() calls don't
        // rely on implicit lazy-load caching.
        $form->loadMissing('banner');

        if (! $form->isAcceptingSubmissions()) {
            return view('public.forms.closed', ['form' => $form]);
        }

        return view('public.forms.show', [
            'form' => $form,
            'formTs' => now()->timestamp,
        ]);
    }

    public function submit(PublicFormSubmitRequest $request, Form $form): RedirectResponse
    {
        // A draft/unknown form is never publicly submittable → 404.
        abort_if($form->status === 'draft', 404);

        // A published-but-closed / not-yet-open / over-cap form mirrors the GET:
        // redirect to the friendly closed view rather than 404 (consistency).
        if (! $form->isAcceptingSubmissions()) {
            return redirect()
                ->route('public.forms.show', ['form' => $form->slug]);
        }

        // Spam traps already ran in the FormRequest (isBot() is evaluated before
        // field validation). An obvious bot is dropped silently to "success" so
        // it gains no signal — and its junk never reached the field rules.
        if ($request->isBot()) {
            return $this->success($form);
        }

        $submission = $this->submissionService->submit($form, $request->validated(), $request);

        // A null result means the atomic cap rejected this submission (it filled
        // while the respondent was completing the form). Send them to the closed
        // state rather than a false success.
        if ($submission === null) {
            return redirect()
                ->route('public.forms.show', ['form' => $form->slug])
                ->with('form_closed', true);
        }

        return $this->success($form);
    }

    private function success(Form $form): RedirectResponse
    {
        $message = $this->successMessage($form);

        return redirect()
            ->route('public.forms.show', ['form' => $form->slug])
            ->with('form_success', $message);
    }

    private function successMessage(Form $form): string
    {
        $locale = app()->getLocale();
        $message = ($locale === 'ne' ? $form->success_message_ne : null) ?: $form->success_message_en;

        return $message ?: __('Thank you. Your response has been recorded.');
    }
}
