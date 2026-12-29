<?php

namespace App\Support;

use Illuminate\Http\Request;

/** The order that someone chose for a list: the name of a column, with a minus for the largest or newest first. */
final readonly class Sort
{
    /** @var 'asc'|'desc' */
    public string $direction;

    public string $column;

    /** As it stands in the address. */
    public string $value;

    private function __construct(string $asked)
    {
        $this->direction = str_starts_with($asked, '-') ? 'desc' : 'asc';
        $this->column = ltrim($asked, '-');
        $this->value = ($this->direction === 'desc' ? '-' : '').$this->column;
    }

    /**
     * An order that the list does not know is ignored, because the address can be old or typed by hand.
     *
     * @param  list<string>  $columns
     */
    public static function asked(Request $request, array $columns, string $usual): self
    {
        $sort = new self($request->string('sort')->toString());

        return in_array($sort->column, $columns, true) ? $sort : new self($usual);
    }
}
