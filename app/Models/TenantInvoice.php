<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TenantInvoice extends Model
{
    use HasFactory;

    protected $connection = 'central';

    protected $table = 'tenant_invoices';

    protected $fillable = [
        'tenant_id',
        'subscription_id',
        'invoice_number',
        'period_start',
        'period_end',
        'subtotal',
        'usage_charges',
        'tax',
        'total',
        'currency',
        'status',
        'due_date',
        'paid_at',
        'line_items',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'due_date' => 'date',
            'paid_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'usage_charges' => 'decimal:2',
            'tax' => 'decimal:2',
            'total' => 'decimal:2',
            'line_items' => 'array',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(TenantSubscription::class, 'subscription_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(TenantPayment::class, 'invoice_id');
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isOverdue(): bool
    {
        return $this->status !== 'paid'
            && $this->status !== 'void'
            && $this->due_date !== null
            && $this->due_date->isPast();
    }
}
