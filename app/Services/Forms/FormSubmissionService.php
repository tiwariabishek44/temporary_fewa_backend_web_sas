<?php

namespace App\Services\Forms;

use App\Models\Form;
use App\Models\FormField;
use App\Models\FormSubmission;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Forms\DateFieldSubmissionHandler;
use App\Support\Forms\FieldType;
use App\Support\Forms\PhoneMatcher;
use App\Support\Media\FileUploader;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Intake orchestrator (spec §7 steps 3-6). Given an already-validated answers
 * payload and the originating request, it:
 *   1. stores uploaded files privately (collection form-uploads) → file id(s),
 *   2. assembles the `answers` JSON over the form's defined keys only,
 *   3. normalizes the member-match field's phone → respondent_phone, and links
 *      a Member on a unique match (respondent_name from the member's user),
 *   4. persists the row atomically under any max_submissions cap, and
 *   5. emails notify_emails (failures swallowed + logged, never breaking submit).
 *
 * Honeypot / timing drops are decided in the controller; this is only called
 * when the form is accepting. Returns null when the atomic cap rejects the
 * insert (a late submitter who lost the race for the final slot).
 */
class FormSubmissionService
{
    /**
     * Decompression-bomb ceilings for the IMAGE crop. If a decoded image would
     * exceed EITHER a per-side pixel bound or a total-pixel (area) bound, we bail
     * BEFORE any GD/Imagick allocation and store the original
     * bytes uncropped. On the public path the validation `dimensions` rule
     * already rejects these (6000/side); this is the belt-and-suspenders guard
     * for any caller that reaches the service without that validation.
     */
    private const CROP_MAX_DIMENSION = 6000;

    private const CROP_MAX_PIXELS = 40_000_000; // 40 MP

    public function __construct(
        private readonly FileUploader $fileUploader,
        private readonly PhoneMatcher $phoneMatcher,
    ) {}

    public function submit(Form $form, array $validated, Request $request): ?FormSubmission
    {
        $input = $validated['answers'] ?? [];

        // Step 1+2: store files and assemble the answers map over defined keys.
        $answers = [];
        foreach ($form->fields as $field) {
            if (! array_key_exists($field->key, $input)) {
                continue;
            }

            // Date fields: route through DateFieldSubmissionHandler so AD is
            // stored canonically and the optional __bs sibling is written.
            if ($field->type === FieldType::DATE) {
                $cfg = DateFieldCalendarConfig::fromSettings();
                $result = app(DateFieldSubmissionHandler::class)->process(
                    $field->key,
                    (array) ($field->settings_json['allowed_calendars'] ?? []),
                    $cfg->defaultCalendar,
                    (array) ($input[$field->key] ?? []),
                );

                if ($result['error'] !== null) {
                    throw \Illuminate\Validation\ValidationException::withMessages(
                        ['answers.'.$field->key => $result['error']]
                    );
                }

                if ($field->is_required && ($result['values'][$field->key] ?? null) === null) {
                    throw \Illuminate\Validation\ValidationException::withMessages(
                        ['answers.'.$field->key => __('validation.required', ['attribute' => $field->key])]
                    );
                }

                $answers = array_merge($answers, $result['values']);
                continue;
            }

            $answers[$field->key] = $this->valueFor($field, $input[$field->key]);
        }

        // Step 3: member-link from the configured phone field.
        $respondentPhone = null;
        $respondentName = null;
        $memberId = null;

        if ($form->member_match_field_id) {
            $matchField = $form->fields->firstWhere('id', $form->member_match_field_id);
            $rawPhone = $matchField ? ($input[$matchField->key] ?? null) : null;

            if (is_string($rawPhone) && trim($rawPhone) !== '') {
                $respondentPhone = $this->phoneMatcher->normalize($rawPhone);
                $member = $this->phoneMatcher->matchMember($rawPhone);
                if ($member) {
                    $memberId = $member->id;
                    $respondentName = $member->user?->name;
                }
            }
        }

        // Fall back to a best-effort respondent name from a name-ish text field.
        $respondentName ??= $this->guessRespondentName($form, $answers);

        $payload = [
            'member_id' => $memberId,
            'respondent_phone' => $respondentPhone,
            'respondent_name' => $respondentName,
            'answers' => $answers,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'submitted_at' => now(),
        ];

        // Step 4: persist atomically under the cap so two concurrent submitters
        // can't both pass the pre-flight gate when one slot remains (the TOCTOU
        // note on Form::isAcceptingSubmissions()). A row-locked count inside the
        // transaction serializes the final-slot race.
        $submission = $this->persistUnderCap($form, $payload);

        if ($submission === null) {
            return null;
        }

        // Step 5: notify (never break the public submit on a mail failure).
        $this->notify($form, $submission);

        return $submission;
    }

    /**
     * Resolve a single field's stored answer value, uploading any files.
     */
    private function valueFor(FormField $field, mixed $raw): mixed
    {
        // IMAGE: a single uploaded photo that is center cover-cropped server-side
        // to the field's configured aspect ratio (no member cropper UI), then
        // stored privately in the same `form-uploads` collection as FILE. The
        // answer holds the resulting File id, so every downstream consumer
        // (AnswerRenderer, export, preview modal) treats it exactly like a file.
        if ($field->type === FieldType::IMAGE) {
            $upload = is_array($raw) ? ($raw[0] ?? null) : $raw;
            if (! $upload instanceof UploadedFile) {
                return null;
            }

            $ratio = $field->settings_json['aspect_ratio'] ?? null;
            // cropImageToAspectRatio returns a NEW UploadedFile (a temp file) on a
            // successful crop, or null when no crop happened / it fell back — in
            // which case we store the member's original untouched.
            $cropped = is_string($ratio) && $ratio !== ''
                ? $this->cropImageToAspectRatio($upload, $ratio)
                : null;

            $toStore = $cropped ?? $upload;
            $tempPath = $cropped?->getRealPath() ?: null;

            try {
                return $this->fileUploader->store($toStore, 'form-uploads', 'private')->id;
            } finally {
                // store() streams a COPY to the disk and leaves the source behind,
                // so reap the throwaway cropped temp (never the member's original).
                if ($cropped !== null && $tempPath !== null && is_file($tempPath)) {
                    @unlink($tempPath);
                }
            }
        }

        if ($field->type !== FieldType::FILE) {
            return $raw;
        }

        $multiple = (bool) (($field->settings_json['multiple'] ?? false));

        if ($multiple) {
            $uploads = is_array($raw) ? $raw : array_filter([$raw]);
            $ids = [];
            foreach ($uploads as $upload) {
                if ($upload instanceof UploadedFile) {
                    $ids[] = $this->fileUploader->store($upload, 'form-uploads', 'private')->id;
                }
            }

            return $ids;
        }

        $upload = is_array($raw) ? ($raw[0] ?? null) : $raw;
        if ($upload instanceof UploadedFile) {
            return $this->fileUploader->store($upload, 'form-uploads', 'private')->id;
        }

        return null;
    }

    /**
     * Center cover-crop an uploaded image to the target "W:H" aspect ratio and
     * return a fresh UploadedFile pointing at the cropped bytes. This is a "cover"
     * crop: the LARGEST centered rectangle of the source that matches the target
     * ratio is kept, so the result fills the ratio with no letterboxing (some
     * edge pixels are discarded from the longer dimension).
     *
     * Prefers Imagick when the extension is loaded (broader format support +
     * autoOrient); otherwise uses GD (always present on this stack). Returns a
     * NEW UploadedFile pointing at the cropped temp file, or NULL to signal "no
     * crop — store the caller's original untouched". It returns null (never
     * throws) on ANY failure — bad ratio, undecodable/corrupt input, an
     * over-size decompression-bomb, unsupported format, encode error — so a
     * member submit never 500s over a crop. EXIF orientation is normalized so a
     * rotated phone photo crops around the right center.
     */
    private function cropImageToAspectRatio(UploadedFile $upload, string $ratio): ?UploadedFile
    {
        try {
            if (! preg_match('/^(\d+):(\d+)$/', $ratio, $m)) {
                return null;
            }
            $tw = (int) $m[1];
            $th = (int) $m[2];
            if ($tw < 1 || $th < 1) {
                return null;
            }

            $path = $upload->getRealPath();
            if ($path === false || ! is_file($path)) {
                return null;
            }

            $info = @getimagesize($path);
            if ($info === false) {
                return null; // not a decodable image → store original
            }
            [$sw, $sh] = $info;
            $sw = (int) $sw;
            $sh = (int) $sh;
            $imageType = $info[2] ?? null;
            if ($sw < 1 || $sh < 1) {
                return null;
            }

            // Decompression-bomb guard: bail BEFORE any imagecreatefrom*/new
            // Imagick decode if the image is implausibly large. getimagesize()
            // above read only the header (cheap), so we spend nothing on a bomb.
            // A GD over-allocation would be an uncatchable memory_limit FATAL, so
            // this pre-decode check — not the try/catch — is what protects us.
            if ($sw > self::CROP_MAX_DIMENSION
                || $sh > self::CROP_MAX_DIMENSION
                || ($sw * $sh) > self::CROP_MAX_PIXELS) {
                Log::warning('Form image exceeds the crop size guard; storing original uncropped.', [
                    'width' => $sw,
                    'height' => $sh,
                ]);

                return null;
            }

            $cropped = extension_loaded('imagick')
                ? $this->cropWithImagick($path, $tw, $th)
                : null;

            if ($cropped === null) {
                $cropped = $this->cropWithGd($path, $imageType, $sw, $sh, $tw, $th);
            }

            if ($cropped === null) {
                return null; // unsupported format / decode-encode failure
            }

            [$tempPath, $extension, $mime] = $cropped;

            return new UploadedFile(
                $tempPath,
                $this->croppedName($upload, $extension),
                $mime,
                null,
                true, // programmatically-created file: skip is_uploaded_file check
            );
        } catch (\Throwable $e) {
            Log::warning('Form image cover-crop failed; storing original upload.', [
                'ratio' => $ratio,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * The centered cover-crop box [x, y, width, height] for cropping a
     * (sw × sh) source down to the tw:th aspect ratio.
     *
     * @return array{0:int,1:int,2:int,3:int}
     */
    private function coverCropBox(int $sw, int $sh, int $tw, int $th): array
    {
        $target = $tw / $th;
        $source = $sw / $sh;

        if ($source > $target) {
            // Source is wider than target: height is the limiter.
            $cropH = $sh;
            $cropW = (int) round($sh * $target);
        } else {
            // Source is taller/narrower: width is the limiter.
            $cropW = $sw;
            $cropH = (int) round($sw / $target);
        }

        $cropW = max(1, min($cropW, $sw));
        $cropH = max(1, min($cropH, $sh));
        $x = (int) max(0, intdiv($sw - $cropW, 2));
        $y = (int) max(0, intdiv($sh - $cropH, 2));

        return [$x, $y, $cropW, $cropH];
    }

    /**
     * Crop via GD. Returns [tempPath, extension, mime] or null when GD cannot
     * decode/encode the format (caller then stores the original uncropped).
     *
     * @return array{0:string,1:string,2:string}|null
     */
    private function cropWithGd(string $path, ?int $imageType, int $sw, int $sh, int $tw, int $th): ?array
    {
        $source = $this->gdCreateFrom($path, $imageType);
        if ($source === null) {
            return null;
        }

        // Normalize EXIF orientation for JPEG so a rotated phone photo is cropped
        // around its true center (portrait shots often carry orientation 6/8).
        if ($imageType === IMAGETYPE_JPEG) {
            $source = $this->gdApplyExifOrientation($source, $path);
            $sw = imagesx($source);
            $sh = imagesy($source);
        }

        [$x, $y, $cropW, $cropH] = $this->coverCropBox($sw, $sh, $tw, $th);

        $canvas = imagecreatetruecolor($cropW, $cropH);
        if (! $canvas instanceof \GdImage) {
            imagedestroy($source);

            return null;
        }

        // Preserve transparency for formats that support an alpha channel.
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        imagefilledrectangle($canvas, 0, 0, $cropW, $cropH, $transparent);

        imagecopyresampled($canvas, $source, 0, 0, $x, $y, $cropW, $cropH, $cropW, $cropH);

        $encoded = $this->gdEncode($canvas, $imageType);

        imagedestroy($canvas);
        imagedestroy($source);

        return $encoded;
    }

    /**
     * Decode a source image into a GdImage, or null for a format GD can't read.
     */
    private function gdCreateFrom(string $path, ?int $imageType): ?\GdImage
    {
        $image = match ($imageType) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            IMAGETYPE_BMP => function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($path) : false,
            IMAGETYPE_AVIF => function_exists('imagecreatefromavif') ? @imagecreatefromavif($path) : false,
            default => false,
        };

        return $image instanceof \GdImage ? $image : null;
    }

    /**
     * Encode a GdImage back out to a temp file in its ORIGINAL format where GD
     * supports it, falling back to JPEG. Returns [tempPath, extension, mime].
     *
     * @return array{0:string,1:string,2:string}|null
     */
    private function gdEncode(\GdImage $canvas, ?int $imageType): ?array
    {
        $temp = tempnam(sys_get_temp_dir(), 'formimg_');
        if ($temp === false) {
            return null;
        }

        [$ok, $extension, $mime] = match ($imageType) {
            IMAGETYPE_PNG => [imagepng($canvas, $temp), 'png', 'image/png'],
            IMAGETYPE_GIF => [imagegif($canvas, $temp), 'gif', 'image/gif'],
            IMAGETYPE_WEBP => function_exists('imagewebp')
                ? [imagewebp($canvas, $temp), 'webp', 'image/webp']
                : [imagejpeg($canvas, $temp, 90), 'jpg', 'image/jpeg'],
            IMAGETYPE_AVIF => function_exists('imageavif')
                ? [imageavif($canvas, $temp), 'avif', 'image/avif']
                : [imagejpeg($canvas, $temp, 90), 'jpg', 'image/jpeg'],
            default => [imagejpeg($canvas, $temp, 90), 'jpg', 'image/jpeg'],
        };

        if ($ok !== true) {
            @unlink($temp);

            return null;
        }

        // Give the temp file its format extension so store()'s mime-based
        // hashName() derives the right stored path extension.
        $withExtension = $temp.'.'.$extension;
        if (! @rename($temp, $withExtension)) {
            $withExtension = $temp;
        }

        return [$withExtension, $extension, $mime];
    }

    /**
     * Apply the JPEG EXIF orientation to a GdImage so downstream cropping sees an
     * upright image. No-op when the exif extension is unavailable or the tag is
     * absent/normal.
     */
    private function gdApplyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? ($exif['Orientation'] ?? null) : null;
        if (! $orientation || (int) $orientation === 1) {
            return $image;
        }

        $rotated = match ((int) $orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof \GdImage ? $rotated : $image;
    }

    /**
     * Crop via Imagick (used on prod, where the extension is loaded). Returns
     * [tempPath, extension, mime] or null so the caller falls back to GD / the
     * original. autoOrient() bakes EXIF rotation in before the geometry is read.
     *
     * @return array{0:string,1:string,2:string}|null
     */
    private function cropWithImagick(string $path, int $tw, int $th): ?array
    {
        try {
            // Bound Imagick's resources BEFORE decoding so a decompression bomb
            // that slipped past the pre-decode getimagesize guard throws a
            // catchable exception (→ fall back to GD / original) instead of
            // OOM-killing the FPM worker on a tight-RAM prod box.
            \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_MEMORY, 512 * 1024 * 1024);
            \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_MAP, 512 * 1024 * 1024);
            \Imagick::setResourceLimit(\Imagick::RESOURCETYPE_AREA, self::CROP_MAX_PIXELS);

            $imagick = new \Imagick($path);
            $imagick->autoOrient();

            $sw = $imagick->getImageWidth();
            $sh = $imagick->getImageHeight();
            if ($sw < 1 || $sh < 1) {
                $imagick->clear();

                return null;
            }

            [$x, $y, $cropW, $cropH] = $this->coverCropBox($sw, $sh, $tw, $th);
            $imagick->cropImage($cropW, $cropH, $x, $y);
            $imagick->setImagePage(0, 0, 0, 0); // reset the virtual canvas offset

            $format = strtolower((string) ($imagick->getImageFormat() ?: 'jpeg'));
            $extension = match ($format) {
                'png' => 'png',
                'gif' => 'gif',
                'webp' => 'webp',
                'avif' => 'avif',
                'bmp' => 'bmp',
                'tiff' => 'tiff',
                default => 'jpg',
            };
            $mime = 'image/'.($extension === 'jpg' ? 'jpeg' : $extension);

            $temp = tempnam(sys_get_temp_dir(), 'formimg_');
            if ($temp === false) {
                $imagick->clear();

                return null;
            }
            $withExtension = $temp.'.'.$extension;
            if (! @rename($temp, $withExtension)) {
                $withExtension = $temp;
            }

            $imagick->writeImage($withExtension);
            $imagick->clear();

            return [$withExtension, $extension, $mime];
        } catch (\Throwable $e) {
            return null; // fall through to GD
        }
    }

    /**
     * Preserve the member's original filename base but reflect the (possibly
     * changed) output format in the extension — only cosmetic display metadata.
     */
    private function croppedName(UploadedFile $upload, string $extension): string
    {
        $original = $upload->getClientOriginalName() ?: 'image';
        $base = pathinfo($original, PATHINFO_FILENAME) ?: 'image';

        return $base.'.'.$extension;
    }

    /**
     * Insert the submission inside a transaction. To serialize the race for the
     * final slot, we lock the PARENT `forms` row (SELECT ... FOR UPDATE) — a
     * lockForUpdate() on a COUNT(*) of form_submissions does NOT block a
     * concurrent INSERT into that table in InnoDB, so two final-slot submitters
     * could both pass the count. Locking the single parent row forces concurrent
     * submitters through one at a time; the count is then read consistently and
     * only one can win the last slot.
     *
     * @param  array<string, mixed>  $payload
     */
    private function persistUnderCap(Form $form, array $payload): ?FormSubmission
    {
        if ($form->max_submissions === null) {
            return $form->submissions()->create($payload);
        }

        return DB::transaction(function () use ($form, $payload): ?FormSubmission {
            // Lock the parent form row; concurrent submitters serialize here.
            $locked = Form::query()->whereKey($form->id)->lockForUpdate()->first();

            // Cap could have been cleared between load and lock — re-read it.
            if ($locked === null || $locked->max_submissions === null) {
                return $form->submissions()->create($payload);
            }

            $count = FormSubmission::query()
                ->where('form_id', $locked->id)
                ->count();

            if ($count >= $locked->max_submissions) {
                return null;
            }

            return $form->submissions()->create($payload);
        });
    }

    /**
     * Best-effort denormalized name for the list column: the first text field
     * whose key looks name-like, else null. (A member match already supplied the
     * name when linked.)
     *
     * @param  array<string, mixed>  $answers
     */
    private function guessRespondentName(Form $form, array $answers): ?string
    {
        foreach ($form->fields as $field) {
            if ($field->type !== FieldType::TEXT) {
                continue;
            }
            if (! preg_match('/name/i', $field->key)) {
                continue;
            }
            $value = $answers[$field->key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return null;
    }

    /**
     * Email the configured notify addresses about the new submission. Mirrors
     * PublicRemovalRequestController::notifyAdmins: failures are swallowed +
     * logged so a mail outage never breaks the public submit; a missing recipient
     * is simply a no-op (the submission row is the authoritative record).
     */
    private function notify(Form $form, FormSubmission $submission): void
    {
        $recipients = array_values(array_filter($form->notify_emails ?? []));

        if ($recipients === []) {
            return;
        }

        try {
            $title = $form->title_en;
            $when = $submission->submitted_at?->toDateTimeString();
            $body = "A new submission was received for the form \"{$title}\".\n\n"
                ."Submitted at: {$when}\n"
                .'Respondent phone: '.($submission->respondent_phone ?: 'n/a')."\n"
                .'Linked member: '.($submission->member_id ? 'yes' : 'no')."\n";

            Mail::raw($body, function ($message) use ($recipients, $title): void {
                $message->to($recipients)
                    ->subject("New form submission: {$title}");
            });
        } catch (\Throwable $e) {
            Log::warning('Failed to send form-submission notification email.', [
                'form_id' => $form->id,
                'submission_id' => $submission->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
