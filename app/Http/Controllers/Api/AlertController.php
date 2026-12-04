<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendAlertRequest;
use App\Services\AlertService;
use Illuminate\Http\JsonResponse;

class AlertController extends Controller
{
    public function __construct(
        private readonly AlertService $alertService
    ) {}

    public function send(
        SendAlertRequest $request
    ): JsonResponse {
        $data = $request->validated();

        $alert = $this->alertService->send(
            orderId: (int) $data['order_id'],
            lot: $data['lot'],
            userId: (int) $request->user()->id,
        );

        return response()->json([
            'message' => 'Safety alert sent successfully.',

            'data' => [
                'id' => $alert->id,
                'order_id' => $alert->order_id,
                'customer_id' => $alert->customer_id,
                'lot_number' => $alert->lot_number,
                'recipient_email' => $alert->recipient_email,
                'status' => $alert->status,
                'sent_at' => $alert->sent_at?->toISOString(),
            ],
        ], 201);
    }
}