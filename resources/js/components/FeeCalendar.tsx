import { Stack, Text, Title, UnstyledButton } from '@mantine/core';
import {
    IconCircleCheckFilled,
    IconCircleHalf2,
    IconCircleMinus,
    IconCircleXFilled,
    type Icon,
} from '@tabler/icons-react';

import { formatDigits, formatMoney, formatMonth, formatMonthOnly } from '@/lib/i18n';
import { dueLabels, labelOf } from '@/lib/labels';

import classes from './FeeCalendar.module.css';

type State = 'paid' | 'partial' | 'unpaid' | 'waived';
export type FeeState = { id: number; month: string; unpaid: string; state: State };

const pictures: Record<State, Icon> = {
    paid: IconCircleCheckFilled,
    partial: IconCircleHalf2,
    unpaid: IconCircleXFilled,
    waived: IconCircleMinus,
};

/** The fees of one member as a calendar: which months are paid is seen before it is read. */
export function FeeCalendar<M extends FeeState>({ months, onOpen }: { months: M[]; onOpen: (month: M) => void }) {
    const years = [...new Set(months.map(({ month }) => month.slice(0, 4)))].sort().reverse();

    return (
        <Stack className="no-print">
            {years.map((year) => (
                <section key={year}>
                    <Title order={3} size="h5" mb="xs">
                        {formatDigits(year)}
                    </Title>
                    <div className={classes.months}>
                        {months
                            .filter(({ month }) => month.startsWith(year))
                            .sort((a, b) => a.month.localeCompare(b.month))
                            .map((month) => {
                                const Picture = pictures[month.state];
                                const label = labelOf(dueLabels, month.state);

                                return (
                                    <UnstyledButton
                                        key={month.id}
                                        className={classes.month}
                                        data-state={month.state}
                                        aria-label={`${formatMonth(month.month)}: ${label}`}
                                        onClick={() => onOpen(month)}
                                    >
                                        <Picture size={26} aria-hidden />
                                        <Text span size="sm" fw={650} lh="inherit">
                                            {formatMonthOnly(month.month)}
                                        </Text>
                                        <Text span size="sm" lh="inherit">
                                            {label}
                                        </Text>
                                        {month.state === 'partial' && (
                                            <Text span size="sm" fw={600} lh="inherit">
                                                {formatMoney(month.unpaid)}
                                            </Text>
                                        )}
                                    </UnstyledButton>
                                );
                            })}
                    </div>
                </section>
            ))}
        </Stack>
    );
}
