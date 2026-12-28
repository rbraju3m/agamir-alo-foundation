<?php

namespace App\Services\Reports;

use App\Services\Settings;
use App\Support\Show;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Draws a report on paper: the foundation at the top, the table with its titles on every page, and page numbers.
 *
 * mPDF joins Bangla letters itself, with the font in resources/fonts/pdf. That is Noto Serif Bengali without its
 * "mark filtering sets", which mPDF cannot read: another copy of the font stops with an error.
 *
 * @phpstan-import-type Row from Report
 */
class ReportPdf
{
    /** A table with more columns than this needs the paper on its side. */
    private const UPRIGHT = 8;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  list<Row>  $rows
     * @param  list<array<string, mixed>>  $filters
     */
    public function make(string $title, Report $report, array $rows, array $filters, bool $hasMore): string
    {
        $this->makeRoom();
        $isBangla = app()->getLocale() === 'bn';
        $isWide = count($report->columns) > self::UPRIGHT;
        $pdf = $this->paper($isWide, $isBangla);
        $organization = $this->settings->get(Settings::ORGANIZATION);
        $pick = fn (string $name): ?string => $isBangla ? $organization["{$name}_bn"] ?? $organization["{$name}_en"] : $organization["{$name}_en"] ?? $organization["{$name}_bn"];
        $kinds = array_values($report->columns);
        $draw = fn (array $cells): array => array_map(fn (string|int|null $cell, string $kind): array => $this->cell($cell, $kind), $cells, $kinds);

        $pdf->SetTitle($title);
        $pdf->SetAuthor((string) $pick('name'));
        $pdf->imageVars['logo'] = $this->logo($organization['logo_path']);
        $pdf->SetHTMLFooter(View::make('pdf.footer', ['name' => $pick('name'), 'printed' => __('Printed: :time', ['time' => Show::now()])])->render());
        $pdf->WriteHTML(View::make('pdf.report', [
            'name' => $pick('name'),
            'contact' => array_values(array_filter([$pick('address'), $organization['mobile'] === null ? null : Show::digits($organization['mobile']), $organization['email']])),
            'title' => $title,
            'choices' => $this->choices($filters),
            'figures' => array_map(fn (array $figure): array => ['label' => $figure['label'], 'value' => $this->cell($figure['value'], $figure['kind'])['text']], $report->figures),
            'columns' => array_map(fn (string $column, string $kind): array => ['title' => $column, 'side' => $this->side($kind), 'width' => match ($kind) {
                'serial' => $isWide ? 5 : 8, 'code' => $isWide ? 5 : 13, default => null
            }], array_keys($report->columns), $kinds),
            'pages' => $this->pages(array_map(fn (array $row): array => ['cells' => $draw($row['cells']), 'style' => $row['style'] ?? '', 'page' => $row['page'] ?? false], $rows)),
            'total' => $report->total === null || $rows === [] ? null : $draw($report->total),
            'note' => $report->note,
            'more' => $hasMore ? __('Only the first :count rows are in this PDF. The Excel file has all of them.', ['count' => Show::number(count($rows))]) : null,
            'isWide' => $isWide,
        ])->render());

        return (string) $pdf->Output('', Destination::STRING_RETURN);
    }

    /**
     * The rows of each page that a report begins by itself. Most have only one part.
     *
     * @param  list<array{cells: list<array<string, string>>, style: string, page: bool}>  $rows
     * @return list<list<array{cells: list<array<string, string>>, style: string, page: bool}>>
     */
    private function pages(array $rows): array
    {
        $pages = [];

        foreach ($rows as $row) {
            if ($pages === [] || $row['page']) {
                $pages[] = [];
            }

            $pages[count($pages) - 1][] = $row;
        }

        return $pages;
    }

    /** The largest report, of 2,000 rows, needs more than PHP gives to an ordinary page. It is never given less than it had. */
    private function makeRoom(): void
    {
        $memory = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($memory > 0 && $memory < 512 * 1024 ** 2) {
            ini_set('memory_limit', '512M');
        }

        ini_set('pcre.backtrack_limit', (string) max(10_000_000, (int) ini_get('pcre.backtrack_limit')));
        set_time_limit(120);
    }

