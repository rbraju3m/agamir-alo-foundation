import { DateInput, type DateInputProps } from '@mantine/dates';

/** Day first, as dates are written in Bangladesh. Values are like 2026-12-25. */
export function DateField(props: DateInputProps) {
    return <DateInput valueFormat="DD/MM/YYYY" placeholder="DD/MM/YYYY" {...props} />;
}
