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
use App\Support\Spreadsheet;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Each group of reports has its own permission. The same address with ?format=xlsx downloads what the page shows. */
class ReportController extends Controller
{
    /** More would make the page slow. The downloaded file has all rows. */
    private const ROWS = 2000;

    public function members(Request $request, MemberReports $reports, ?string $report = null): Response|StreamedResponse
    {
        return $this->answer($request, 'members', $reports, $report, Ability::MembersExport);
    }

    public function activities(Request $request, ActivityReports $reports, ?string $report = null): Response|StreamedResponse
    {
        return $this->answer($request, 'activities', $reports, $report, Ability::MembersExport);
    }

    public function fees(Request $request, FeeReports $reports, ?string $report = null): Response|StreamedResponse
    {
        return $this->answer($request, 'fees', $reports, $report, Ability::TransactionsExport);
    }

    public function finance(Request $request, FinanceReports $reports, ?string $report = null): Response|StreamedResponse
    {
        return $this->answer($request, 'finance', $reports, $report, Ability::TransactionsExport);
    }

    private function answer(Request $request, string $group, Group $reports, ?string $name, Ability $export): Response|StreamedResponse
    {
        $user = $request->user() ?? abort(403);
        $titles = $reports->titles();
        $name ??= array_key_first($titles);
        abort_unless(isset($titles[$name]), 404);
        $asked = new Asked($request, $user);
        $report = $reports->make((string) $name, $asked);
        $format = $request->string('format')->toString();

        if (in_array($format, ['xlsx', 'csv'], true)) {
            abort_unless($user->can($export->value), 403);
            Audit::write('exported', 'reports', label: $titles[$name], new: ['report' => "{$group}/{$name}", 'format' => $format, ...$asked->values()]);

            return $this->download($report, "{$group}-{$name}", $format);
        }

        $rows = [];
        $more = false;

        foreach ($report->rows as $row) {
            if (count($rows) === self::ROWS) {
                $more = true;
                break;
            }

            $rows[] = $row;
        }

        return Inertia::render('Reports/Show', [
            'group' => $group,
            'name' => $name,
            'reports' => array_map(fn (string $key, string $title): array => ['name' => $key, 'title' => $title], array_keys($titles), $titles),
            'filters' => $asked->filters(),
            'columns' => array_map(fn (string $title, string $kind): array => ['title' => $title, 'kind' => $kind], array_keys($report->columns), $report->columns),
            'rows' => $rows,
            'total' => $report->total,
            'note' => $report->note,
            'has_more' => $more,
            'may_export' => $user->can($export->value),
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

        return Spreadsheet::download("{$name}-".today()->toDateString(), $format, array_keys($report->columns), $rows(), array_filter($kinds, fn (string $kind): bool => in_array($kind, ['money', 'number'], true)));
    }

    /**
     * @param  list<string|int|null>  $cells
     * @param  list<string>  $kinds
     * @return list<string|int|null>
     */
    private function cells(array $cells, array $kinds): array
    {
        return array_map(fn (string|int|null $cell, string $kind): string|int|null => $kind === 'month' && is_string($cell) ? substr($cell, 0, 7) : $cell, $cells, $kinds);
    }
}
