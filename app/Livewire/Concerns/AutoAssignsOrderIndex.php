<?php

namespace App\Livewire\Concerns;

trait AutoAssignsOrderIndex
{
    protected function nextOrderIndex(string $modelClass, int $step = 10, ?string $scopeColumn = null, mixed $scopeValue = null): int
    {
        $query = $modelClass::query();

        if ($scopeColumn !== null && $scopeValue !== null) {
            $query->where($scopeColumn, $scopeValue);
        }

        return (int) $query->max('order_index') + $step;
    }
}
