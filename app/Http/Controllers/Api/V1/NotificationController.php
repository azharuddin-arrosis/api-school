<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\NotificationLog;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use ApiResponse;

    public function logs(Request $request): JsonResponse
    {
        $query = NotificationLog::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')));

        $logs = $this->applyTableQuery(
            $query,
            $request,
            ['recipient', 'event_key', 'channel', 'status', 'message'],
            ['recipient', 'event_key', 'channel', 'status']
        );

        return $this->paginatedResponse($logs);
    }

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'recipient' => ['required', 'string', 'max:255'],
            'event_key' => ['required', 'string', 'max:100'],
            'channel' => ['sometimes', 'string', 'in:WA,EMAIL'],
            'message' => ['nullable', 'string'],
        ]);

        $data['channel'] = $data['channel'] ?? 'WA';
        $data['status'] = 'QUEUED';

        $log = NotificationLog::create($data);

        return $this->successResponse($log, 'Notifikasi dimasukkan ke antrian', 201);
    }
}
