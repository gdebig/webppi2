<?php

declare(strict_types=1);

namespace Core\Queue;

use Core\Log\Logger;

final class Worker
{
    /** @var array<string, JobInterface> */
    private array $handlers = [];

    public function __construct(
        private readonly JobRepository $jobs,
        private readonly Logger $logger,
        private readonly int $maxAttempts = 3,
    ) {
    }

    public function register(string $jobClass, JobInterface $handler): void
    {
        $this->handlers[$jobClass] = $handler;
    }

    public function runNext(string $queue = 'default'): bool
    {
        $job = $this->jobs->reserveNext($queue);
        if ($job === null) {
            return false;
        }

        $jobId = (int) $job['id'];
        $attempts = (int) ($job['attempts'] ?? 0) + 1;

        try {
            $decoded = json_decode((string) $job['payload'], true, 512, JSON_THROW_ON_ERROR);
            $jobClass = is_string($decoded['job'] ?? null) ? $decoded['job'] : '';
            $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];

            $handler = $this->handlers[$jobClass] ?? null;
            if ($handler === null) {
                throw new \RuntimeException('Handler job tidak terdaftar: ' . $jobClass);
            }

            $handler->handle($data);
            $this->jobs->delete($jobId);
        } catch (\Throwable $e) {
            $this->logger->error('Job gagal diproses', [
                'job_id' => $jobId,
                'attempts' => $attempts,
                'error' => $e->getMessage(),
            ]);

            if ($attempts >= $this->maxAttempts) {
                $this->jobs->markFailed($jobId, $e->getMessage());
            } else {
                $this->jobs->release($jobId, 30 * $attempts);
            }
        }

        return true;
    }

    public function runAllPending(string $queue = 'default', int $maxJobs = 100): int
    {
        $processed = 0;
        while ($processed < $maxJobs && $this->runNext($queue)) {
            $processed++;
        }

        return $processed;
    }
}
