<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Repositories\AcademicPeriodRepository;
use App\Repositories\AssignmentRepository;
use App\Repositories\CourseRepository;
use App\Repositories\RecapRepository;
use App\Repositories\StudentRepository;
use App\Services\Report\ReportExportService;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class ReportController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly AcademicPeriodRepository $periods,
        private readonly CourseRepository $courses,
        private readonly StudentRepository $students,
        private readonly AssignmentRepository $assignments,
        private readonly RecapRepository $recaps,
        private readonly ReportExportService $exporter,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    /** FR-REPORT-01: Rekap nilai per mata kuliah + sebaran huruf mutu */
    public function byCourse(Request $request): Response
    {
        $this->authorize('report', 'view');
        $courses = $this->courses->allCourses();
        $courseId = is_numeric($request->query('course_id')) ? (int) $request->query('course_id') : (int) ($courses[0]['id'] ?? 1);
        $course = $this->courses->findById($courseId) ?? $courses[0];

        $filters = $this->extractFilters($request);
        $rows = $this->recaps->reportByCourse((int) $course['id'], $filters);

        $distribution = [];
        $sum = 0.0;
        foreach ($rows as $r) {
            $l = (string) $r['letter'];
            $distribution[$l] = ($distribution[$l] ?? 0) + 1;
            $sum += (float) $r['final_value'];
        }
        $avg = count($rows) > 0 ? round($sum / count($rows), 2) : null;

        $export = is_string($request->query('export')) ? $request->query('export') : '';
        if ($export === 'xlsx' || $export === 'pdf') {
            $this->authorize('report', 'export');
            $headers = ['NPM', 'Nama', 'Angkatan', 'Pembimbing', 'Penilai', 'Selisih', 'Nilai Akhir', 'Huruf'];
            $tableRows = array_map(static fn (array $r): array => [
                (string) ($r['npm'] ?? ''),
                (string) $r['student_name'],
                (string) $r['cohort_year'],
                $r['avg_pembimbing'] !== null ? (float) $r['avg_pembimbing'] : null,
                $r['avg_penilai'] !== null ? (float) $r['avg_penilai'] : null,
                $r['difference'] !== null ? (float) $r['difference'] : null,
                (float) $r['final_value'],
                (string) $r['letter'],
            ], $rows);

            if ($export === 'xlsx') {
                $bytes = $this->exporter->exportXlsx('by_course_' . $course['code'], (string) $course['code'], $headers, $tableRows, $request->ip(), $request->userAgent());

                return new Response($bytes, 200, [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Content-Disposition' => 'attachment; filename="rekap-mk-' . strtolower((string) $course['code']) . '.xlsx"',
                ]);
            }

            $tbody = '';
            foreach ($tableRows as $tr) {
                $tbody .= '<tr><td>' . implode('</td><td>', array_map(static fn ($v): string => e($v ?? '—'), $tr)) . '</td></tr>';
            }
            $html = '<table><thead><tr><th>' . implode('</th><th>', $headers) . '</th></tr></thead><tbody>' . $tbody . '</tbody></table>';
            $user = $this->auth->user();
            $pdf = $this->exporter->exportPdf('by_course_' . $course['code'], 'Rekap Nilai Mata Kuliah ' . (string) $course['name'], $html, (string) ($user['name'] ?? 'Admin'), 'portrait', $request->ip(), $request->userAgent());

            return new Response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="rekap-mk-' . strtolower((string) $course['code']) . '.pdf"',
            ]);
        }

        return $this->view('admin/reports/by-course', [
            'title' => 'Laporan Rekap Per Mata Kuliah',
            'courses' => $courses,
            'selectedCourse' => $course,
            'periods' => $this->periods->all(),
            'cohorts' => $this->students->distinctCohorts(),
            'filters' => $filters,
            'rows' => $rows,
            'distribution' => $distribution,
            'average' => $avg,
        ]);
    }

    /** FR-REPORT-02: Rekap nilai akhir per mahasiswa (+ PDF siap cetak dengan tanda tangan Kaprodi) */
    public function byStudent(Request $request, string $studentId): Response
    {
        $this->authorize('report', 'view');
        $student = $this->students->findById((int) $studentId);
        if ($student === null) {
            throw new HttpException(404, 'Mahasiswa tidak ditemukan.');
        }

        $periodId = is_numeric($request->query('period_id')) ? (int) $request->query('period_id') : null;
        $grades = $this->recaps->finalGradesForStudent((int) $student['id'], $periodId);
        $activePeriod = $this->periods->findActive();
        $pid = $periodId ?? ($activePeriod !== null ? (int) $activePeriod['id'] : (int) ($student['admitted_period_id'] ?? 0));
        $assigned = $pid > 0 ? $this->assignments->findActiveForStudent((int) $student['id'], $pid) : [];

        if ($request->query('export') === 'pdf') {
            $this->authorize('report', 'export');
            $rowsHtml = '';
            $totalSks = 0;
            foreach ($grades as $g) {
                $totalSks += (int) $g['sks'];
                $rowsHtml .= sprintf(
                    '<tr><td>%s</td><td>%s</td><td class="num">%d</td><td class="num">%s</td><td class="num">%s</td></tr>',
                    e($g['course_code']),
                    e($g['course_name']),
                    (int) $g['sks'],
                    format_number_id((float) $g['final_value']),
                    e($g['letter'])
                );
            }
            $body = '<p><strong>Nama:</strong> ' . e($student['name']) . ' &nbsp;|&nbsp; <strong>NPM:</strong> ' . e($student['npm'] ?? '—') . ' &nbsp;|&nbsp; <strong>Angkatan:</strong> ' . e($student['cohort_year']) . '</p>';
            $body .= '<table><thead><tr><th>Kode</th><th>Mata Kuliah</th><th class="num">SKS</th><th class="num">Nilai</th><th class="num">Huruf</th></tr></thead><tbody>' . $rowsHtml . '</tbody><tfoot><tr><th colspan="2">Total SKS</th><th class="num">' . $totalSks . '</th><th colspan="2"></th></tr></tfoot></table>';
            $body .= '<div class="sign"><p>Depok, ' . date('d M Y') . '<br>Ketua Program Studi Profesi Insinyur FT UI</p><br><br><p><em>(Ditandatangani secara digital)</em></p></div>';
            $user = $this->auth->user();
            $pdf = $this->exporter->exportPdf('by_student_' . $student['id'], 'Transkrip Rekap Nilai RPL — ' . (string) $student['name'], $body, (string) ($user['name'] ?? 'Admin'), 'portrait', $request->ip(), $request->userAgent());

            return new Response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="nilai-mahasiswa-' . e($student['npm'] ?? $student['id']) . '.pdf"',
            ]);
        }

        return $this->view('admin/reports/by-student', [
            'title' => 'Laporan Nilai Akhir — ' . (string) $student['name'],
            'student' => $student,
            'grades' => $grades,
            'assignments' => $assigned,
        ]);
    }

    /** FR-REPORT-03: Rekap nilai akhir semua mahasiswa (6 MK) */
    public function allStudents(Request $request): Response
    {
        $this->authorize('report', 'view');
        $filters = $this->extractFilters($request);
        $rows = $this->recaps->reportAllStudents($filters);
        $courseCodes = ['PROF', 'ETIK', 'K3LL', 'SEM', 'SK', 'PK'];

        $export = is_string($request->query('export')) ? $request->query('export') : '';
        if ($export === 'xlsx' || $export === 'pdf') {
            $this->authorize('report', 'export');
            $headers = array_merge(['NPM', 'Nama', 'Angkatan', 'Jalur'], $courseCodes, ['Total SKS']);
            $tableRows = [];
            foreach ($rows as $r) {
                $line = [(string) ($r['npm'] ?? ''), (string) $r['name'], (string) $r['cohort_year'], strtoupper((string) $r['track'])];
                foreach ($courseCodes as $code) {
                    $g = $r['grades'][$code] ?? null;
                    $line[] = $g !== null ? format_number_id((float) $g['final_value']) . ' (' . $g['letter'] . ')' : '—';
                }
                $line[] = (int) $r['total_sks'];
                $tableRows[] = $line;
            }

            if ($export === 'xlsx') {
                $bytes = $this->exporter->exportXlsx('all_students', 'Rekap Semua Mahasiswa', $headers, $tableRows, $request->ip(), $request->userAgent());

                return new Response($bytes, 200, [
                    'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'Content-Disposition' => 'attachment; filename="rekap-semua-mahasiswa.xlsx"',
                ]);
            }

            $tbody = '';
            foreach ($tableRows as $tr) {
                $tbody .= '<tr><td>' . implode('</td><td>', array_map('e', $tr)) . '</td></tr>';
            }
            $html = '<table><thead><tr><th>' . implode('</th><th>', $headers) . '</th></tr></thead><tbody>' . $tbody . '</tbody></table>';
            $user = $this->auth->user();
            $pdf = $this->exporter->exportPdf('all_students', 'Rekap Nilai Akhir Semua Mahasiswa PPI FT UI', $html, (string) ($user['name'] ?? 'Admin'), 'landscape', $request->ip(), $request->userAgent());

            return new Response($pdf, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'attachment; filename="rekap-semua-mahasiswa.pdf"',
            ]);
        }

        return $this->view('admin/reports/all-students', [
            'title' => 'Laporan Nilai Akhir Semua Mahasiswa',
            'rows' => $rows,
            'courseCodes' => $courseCodes,
            'periods' => $this->periods->all(),
            'cohorts' => $this->students->distinctCohorts(),
            'filters' => $filters,
        ]);
    }

    /** FR-REPORT-04: Progres penilaian per dosen */
    public function progress(Request $request): Response
    {
        $this->authorize('report', 'view');
        $period = $this->periods->findActive();
        $periodId = is_numeric($request->query('period_id')) ? (int) $request->query('period_id') : ($period !== null ? (int) $period['id'] : 0);
        $rows = $periodId > 0 ? $this->recaps->reportLecturerProgress($periodId) : [];

        if ($request->query('export') === 'xlsx') {
            $this->authorize('report', 'export');
            $headers = ['Dosen', 'NIP', 'Total Ditugaskan', 'FAIR Draf', 'FAIR Diajukan', 'Dinilai Sebagian', 'Sudah Submit', 'Dikonfirmasi'];
            $tableRows = array_map(static fn (array $r): array => [
                (string) $r['dosen_name'],
                (string) ($r['nip'] ?? ''),
                (int) $r['total_assigned'],
                (int) $r['fair_draft'],
                (int) $r['fair_submitted'],
                (int) $r['assess_draft'],
                (int) $r['assess_submitted'],
                (int) $r['confirmed_count'],
            ], $rows);
            $bytes = $this->exporter->exportXlsx('progress', 'Progres Penilaian', $headers, $tableRows, $request->ip(), $request->userAgent());

            return new Response($bytes, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="progres-penilaian-dosen.xlsx"',
            ]);
        }

        return $this->view('admin/reports/progress', [
            'title' => 'Laporan Progres Penilaian Dosen',
            'rows' => $rows,
            'periods' => $this->periods->all(),
            'selectedPeriodId' => $periodId,
        ]);
    }

    /** FR-REPORT-05: Kalibrasi dosen */
    public function calibration(Request $request): Response
    {
        $this->authorize('report', 'view');
        $period = $this->periods->findActive();
        $periodId = is_numeric($request->query('period_id')) ? (int) $request->query('period_id') : ($period !== null ? (int) $period['id'] : 0);
        $rows = $periodId > 0 ? $this->recaps->reportLecturerCalibration($periodId) : [];

        if ($request->query('export') === 'xlsx') {
            $this->authorize('report', 'export');
            $headers = ['Dosen', 'Kode MK', 'Mata Kuliah', 'Butir Dinilai', 'Rata-rata T', 'Rata-rata Usulan', 'Deviasi ≥ 2'];
            $tableRows = array_map(static fn (array $r): array => [
                (string) $r['dosen_name'],
                (string) $r['course_code'],
                (string) $r['course_name'],
                (int) $r['scored_items'],
                (float) $r['avg_t'],
                (float) $r['avg_suggested_t'],
                (int) $r['deviation_count'],
            ], $rows);
            $bytes = $this->exporter->exportXlsx('calibration', 'Kalibrasi Dosen', $headers, $tableRows, $request->ip(), $request->userAgent());

            return new Response($bytes, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="kalibrasi-dosen.xlsx"',
            ]);
        }

        return $this->view('admin/reports/calibration', [
            'title' => 'Laporan Kalibrasi Dosen',
            'rows' => $rows,
            'periods' => $this->periods->all(),
            'selectedPeriodId' => $periodId,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function extractFilters(Request $request): array
    {
        $filters = [];
        foreach (['period_id', 'cohort_year', 'track'] as $k) {
            $v = $request->query($k);
            if (is_scalar($v) && trim((string) $v) !== '') {
                $filters[$k] = trim((string) $v);
            }
        }

        return $filters;
    }
}
