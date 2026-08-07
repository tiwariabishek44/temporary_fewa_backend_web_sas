<?php

namespace Database\Factories;

use App\Models\ContactPage;
use App\Models\ContactPageDetail;
use Illuminate\Database\Eloquent\Factories\Factory;

class ContactPageDetailFactory extends Factory
{
    protected $model = ContactPageDetail::class;

    public function definition(): array
    {
        // Suffix keys route into the canonical JSON bases via HasTranslatableJson.
        return [
            'contact_page_id' => ContactPage::factory(),
            'label_en' => $this->faker->words(2, true),
            'label_ne' => null,
            'value_en' => $this->faker->words(3, true),
            'value_ne' => null,
            'order_index' => 100,
            'is_active' => true,
        ];
    }
}
