<?php

namespace App\Http\Requests\Web;

use App\Models\Form;
use App\Services\Forms\FormValidationRuleBuilder;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a public form submission. The per-field rules are compiled from the
 * bound Form's field definitions by FormValidationRuleBuilder (so the request
 * only ever validates — and the controller only persists — the answers the form
 * actually declares).
 *
 * Spam handling lives here so it runs BEFORE the controller body: the honeypot
 * (`website`) and timestamp trap (`form_ts`) are inspected by {@see isBot()},
 * and when an obvious bot is detected the field rules are skipped entirely
 * (only the nullable traps remain) so a bot's junk payload never surfaces as
 * validation errors. The controller checks {@see isBot()} and redirects to a
 * silent "success" so a bot can't distinguish a drop from a real submission.
 *
 * Authorization is open (anonymous public intake); the route's module gate +
 * the controller's accepting-check guard access.
 */
class PublicFormSubmitRequest extends FormRequest
{
    /** Minimum plausible fill time (seconds). Faster ⇒ treated as a bot. */
    public const MIN_FILL_SECONDS = 3;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // Spam traps — accepted as nullable, never the reason a real submit fails.
        $rules = [
            'website' => ['nullable', 'string', 'max:255'],
            'form_ts' => ['nullable', 'string', 'max:32'],
        ];

        // A detected bot skips field validation: its junk answers must not raise
        // visible errors (the controller drops it to a silent success instead).
        if ($this->isBot()) {
            return $rules;
        }

        $form = $this->boundForm();
        if ($form) {
            $rules = array_merge(app(FormValidationRuleBuilder::class)->build($form), $rules);
        }

        return $rules;
    }

    /**
     * Obvious-bot heuristics, evaluated before the controller body:
     *   - a filled honeypot (`website`), or
     *   - an implausibly fast / missing / forged submit timestamp.
     *
     * A missing or non-numeric `form_ts` is treated as instant (i.e. a bot) so a
     * scripted POST that simply omits the hidden field can't bypass the trap.
     */
    public function isBot(): bool
    {
        if (filled($this->input('website'))) {
            return true;
        }

        $ts = $this->input('form_ts');

        if (! is_numeric($ts)) {
            return true;
        }

        // Negative (clock skew / forged future) or too fast ⇒ bot.
        return (now()->timestamp - (int) $ts) < self::MIN_FILL_SECONDS;
    }

    /**
     * The Form bound to the route, with its fields loaded for rule building.
     */
    public function boundForm(): ?Form
    {
        $form = $this->route('form');

        if (! $form instanceof Form) {
            return null;
        }

        if (! $form->relationLoaded('fields')) {
            $form->load('fields');
        }

        return $form;
    }
}
