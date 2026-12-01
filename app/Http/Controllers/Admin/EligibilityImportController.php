<?php

namespace App\Http\Controllers\Admin;

use App\Actions\ImportEligibility;
use App\Exceptions\ImportRejected;
use App\Http\Controllers\Controller;
use App\Http\Requests\EligibilityImportRequest;
use App\Support\EligibilityTemplate;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EligibilityImportController extends Controller
{
    public function template(): StreamedResponse
    {
        return EligibilityTemplate::download();
    }

    public function store(EligibilityImportRequest $request, ImportEligibility $import): RedirectResponse
    {
        try {
            $result = $import->handle($request->file('file')->getRealPath());
        } catch (ImportRejected $e) {
            return redirect()->route('admin.eligibility.index')->with('import', ['ok' => false, 'errors' => $e->errors]);
        }

        return redirect()->route('admin.eligibility.index')->with('import', ['ok' => true, ...$result]);
    }
}
