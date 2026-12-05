<?php

namespace App\Http\Controllers\Admin;

use App\Audit\AuditQuery;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The entries of the audit log that match the filters of Administration → Audit log, as CSV.
 */
class AuditLogExportController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        return AuditQuery::export(AuditQuery::filters($request));
    }
}
