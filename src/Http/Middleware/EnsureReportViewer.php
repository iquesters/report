<?php

namespace Iquesters\Report\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Iquesters\Foundation\Security\HostAccess;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reports are for hosts: people who administer an organisation, and super-admins. Whose data
 * each one sees is the report's scope (foundation Reporting\ReportScope). Auto-registered as
 * `ensure.report.viewer`.
 */
class EnsureReportViewer
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(HostAccess::isHost($request->user()), 403);

        return $next($request);
    }
}
