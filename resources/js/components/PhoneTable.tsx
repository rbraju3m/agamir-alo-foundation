import { Table } from '@mantine/core';
import { useEffect, useRef, type ReactNode } from 'react';

import { openRow } from '@/lib/openRow';

import classes from './PhoneTable.module.css';

/**
 * A table that scrolls sideways when it must, and becomes a list of cards on a phone. The first column names the row,
 * and its link opens from anywhere in the row.
 */
export function PhoneTable({ minWidth, children }: { minWidth: number; children: ReactNode }) {
    const root = useRef<HTMLDivElement>(null);

    // After every drawing, because rows come and go.
    useEffect(() => {
        const titles = Array.from(root.current?.querySelectorAll('thead th') ?? [], (title) => title.textContent);

        root.current?.querySelectorAll('tbody tr').forEach((row) =>
            row.querySelectorAll(':scope > td').forEach((cell, index) => {
                const title = titles[index];

                if (title) {
                    cell.setAttribute('data-label', title);
                }
            }),
        );
    });

    return (
        <Table.ScrollContainer minWidth={minWidth} className={classes.root} ref={root} onClick={openRow}>
            {children}
        </Table.ScrollContainer>
    );
}
