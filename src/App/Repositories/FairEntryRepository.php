<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Services\Listing\ListQuery;
use Core\Database\Connection;
use Core\Support\Clock;
use Core\Support\Paginator;
use InvalidArgumentException;

final class FairEntryRepository
{
    /**
     * Allowlist tunggal tabel dan metadata untuk 14 form entri FAIR (I.2–VI).
     *
     * @var array<int|string, array{table: string, label: string, search: list<string>, has_competencies: bool, has_evidence: bool, rich_field: ?string, title_col: string}>
     */
    public const FORM_META = [
        '1.2' => ['table' => 'fair_educations', 'label' => 'I.2 Pendidikan Formal', 'search' => ['institution', 'major', 'thesis_title'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => 'description', 'title_col' => 'institution'],
        '1.3' => ['table' => 'fair_organizations', 'label' => 'I.3 Organisasi Profesi dan Lainnya', 'search' => ['name', 'city'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => 'activity', 'title_col' => 'name'],
        '1.4' => ['table' => 'fair_awards', 'label' => 'I.4 Tanda Penghargaan', 'search' => ['name', 'institution'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => 'description', 'title_col' => 'name'],
        '1.5' => ['table' => 'fair_trainings', 'label' => 'I.5 Pendidikan/Pelatihan Teknik dan Manajemen', 'search' => ['name', 'organizer'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => 'description', 'title_col' => 'name'],
        '1.6' => ['table' => 'fair_certificates', 'label' => 'I.6 Sertifikat Kompetensi', 'search' => ['name', 'organizer'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => 'description', 'title_col' => 'name'],
        '2.1' => ['table' => 'fair_ethics_references', 'label' => 'II.1 Referensi Kode Etik', 'search' => ['name', 'email', 'relationship'], 'has_competencies' => false, 'has_evidence' => false, 'rich_field' => null, 'title_col' => 'name'],
        '2.2' => ['table' => 'fair_ethics_opinions', 'label' => 'II.2 Pengertian dan Pendapat tentang Kode Etik', 'search' => ['opinion_text'], 'has_competencies' => false, 'has_evidence' => false, 'rich_field' => 'opinion', 'title_col' => 'opinion_text'],
        '3' => ['table' => 'fair_qualifications', 'label' => 'III Kualifikasi Profesional', 'search' => ['institution', 'project_name', 'position_title'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => 'description', 'title_col' => 'project_name'],
        '4' => ['table' => 'fair_teachings', 'label' => 'IV Pengalaman Mengajar', 'search' => ['institution', 'subject'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => 'description', 'title_col' => 'subject'],
        '5.1' => ['table' => 'fair_publications', 'label' => 'V.1 Karya Tulis yang Dipublikasikan', 'search' => ['title', 'media_name'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => 'description', 'title_col' => 'title'],
        '5.2' => ['table' => 'fair_papers', 'label' => 'V.2 Makalah yang Disajikan', 'search' => ['title', 'seminar_name', 'organizer'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => 'description', 'title_col' => 'title'],
        '5.3' => ['table' => 'fair_seminars', 'label' => 'V.3 Seminar/Lokakarya yang Diikuti', 'search' => ['seminar_name', 'organizer'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => 'description', 'title_col' => 'seminar_name'],
        '5.4' => ['table' => 'fair_innovations', 'label' => 'V.4 Karya Temuan/Inovasi/Paten', 'search' => ['title', 'media_name'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => 'description', 'title_col' => 'title'],
        '6' => ['table' => 'fair_languages', 'label' => 'VI Bahasa yang Dikuasai', 'search' => ['language_name', 'test_score'], 'has_competencies' => true, 'has_evidence' => true, 'rich_field' => null, 'title_col' => 'language_name'],
    ];

    public function __construct(
        private readonly Connection $db,
        private readonly Clock $clock,
    ) {
    }

    /**
     * Mengembalikan seluruh kode form sebagai string (mencegah auto-cast int PHP untuk kunci '3','4','6').
     *
     * @return list<string>
     */
    public static function formCodes(): array
    {
        return array_map('strval', array_keys(self::FORM_META));
    }

    /**
     * @return array{table: string, label: string, search: list<string>, has_competencies: bool, has_evidence: bool, rich_field: ?string, title_col: string}
     */
    public function meta(string $formCode): array
    {
        if (!isset(self::FORM_META[$formCode])) {
            throw new InvalidArgumentException('Kode form FAIR tidak dikenal: ' . $formCode);
        }

        return self::FORM_META[$formCode];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findProfile(int $studentId): ?array
    {
        return $this->db->fetchOne('SELECT * FROM student_profiles WHERE student_id = ?', [$studentId]);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function saveProfile(int $studentId, array $data): void
    {
        $now = $this->clock->nowSql();
        $existing = $this->findProfile($studentId);
        if ($existing === null) {
            $data['student_id'] = $studentId;
            $data['created_at'] = $now;
            $data['updated_at'] = $now;
            $this->db->table('student_profiles')->insert($data);
        } else {
            $data['updated_at'] = $now;
            $this->db->table('student_profiles')->where('student_id', '=', $studentId)->update($data);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findEntry(string $formCode, int $entryId): ?array
    {
        $meta = $this->meta($formCode);
        $entry = $this->db->table($meta['table'])
            ->where('id', '=', $entryId)
            ->whereNull('deleted_at')
            ->first();

        if ($entry === null) {
            return null;
        }

        $entry['form_code'] = $formCode;
        $entry['entry_type'] = $meta['table'];
        $entry['competencies'] = $this->getEntryCompetencies($meta['table'], $entryId);
        $entry['files'] = $this->db->fetchAll(
            'SELECT public_id, original_name, mime, size, created_at FROM files WHERE entry_type = ? AND entry_id = ? ORDER BY id DESC',
            [$meta['table'], $entryId]
        );
        $entry['revision_notes'] = $this->db->fetchAll(
            'SELECT rn.*, u.name AS dosen_name FROM fair_revision_notes rn INNER JOIN users u ON u.id = rn.dosen_id
             WHERE rn.entry_type = ? AND rn.entry_id = ? ORDER BY rn.id DESC',
            [$meta['table'], $entryId]
        );

        return $entry;
    }

    public function paginateEntries(string $formCode, int $studentId, ListQuery $query): Paginator
    {
        $meta = $this->meta($formCode);
        $qb = $this->db->table($meta['table'])
            ->where('student_id', '=', $studentId)
            ->whereNull('deleted_at');

        $paginator = $query->applyAndPaginate(
            $qb,
            $meta['search'],
            ['id' => 'id', 'created_at' => 'created_at'],
            'id',
            'DESC'
        );

        $items = $this->hydrateEntryRelations($formCode, $meta['table'], $paginator->items, true);

        return new Paginator($items, $paginator->total, $paginator->perPage, $paginator->currentPage);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function allEntriesForStudent(string $formCode, int $studentId): array
    {
        $meta = $this->meta($formCode);
        $rows = $this->db->table($meta['table'])
            ->where('student_id', '=', $studentId)
            ->whereNull('deleted_at')
            ->orderBy('id', 'ASC')
            ->get();

        return $this->hydrateEntryRelations($formCode, $meta['table'], $rows, false);
    }

    /**
     * @param array<string, mixed> $data
     * @param list<int> $competencyIds
     */
    public function createEntry(string $formCode, int $studentId, array $data, array $competencyIds = []): int
    {
        $meta = $this->meta($formCode);

        return $this->db->transaction(function () use ($meta, $studentId, $data, $competencyIds): int {
            $now = $this->clock->nowSql();
            $data['student_id'] = $studentId;
            $data['created_at'] = $now;
            $data['updated_at'] = $now;
            $id = $this->db->table($meta['table'])->insert($data);
            if ($meta['has_competencies']) {
                $this->syncCompetencies($meta['table'], $id, $competencyIds);
            }

            return $id;
        });
    }

    /**
     * @param array<string, mixed> $data
     * @param list<int> $competencyIds
     */
    public function updateEntry(string $formCode, int $entryId, array $data, array $competencyIds = []): void
    {
        $meta = $this->meta($formCode);
        $this->db->transaction(function () use ($meta, $entryId, $data, $competencyIds): void {
            $data['updated_at'] = $this->clock->nowSql();
            $this->db->table($meta['table'])->where('id', '=', $entryId)->update($data);
            if ($meta['has_competencies']) {
                $this->syncCompetencies($meta['table'], $entryId, $competencyIds);
            }
        });
    }

    public function softDeleteEntry(string $formCode, int $entryId): void
    {
        $meta = $this->meta($formCode);
        $now = $this->clock->nowSql();
        $this->db->table($meta['table'])->where('id', '=', $entryId)->update([
            'deleted_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @param list<int> $competencyIds
     */
    public function syncCompetencies(string $entryType, int $entryId, array $competencyIds): void
    {
        $this->db->execute(
            'DELETE FROM fair_competencies WHERE entry_type = ? AND entry_id = ?',
            [$entryType, $entryId]
        );
        $now = $this->clock->nowSql();
        foreach (array_unique($competencyIds) as $compId) {
            if ($compId <= 0) {
                continue;
            }
            $this->db->table('fair_competencies')->insert([
                'entry_type' => $entryType,
                'entry_id' => $entryId,
                'competency_id' => $compId,
                'created_at' => $now,
            ]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getEntryCompetencies(string $entryType, int $entryId): array
    {
        return $this->db->fetchAll(
            'SELECT c.id, c.code, c.description, c.unit
             FROM fair_competencies fc
             INNER JOIN competencies c ON c.id = fc.competency_id
             WHERE fc.entry_type = ? AND fc.entry_id = ?
             ORDER BY c.code ASC',
            [$entryType, $entryId]
        );
    }

    /**
     * Query pemetaan entri ke mata kuliah memakai parameter binding LIKE ? ESCAPE '\\' (ARCHITECTURE.md 5.2).
     *
     * @param list<string>|null $competencyPatterns
     * @param array<string, string>|null $extraCondition
     * @return list<array<string, mixed>>
     */
    public function findForCourseMapping(
        int $studentId,
        string $formCode,
        ?array $competencyPatterns,
        bool $allEntries,
        ?array $extraCondition,
    ): array {
        $meta = $this->meta($formCode);
        $table = $meta['table'];

        $bindings = [$studentId];
        $whereSql = 't.student_id = ? AND t.deleted_at IS NULL';

        if ($extraCondition !== null) {
            foreach ($extraCondition as $col => $val) {
                // Hanya izinkan kolom identifier aman
                if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $col) !== 1) {
                    continue;
                }
                $whereSql .= " AND t.{$col} = ?";
                $bindings[] = $val;
            }
        }

        if ($allEntries || $competencyPatterns === null || $competencyPatterns === []) {
            $sql = "SELECT t.* FROM {$table} t WHERE {$whereSql} ORDER BY t.id ASC";
            $rows = $this->db->fetchAll($sql, $bindings);
        } else {
            $likeParts = [];
            foreach ($competencyPatterns as $pattern) {
                $likeParts[] = "c.code LIKE ? ESCAPE '\\\\'";
                $bindings[] = $pattern;
            }
            $likeGroup = implode(' OR ', $likeParts);
            $sql = "SELECT DISTINCT t.*
                    FROM {$table} t
                    INNER JOIN fair_competencies fc ON fc.entry_type = ? AND fc.entry_id = t.id
                    INNER JOIN competencies c ON c.id = fc.competency_id
                    WHERE {$whereSql} AND ({$likeGroup})
                    ORDER BY t.id ASC";
            array_unshift($bindings, $table);
            $rows = $this->db->fetchAll($sql, $bindings);
        }

        $hydrated = $this->hydrateEntryRelations($formCode, $table, $rows, false);
        foreach ($hydrated as &$row) {
            $id = (int) $row['id'];
            $row['form_label'] = $meta['label'];
            $row['title_preview'] = (string) ($row[$meta['title_col']] ?? ('#' . $id));
        }

        return $hydrated;
    }

    /**
     * Menghidrasi relasi kompetensi, file, dan catatan revisi secara batch (anti N+1).
     *
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function hydrateEntryRelations(string $formCode, string $table, array $rows, bool $withRevisionNotes): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_values(array_unique(array_map(static fn (array $r): int => (int) $r['id'], $rows)));
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $bindings = array_merge([$table], $ids);

        $compMap = [];
        $compRows = $this->db->fetchAll(
            "SELECT fc.entry_id, c.id, c.code, c.description, c.unit
             FROM fair_competencies fc
             INNER JOIN competencies c ON c.id = fc.competency_id
             WHERE fc.entry_type = ? AND fc.entry_id IN ({$placeholders})
             ORDER BY c.code ASC",
            $bindings
        );
        foreach ($compRows as $cr) {
            $eid = (int) $cr['entry_id'];
            unset($cr['entry_id']);
            $compMap[$eid][] = $cr;
        }

        $fileMap = [];
        $fileRows = $this->db->fetchAll(
            "SELECT entry_id, public_id, original_name, mime, size
             FROM files
             WHERE entry_type = ? AND entry_id IN ({$placeholders})
             ORDER BY id DESC",
            $bindings
        );
        foreach ($fileRows as $fr) {
            $eid = (int) $fr['entry_id'];
            unset($fr['entry_id']);
            $fileMap[$eid][] = $fr;
        }

        $noteMap = [];
        if ($withRevisionNotes) {
            $noteRows = $this->db->fetchAll(
                "SELECT rn.*, u.name AS dosen_name
                 FROM fair_revision_notes rn
                 INNER JOIN users u ON u.id = rn.dosen_id
                 WHERE rn.entry_type = ? AND rn.entry_id IN ({$placeholders})
                 ORDER BY rn.id DESC",
                $bindings
            );
            foreach ($noteRows as $nr) {
                $eid = (int) ($nr['entry_id'] ?? 0);
                $noteMap[$eid][] = $nr;
            }
        }

        foreach ($rows as &$row) {
            $id = (int) $row['id'];
            $row['form_code'] = $formCode;
            $row['entry_type'] = $table;
            $row['competencies'] = $compMap[$id] ?? [];
            $row['files'] = $fileMap[$id] ?? [];
            if ($withRevisionNotes) {
                $row['revision_notes'] = $noteMap[$id] ?? [];
            }
        }

        return $rows;
    }

    /**
     * Ringkasan jumlah entri & bukti per form untuk dashboard & VII Pernyataan (2 query batch, bukan 29 query).
     *
     * @return array<int|string, array{label: string, entries: int, files: int}>
     */
    public function completenessSummary(int $studentId): array
    {
        $unions = ['SELECT \'1.1\' AS form_code, COUNT(*) AS cnt FROM student_profiles WHERE student_id = ?'];
        $bindings = [$studentId];
        foreach (self::formCodes() as $code) {
            $table = self::FORM_META[$code]['table'];
            $unions[] = "SELECT ? AS form_code, COUNT(*) AS cnt FROM `{$table}` WHERE student_id = ? AND deleted_at IS NULL";
            $bindings[] = $code;
            $bindings[] = $studentId;
        }

        $entryCounts = [];
        foreach ($this->db->fetchAll(implode(' UNION ALL ', $unions), $bindings) as $r) {
            $entryCounts[(string) $r['form_code']] = (int) $r['cnt'];
        }

        $fileCounts = [];
        foreach (
            $this->db->fetchAll(
                'SELECT entry_type, COUNT(*) AS cnt FROM files WHERE student_id = ? GROUP BY entry_type',
                [$studentId]
            ) as $fr
        ) {
            $fileCounts[(string) $fr['entry_type']] = (int) $fr['cnt'];
        }

        $summary = [
            '1.1' => [
                'label' => 'I.1 Data Pribadi',
                'entries' => ($entryCounts['1.1'] ?? 0) > 0 ? 1 : 0,
                'files' => 0,
            ],
        ];
        foreach (self::formCodes() as $code) {
            $meta = self::FORM_META[$code];
            $summary[$code] = [
                'label' => $meta['label'],
                'entries' => $entryCounts[$code] ?? 0,
                'files' => $fileCounts[$meta['table']] ?? 0,
            ];
        }

        return $summary;
    }

    /**
     * Konteks per-mahasiswa untuk aturan rubrik yang bergantung pada agregasi (I.3 PII & jumlah org, VI jumlah bahasa).
     *
     * @return array{is_pii_member: int, org_count: int, lang_count: int}
     */
    public function studentRubricContext(int $studentId): array
    {
        // Memperbaiki bug lama B5/D11: filter berdasarkan student_id, bukan seluruh tabel!
        $piiCount = (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM fair_organizations WHERE student_id = ? AND org_type_code = ? AND deleted_at IS NULL',
            [$studentId, 'pii']
        );
        $orgCount = (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM fair_organizations WHERE student_id = ? AND deleted_at IS NULL',
            [$studentId]
        );
        $langCount = (int) $this->db->fetchColumn(
            'SELECT COUNT(*) FROM fair_languages WHERE student_id = ? AND deleted_at IS NULL',
            [$studentId]
        );

        return [
            'is_pii_member' => $piiCount > 0 ? 1 : 0,
            'org_count' => max(1, $orgCount),
            'lang_count' => max(1, $langCount),
        ];
    }

    public function addRevisionNote(int $studentId, string $entryType, ?int $entryId, int $dosenId, string $note): int
    {
        $now = $this->clock->nowSql();

        return $this->db->table('fair_revision_notes')->insert([
            'student_id' => $studentId,
            'entry_type' => $entryType,
            'entry_id' => $entryId,
            'dosen_id' => $dosenId,
            'note' => $note,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function revisionNotesForStudent(int $studentId): array
    {
        return $this->db->fetchAll(
            'SELECT rn.*, u.name AS dosen_name
             FROM fair_revision_notes rn
             INNER JOIN users u ON u.id = rn.dosen_id
             WHERE rn.student_id = ?
             ORDER BY rn.id DESC LIMIT 20',
            [$studentId]
        );
    }
}
