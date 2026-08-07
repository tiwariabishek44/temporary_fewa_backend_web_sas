<?php

namespace Database\Factories;

use App\Models\Training;
use App\Models\TrainingMaterial;
use Illuminate\Database\Eloquent\Factories\Factory;

class TrainingMaterialFactory extends Factory
{
    protected $model = TrainingMaterial::class;

    public function definition(): array
    {
        return [
            'training_id' => Training::factory(),
            'type' => TrainingMaterial::TYPE_LINK,
            'label_en' => $this->faker->sentence(3),
            'label_ne' => null,
            'file_path' => null,
            'url' => $this->faker->url(),
            'order_index' => 0,
        ];
    }

    public function file(): self
    {
        return $this->state(fn () => [
            'type' => TrainingMaterial::TYPE_FILE,
            'file_path' => 'tenant/training/'.$this->faker->uuid().'.pdf',
            'url' => null,
        ]);
    }

    public function link(): self
    {
        return $this->state(fn () => [
            'type' => TrainingMaterial::TYPE_LINK,
            'file_path' => null,
            'url' => $this->faker->url(),
        ]);
    }
}