    private function paper(bool $isWide, bool $isBangla): Mpdf
    {
        $config = (new ConfigVariables)->getDefaults();
        $fonts = (new FontVariables)->getDefaults();
        $folder = storage_path('framework/cache/pdf');
        is_dir($folder) || mkdir($folder, 0775, true);

        return new Mpdf([
            'format' => $isWide ? 'A4-L' : 'A4',
            'margin_left' => 12, 'margin_right' => 12, 'margin_top' => 12, 'margin_bottom' => 17, 'margin_footer' => 7,
            'tempDir' => $folder,
            'fontDir' => [...$config['fontDir'], resource_path('fonts/pdf')],
            'fontdata' => $fonts['fontdata'] + ['bangla' => ['R' => 'NotoSerifBengali-Pdf-Regular.ttf', 'B' => 'NotoSerifBengali-Pdf-Bold.ttf', 'useOTL' => 0xFF]],
            // Also for English: it has the taka sign and the digits. The letters that it lacks come from the other font.
            'default_font' => 'bangla',
            'useSubstitutions' => true,
            'backupSubsFont' => ['dejavuserifcondensed'],
            'packTableData' => true,
            'defaultPageNumStyle' => $isBangla ? 'bengali' : '1',
        ]);
    }

    /** @return array{text: string, side: string, tone: string} */
    private function cell(string|int|null $value, string $kind): array
    {
        $text = (string) $value;
        // The word "Total" stands in the first column, which can be one of months.
        $kind = in_array($kind, ['date', 'month'], true) && preg_match('/^\d{4}-/', $text) !== 1 ? 'text' : $kind;

        return [
            'text' => $text === '' ? '' : match ($kind) {
                'money' => Show::money($text),
                'number' => Show::number($text),
                'fee' => (float) $text === 0.0 ? '–' : Show::number($text),
                'date' => Show::date($text),
                'month' => Show::month($text),
                'code', 'serial' => Show::digits($text),
                default => $text,
            },
            'side' => $this->side($kind),
            'tone' => $kind === 'fee' && str_starts_with($text, '-') ? 'owed' : '',
        ];
    }

    private function side(string $kind): string
    {
        return in_array($kind, ['money', 'number', 'fee'], true) ? 'right' : 'left';
    }

    /**
     * What was chosen, in words. The two days of a period belong together.
     *
     * @param  list<array<string, mixed>>  $filters
     * @return list<string>
     */
    private function choices(array $filters): array
    {
        $days = array_column(array_filter($filters, fn (array $filter): bool => $filter['kind'] === 'date'), 'value', 'name');
        $words = isset($days['from'], $days['to']) ? [Show::date($days['from']).' – '.Show::date(max($days['from'], $days['to']))] : [];

        foreach ($filters as $filter) {
            if ($filter['value'] === '' || in_array($filter['name'], ['from', 'to'], true)) {
                continue;
            }

            $words[] = $filter['label'].': '.match ($filter['kind']) {
                'date' => Show::date($filter['value']),
                'member' => app()->getLocale() === 'bn' ? $filter['member']['name_bn'] : $filter['member']['name'],
                default => array_column($filter['options'], 'label', 'value')[$filter['value']],
            };
        }

        return $words;
    }

    /** As a small PNG, because an uploaded logo can be of any size and kind. */
    private function logo(?string $path): string
    {
        $built = (string) file_get_contents(public_path('icons/logo-192.png'));
        $picture = @imagecreatefromstring($path !== null && Storage::exists($path) ? (string) Storage::get($path) : $built);
        $picture = $picture === false ? imagecreatefromstring($built) : $picture;

        if ($picture === false) {
            return $built;
        }

        $scale = min(1, 300 / max(imagesx($picture), imagesy($picture)));
        [$width, $height] = [max(1, (int) round(imagesx($picture) * $scale)), max(1, (int) round(imagesy($picture) * $scale))];
        $small = imagecreatetruecolor($width, $height);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $picture, 0, 0, 0, 0, $width, $height, imagesx($picture), imagesy($picture));
        ob_start();
        imagepng($small);

        return (string) ob_get_clean();
    }
}
