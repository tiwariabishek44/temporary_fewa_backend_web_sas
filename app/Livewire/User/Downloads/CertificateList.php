<?php

namespace App\Livewire\User\Downloads;

use App\Models\CertificateIssue;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class CertificateList extends Component
{
    public array $certificates = [];

    public function mount(): void
    {
        $this->loadCertificates();
    }

    public function render()
    {
        return view('livewire.user.downloads.certificate-list', [
            'certificates' => $this->certificates,
        ]);
    }

    private function loadCertificates(): void
    {
        $member = Auth::user()?->member;

        if (! $member) {
            $this->certificates = [];

            return;
        }

        $this->certificates = CertificateIssue::query()
            ->where('member_id', $member->id)
            ->where('visible_to_member', true)
            ->latest('issued_at')
            ->get()
            ->map(fn (CertificateIssue $issue) => [
                'id' => $issue->id,
                'serial' => $issue->serial,
                'issued_at' => optional($issue->issued_at)->format('Y-m-d'),
                'status' => $issue->status,
                'download_route' => route('dashboard.downloads.certificate', $issue),
            ])->all();
    }
}
