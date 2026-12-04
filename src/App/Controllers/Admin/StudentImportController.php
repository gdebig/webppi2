<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Repositories\StudentImportRepository;
use App\Services\Import\StudentImportService;
use App\Services\Listing\ListQuery;
use Core\Auth\Auth;
use Core\Auth\Gate;
use Core\Controller;
use Core\Http\HttpException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Session\Flash;
use Core\Storage\PrivateStorage;
use Core\Validation\Validator;
use Core\View\View;

final class StudentImportController extends Controller
{
    public function __construct(
        View $view,
        Auth $auth,
        Gate $gate,
        Validator $validator,
        Flash $flash,
        private readonly StudentImportRepository $imports,
        private readonly StudentImportService $importService,
        private readonly PrivateStorage $storage,
    ) {
        parent::__construct($view, $auth, $gate, $validator, $flash);
    }

    public function index(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $query = ListQuery::fromRequest($request);
        $paginator = $this->imports->paginateImports($query);

        if ($request->expectsJson()) {
            return $this->json($paginator->toArray());
        }

        return $this->view('admin/imports/index', [
            'title' => 'Import Mahasiswa Diterima',
            'paginator' => $paginator,
            'query' => $query,
        ]);
    }

    public function template(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $bytes = $this->importService->generateTemplateXlsx();

        return new Response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="template-import-mahasiswa-fair2.xlsx"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function uploadPreview(Request $request): Response
    {
        $this->authorize('student', 'manage');
        $file = $request->file('import_file');
        if ($file === null || !$file->isValid()) {
            $this->flash->error('Silakan pilih berkas XLSX atau CSV yang valid.');

            return $this->redirect('/admin/imports');
        }

        $importId = $this->importService->preview($file, (int) $this->auth->actorId(), $request->ip(), $request->userAgent());

        return $this->redirect('/admin/imports/' . $importId);
    }

    public function show(Request $request, string $id): Response
    {
        $this->authorize('student', 'manage');
        $import = $this->imports->findImport((int) $id);
        if ($import === null) {
            throw new HttpException(404, 'Riwayat import tidak ditemukan.');
        }

        return $this->view('admin/imports/show', [
            'title' => 'Pratinjau & Status Import #' . $import['id'],
            'import' => $import,
            'newRows' => $this->imports->rowsByImport((int) $id, 'new'),
            'updateRows' => $this->imports->rowsByImport((int) $id, 'update'),
            'errorRows' => $this->imports->rowsByImport((int) $id, 'error'),
        ]);
    }

    public function commit(Request $request, string $id): Response
    {
        $this->authorize('student', 'manage');
        $this->importService->enqueueCommit((int) $id, $request->ip(), $request->userAgent());
        $this->flash->success('Import mahasiswa dimasukkan ke antrean pemrosesan.');

        return $this->redirect('/admin/imports/' . (int) $id);
    }

    public function downloadErrors(Request $request, string $id): Response
    {
        $this->authorize('student', 'manage');
        $import = $this->imports->findImport((int) $id);
        if ($import === null || !is_string($import['error_report_path'] ?? null)) {
            throw new HttpException(404, 'Laporan galat tidak tersedia.');
        }

        $safe = $this->storage->resolveSafePath($import['error_report_path']);
        if ($safe === null) {
            throw new HttpException(404, 'Berkas laporan galat tidak ditemukan.');
        }

        $bytes = file_get_contents($safe);

        return new Response(is_string($bytes) ? $bytes : '', 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="galat-import-' . (int) $id . '.csv"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
