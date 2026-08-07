<?php

namespace App\Services\Availability\Exceptions;

use RuntimeException;

/**
 * Thrown by AvailabilitySubmissionService when the acting user is not
 * eligible to submit availability for a network — either the network isn't
 * accepting submissions (not published) or the user has no approved listing
 * on the network's configured business source.
 */
class OwnerNotEligibleException extends RuntimeException {}
