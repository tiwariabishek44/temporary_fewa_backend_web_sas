<?php

namespace App\Livewire\Admin\Accounting;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AccountingCategory;
use App\Models\AccountingTransaction;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\PaymentMethod;
use App\Services\Accounting\TransactionService;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Slide-over form for creating/editing accounting transactions.
 *
 * Mounts as the modal page route (admin.accounting.transactions.create /
 * .edit). Mirrored rows are rendered read-only; save buttons are hidden.
 */
class TransactionForm extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public ?int $transactionId = null;

    public ?AccountingTransaction $transaction = null;

    #[Url(as: 'type')]
    public string $type = AccountingTransaction::TYPE_INCOME;

    public ?int $category_id = null;

    public string $amount_npr = '';

    public string $occurred_on = '';

    public string $reference_no = '';

    public string $payee_or_payer = '';

    public ?int $payment_method_id = null;

    public string $description = '';

    public string $description_ne = '';

    public $receipt = null; // Uploaded file (temporary upload)

    public ?int $receipt_file_id = null;

    public string $existingReceiptName = '';

    public bool $isReadOnly = false;

    public bool $voiding = false;

    public string $void_reason = '';

    public function mount(?int $id = null): void
    {
        $admin = auth('admin')->user();

        if ($id !== null) {
            abort_unless(PermissionHelper::adminCan($admin, 'accounting.update'), 403);

            $this->transaction = AccountingTransaction::query()
                ->with(['category', 'paymentMethod', 'receiptFile'])
                ->findOrFail($id);
            $this->transactionId = $this->transaction->id;
            $this->hydrateFromTransaction($this->transaction);
        } else {
            abort_unless(PermissionHelper::adminCan($admin, 'accounting.create'), 403);

            $this->occurred_on = now()->toDateString();
            if (! in_array($this->type, [AccountingTransaction::TYPE_INCOME, AccountingTransaction::TYPE_EXPENSE], true)) {
                $this->type = AccountingTransaction::TYPE_INCOME;
            }
        }
    }

    public function updatedType(string $value): void
    {
        if (! in_array($value, [AccountingTransaction::TYPE_INCOME, AccountingTransaction::TYPE_EXPENSE], true)) {
            $this->type = AccountingTransaction::TYPE_INCOME;
        }

        $this->category_id = null;
    }

    public function save(): void
    {
        if ($this->isReadOnly) {
            $this->toastError(__('accounting.toasts.cannot_edit_mirrored'));

            return;
        }

        $validated = $this->validate([
            'type' => 'required|in:income,expense',
            'category_id' => 'required|integer|exists:accounting_categories,id',
            'amount_npr' => 'required|numeric|min:0.01',
            'occurred_on' => 'required|date',
            'reference_no' => 'nullable|string|max:50',
            'payee_or_payer' => 'nullable|string|max:150',
            'payment_method_id' => 'nullable|integer|exists:payment_methods,id',
            'description' => 'nullable|string|max:5000',
            'description_ne' => 'nullable|string|max:5000',
            'receipt' => 'nullable|file|max:5120|mimes:png,jpg,jpeg,pdf',
        ], [
            'amount_npr.required' => __('accounting.validation.amount_required'),
            'amount_npr.min' => __('accounting.validation.amount_positive'),
            'category_id.required' => __('accounting.validation.category_required'),
            'occurred_on.required' => __('accounting.validation.date_required'),
        ]);

        $admin = auth('admin')->user();
        if (! $admin instanceof AdminUser) {
            abort(403);
        }

        // Handle receipt upload — persist to the accounting/receipts/ collection.
        $receiptFileId = $this->receipt_file_id;
        if ($this->receipt) {
            $path = $this->receipt->store('accounting/receipts', 'local');
            $file = File::query()->create([
                'disk' => 'local',
                'path' => $path,
                'original_name' => $this->receipt->getClientOriginalName(),
                'mime_type' => $this->receipt->getMimeType(),
                'size' => $this->receipt->getSize(),
                'scope' => 'private',
                'collection' => 'accounting/receipts',
                'created_by' => $admin->id,
            ]);
            $receiptFileId = $file->id;
        }

        $payload = [
            'type' => $validated['type'],
            'category_id' => (int) $validated['category_id'],
            'amount_npr' => $validated['amount_npr'],
            'occurred_on' => $validated['occurred_on'],
            'reference_no' => $validated['reference_no'] ?: null,
            'payee_or_payer' => $validated['payee_or_payer'] ?: null,
            'payment_method_id' => $validated['payment_method_id'] ?: null,
            'description' => $validated['description'] ?: null,
            'description_ne' => $validated['description_ne'] ?: null,
            'receipt_file_id' => $receiptFileId,
        ];

        $service = app(TransactionService::class);

        try {
            if ($this->transaction) {
                $service->update($this->transaction, $payload, $admin);
                $this->toastSuccess(__('accounting.toasts.transaction_updated'));
            } else {
                $service->create($payload, $admin);
                $this->toastSuccess(__('accounting.toasts.transaction_created'));
            }
        } catch (\InvalidArgumentException $e) {
            $this->toastError($e->getMessage());

            return;
        }

        $this->redirect($this->safeRoute('admin.accounting.transactions.index'));
    }

    public function void(): void
    {
        if (! $this->transaction || $this->isReadOnly) {
            return;
        }

        $admin = auth('admin')->user();
        abort_unless(PermissionHelper::adminCan($admin, 'accounting.delete'), 403);

        $reason = trim($this->void_reason);
        if ($reason === '') {
            $this->addError('void_reason', __('accounting.validation.void_reason_required'));

            return;
        }

        try {
            app(TransactionService::class)->void($this->transaction, $reason, $admin);
        } catch (\InvalidArgumentException $e) {
            $this->toastError($e->getMessage());

            return;
        }

        $this->toastSuccess(__('accounting.toasts.transaction_voided'));
        $this->redirect($this->safeRoute('admin.accounting.transactions.index'));
    }

    public function removeReceipt(): void
    {
        $this->receipt = null;
        $this->receipt_file_id = null;
        $this->existingReceiptName = '';
    }

    public function render(): View
    {
        return view('livewire.admin.accounting.transaction-form', [
            'categoryTree' => $this->buildCategoryTree(),
            'paymentMethods' => PaymentMethod::query()->orderBy('name_en')->get(),
        ])->layout('layouts.dashboard', [
            'title' => $this->transaction
                ? __('accounting.transactions.edit_title', ['id' => $this->transaction->id])
                : ($this->type === AccountingTransaction::TYPE_EXPENSE
                    ? __('accounting.transactions.create_title_expense')
                    : __('accounting.transactions.create_title')),
        ]);
    }

    /**
     * Build category tree filtered to the current $type.
     *
     * @return array<int, array{id:int,name_en:string,name_ne:?string,children:array<int,array<string,mixed>>}>
     */
    private function buildCategoryTree(): array
    {
        $roots = AccountingCategory::query()
            ->ofType($this->type)
            ->active()
            ->whereNull('parent_id')
            ->with(['children' => fn ($q) => $q->active()->ordered()])
            ->ordered()
            ->get();

        return $roots->map(fn (AccountingCategory $c) => [
            'id' => $c->id,
            'name_en' => $c->name_en,
            'name_ne' => $c->name_ne,
            'is_active' => $c->is_active,
            'children' => $c->children->map(fn (AccountingCategory $child) => [
                'id' => $child->id,
                'name_en' => $child->name_en,
                'name_ne' => $child->name_ne,
                'is_active' => $child->is_active,
            ])->all(),
        ])->all();
    }

    /**
     * Resolve a route URL, falling back to '/' if the named route is not
     * registered (defensive — see notes on tenant-scoped routes).
     */
    private function safeRoute(string $name, array $params = []): string
    {
        return \Illuminate\Support\Facades\Route::has($name) ? route($name, $params) : '/';
    }

    private function hydrateFromTransaction(AccountingTransaction $t): void
    {
        $this->type = $t->type;
        $this->category_id = $t->category_id;
        $this->amount_npr = (string) $t->amount_npr;
        $this->occurred_on = $t->occurred_on?->toDateString() ?? '';
        $this->reference_no = (string) ($t->reference_no ?? '');
        $this->payee_or_payer = (string) ($t->payee_or_payer ?? '');
        $this->payment_method_id = $t->payment_method_id;
        $this->description = (string) ($t->description ?? '');
        $this->description_ne = (string) ($t->description_ne ?? '');
        $this->receipt_file_id = $t->receipt_file_id;
        $this->existingReceiptName = (string) ($t->receiptFile?->original_name ?? '');
        $this->isReadOnly = $t->isMirrored() || $t->isVoided();
    }
}
