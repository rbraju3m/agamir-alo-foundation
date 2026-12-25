<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Options as CsvReaderOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

/** Reads and writes Excel (.xlsx) and CSV files. */
class Spreadsheet
{
    /** Bytes. A list of 2,000 members needs less than a tenth of this. */
    private const MOST_INSIDE = 30 * 1024 * 1024;

    /**
     * Every row that is not empty, as text, with its row number in the file. Only the first sheet is read.
     *
     * @return array<int, list<string>>
     */
    public static function read(UploadedFile $file, int $limit): array
    {
        $isCsv = strtolower($file->getClientOriginalExtension()) !== 'xlsx';

        if ($isCsv) {
            $start = (string) file_get_contents($file->getPathname(), length: 200_000);
            Refuse::when(! mb_check_encoding(mb_strcut($start, 0, 199_990, 'UTF-8'), 'UTF-8'), 'file', __('Save the file as Excel (.xlsx) or as CSV UTF-8, or the Bangla text is lost.'));
            $line = strtok($start, "\n") ?: '';
            $counts = [',' => substr_count($line, ','), ';' => substr_count($line, ';'), "\t" => substr_count($line, "\t")];
            arsort($counts);
            $options = new CsvReaderOptions;
            $options->FIELD_DELIMITER = (string) array_key_first($counts);
            $reader = new CsvReader($options);
        } else {
            Refuse::when(! self::isSafe($file->getPathname()), 'file', self::unreadable());
            $reader = new XlsxReader;
        }

        $rows = [];

        try {
            $reader->open($file->getPathname());

            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $number => $row) {
                    $values = array_map(self::text(...), $row->toArray());

                    if (implode('', $values) !== '') {
                        $rows[(int) $number] = $values;
                    }

                    if (count($rows) > $limit + 1) {
                        break;
                    }
                }

                break;
            }

            $reader->close();
        } catch (Throwable $problem) {
            report($problem);
            Refuse::when(true, 'file', self::unreadable());
        }

        Refuse::when(count($rows) > $limit + 1, 'file', __('The file has more than :count rows. Divide it into smaller files.', ['count' => Digits::show($limit)]));

        return $rows;
    }

    /**
     * An Excel file is a compressed archive, and a small one can be made to fill the memory when it is opened. The reader
     * for PHP 8.2 does not guard against that, so the size of what is inside is checked first.
     */
    private static function isSafe(string $path): bool
    {
        $archive = new ZipArchive;

        if ($archive->open($path, ZipArchive::RDONLY) !== true) {
            return false;
        }

        $size = 0;

        for ($index = 0; $index < $archive->numFiles; $index++) {
            $size += $archive->statIndex($index)['size'] ?? 0;
        }

        $archive->close();

        return $size <= self::MOST_INSIDE;
    }

    private static function unreadable(): string
    {
        return __('This file cannot be read. Save it again as Excel (.xlsx) or CSV.');
    }

    /**
     * @param  list<string>  $headers
     * @param  iterable<list<string|int|null>>  $rows
     * @param  array<int, string>  $numbers  The columns that a spreadsheet must be able to add up, each "money" or "number"
     */
    public static function download(string $name, string $format, array $headers, iterable $rows, array $numbers = []): StreamedResponse
    {
        $isCsv = $format === 'csv';

        return response()->streamDownload(function () use ($isCsv, $headers, $rows, $numbers): void {
            $writer = $isCsv ? new CsvWriter : new XlsxWriter;
            $path = (string) tempnam(sys_get_temp_dir(), 'export');

            try {
                $writer->openToFile($path);
                $writer->addRow(self::row($headers, $isCsv));

                foreach ($rows as $row) {
                    $writer->addRow(self::row($row, $isCsv, $numbers));
                }

                $writer->close();
                readfile($path);
            } finally {
                @unlink($path);
            }
        }, "{$name}.{$format}", ['Content-Type' => $isCsv ? 'text/csv; charset=UTF-8' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Text, except for numbers, so what someone typed as a name can never run as a formula.
     *
     * @param  list<string|int|null>  $values
     * @param  array<int, string>  $numbers
     */
    private static function row(array $values, bool $isCsv, array $numbers = []): Row
    {
        return new Row(array_map(function (string|int|null $value, int $column) use ($isCsv, $numbers): Cell {
            $text = (string) $value;

            if ($text !== '' && isset($numbers[$column])) {
                return $isCsv ? new StringCell($text, null) : new NumericCell($numbers[$column] === 'number' ? (int) $text : (float) $text, null);
            }

            return new StringCell($isCsv && preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'{$text}" : $text, null);
        }, $values, array_keys($values)));
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d'),
            is_bool($value) => $value ? '1' : '0',
            is_float($value) && floor($value) === $value => number_format($value, 0, '', ''),
            is_scalar($value) => trim((string) $value),
            default => '',
        };
    }
}
