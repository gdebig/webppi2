<?php

declare(strict_types=1);

namespace App\Controllers\Mahasiswa;

use App\Repositories\AcademicPeriodRepository;
use App\Repositories\AssignmentRepository;
use App\Repositories\FairEntryRepository;
use App\Repositories\StudentRepository;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Validation\Validator;
use Core\View\View;

final class DashboardController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly StudentRepository $students,
        private readonly FairEntryRepository $entries,
        private readonly AssignmentRepository $assignments,
        private readonly AcademicPeriodRepository $periods,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function index(Request $request): Response
    {
        $student = $this->students->findByUserId((int) $this->auth->id());
        if ($student === null) {
            throw new HttpException(404, 'Profil mahasiswa tidak ditemukan.');
        }
        $this->authorize('student', 'view', $student);

        $period = $this->periods->findActive();
        $periodId = $period !== null ? (int) $period['id'] : (int) ($student['admitted_period_id'] ?? 0);
        $assigned = $periodId > 0 ? $this->assignments->findActiveForStudent((int) $student['id'], $periodId) : [];

        return $this->view('mahasiswa/dashboard', [
            'title' => 'Dashboard Mahasiswa',
            'student' => $student,
            'completeness' => $this->entries->completenessSummary((int) $student['id']),
            'assignments' => $assigned,
            'revisionNotes' => $this->entries->revisionNotesForStudent((int) $student['id']),
            'period' => $period,
        ]);
    }
}
