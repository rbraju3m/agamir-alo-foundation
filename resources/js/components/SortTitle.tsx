import { Table, UnstyledButton } from '@mantine/core';
import { IconArrowDown, IconArrowsSort, IconArrowUp } from '@tabler/icons-react';

import { columnOf, isDescending, nextSort, type Sorting } from '@/lib/sort';

import classes from './SortTitle.module.css';

type Props = Sorting & {
    label: string;
    /** The order of the first click, such as "-amount" for the largest first. */
    first: string;
    right?: boolean;
};

/** The title of a column that puts the list in its order. PhoneTable shows its text in cards, so it holds no other. */
export function SortTitle({ label, first, right, sort, onSort }: Props) {
    const chosen = columnOf(sort) === columnOf(first);
    const Picture = !chosen ? IconArrowsSort : isDescending(sort) ? IconArrowDown : IconArrowUp;

    return (
        <Table.Th
            ta={right ? 'right' : undefined}
            aria-sort={!chosen ? 'none' : isDescending(sort) ? 'descending' : 'ascending'}
        >
            <UnstyledButton
                className={classes.button}
                data-chosen={chosen || undefined}
                onClick={() => onSort(nextSort(sort, first))}
            >
                {label}
                <Picture size={16} aria-hidden />
            </UnstyledButton>
        </Table.Th>
    );
}
