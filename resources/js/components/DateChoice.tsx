import { IconCalendar, IconCalendarCheck, IconCalendarMinus } from '@tabler/icons-react';
import { useState } from 'react';

import { formatDate, t, today, yesterday } from '@/lib/i18n';

import { ChoiceTiles } from './ChoiceTiles';
import { DateField } from './DateField';

type Props = { value: string | null; onChange: (value: string | null) => void; error?: string };

/** Today, yesterday or another day. Never one that is still to come. */
export function DateChoice({ value, onChange, error }: Props) {
    const near = [today(), yesterday()];
    const [other, setOther] = useState(value === null || !near.includes(value));

    return (
        <>
            <ChoiceTiles
                label={t('On which day?')}
                items={[
                    { value: today(), label: t('Today'), note: formatDate(today()), icon: IconCalendarCheck },
                    {
                        value: yesterday(),
                        label: t('Yesterday'),
                        note: formatDate(yesterday()),
                        icon: IconCalendarMinus,
                    },
                    { value: 'other', label: t('Another day'), icon: IconCalendar },
                ]}
                value={other ? 'other' : value}
                onChange={(day) => {
                    setOther(day === 'other');
                    onChange(day === 'other' ? null : day);
                }}
                error={other ? undefined : error}
            />
            {other && (
                <DateField
                    label={t('Date')}
                    size="lg"
                    maxDate={today()}
                    value={value}
                    onChange={onChange}
                    error={error}
                />
            )}
        </>
    );
}
