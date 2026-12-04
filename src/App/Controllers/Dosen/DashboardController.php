<?php

declare(strict_types=1);

namespace App\Controllers\Dosen;

use App\Repositories\AcademicPeriodRepository;
use App\Repositories\AssignmentRepository;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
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
        private readonly AcademicPeriodRepository $periods,
        private readonly AssignmentRepository $assignments,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function index(Request $request): Response
    {
        $period = $this->periods->findActive();
        $dosenId = (int) $this->auth->id();
        $items = $period !== null ? $this->assignments->findActiveForDosen($dosenId, (int) $period['id']) : [];

        $pembCount = 0;
        $penCount = 0;
        $pendingSubmit = [];
        foreach ($items as $item) {
            if ($item['role'] === 'pembimbing') {
                $pembCount++;
            } else {
                $penCount++;
            }
            if (($item['submission_status'] ?? 'draft') !== 'submitted') {
                $pendingSubmit[] = $item;
            }
        }

        return $this->view('dosen/dashboard', [
            'title' => 'Dashboard Dosen',
            'period' => $period,
            'pembimbingCount' => $pembCount,
            'penilaiCount' => $penCount,
            'pendingSubmit' => $pendingSubmit,
            'totalAssigned' => count($items),
        ]);
    }
}
