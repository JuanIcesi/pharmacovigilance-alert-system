<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\MedicationSearchRequest;
use App\Services\OrderExportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderExportController extends Controller
{
    public function __construct(
        private readonly OrderExportService $orderExportService
    ) {}

    public function export(
        MedicationSearchRequest $request
    ): StreamedResponse {
        $filters = $request->safe()->only([
            'lot',
            'start_date',
            'end_date',
        ]);

        return $this->orderExportService->download($filters);
    }
}
