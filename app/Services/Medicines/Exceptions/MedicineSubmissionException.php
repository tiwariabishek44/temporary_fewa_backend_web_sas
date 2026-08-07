<?php

namespace App\Services\Medicines\Exceptions;

use RuntimeException;

/**
 * Raised when a brand submission is refused for a reason that is NOT a field
 * validation error — e.g. the caller's business cannot be resolved on either
 * business source, or the brand is no longer editable.
 *
 * Field-level problems (missing MRP, missing generic) are raised as
 * ValidationException so they land on the right form field.
 */
class MedicineSubmissionException extends RuntimeException {}
