<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Validates that an uploaded image has approximately the expected aspect ratio.
 *
 * Unlike Laravel's built-in `dimensions:ratio=W/H`, this rule allows a small
 * tolerance (default ±2%) to accommodate canvas rounding from client-side
 * cropping (Cropper.js).
 */
class ApproximateAspectRatio implements ValidationRule
{
    public function __construct(
        private readonly float $expectedRatio,
        private readonly float $tolerance = 0.02,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value) {
            return;
        }

        $path = method_exists($value, 'getRealPath')
            ? $value->getRealPath()
            : (string) $value;

        $size = @getimagesize($path);

        if (! $size || $size[1] === 0) {
            $fail(__('The :attribute must be a valid image.'));

            return;
        }

        $actualRatio = $size[0] / $size[1];
        $diff = abs($actualRatio - $this->expectedRatio) / $this->expectedRatio;

        if ($diff > $this->tolerance) {
            $fail(__('The :attribute has an incorrect aspect ratio.'));
        }
    }
}
