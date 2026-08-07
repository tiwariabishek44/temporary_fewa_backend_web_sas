<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\QueryException;

/**
 * Guards lookup deletes against restrictOnDelete foreign-key violations.
 *
 * Medicines-module lookups (pack sizes, forms, companies, generics, systemics…)
 * are referenced by other rows through `restrictOnDelete` foreign keys. Deleting
 * a referenced row makes MySQL raise a QueryException (SQLSTATE 23000, errno 1451)
 * which, left unhandled in a Livewire `delete()`, surfaces to the user as a raw
 * HTTP 500.
 *
 * Critical nuance: the restrict FK only fires on a PHYSICAL delete that removes
 * the parent row. A *trashed* referrer blocks the DB delete only when the LOOKUP
 * itself is being force/hard-deleted. Every current consumer, however, SOFT
 * deletes its own row (their *Service::delete() call $model->delete() on a
 * SoftDeletes model), which merely sets deleted_at and leaves the row — the
 * parent is never removed, so the FK can NEVER fire. Counting trashed referrers
 * in that case is therefore wrong: it blocks a delete the DB would allow, and the
 * lookup looks "in use by 1" against a medicine the admin cannot even see. The
 * pre-count MUST count only LIVE referrers, so it matches the UI. Only a
 * genuinely HARD-deleting lookup should include trashed rows in its count.
 *
 * This trait gives every guarded delete two layers of defence:
 *   1. An optional pre-check that counts referencing rows (LIVE only, for the
 *      soft-delete lookups here) and shows a precise "in use by N …" message
 *      without touching the DB delete.
 *   2. A catch-all around the delete that converts any FK-violation
 *      QueryException into the same friendly toast — the safety net that remains
 *      correct for a future HARD-delete lookup and guarantees NO restrict FK can
 *      ever 500 this module again.
 *
 * Requires the consuming component to also use {@see InteractsWithToasts}.
 */
trait GuardsRestrictedDeletes
{
    /**
     * Run a lookup delete with FK-violation protection.
     *
     * @param  string  $label  Display name of the row being deleted (for the message).
     * @param  callable():int  $referenceCount  Counts referencing rows. Count LIVE referrers
     *                                           for a soft-delete lookup (the FK can't fire, so
     *                                           the count must match the UI); include trashed
     *                                           only when this delete is a physical/force delete.
     * @param  callable():void  $delete  Performs the actual delete.
     * @param  callable():void  $onSuccess  Runs only when the delete succeeds (e.g. success toast).
     * @return bool True if deleted, false if blocked (pre-check or caught FK violation).
     */
    protected function deleteLookupGuarded(
        string $label,
        callable $referenceCount,
        callable $delete,
        callable $onSuccess,
    ): bool {
        // Layer 1 — precise pre-check. Counts whatever the caller's closure counts;
        // for the soft-delete lookups here that is LIVE referrers only (see class docblock).
        $count = (int) $referenceCount();

        if ($count > 0) {
            $this->flashLookupInUse($label, $count);

            return false;
        }

        // Layer 2 — catch-all safety net for any restrict FK we didn't pre-count.
        try {
            $delete();
        } catch (QueryException $e) {
            if ($this->isForeignKeyViolation($e)) {
                $this->flashLookupInUse($label, 0);

                return false;
            }

            throw $e;
        }

        $onSuccess();

        return true;
    }

    /**
     * Emit the bilingual "can't delete — still in use" toast.
     *
     * @param  int  $count  Referrer count; 0 means "unknown" (caught FK violation
     *                      with no exact count) and uses the generic message.
     */
    protected function flashLookupInUse(string $label, int $count): void
    {
        $message = $count > 0
            ? trans_choice('medicines.cannot_delete_in_use', $count, ['name' => $label, 'count' => $count])
            : __('medicines.cannot_delete_in_use_generic', ['name' => $label]);

        $this->toastError($message);
    }

    /**
     * Detect a foreign-key constraint violation (SQLSTATE 23000 / MySQL errno 1451).
     */
    protected function isForeignKeyViolation(QueryException $e): bool
    {
        if (($e->getCode() ?: null) === '23000') {
            return true;
        }

        $driverCode = $e->errorInfo[1] ?? null;

        // 1451: cannot delete/update a parent row (FK constraint fails).
        return in_array((int) $driverCode, [1451, 1452], true);
    }
}
