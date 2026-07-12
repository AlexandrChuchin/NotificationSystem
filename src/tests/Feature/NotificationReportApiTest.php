<?php

namespace Tests\Feature;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Enums\ReportStatus;
use App\Models\Notification;
use App\Models\NotificationReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NotificationReportApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['reports.simulate_failure' => false]);
    }

    public function test_can_request_report_generation(): void
    {
        Notification::factory()->create([
            'user_id' => 10,
            'channel' => NotificationChannel::Email,
            'status' => NotificationStatus::Sent,
            'created_at' => '2026-07-05 10:00:00',
        ]);

        $response = $this->postJson('/api/users/10/reports', [
            'period_from' => '2026-07-01',
            'period_to' => '2026-07-31',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.user_id', 10)
            ->assertJsonPath('data.status', 'completed');

        $report = NotificationReport::query()->first();
        $this->assertNotNull($report);
        $this->assertSame(ReportStatus::Completed, $report->status);
        Storage::disk('local')->assertExists($report->file_path);
    }

    public function test_report_generation_validation_errors(): void
    {
        $response = $this->postJson('/api/users/10/reports', [
            'period_from' => '2026-07-10',
            'period_to' => '2026-07-01',
        ]);

        $response
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['period_to']);
    }

    public function test_can_get_report_status(): void
    {
        $report = NotificationReport::factory()->completed()->create([
            'user_id' => 4,
        ]);

        $response = $this->getJson("/api/reports/{$report->id}");

        $response
            ->assertOk()
            ->assertJsonPath('data.id', $report->id)
            ->assertJsonPath('data.status', 'completed');
    }

    public function test_returns_404_for_missing_report(): void
    {
        $response = $this->getJson('/api/reports/9999');

        $response
            ->assertNotFound()
            ->assertJsonPath('message', 'Report not found.');
    }

    public function test_can_download_completed_report(): void
    {
        $report = NotificationReport::factory()->create([
            'user_id' => 2,
            'status' => ReportStatus::Completed,
            'file_path' => 'reports/user_2/report_1.json',
        ]);

        Storage::disk('local')->put($report->file_path, json_encode([
            'user_id' => 2,
            'channels' => [
                'email' => ['total' => 1, 'errors' => 0],
                'telegram' => ['total' => 0, 'errors' => 0],
            ],
        ]));

        $response = $this->get("/api/reports/{$report->id}/download");

        $response
            ->assertOk()
            ->assertDownload("notification-report-{$report->id}.json");
    }

    public function test_download_returns_conflict_when_report_not_ready(): void
    {
        $report = NotificationReport::factory()->create([
            'user_id' => 2,
            'status' => ReportStatus::Processing,
        ]);

        $response = $this->getJson("/api/reports/{$report->id}/download");

        $response
            ->assertStatus(409)
            ->assertJsonPath('message', 'Report is not ready for download.');
    }

    public function test_report_generation_marks_error_on_failure(): void
    {
        config([
            'reports.max_attempts' => 1,
            'reports.simulate_failure' => true,
        ]);

        $response = $this->postJson('/api/users/10/reports', [
            'period_from' => '2026-07-01',
            'period_to' => '2026-07-31',
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('data.status', 'error');

        $report = NotificationReport::query()->first();
        $this->assertNotNull($report);
        $this->assertSame(ReportStatus::Error, $report->status);
        $this->assertNull($report->file_path);
    }
}
