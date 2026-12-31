<?php

namespace App\Http\Controllers;

use App\Enums\Ability;
use App\Services\Audit;
use App\Services\Reports\ActivityReports;
use App\Services\Reports\Asked;
use App\Services\Reports\FeeReports;
use App\Services\Reports\FinanceReports;
use App\Services\Reports\Group;
use App\Services\Reports\MemberReports;
use App\Services\Reports\Report;
use App\Services\Reports\ReportPdf;
use App\Support\Spreadsheet;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Answer;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Each group of reports has its own permission, and a page to choose one. The same address with ?format=xlsx, csv or pdf downloads what the page shows. */
class ReportController extends Controller
{
    /** More would make the page and the PDF slow. Excel and CSV have all rows. */
    private const ROWS = 2000;

    public function __construct(private readonly ReportPdf $pdf) {}

    public function members(Request $request, MemberReports $reports, ?string $report = null): Response|StreamedResponse|Answer
    {
        return $this->answer($request, 'members', $reports, $report, Ability::MembersExport);
    }

    public function activities(Request $request, ActivityReports $reports, ?string $report = null): Response|StreamedResponse|Answer
    {
        return $this->answer($request, 'activities', $reports, $report, Ability::MembersExport);
    }

    public function fees(Request $request, FeeReports $reports, ?string $report = null): Response|StreamedResponse|Answer
    {
        return $this->answer($request, 'fees', $reports, $report, Ability::TransactionsExport);
    }

    public function finance(Request $request, FinanceReports $reports, ?string $report = null): Response|StreamedResponse|Answer
    {
        return $this->answer($request, 'finance', $reports, $report, Ability::TransactionsExport, $report !== 'monthly' ? [] : [
            'shared_month' => Inertia::optional(fn (): ?array => $reports->ofMonth($request->string('share')->toString())),
        ]);
    }

    /** @param  array<string, mixed>  $more  What only the page of this report gets */
    private function answer(Request $request, string $group, Group $reports, ?string $name, Ability $export, array $more = []): Response|StreamedResponse|Answer
    {
        $user = $request->user() ?? abort(403);
        $titles = $reports->titles();
        $choices = array_map(fn (string $key, string $title): array => ['name' => $key, 'title' => $title], array_keys($titles), $titles);

        if ($name === null) {
            return Inertia::render('Reports/Index', ['group' => $group, 'reports' => $choices]);
        }

        abort_unless(isset($titles[$name]), 404);
        $asked = new Asked($request, $user);
        $report = $reports->make($name, $asked);
        $format = $request->string('format')->toString();
        $file = "{$group}-{$name}".($asked->wantsDetails() ? '-details' : '');

        if (in_array($format, ['xlsx', 'csv', 'pdf'], true)) {
            abort_unless($user->can($export->value), 403);
            Audit::write('exported', 'reports', label: $titles[$name], new: ['report' => "{$group}/{$name}", 'format' => $format, ...($asked->wantsDetails() ? ['details' => true] : []), ...$asked->values()]);

            if ($format !== 'pdf') {
                return $this->download($report, $file, $format);
            }
        }

        $rows = [];
        $hasMore = false;

        foreach ($report->rows as $row) {
            if (count($rows) === self::ROWS) {
                $hasMore = true;
                break;
            }

            $rows[] = $row;
        }

        if ($format === 'pdf') {
            $pdf = $this->pdf->make($titles[$name], $report, $rows, $asked->filters(), $hasMore);

            return response($pdf, headers: [
                'Content-Type' => 'application/pdf', 'Cache-Control' => 'no-store, private',
                'Content-Disposition' => 'attachment; filename="'."{$file}-".today()->toDateString().'.pdf"',
            ]);
        }

        return Inertia::render('Reports/Show', [
            'group' => $group,
            'name' => $name,
            'reports' => $choices,
            'filters' => $asked->filters(),
            'columns' => array_map(fn (string $title, string $kind): array => ['title' => $title, 'kind' => $kind], array_keys($report->columns), $report->columns),
            'rows' => $rows,
            'total' => $report->total,
            'note' => $report->note,
            'figures' => $report->figures,
            'has_more' => $hasMore,
            'may_export' => $user->can($export->value),
            ...$more,
        ]);
    }

    private function download(Report $report, string $name, string $format): StreamedResponse
    {
        $kinds = array_values($report->columns);
        $rows = function () use ($report, $kinds): iterable {
            foreach ($report->rows as $row) {
                yield $this->cells($row['cells'], $kinds);
            }

            if ($report->total !== null) {
                yield $this->cells($report->total, $kinds);
            }
        };

        return Spreadsheet::download("{$name}-".today()->toDateString(), $format, array_keys($report->columns), $rows(), array_filter($kinds, fn (string $kind): bool => in_array($kind, ['money', 'number', 'fee'], true)));
    }

    /**
     * The word "Total" can stand in a column of months, and stays whole.
     *
     * @param  list<string|int|null>  $cells
     * @param  list<string>  $kinds
     * @return list<string|int|null>
     */
    private function cells(array $cells, array $kinds): array
    {
        return array_map(fn (string|int|null $cell, string $kind): string|int|null => $kind === 'month' && is_string($cell) && preg_match('/^\d{4}-/', $cell) === 1 ? substr($cell, 0, 7) : $cell, $cells, $kinds);
    }
}
