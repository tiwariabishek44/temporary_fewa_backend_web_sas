<?php

namespace Database\Factories;

use App\Models\AdminUser;
use App\Models\AdrReport;
use App\Models\AdrReportFeedback;
use Illuminate\Database\Eloquent\Factories\Factory;

class AdrReportFeedbackFactory extends Factory
{
    protected $model = AdrReportFeedback::class;

    public function definition(): array
    {
        return [
            'adr_report_id' => AdrReport::factory(),
            'admin_user_id' => AdminUser::factory(),
            'message' => $this->faker->paragraph(),
            'read_at' => null,
        ];
    }
}
