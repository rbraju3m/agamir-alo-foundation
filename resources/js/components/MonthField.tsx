import { MonthPickerInput, type MonthPickerInputProps } from '@mantine/dates';

import { formatMonth, t } from '@/lib/i18n';

/** A whole month. Its value is the first day, like 2026-12-01. */
export function MonthField(props: Omit<MonthPickerInputProps, 'type'>) {
    return (
        <MonthPickerInput
            placeholder={t('Choose a month')}
            valueFormatter={({ date }) => (typeof date === 'string' ? formatMonth(date) : '')}
            {...props}
        />
    );
}
