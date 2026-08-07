<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private string $table = 'certificate_templates';

    public function up(): void
    {
        if (Schema::hasTable($this->table)) {
            DB::statement('ALTER TABLE certificate_templates MODIFY width INT UNSIGNED NOT NULL DEFAULT 1600');
            DB::statement('ALTER TABLE certificate_templates MODIFY height INT UNSIGNED NOT NULL DEFAULT 1200');
        }

        DB::table($this->table)
            ->select('id', 'width', 'height', 'options_json')
            ->orderBy('id')
            ->chunkById(100, function (Collection $templates): void {
                foreach ($templates as $template) {
                    $shouldUpdateDimensions = (int) $template->width === 1200 && (int) $template->height === 1600;
                    $options = $this->decodeOptions($template->options_json);

                    $background = $options['background_color'] ?? null;
                    $shouldUpdateBackground = $background === null || $this->isSoftCream($background);

                    $needsPattern = empty($options['pattern_variant']);

                    if (! $shouldUpdateDimensions && ! $shouldUpdateBackground && ! $needsPattern) {
                        continue;
                    }

                    if ($shouldUpdateDimensions) {
                        $options['previous_dimensions'] = [
                            'width' => (int) $template->width,
                            'height' => (int) $template->height,
                        ];
                    }

                    $payload = [];

                    if ($shouldUpdateDimensions) {
                        $payload['width'] = 1600;
                        $payload['height'] = 1200;
                    }

                    if ($shouldUpdateBackground) {
                        $options['background_color'] = '#FFFFFF';
                    }

                    if ($needsPattern) {
                        $options['pattern_variant'] = 'ribbon-crest';
                    }

                    if (! empty($options)) {
                        $payload['options_json'] = json_encode($options, JSON_UNESCAPED_UNICODE);
                    }

                    if (! empty($payload)) {
                        DB::table($this->table)->where('id', $template->id)->update($payload);
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasTable($this->table)) {
            DB::statement('ALTER TABLE certificate_templates MODIFY width INT UNSIGNED NOT NULL DEFAULT 1200');
            DB::statement('ALTER TABLE certificate_templates MODIFY height INT UNSIGNED NOT NULL DEFAULT 1600');
        }

        DB::table($this->table)
            ->select('id', 'width', 'height', 'options_json')
            ->orderBy('id')
            ->chunkById(100, function (Collection $templates): void {
                foreach ($templates as $template) {
                    $options = $this->decodeOptions($template->options_json);

                    $payload = [];

                    if ((int) $template->width === 1600 && (int) $template->height === 1200) {
                        $previous = $options['previous_dimensions'] ?? null;

                        if (is_array($previous)
                            && isset($previous['width'], $previous['height'])
                            && (int) $previous['width'] === 1200
                            && (int) $previous['height'] === 1600) {
                            $payload['width'] = 1200;
                            $payload['height'] = 1600;
                        } elseif (! $previous) {
                            $payload['width'] = 1200;
                            $payload['height'] = 1600;
                        }
                    }

                    if (($options['background_color'] ?? null) === '#FFFFFF') {
                        $options['background_color'] = '#FDFBF5';
                    }

                    if (($options['pattern_variant'] ?? null) === 'ribbon-crest') {
                        unset($options['pattern_variant']);
                    }

                    unset($options['previous_dimensions']);

                    $payload['options_json'] = json_encode($options, JSON_UNESCAPED_UNICODE);

                    DB::table($this->table)->where('id', $template->id)->update($payload);
                }
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeOptions(?string $json): array
    {
        if (! $json) {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function isSoftCream(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        return strtoupper(trim($value)) === '#FDFBF5';
    }
};
