import { Select } from '@mantine/core';
import { useState } from 'react';

import { t } from '@/lib/i18n';
import { periods } from '@/lib/periods';

import { DateField } from './DateField';

type Props = {
    from: string;
    to: string;
    onChange: (dates: { from: string; to: string }) => void;
};

/** A period by its name, or with two dates of one's own. Empty dates are all of the time. */
export function PeriodChoice({ from, to, onChange }: Props) {
    const [choosing, setChoosing] = useState(false);
    const usual = periods();
    const index = usual.findIndex((period) => period.from === from && period.to === to);
    const isOther = choosing || (index < 0 && (from !== '' || to !== ''));

    return (
        <>
            <Select
                aria-label={t('Period')}
                allowDeselect={false}
                w={{ base: '100%', xs: 180 }}
                value={isOther ? 'other' : String(index)}
                onChange={(value) => {
                    const period = usual[Number(value)];
                    setChoosing(value === 'other');

                    if (value !== 'other') {
                        onChange({ from: period?.from ?? '', to: period?.to ?? '' });
                    }
                }}
                data={[
                    { value: '-1', label: t('Any time') },
                    ...usual.map(({ label }, at) => ({ value: String(at), label })),
                    { value: 'other', label: t('Other dates') },
                ]}
            />
            {isOther && (
                <>
                    <DateField
                        label={t('From')}
                        clearable
                        w={{ base: '100%', xs: 160 }}
                        value={from || null}
                        onChange={(value) => onChange({ from: value ?? '', to })}
                    />
                    <DateField
                        label={t('To')}
                        clearable
                        w={{ base: '100%', xs: 160 }}
                        value={to || null}
                        onChange={(value) => onChange({ from, to: value ?? '' })}
                    />
                </>
            )}
        </>
    );
}
