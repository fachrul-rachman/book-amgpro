<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\EligibleAgencyRequest;
use App\Models\AuditLog;
use App\Models\EligibleAgency;
use App\Support\AgencyCode;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The list of agencies that may register for free. */
class EligibleAgencyController extends Controller
{
    private const SORTS = ['agency_code', 'full_name', 'level', 'memorial_director_name', 'updated_at'];

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'level' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $sort = $filters['sort'] ?? 'agency_code';
        $direction = $filters['dir'] ?? 'asc';

        $agencies = EligibleAgency::query()
            ->when($filters['q'] ?? null, fn (Builder $query, string $term) => $query->where(fn (Builder $q) => $q
                ->where('agency_code', 'ilike', Search::like($term))->orWhere('full_name', 'ilike', Search::like($term))->orWhere('level', 'ilike', Search::like($term))))
            ->when($filters['level'] ?? null, fn (Builder $query, string $level) => $query->where('level', $level))
            ->orderBy($sort, $direction)->orderBy('agency_code')
            ->paginate(25)->withQueryString()
            ->through($this->agencyData(...));

        return Inertia::render('admin/eligibility/index', [
            'agencies' => $agencies,
            'filters' => ['q' => $filters['q'] ?? '', 'level' => $filters['level'] ?? '', 'sort' => $sort, 'dir' => $direction],
            'levels' => EligibleAgency::query()->distinct()->orderBy('level')->pluck('level'),
            'total' => EligibleAgency::query()->count(),
            'import' => session('import'),
            'limits' => ['max_rows' => config('eligibility.max_rows'), 'max_mb' => round(config('eligibility.max_upload_kb') / 1024)],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/eligibility/form', ['agency' => null]);
    }

    public function store(EligibleAgencyRequest $request): RedirectResponse
    {
        $agency = EligibleAgency::query()->create([
            'agency_code' => AgencyCode::fromSuffix(
                $request->string('agency_suffix')->toString(),
                $request->string('agency_prefix', AgencyCode::PREFIX)->toString(),
            ),
            ...$this->editableData($request),
        ]);

        AuditLog::record('eligibility.created', 'eligible_agency', $agency->agency_code);

        return redirect()->route('admin.eligibility.index')->with('status', "Peserta {$agency->agency_code} ditambahkan.");
    }

    public function edit(EligibleAgency $agency): Response
    {
        return Inertia::render('admin/eligibility/form', [
            'agency' => $this->agencyData($agency),
        ]);
    }

    public function update(EligibleAgencyRequest $request, EligibleAgency $agency): RedirectResponse
    {
        $agency->fill($this->editableData($request));
        $changed = array_keys($agency->getDirty());
        $agency->save();

        if ($changed !== []) {
            AuditLog::record('eligibility.updated', 'eligible_agency', $agency->agency_code, ['changed' => $changed]);
        }

        return redirect()->route('admin.eligibility.index')->with('status', "Peserta {$agency->agency_code} diperbarui.");
    }

    /** Removing a record only stops future free registrations; existing bookings keep their own snapshot. */
    public function destroy(EligibleAgency $agency): RedirectResponse
    {
        $agency->delete();
        AuditLog::record('eligibility.deleted', 'eligible_agency', $agency->agency_code);

        return redirect()->route('admin.eligibility.index')->with('status', "Peserta {$agency->agency_code} dihapus dari daftar.");
    }

    /** @return array{code: string, full_name: string, level: string, memorial_director_name: string} */
    private function agencyData(EligibleAgency $agency): array
    {
        return [
            'code' => $agency->agency_code,
            'full_name' => $agency->full_name,
            'level' => $agency->level,
            'memorial_director_name' => $agency->memorial_director_name,
        ];
    }

    /** @return array<string, string|null> */
    private function editableData(EligibleAgencyRequest $request): array
    {
        $data = [
            'full_name' => preg_replace('/\s+/u', ' ', $request->string('full_name')->toString()),
            'level' => $request->string('level')->toString(),
        ];

        if ($request->has('memorial_director_name')) {
            $director = trim(preg_replace('/\s+/u', ' ', $request->string('memorial_director_name')->toString()) ?? '');
            $data['memorial_director_name'] = $director === '' ? '-' : $director;
        }

        return $data;
    }
}
