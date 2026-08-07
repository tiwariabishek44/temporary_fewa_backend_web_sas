<?php

namespace App\Services\Fundraiser;

use App\Events\FrCampaignGoalReached;
use App\Events\FrDonationConfirmed;
use App\Events\FrDonationSlipReceived;
use App\Models\AdminUser;
use App\Models\File;
use App\Models\FrDonation;
use App\Models\FrPayment;
use App\Models\PaymentMethodAccount;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class FundraiserSlipService
{
    public function __construct(private readonly FundraiserDonationService $donationService) {}

    public function submitSlip(FrDonation $donation, UploadedFile|File $file, ?int $userId, ?PaymentMethodAccount $account = null): FrPayment
    {
        if (! in_array($donation->status, [FrDonation::STATUS_PENDING_PAYMENT, FrDonation::STATUS_FAILED], true)) {
            throw ValidationException::withMessages([
                'donation' => __('This donation is not currently accepting payment slips.'),
            ]);
        }

        $existingPending = $donation->payments()
            ->where('status', FrPayment::STATUS_PENDING_REVIEW)
            ->exists();

        if ($existingPending) {
            throw ValidationException::withMessages([
                'donation' => __('A slip is already pending review for this donation.'),
            ]);
        }

        // NOTE (accepted trade-off): the one-call donate path wraps this method
        // in a DB::transaction, so a rollback after the putFileAs() below leaves
        // the blob on disk with no row referencing it. That is deliberate — the
        // alternative orderings are worse. Writing the file after the DB work
        // would mean a committed FrPayment pointing at a file that does not
        // exist (a broken slip the reviewer cannot open, i.e. the failure lands
        // on the money-in path), whereas an orphaned blob is invisible to every
        // consumer: nothing enumerates the disk, and private-file authorization
        // resolves through the donation, so an unreferenced blob authorizes no
        // one. Worth a storage-reaper command eventually; not worth trading a
        // silent data-integrity bug for.
        if ($file instanceof UploadedFile) {
            $diskName = 'private';
            $disk = Storage::disk($diskName);
            $directory = 'fundraiser/slips/'.$donation->id;
            $disk->makeDirectory($directory);

            $filename = uniqid('fr_slip_', true).'.'.$file->getClientOriginalExtension();
            $path = $disk->putFileAs($directory, $file, $filename);

            $fileModel = File::query()->create([
                'disk' => $diskName,
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size' => $file->getSize(),
                'scope' => 'private',
                'collection' => 'fundraiser_slip',
                // Stamp the submitting end user (null for a guest web donation)
                // so the file row is self-describing, matching what
                // Api\V1\Files\FileUploadController does on the upload-first
                // path. Private-file authorization for these slips resolves
                // ownership through the DONATION (see
                // PrivateFileDownloadController's fundraiser/slips/ branch), so
                // this is defense in depth, not the authoritative check.
                'owner_user_id' => $userId,
            ]);
        } else {
            $fileModel = $file;
            $path = $fileModel->path;
        }

        $payment = $donation->payments()->create([
            'payment_method_id' => $account?->payment_method_id,
            'payment_method_account_id' => $account?->id,
            'method' => FrPayment::METHOD_MANUAL_SLIP,
            'source' => FrPayment::SOURCE_MANUAL_SLIP,
            'amount_npr' => $donation->amount_npr,
            'status' => FrPayment::STATUS_PENDING_REVIEW,
            'review_channel' => 'manual',
            'slip_path' => $path,
            'slip_file_id' => $fileModel->id,
            'slip_original_name' => $fileModel->original_name,
            'slip_mime' => $fileModel->mime_type,
            'slip_size' => $fileModel->size,
            'submitted_by' => $userId,
            'submitted_at' => now(),
        ]);

        $donation->forceFill(['status' => FrDonation::STATUS_PENDING_REVIEW])->save();

        // Dispatched AFTER the surrounding transaction commits. The one-call
        // donate path wraps this method in DB::transaction, and every queue
        // connection here has `after_commit => false`, so a bare dispatch fires
        // while the donation and payment rows are still uncommitted — the first
        // ShouldQueue listener anyone adds would race a row a worker cannot yet
        // see. Harmless today (there are no listeners), which is exactly why it
        // is worth pinning now rather than debugging later. With no transaction
        // open — the web donate form, the three-call slip endpoint — afterCommit
        // invokes the callback immediately, so behaviour there is unchanged.
        $freshPayment = $payment->fresh();
        DB::afterCommit(fn () => FrDonationSlipReceived::dispatch($freshPayment));

        return $payment;
    }

    public function approve(FrPayment $payment, AdminUser $reviewer, ?string $notes = null): FrPayment
    {
        if ($payment->status !== FrPayment::STATUS_PENDING_REVIEW) {
            return $payment;
        }

        $payment->forceFill([
            'status' => FrPayment::STATUS_SUCCEEDED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ])->save();

        $donation = $this->donationService->markConfirmed($payment->donation);

        FrDonationConfirmed::dispatch($donation);

        $campaign = $donation->campaign;
        if ($campaign->goal_amount_npr && $campaign->totalConfirmedNpr() >= (float) $campaign->goal_amount_npr) {
            FrCampaignGoalReached::dispatch($campaign);
        }

        return $payment->fresh();
    }

    public function reject(FrPayment $payment, AdminUser $reviewer, ?string $notes = null): FrPayment
    {
        if ($payment->status !== FrPayment::STATUS_PENDING_REVIEW) {
            return $payment;
        }

        $payment->forceFill([
            'status' => FrPayment::STATUS_FAILED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ])->save();

        $this->donationService->markFailed($payment->donation);

        return $payment->fresh();
    }
}
