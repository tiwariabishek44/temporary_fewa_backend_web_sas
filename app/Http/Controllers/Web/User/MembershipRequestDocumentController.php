<?php

namespace App\Http\Controllers\Web\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\Membership\MembershipRequestDocumentUploadRequest;
use App\Models\DocumentType;
use App\Models\MembershipRequestDocument;
use App\Services\Documents\RequirementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MembershipRequestDocumentController extends Controller
{
    public function store(
        MembershipRequestDocumentUploadRequest $request,
        DocumentType $documentType,
        RequirementService $requirements
    ): RedirectResponse {
        $user = $request->user('web');

        $membershipRequest = $user?->membershipRequests()
            ->with(['documents'])
            ->latest()
            ->firstOrFail();

        if (! $documentType->is_active) {
            return redirect()
                ->route('membership.request.show')
                ->withErrors(['document' => __('membership.request.document_type_inactive')]);
        }

        $requirement = $requirements
            ->requirementsForMembershipType((int) $membershipRequest->membership_type_id)
            ->firstWhere('document_type_id', $documentType->id);

        if (! $requirement || ! $requirement['is_active']) {
            return redirect()
                ->route('membership.request.show')
                ->withErrors(['document' => __('membership.request.document_not_allowed')]);
        }

        $file = $request->file('document');

        if ($file === null) {
            return redirect()->route('membership.request.show');
        }

        if (! empty($documentType->allowed_mime) && ! in_array($file->getMimeType(), $documentType->allowed_mime, true)) {
            return redirect()
                ->route('membership.request.show')
                ->withErrors(['document' => __('membership.request.document_invalid_type')]);
        }

        if (! empty($documentType->max_size_kb) && $file->getSize() > ($documentType->max_size_kb * 1024)) {
            return redirect()
                ->route('membership.request.show')
                ->withErrors(['document' => __('membership.request.document_too_large', ['size' => $documentType->max_size_kb])]);
        }

        $directory = 'membership_requests/'.$membershipRequest->id;
        Storage::disk('private')->makeDirectory($directory);

        $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
        $path = Storage::disk('private')->putFileAs($directory, $file, $filename);

        MembershipRequestDocument::query()->updateOrCreate(
            [
                'membership_request_id' => $membershipRequest->id,
                'document_type_id' => $documentType->id,
            ],
            [
                'filepath' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType(),
                'filesize' => $file->getSize(),
                'status' => 'pending',
                'review_notes' => null,
                'verified_at' => null,
                'verified_by' => null,
            ]
        );

        return redirect()
            ->route('membership.request.show')
            ->with('status', __('membership.request.document_uploaded_success'));
    }
}
