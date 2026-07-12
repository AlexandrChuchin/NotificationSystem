<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateNotificationReportRequest;
use App\Http\Resources\NotificationReportResource;
use App\Services\ReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class NotificationReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reportService,
    ) {}

    public function store(CreateNotificationReportRequest $request, int $userId): JsonResponse
    {
        $report = $this->reportService->requestGeneration(
            userId: $userId,
            periodFrom: Carbon::parse($request->string('period_from')->toString()),
            periodTo: Carbon::parse($request->string('period_to')->toString()),
        );

        return (new NotificationReportResource($report))
            ->response()
            ->setStatusCode(201);
    }

    public function show(int $report): NotificationReportResource|JsonResponse
    {
        $model = $this->reportService->find($report);

        if ($model === null) {
            return response()->json(['message' => 'Report not found.'], 404);
        }

        return new NotificationReportResource($model);
    }

    public function download(int $report): BinaryFileResponse|JsonResponse
    {
        $model = $this->reportService->find($report);

        if ($model === null) {
            return response()->json(['message' => 'Report not found.'], 404);
        }

        if (! $model->isCompleted()) {
            return response()->json(['message' => 'Report is not ready for download.'], 409);
        }

        $path = $this->reportService->getDownloadPath($model);

        if ($path === null) {
            return response()->json(['message' => 'Report file is missing.'], 404);
        }

        return response()->download($path, "notification-report-{$model->id}.json");
    }
}
