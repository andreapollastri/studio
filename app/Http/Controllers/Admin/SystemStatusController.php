<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Server\StudioDomain;
use App\Server\Updates;
use Illuminate\Http\JsonResponse;

/**
 * The updater's state as JSON, for Administration → System to follow an
 * update live. It answers during the maintenance of the switch too, so the
 * page can wait for the new release and reload itself onto it. With it, the
 * task on the domain, the dashboard's address or a certificate, when one runs.
 */
class SystemStatusController extends Controller
{
    public function __invoke(Updates $updates, StudioDomain $studioDomain): JsonResponse
    {
        $state = $updates->state();
        $server = $updates->systemState();
        $domain = $studioDomain->state();

        return response()->json([
            // the domain, the dashboard's address, a certificate (studio-domain, as its own unit)
            'domain' => [
                'status' => $domain['status'] ?? null,
                'finished_at' => $domain['finished_at'] ?? null,
                'log' => array_values((array) ($domain['log'] ?? [])),
            ],
            // the packages of the server, updated on their own (studio-update system)
            'server' => [
                'status' => $server['status'] ?? null,
                'message' => $server['message'] ?? null,
                'finished_at' => $server['finished_at'] ?? null,
                'log' => array_slice(array_values((array) ($server['log'] ?? [])), -40),
            ],
            'status' => $state['status'] ?? null,
            'message' => $state['message'] ?? null,
            'started_at' => $state['started_at'] ?? null,
            'finished_at' => $state['finished_at'] ?? null,
            'current' => $state['current'] ?? null,
            'log' => array_slice(array_values((array) ($state['log'] ?? [])), -40),
        ])->header('Cache-Control', 'no-store');
    }
}
