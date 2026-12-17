<?php

namespace App\Traits;

use App\Services\AuthorizationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

trait ApiResponse
{
    protected function successResponse(mixed $data = null, string $message = 'OK', int $code = 200): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => $this->responseMeta(),
        ], $code);
    }

    protected function paginatedResponse(LengthAwarePaginator $paginator, string $message = 'OK'): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $paginator->items(),
            'pagination' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total_items' => $paginator->total(),
                'total_pages' => $paginator->lastPage(),
            ],
            'meta' => $this->responseMeta(),
        ], 200);
    }

    protected function errorResponse(
        string $message,
        string $errorCode = 'BAD_REQUEST',
        array $details = [],
        int $httpCode = 400
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'message' => $message,
            'error' => [
                'code' => $errorCode,
                'details' => $details,
            ],
            'meta' => $this->responseMeta(),
        ], $httpCode);
    }

    protected function applyUnitScope(Builder $query, Request $request, string $column = 'unit_id', bool $allowNullUnit = false): Builder
    {
        $requestedUnitId = $request->query('unit_id') ?: $request->header('X-Unit-Id');
        $user = Auth::guard('api')->user();
        $scopedUnitIds = $user
            ? app(AuthorizationService::class)->resolveScopedUnitFilter($user, $requestedUnitId ? (string) $requestedUnitId : null)
            : ($requestedUnitId ? [(string) $requestedUnitId] : null);

        if ($scopedUnitIds === null) {
            return $query;
        }

        return $query->where(function (Builder $q) use ($column, $scopedUnitIds, $allowNullUnit) {
            $q->whereIn($column, $scopedUnitIds ?: ['__none__']);
            if ($allowNullUnit) {
                $q->orWhereNull($column);
            }
        });
    }

    protected function applyTableQuery(
        Builder $query,
        Request $request,
        array $searchableColumns,
        array $filterableColumns = []
    ): LengthAwarePaginator {
        $allowedFilterColumns = empty($filterableColumns) ? $searchableColumns : $filterableColumns;

        if ($request->filled('search') && ! empty($searchableColumns)) {
            $search = (string) $request->query('search');
            $query->where(function (Builder $q) use ($searchableColumns, $search) {
                foreach ($searchableColumns as $col) {
                    $q->orWhere($col, 'LIKE', '%'.$search.'%');
                }
            });
        }

        if ($request->filled('filters')) {
            $rawFilters = $request->query('filters');
            $filters = is_string($rawFilters) ? json_decode($rawFilters, true) : $rawFilters;

            if (is_array($filters)) {
                foreach ($filters as $filter) {
                    $column = $filter['column'] ?? null;
                    $logic = $filter['logic'] ?? 'equals';
                    $value = $filter['value'] ?? null;

                    if (! $column || ! in_array($column, $allowedFilterColumns, true) || $value === null || $value === '') {
                        continue;
                    }

                    match ($logic) {
                        'contains' => $query->where($column, 'LIKE', '%'.$value.'%'),
                        'starts_with' => $query->where($column, 'LIKE', $value.'%'),
                        'gt' => $query->where($column, '>', $value),
                        'lt' => $query->where($column, '<', $value),
                        default => $query->where($column, '=', $value),
                    };
                }
            }
        }

        $perPage = max(1, min(100, $request->integer('per_page', 15)));

        return $query->paginate($perPage);
    }

    private function responseMeta(): array
    {
        return [
            'timestamp' => now()->toIso8601String(),
            'request_id' => request()->header('X-Request-Id', 'req_'.Str::random(8)),
        ];
    }
}
