<?php

namespace App\Http\Middleware;

use App\Services\AuthorizationService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function __construct(private readonly AuthorizationService $authorization)
    {
    }

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user('api');
        $unitId = $request->header('X-Unit-Id') ?: $request->query('unit_id');

        if (! $user || $permissions === [] || ! collect($permissions)->contains(
            fn (string $permission) => $this->authorization->allows($user, $permission, $unitId)
        )) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengakses resource ini.');
        }

        return $next($request);
    }
}
