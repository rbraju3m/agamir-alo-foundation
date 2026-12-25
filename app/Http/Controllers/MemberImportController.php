<?php

namespace App\Http\Controllers;

use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Enums\MemberStatus;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\MemberType;
use App\Models\User;
use App\Services\Import\MemberFields;
use App\Services\Import\MemberImport;
use App\Support\Digits;
use App\Support\Spreadsheet;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberImportController extends Controller
{
    public function __construct(private readonly MemberImport $import) {}

    public function index(): Response
    {
        return Inertia::render('Imports/Index', [
            'batches' => ImportBatch::query()->where('kind', MemberImport::KIND)->with('creator')->latest('id')->paginate(20)
                ->through(fn (ImportBatch $batch): array => [...$this->details($batch), 'by' => $batch->creator?->name, 'at' => $batch->created_at?->toIso8601String()]),
        ]);
    }

    /** An empty file whose column titles are recognised. */
    public function template(): StreamedResponse
    {
        return Spreadsheet::download('member-import', 'xlsx', MemberFields::names(), []);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'extensions:xlsx,csv', 'mimes:xlsx,csv,txt', 'max:10240']]);

        return to_route('imports.members.show', $this->import->upload($request->file('file')));
    }

    public function show(Request $request, ImportBatch $batch): Response
    {
        $status = ImportRowStatus::tryFrom($request->string('status')->toString());

        return Inertia::render('Imports/Show', [
            'batch' => [...$this->details($batch), 'headers' => $batch->headers, 'mapping' => $batch->mapping ?? [], 'defaults' => $batch->defaults ?? []],
            'sample' => $batch->status === ImportStatus::Discarded ? [] : $batch->rows()->orderBy('row_no')->limit(3)->get()->map(fn (ImportRow $row): array => $row->raw),
            'fields' => MemberFields::names(),
            'types' => MemberType::query()->where('is_active', true)->orderBy('sort_order')->pluck('name_bn'),
            'counts' => $batch->rows()->toBase()->whereNotNull('status')->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'rows' => $batch->rows()->whereNotNull('status')->when($status, fn ($rows) => $rows->where('status', $status))->orderBy('row_no')->paginate(25)->withQueryString()
                ->through(fn (ImportRow $row): array => [
                    'id' => $row->id, 'row_no' => $row->row_no, 'cleaned' => $row->cleaned ?? [], 'status' => $row->status?->value,
                    'errors' => $row->errors ?? [], 'skip_reason' => $row->skip_reason, 'member_id' => $row->record_id,
                ]),
            'filter' => $status->value ?? '',
        ]);
    }

    public function map(Request $request, ImportBatch $batch): RedirectResponse
    {
        $input = $request->validate([
            'mapping' => ['required', 'array:'.implode(',', MemberFields::names())],
            'mapping.*' => ['nullable', 'integer', 'min:0', 'max:'.(count($batch->headers) - 1)],
            'defaults' => ['present', 'array:member_type,status,joined_on'],
            'defaults.member_type' => ['nullable', 'string', 'exists:member_types,name_bn'],
            'defaults.status' => ['nullable', Rule::enum(MemberStatus::class)],
            'defaults.joined_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);
        $mapping = array_map(intval(...), array_filter($input['mapping'], fn (mixed $column): bool => $column !== null));
        $this->import->map($batch, $mapping, $input['defaults']);

        return to_route('imports.members.show', $batch)->with('success', __('The rows have been checked.'));
    }

    public function correct(Request $request, ImportBatch $batch, ImportRow $row): RedirectResponse
    {
        $input = $request->validate([
            'values' => ['present', 'array:'.implode(',', MemberFields::names())],
            'values.*' => ['nullable', 'string', 'max:2000'],
            'confirmed' => ['required', 'boolean'],
        ]);
        $this->import->correct($row, $input['values'], $request->boolean('confirmed'));

        return back()->with('success', __('The row has been checked again.'));
    }

    public function skip(Request $request, ImportBatch $batch, ImportRow $row): RedirectResponse
    {
        $this->import->skip($row, $request->validate(['reason' => ['required', 'string', 'max:250']])['reason']);

        return back()->with('success', __('The row will be skipped.'));
    }

    public function accept(ImportBatch $batch, #[CurrentUser] User $by): RedirectResponse
    {
        $count = $this->import->accept($batch, $by);

        return back()->with('success', __(':count members have been imported.', ['count' => Digits::show($count)]));
    }

    public function undo(ImportBatch $batch): RedirectResponse
    {
        $count = $this->import->undo($batch);

        return back()->with('success', __(':count imported members have been removed again.', ['count' => Digits::show($count)]));
    }

    public function discard(ImportBatch $batch): RedirectResponse
    {
        $this->import->discard($batch);

        return to_route('imports.members.index')->with('success', __('The file has been discarded. Nothing was imported.'));
    }

    /** @return array<string, mixed> */
    private function details(ImportBatch $batch): array
    {
        return ['id' => $batch->id, 'name' => $batch->original_name, 'status' => $batch->status->value, 'rows' => $batch->row_count];
    }
}
