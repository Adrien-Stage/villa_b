<?php

namespace App\Http\Controllers\Reprise;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\RecoveryItem;
use App\Models\RecoveryMapping;
use App\Models\Room;
use App\Models\ShopProduct;
use App\Models\StockItem;
use App\Models\Supplier;
use App\Services\Reprise\RepriseCaseService;
use App\Services\Reprise\RepriseImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;

class RecoveryMappingController extends Controller
{
    public function __construct(
        private readonly RepriseCaseService $cases,
        private readonly RepriseImportService $imports,
    ) {}

    public function index(Request $request): View
    {
        $query = RecoveryMapping::query()->with('createdBy')->latest('id');
        if ($type = $request->string('mapping_type')->toString()) {
            $query->where('mapping_type', $type);
        }

        $mappings = $query->paginate(30)->withQueryString();

        return view('reprise.mappings.index', [
            'mappings' => $mappings,
            'types' => RecoveryMapping::TYPES,
            'templates' => RepriseImportService::TEMPLATES,
            'docTypes' => RecoveryItem::DOCUMENT_TYPES,
            'rooms' => Room::orderBy('number')->get(['id', 'number']),
            'suppliers' => Supplier::orderBy('name')->get(['id', 'code', 'name']),
            'stockItems' => StockItem::orderBy('name')->get(['id', 'reference', 'name']),
            'shopProducts' => ShopProduct::orderBy('name')->get(['id', 'sku', 'name']),
            'accounts' => Account::orderBy('code')->get(['id', 'code', 'label']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'source_origin' => ['required', 'string', 'max:80'],
            'mapping_type' => ['required', 'string', 'max:40'],
            'external_key' => ['required', 'string', 'max:120'],
            'internal_id' => ['required', 'string', 'max:120'],
            'internal_label' => ['nullable', 'string', 'max:160'],
        ]);

        try {
            $this->cases->upsertMapping($validated, Auth::user());

            return back()->with('success', 'Correspondance enregistrée.');
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy(RecoveryMapping $mapping): RedirectResponse
    {
        $label = "{$mapping->mapping_type} : {$mapping->external_key}";
        $mapping->delete();

        AuditLog::record(
            Auth::id(),
            'reprise_mapping_deleted',
            "Suppression de correspondance ({$label})",
            'reprise',
            ['label' => $label]
        );

        return back()->with('success', 'Correspondance supprimée.');
    }

    public function downloadTemplate(Request $request, string $type): Response
    {
        $format = $request->string('format')->toString() === 'xlsx' ? 'xlsx' : 'csv';
        try {
            $file = $this->imports->buildTemplateFile($type, $format);
        } catch (InvalidArgumentException $e) {
            abort(404, $e->getMessage());
        }

        return response($file['content'], 200, [
            'Content-Type' => $file['mime'],
            'Content-Disposition' => 'attachment; filename="'.$file['filename'].'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
