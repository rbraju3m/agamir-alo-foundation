<?php

namespace App\Services\Reports;

/**
 * One finished report. The page and the downloaded file show the same table.
 *
 * @phpstan-type Row array{cells: list<string|int|null>, style?: 'heading'|'total', href?: string|null}
 */
class Report
{
    /** @var array<string, string> */
    public readonly array $columns;

    /** @var iterable<int, Row> */
    public readonly iterable $rows;

    /** @var list<string|int|null>|null */
    public readonly ?array $total;

    /**
     * @param  array<string, string>  $columns  The kind of each column by its title: text, code, number, money, date, month, fee or serial.
     *                                          A fee is what was paid for a month, or below zero what is still unpaid.
     * @param  iterable<int, Row>  $rows
     * @param  list<string|int|null>|null  $total  The last line
     * @param  list<array{label: string, value: string|int, kind: string}>  $figures  What matters most, shown large above the table
     * @param  bool  $isNumbered  Puts 1, 2, 3 before each row, in a column of its own. The rows can then be read only once.
     */
    public function __construct(
        array $columns,
        iterable $rows,
        ?array $total = null,
        public readonly ?string $note = null,
        public readonly array $figures = [],
        bool $isNumbered = false,
    ) {
        $this->columns = $isNumbered ? [__('SL') => 'serial', ...$columns] : $columns;
        $this->rows = $isNumbered ? $this->numbered($rows) : $rows;
        $this->total = $isNumbered && $total !== null ? [null, ...$total] : $total;
    }

    /**
     * Each heading starts from 1 again.
     *
     * @param  iterable<int, Row>  $rows
     * @return iterable<int, Row>
     */
    private function numbered(iterable $rows): iterable
    {
        $serial = 0;

        foreach ($rows as $row) {
            $isPlain = ! isset($row['style']);
            $serial = $isPlain ? $serial + 1 : 0;

            yield [...$row, 'cells' => [$isPlain ? $serial : null, ...$row['cells']]];
        }
    }
}
