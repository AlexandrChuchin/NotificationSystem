<?php

namespace Database\Factories;

use App\Enums\ReportStatus;
use App\Models\NotificationReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationReport>
 */
class NotificationReportFactory extends Factory
{
    protected $model = NotificationReport::class;

    public function definition(): array
    {
        $from = fake()->dateTimeBetween('-1 month', '-1 week');
        $to = fake()->dateTimeBetween($from, 'now');

        return [
            'user_id' => fake()->numberBetween(1, 1000),
            'period_from' => $from,
            'period_to' => $to,
            'status' => ReportStatus::Processing,
            'file_path' => null,
            'error_message' => null,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::Completed,
            'file_path' => 'reports/user_1/report_1.json',
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn () => [
            'status' => ReportStatus::Error,
            'error_message' => 'Report generation failed.',
        ]);
    }
}
