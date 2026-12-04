<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendBulkAlertRequest;
use App\Services\BulkAlertService;
use Illuminate\Http\JsonResponse;

class BulkAlertController extends Controller
{
    public function __construct(
        private readonly BulkAlertService $bulkAlertService
    ) {}

    public function send(
        SendBulkAlertRequest $request
    ): JsonResponse {
        $data = $request->validated();

        $orderIds = array_map(
            static fn (mixed $orderId): int => (int) $orderId,
            $data['order_ids']
        );

        $result = $this->bulkAlertService->send(
            orderIds: $orderIds,
            lot: (string) $data['lot'],
            userId: (int) $request->user()->id,
        );

        return response()->json([
            'message' => 'Bulk safety alert processing completed.',
            'data' => $result,
        ]);
    }
}
