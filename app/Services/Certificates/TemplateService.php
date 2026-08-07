<?php

namespace App\Services\Certificates;

use App\Models\AdminUser;
use App\Models\CertificateTemplate;
use App\Models\CertificateTemplateField;
use App\Models\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class TemplateService
{
    public function __construct(private readonly string $disk = 'private') {}

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\CertificateTemplate>
     */
    public function list(): Collection
    {
        return CertificateTemplate::query()
            ->with(['fields' => fn ($query) => $query->orderBy('order_index')])
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    public function find(int $id): CertificateTemplate
    {
        /** @var \App\Models\CertificateTemplate $template */
        $template = CertificateTemplate::query()
            ->with(['fields' => fn ($query) => $query->orderBy('order_index')])
            ->findOrFail($id);

        return $template;
    }

    /**
     * @param  array{
     *     name:string,
     *     slug:string,
     *     is_default:bool,
     *     header:array|null,
     *     title:array|null,
     *     body:array|null,
     *     footer:array|null,
     *     options:array|null,
     *     width?:int,
     *     height?:int
     * }  $payload
     * @param  array<string, UploadedFile|null>  $uploads
     */
    public function saveTemplate(array $payload, AdminUser $actor, ?CertificateTemplate $template = null, array $uploads = []): CertificateTemplate
    {
        return DB::transaction(function () use ($payload, $actor, $template, $uploads): CertificateTemplate {
            $slugSource = $payload['slug'] ?? $payload['name'] ?? '';
            $attributes = [
                'name' => $payload['name'],
                'slug' => $template ? ($template->slug) : Str::slug($slugSource),
                'is_default' => (bool) ($payload['is_default'] ?? false),
                'width' => (int) ($payload['width'] ?? 1200),
                'height' => (int) ($payload['height'] ?? 1600),
                'header_config' => $payload['header'] ?? null,
                'title_config' => $payload['title'] ?? null,
                'body_config' => $payload['body'] ?? null,
                'footer_config' => $payload['footer'] ?? null,
                'options_json' => $payload['options'] ?? null,
                'updated_by' => $actor->id,
            ];

            if ($template) {
                $template->fill($attributes);
            } else {
                $attributes['created_by'] = $actor->id;
                $template = new CertificateTemplate($attributes);
            }

            $template->save();

            // Handle file uploads after template exists (has ID).
            $fileColumns = [
                'logo' => 'logo_file_id',
                'background' => 'background_file_id',
                'seal' => 'seal_file_id',
                'chief_signature' => 'chief_secretary_file_id',
                'president_signature' => 'president_file_id',
            ];

            foreach ($fileColumns as $uploadKey => $column) {
                $file = $uploads[$uploadKey] ?? null;

                if (! $file instanceof UploadedFile) {
                    continue;
                }

                $stored = $this->storeTemplateAsset($template, $file, $uploadKey);

                if ($stored) {
                    $this->deleteExistingFile($template->{$column});
                    $template->{$column} = $stored->id;
                }
            }

            $template->save();

            if ($template->is_default) {
                CertificateTemplate::query()
                    ->where('id', '!=', $template->id)
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            return $template->refresh()->load('fields');
        });
    }

    /**
     * @param  array<int, array{
     *     id?:int|null,
     *     key:string,
     *     label_en?:string|null,
     *     label_ne?:string|null,
     *     placeholder_en?:string|null,
     *     placeholder_ne?:string|null,
     *     type:string,
     *     order_index?:int,
     *     is_required?:bool,
     *     position_json?:array|null
     * }>  $fields
     */
    public function syncFields(CertificateTemplate $template, array $fields): void
    {
        DB::transaction(function () use ($template, $fields): void {
            $idsToKeep = [];

            foreach ($fields as $index => $fieldData) {
                $key = Str::slug($fieldData['key']);
                $payload = [
                    'label_en' => $fieldData['label_en'] ?? null,
                    'label_ne' => $fieldData['label_ne'] ?? null,
                    'placeholder_en' => $fieldData['placeholder_en'] ?? null,
                    'placeholder_ne' => $fieldData['placeholder_ne'] ?? null,
                    'type' => $fieldData['type'] ?? CertificateTemplateField::TYPE_TEXT_LINE,
                    'is_required' => (bool) ($fieldData['is_required'] ?? true),
                    'order_index' => (int) ($fieldData['order_index'] ?? ($index + 1)),
                    'position_json' => $fieldData['position_json'] ?? null,
                ];

                $field = CertificateTemplateField::query()->updateOrCreate(
                    [
                        'template_id' => $template->id,
                        'key' => $key,
                    ],
                    $payload
                );

                $idsToKeep[] = $field->id;
            }

            if (empty($fields)) {
                $template->fields()->delete();

                return;
            }

            $template->fields()
                ->whereNotIn('id', $idsToKeep)
                ->delete();
        });
    }

    protected function storeTemplateAsset(CertificateTemplate $template, UploadedFile $file, string $collection): ?File
    {
        $disk = Storage::disk($this->disk);

        if (! $disk) {
            throw new RuntimeException('Certificate asset disk is not configured.');
        }

        $directory = sprintf('certificates/templates/%d/%s', $template->id, $collection);
        $disk->makeDirectory($directory);

        $extension = $file->getClientOriginalExtension() ?: $file->extension();
        $filename = uniqid($collection.'_', true).'.'.$extension;

        $path = $disk->putFileAs($directory, $file, $filename);

        if (! $path) {
            return null;
        }

        return File::query()->create([
            'disk' => $this->disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'scope' => 'private',
            'collection' => 'certificate_template_'.$collection,
        ]);
    }

    protected function deleteExistingFile(?int $fileId): void
    {
        if (! $fileId) {
            return;
        }

        /** @var \App\Models\File|null $file */
        $file = File::query()->find($fileId);

        if (! $file) {
            return;
        }

        $disk = Storage::disk($file->disk);
        $disk->delete($file->path);

        $file->delete();
    }
}
