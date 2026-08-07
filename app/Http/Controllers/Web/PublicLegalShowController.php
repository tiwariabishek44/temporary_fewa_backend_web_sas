<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\LegalDocument;
use Illuminate\Contracts\View\View;

class PublicLegalShowController extends Controller
{
    public function __invoke(LegalDocument $document): View
    {
        abort_unless(
            LegalDocument::query()->published()->whereKey($document->getKey())->exists(),
            404
        );

        $document->load(['category', 'attachments.file']);

        return view('public.legal.show', ['document' => $document]);
    }
}
