<?php

namespace Database\Factories;

use App\Models\AdminUser;
use App\Models\Notice;
use Illuminate\Database\Eloquent\Factories\Factory;

class NoticeFactory extends Factory
{
    protected $model = Notice::class;

    public function definition(): array
    {
        return [
            'title_en' => $this->faker->sentence(6),
            'title_ne' => null,
            'body_en' => '<p>'.$this->faker->paragraph(2).'</p>',
            'body_ne' => null,
            'valid_from' => null,
            'valid_to' => null,
            'publish_status' => 'draft',
            'channel_mask' => 3,
            'published_at' => null,
            'created_by' => AdminUser::factory(),
            'updated_by' => null,
        ];
    }
}
