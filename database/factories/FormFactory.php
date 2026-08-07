<?php

namespace Database\Factories;

use App\Models\Form;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Form>
 */
class FormFactory extends Factory
{
    protected $model = Form::class;

    public function definition(): array
    {
        $title = $this->faker->unique()->words(3, true);

        return [
            'slug' => Str::slug($title).'-'.Str::lower(Str::random(6)),
            'title_en' => ucwords($title),
            'title_ne' => null,
            'description_en' => null,
            'status' => 'draft',
            'opens_at' => null,
            'closes_at' => null,
            'max_submissions' => null,
            'member_match_field_id' => null,
            'banner_file_id' => null,
            'notify_emails' => null,
            'settings' => null,
            'created_by' => null,
        ];
    }

    public function published(): self
    {
        return $this->state(['status' => 'published']);
    }

    public function closed(): self
    {
        return $this->state(['status' => 'closed']);
    }
}
