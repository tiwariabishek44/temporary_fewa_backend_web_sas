<?php

namespace App\Http\Controllers\Admin\Membership;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\Certificates\Rendering\CertificateRendererDriver;
use App\Services\IdCards\QrCodeGenerator;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberIdCardController extends Controller
{
    public function __construct(
        private readonly CertificateRendererDriver $renderer,
        private readonly QrCodeGenerator $qrCodeGenerator,
        private readonly ViewFactory $viewFactory,
    ) {}

    public function downloadCard(Member $member): Response|StreamedResponse
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);

        $member->load(['user', 'membershipType', 'currentMembershipTerm', 'profilePhotoFile']);

        $verificationUrl = $this->verificationUrl($member);
        $qrDataUri = $this->qrCodeGenerator->generate($verificationUrl, 220);
        $photoDataUri = $this->buildPhotoDataUri($member);

        $html = $this->viewFactory->make('admin.members.id-card', [
            'member' => $member,
            'qrDataUri' => $qrDataUri,
            'photoDataUri' => $photoDataUri,
            'verificationUrl' => $verificationUrl,
        ])->render();

        $width = 638;
        $height = 1012;
        $binary = $this->renderer->render($html, ['width' => $width, 'height' => $height]);

        $filename = sprintf('member-%s-id-card.png', $member->member_code ?: $member->id);

        return response()->streamDownload(function () use ($binary) {
            echo $binary;
        }, $filename, ['Content-Type' => 'image/png']);
    }

    public function downloadQr(Member $member): Response|StreamedResponse
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);

        $qr = $this->qrCodeGenerator->generateBinary($this->verificationUrl($member), 600);
        $filename = sprintf('member-%s-qr.%s', $member->member_code ?: $member->id, $qr['extension']);

        return response()->streamDownload(function () use ($qr) {
            echo $qr['bytes'];
        }, $filename, ['Content-Type' => $qr['mime']]);
    }

    private function verificationUrl(Member $member): string
    {
        $identifier = $member->member_code ?: (string) $member->id;

        return url('/verify/member/'.$identifier);
    }

    private function buildPhotoDataUri(Member $member): ?string
    {
        $file = $member->profilePhotoFile;
        if ($file) {
            try {
                $disk = \Illuminate\Support\Facades\Storage::disk($file->disk);
                if ($disk->exists($file->path)) {
                    $binary = $disk->get($file->path);
                    if (is_string($binary) && $binary !== '') {
                        $mime = $file->mime_type ?: 'image/jpeg';

                        return sprintf('data:%s;base64,%s', $mime, base64_encode($binary));
                    }
                }
            } catch (\Throwable) {
                // fall through to URL-based fetch
            }
        }

        $url = $member->profilePhotoUrl();
        if (! $url) {
            return null;
        }

        try {
            $binary = @file_get_contents($url);
            if ($binary === false || $binary === '') {
                return null;
            }

            $mime = 'image/jpeg';
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $detected = $finfo->buffer($binary);
            if ($detected) {
                $mime = $detected;
            }

            return sprintf('data:%s;base64,%s', $mime, base64_encode($binary));
        } catch (\Throwable) {
            return null;
        }
    }
}
