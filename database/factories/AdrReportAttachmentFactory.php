<?php

namespace Database\Factories;

use App\Models\AdrReport;
use App\Models\AdrReportAttachment;
use Illuminate\Database\Eloquent\Factories\Factory;

class AdrReportAttachmentFactory extends Factory
{
    protected $model = AdrReportAttachment::class;

    public function definition(): array
    {
        return [
            'adr_report_id' => AdrReport::factory(),
            'disk' => 'private',
            'path' => 'adr/reports/'.$this->faker->numberBetween(1, 9999).'/'.$this->faker->lexify('????').'.jpg',
            'original_name' => $this->faker->lexify('????').'.jpg',
            'mime_type' => 'image/jpeg',
            'size_bytes' => $this->faker->numberBetween(50000, 500000),
        ];
    }
}
