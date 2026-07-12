<?php

namespace Tests\Unit;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Enums\ReportStatus;
use App\Jobs\GenerateNotificationReportJob;
use App\Models\Notification;
use App\Models\NotificationReport;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportServiceTest extends TestCase
{
    use RefreshDatabase;

    private ReportService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->service = new ReportService;
    }

    public function test_request_generation_creates_report_and_dispatches_job(): void
    {
        Queue::fake();

        $report = $this->service->requestGeneration(
            userId: 5,
            periodFrom: Carbon::parse('2026-07-01'),
            periodTo: Carbon::parse('2026-07-10'),
        );

        $this->assertDatabaseHas('notification_reports', [
            'id' => $report->id,
            'user_id' => 5,
            'status' => ReportStatus::Processing->value,
        ]);

        Queue::assertPushed(GenerateNotificationReportJob::class);
    }

    public function test_aggregate_stats_counts_notifications_per_channel(): void
    {
        $report = NotificationReport::factory()->create([
            'user_id' => 7,
            'period_from' => '2026-07-01 00:00:00',
            'period_to' => '2026-07-31 23:59:59',
        ]);

        Notification::factory()->create([
            'user_id' => 7,
            'channel' => NotificationChannel::Email,
            'status' => NotificationStatus::Sent,
            'created_at' => '2026-07-05 12:00:00',
        ]);
        Notification::factory()->create([
            'user_id' => 7,
            'channel' => NotificationChannel::Email,
            'status' => NotificationStatus::Error,
            'created_at' => '2026-07-06 12:00:00',
        ]);
        Notification::factory()->create([
            'user_id' => 7,
            'channel' => NotificationChannel::Telegram,
            'status' => NotificationStatus::Sent,
            'created_at' => '2026-07-07 12:00:00',
        ]);
        Notification::factory()->create([
            'user_id' => 99,
            'channel' => NotificationChannel::Email,
            'created_at' => '2026-07-07 12:00:00',
        ]);

        $stats = $this->service->aggregateStats($report);

        $this->assertSame(2, $stats['email']['total']);
        $this->assertSame(1, $stats['email']['errors']);
        $this->assertSame(1, $stats['telegram']['total']);
        $this->assertSame(0, $stats['telegram']['errors']);
    }

    public function test_generate_creates_report_file_and_marks_completed(): void
    {
        $report = NotificationReport::factory()->create([
            'user_id' => 3,
            'period_from' => '2026-07-01 00:00:00',
            'period_to' => '2026-07-31 23:59:59',
        ]);

        $this->service->generate($report);

        $report->refresh();

        $this->assertSame(ReportStatus::Completed, $report->status);
        $this->assertNotNull($report->file_path);
        Storage::disk('local')->assertExists($report->file_path);

        $content = json_decode(Storage::disk('local')->get($report->file_path), true);
        $this->assertSame(3, $content['user_id']);
        $this->assertArrayHasKey('channels', $content);
    }

    public function test_mark_as_failed_removes_partial_files(): void
    {
        $report = NotificationReport::factory()->create([
            'user_id' => 3,
        ]);

        Storage::disk('local')->put("reports/user_3/report_{$report->id}.tmp", 'partial');
        Storage::disk('local')->put("reports/user_3/report_{$report->id}.json", 'broken');

        $this->service->markAsFailed($report, 'Generation failed');

        $report->refresh();

        $this->assertSame(ReportStatus::Error, $report->status);
        $this->assertNull($report->file_path);
        Storage::disk('local')->assertMissing("reports/user_3/report_{$report->id}.tmp");
        Storage::disk('local')->assertMissing("reports/user_3/report_{$report->id}.json");
    }
}
