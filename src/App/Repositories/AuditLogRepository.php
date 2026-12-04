<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Listing\ListQuery;
use Core\Database\Connection;
use Core\Support\Clock;
use Core\Support\Paginator;

final class AuditLogRepository
{
    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Append-only: audit_logs tidak pernah diubah atau dihapus (AGENTS.md aturan #12).
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function append(
        ?int $userId,
        ?int $actorId,
        string $action,
        string $subjectType,
        ?int $subjectId = null,
        ?array $before = null,
        ?array $after = null,
        string $ip = '127.0.0.1',
        string $userAgent = '',
        ?string $actorLabel = null,
    ): int {
        return $this->db->table('audit_logs')->insert([
            'user_id' => $userId,
            'actor_id' => $actorId,
            'actor_label' => $actorLabel,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'before_json' => $before !== null ? json_encode($before, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            'after_json' => $after !== null ? json_encode($after, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
            'ip' => mb_substr($ip, 0, 45),
            'user_agent' => mb_substr($userAgent, 0, 255),
            'created_at' => $this->clock->nowSql(),
        ]);
    }

    public function paginate(ListQuery $query): Paginator
    {
        $qb = $this->db->table('audit_logs')
            ->select([
                'audit_logs.*',
                'u.name AS user_name',
                'a.name AS actor_name',
            ])
            ->leftJoin('users AS u', 'u.id', 'audit_logs.user_id')
            ->leftJoin('users AS a', 'a.id', 'audit_logs.actor_id');

        if (isset($query->filters['action'])) {
            $qb->where('audit_logs.action', '=', $query->filters['action']);
        }
        if (isset($query->filters['subject_type'])) {
            $qb->where('audit_logs.subject_type', '=', $query->filters['subject_type']);
        }

        return $query->applyAndPaginate(
            $qb,
            ['audit_logs.action', 'audit_logs.subject_type', 'audit_logs.actor_label', 'u.name', 'a.name', 'audit_logs.ip'],
            [
                'created_at' => 'audit_logs.created_at',
                'action' => 'audit_logs.action',
                'subject_type' => 'audit_logs.subject_type',
            ],
            'audit_logs.id',
            'DESC'
        );
    }
}
