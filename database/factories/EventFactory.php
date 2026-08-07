<?php

namespace Database\Factories;

use App\Models\Event;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Event>
 */
class EventFactory extends Factory
{
    protected $model = Event::class;

    public function definition(): array
    {
        $title = $this->faker->sentence(4);
        $startsAt = now()->addDays(rand(7, 60));

        return [
            'title_en' => $title,
            'title_ne' => null,
            'slug' => Str::slug($title).'-'.$this->faker->unique()->numerify('####'),
            'summary_en' => $this->faker->paragraph(),
            'summary_ne' => null,
            'body_en' => $this->faker->paragraphs(3, true),
            'body_ne' => null,
            'venue_en' => $this->faker->address(),
            'venue_ne' => null,
            'venue_url' => null,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHours(3),
            'registration_opens_at' => null,
            'registration_closes_at' => null,
            'capacity' => null,
            'is_members_only' => false,
            'is_featured' => false,
            'publish_status' => 'draft',
            'published_at' => null,
            'author_id' => null,
        ];
    }

    public function published(): self
    {
        return $this->state(fn () => [
            'publish_status' => 'published',
            'published_at' => now(),
        ]);
    }

    public function past(): self
    {
        $startsAt = now()->subDays(rand(7, 60));

        return $this->state(fn () => [
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHours(3),
        ]);
    }

    public function withRegistration(): self
    {
        return $this->state(fn () => [
            'registration_opens_at' => now()->subDays(7),
            'registration_closes_at' => now()->addDays(30),
            'capacity' => rand(20, 100),
        ]);
    }
}
