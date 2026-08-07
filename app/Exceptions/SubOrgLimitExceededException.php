<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Task 10 (Sub-Organizations P0): thrown by SubOrgObserver::creating() when
 * a tenant already has >= tenants.max_suborgs sub-organizations. Mirrors
 * StorageQuotaExceeded's role for the storage quota.
 */
class SubOrgLimitExceededException extends RuntimeException {}
