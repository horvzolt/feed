<?php

namespace Database\Factories;

use App\Models\Feed;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Feed>
 */
class FeedFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\App\Models\Feed>
     */
    protected $model = Feed::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $type = $this->faker->randomElement([
            Feed::TYPE_TEXT,
            Feed::TYPE_IMAGE,
            Feed::TYPE_VIDEO,
        ]);

        return [
            'user_id' => User::factory(),
            'type' => $type,
            'title' => $this->faker->sentence(6, true),
            'description' => $this->faker->paragraph(),
            'image_path' => $type === Feed::TYPE_IMAGE ? 'images/' . $this->faker->uuid() . '.jpg' : null,
            'video_url' => $type === Feed::TYPE_VIDEO ? $this->faker->url() : null,
        ];
    }
}
