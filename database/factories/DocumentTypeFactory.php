<?php

namespace Database\Factories;

use App\Models\DocumentType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\DocumentType>
 */
class DocumentTypeFactory extends Factory
{
    protected $model = DocumentType::class;

    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->lexify('doc_????'),
            'name_en' => $this->faker->words(2, true),
            'name_ne' => $this->faker->words(2, true),
            'allowed_mime' => ['application/pdf'],
            'max_size_kb' => 2048,
            'order_index' => 10,
            'is_active' => true,
        ];
    }
}
