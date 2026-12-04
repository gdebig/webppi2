<?php

declare(strict_types=1);

namespace App\Controllers\Mahasiswa;

use App\Repositories\RecapRepository;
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

final class GradeController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly StudentRepository $students,
        private readonly RecapRepository $recaps,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function index(Request $request): Response
    {
        $student = $this->students->findByUserId((int) $this->auth->id());
        if ($student === null) {
            throw new HttpException(404, 'Data mahasiswa tidak ditemukan.');
        }
        $this->authorize('student', 'view', $student);

        $grades = $this->recaps->finalGradesForStudent((int) $student['id']);

        return $this->view('mahasiswa/grades', [
            'title' => 'Nilai Saya',
            'student' => $student,
            'grades' => $grades,
        ]);
    }
}
