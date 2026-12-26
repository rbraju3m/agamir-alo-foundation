import type { MouseEvent } from 'react';

/** For the box around a table: a click anywhere in a line opens what its first link opens. */
export function openRow(event: MouseEvent<HTMLElement>) {
    const target = event.target as HTMLElement;
    const row = target.closest('tbody tr');

    if (
        !row ||
        !event.currentTarget.contains(row) ||
        target.closest('a, button, input, label, select, textarea, [role="button"], [role="menuitem"]') ||
        // Someone who marks a number to copy it does not want to go away.
        window.getSelection()?.toString()
    ) {
        return;
    }

    row.querySelector<HTMLAnchorElement>(
        'a[href]:not([target], [download], [href^="tel:"], [href^="mailto:"])',
    )?.click();
}
