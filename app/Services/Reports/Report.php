<?php

namespace App\Services\Reports;

/**
 * One finished report. The page and the downloaded file show the same table.
 *
 * @phpstan-type Row array{cells: list<string|int|null>, style?: 'heading'|'total', href?: string|null}
 */
class Report
{
    /**
     * @param  array<string, string>  $columns  The kind of each column by its title: text, code, number, money, date or month
     * @param  iterable<int, Row>  $rows
     * @param  list<string|int|null>|null  $total  The last line
     */
    public function __construct(
        public readonly array $columns,
        public readonly iterable $rows,
        public readonly ?array $total = null,
        public readonly ?string $note = null,
    ) {}
}
