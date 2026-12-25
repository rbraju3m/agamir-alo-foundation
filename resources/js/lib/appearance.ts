import type { MantineColorsTuple } from '@mantine/core';

/** The main colours and backgrounds to choose from. The same lists are in App\Support\Appearance. */
export const COLORS = ['green', 'teal', 'blue', 'violet', 'orange', 'pink'] as const;

export const MODES = ['light', 'warm', 'dark', 'dim', 'auto'] as const;

export type Appearance = { color: (typeof COLORS)[number]; mode: (typeof MODES)[number] };

export const isDark = (mode: Appearance['mode'], computer: 'light' | 'dark') =>
    mode === 'auto' ? computer === 'dark' : mode === 'dark' || mode === 'dim';

/** Blue-grey in place of black, for people who find black too strong. */
export const DIM: MantineColorsTuple = [
    '#d8dde6',
    '#bcc4d1',
    '#939eb0',
    '#6f7b8f',
    '#4f5a6d',
    '#434d5f',
    '#384254',
    '#2c3444',
    '#232a38',
    '#1a202c',
];
