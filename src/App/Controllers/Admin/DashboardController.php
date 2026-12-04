<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Repositories\AcademicPeriodRepository;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Database\Connection;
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
        private readonly Connection $db,
        private readonly AcademicPeriodRepository $periods,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function index(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $period = $this->periods->findActive();

        $stats = [
            'students' => (int) $this->db->fetchColumn('SELECT COUNT(*) FROM students s INNER JOIN users u ON u.id = s.user_id WHERE s.deleted_at IS NULL AND u.status = "active"'),
            'candidates' => (int) $this->db->fetchColumn('SELECT COUNT(*) FROM users WHERE status = "pending" AND deleted_at IS NULL'),
            'fair_submitted' => (int) $this->db->fetchColumn('SELECT COUNT(*) FROM students WHERE fair_status = "submitted" AND deleted_at IS NULL'),
            'confirmed_grades' => $period !== null
                ? (int) $this->db->fetchColumn('SELECT COUNT(DISTINCT student_id) FROM final_grades WHERE academic_period_id = ?', [(int) $period['id']])
                : 0,
        ];

        return $this->view('admin/dashboard', [
            'title' => 'Dashboard Admin',
            'period' => $period,
            'stats' => $stats,
        ]);
    }
}
