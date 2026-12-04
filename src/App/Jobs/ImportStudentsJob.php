<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Import\StudentImportService;
use Core\Queue\JobInterface;

final class ImportStudentsJob implements JobInterface
{
    public function __construct(
        private readonly StudentImportService $importService,
    ) {
    }

    public function handle(array $payload): void
    {
        $importId = isset($payload['import_id']) && is_numeric($payload['import_id'])
            ? (int) $payload['import_id']
            : 0;
        if ($importId <= 0) {
            return;
        }

        $this->importService->processCommit($importId);
    }
}
