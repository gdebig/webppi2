<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Repositories\AcademicPeriodRepository;
use Core\Http\Request;
use Core\Http\Response;
use Core\Middleware\MiddlewareInterface;

final class EnsureActivePeriod implements MiddlewareInterface
{
    public function __construct(
        private readonly AcademicPeriodRepository $periods,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $period = $this->periods->findActive();
        $request->setAttribute('active_period', $period);

        return $next($request);
    }
}
