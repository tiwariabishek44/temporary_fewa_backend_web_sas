<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentMethodAccount extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns. All
     * bases are nullable (labels; low churn).
     *
     * @var array<int, string>
     */
    protected array $translatable = ['account_name', 'bank_name', 'branch', 'instructions'];

    protected $fillable = [
        'payment_method_id',
        'label',
        'account_name_en',
        'account_name_ne',
        'account_number',
        'bank_name_en',
        'bank_name_ne',
        'branch_en',
        'branch_ne',
        'instructions_en',
        'instructions_ne',
        'qr_code_file_id',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function qrCodeFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'qr_code_file_id');
    }
}
