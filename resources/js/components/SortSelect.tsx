import { Select } from '@mantine/core';
import { IconArrowsSort } from '@tabler/icons-react';

import { t } from '@/lib/i18n';
import type { Sorting } from '@/lib/sort';

type Props = Sorting & {
    data: { value: string; label: string }[];
    /** Only on a phone, where a table has no titles to click. */
    phoneOnly?: boolean;
    /** Takes a whole line on a phone, with a picture before the words. */
    wide?: boolean;
};

/** The order of a list in words, where there are no titles of columns. */
export function SortSelect({ data, phoneOnly, wide, sort, onSort }: Props) {
    return (
        <Select
            className={[phoneOnly && 'phone-only', wide && 'whole-line'].filter(Boolean).join(' ')}
            aria-label={t('Order of the list')}
            allowDeselect={false}
            w={{ base: '100%', xs: 230 }}
            leftSection={(wide || !phoneOnly) && <IconArrowsSort size={18} aria-hidden />}
            value={sort}
            onChange={(value) => value && onSort(value)}
            data={data}
        />
    );
}
