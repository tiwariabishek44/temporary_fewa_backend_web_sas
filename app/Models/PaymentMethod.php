<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentMethod extends Model
{
    use HasTranslatableJson;

    public const DRIVER_MANUAL_SLIP = 'manual_slip';

    public const DRIVER_GATEWAY = 'gateway';

    public const DRIVER_ESEWA = 'esewa';

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, exposed as `_en`/`_ne`/`_ko` STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['name', 'instructions'];

    /** `name` (name_en) was NOT NULL — require the `en` value at save time. */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'code',
        'driver',
        'name_en',
        'name_ne',
        'instructions_en',
        'instructions_ne',
        'is_active',
        'is_default',
        'sort_order',
        'config',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'config' => 'array',
    ];

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function paymentAccounts(): HasMany
    {
        return $this->hasMany(PaymentMethodAccount::class)->orderBy('sort_order');
    }
}
