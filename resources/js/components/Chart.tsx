import { Link } from '@inertiajs/react';
import { Button, Group, Table, Text, Tooltip, VisuallyHidden } from '@mantine/core';
import { useMediaQuery } from '@mantine/hooks';
import { useState, type MouseEvent } from 'react';

import { formatMoney, formatShort, t } from '@/lib/i18n';
import { toPaisa } from '@/lib/money';

import classes from './Chart.module.css';

export type Series = { name: string; color: string };
type Part = {
    key: string;
    /** In the tooltip, such as "January 2026". */
    title: string;
    /** Under the column, such as "Jan". */
    short: string;
    /** One amount for each series. */
    amounts: string[];
    /** The entries that this column is made of. */
    href?: string;
};

/** Money went back more than it came when an entry was reversed later. A column cannot show that, but its text does. */
const height = (amount: string) => Math.max(0, toPaisa(amount) ?? 0);

/** The top of the scale and its lines: the next round amount that divides into four. */
const scaleFor = (most: number) => {
    const rough = Math.max(most, 100_00) / 4;
    const power = 10 ** Math.floor(Math.log10(rough));
    const step = [1, 2, 2.5, 5, 10].map((times) => times * power).find((value) => value >= rough) ?? rough;

    return [0, 1, 2, 3, 4].map((times) => step * times);
};

/**
 * Amounts of money over time, side by side for up to two series. A column with an address opens what it is made of. A
 * finger has no hover, so there a tap first shows the amounts below the chart, with a button that opens them.
 */
export function ColumnChart({
    label,
    first,
    series,
    parts,
}: {
    label: string;
    first: string;
    series: Series[];
    parts: Part[];
}) {
    const lines = scaleFor(Math.max(...parts.flatMap((part) => part.amounts.map(height)), 0));
    const top = lines[4] ?? 1;
    const hasMouse = useMediaQuery('(hover: hover)', true, { getInitialValueInEffect: false });
    const [chosen, setChosen] = useState<string | null>(null);
    // The newest one, until someone taps another.
    const shown = parts.find(({ key }) => key === chosen) ?? parts.at(-1);
    const amountsOf = (part: Part) =>
        series.map(({ name, color }, index) => ({ name, color, amount: formatMoney(part.amounts[index] ?? '0.00') }));

    return (
        <figure style={{ margin: 0 }} aria-label={label}>
            {series.length > 1 && (
                <Group gap="md" mb="sm" aria-hidden>
                    {series.map(({ name, color }) => (
                        <Group key={name} gap={6}>
                            <span className={classes.key} style={{ background: color }} />
                            <Text size="sm">{name}</Text>
                        </Group>
                    ))}
                </Group>
            )}
            <div>
                <div className={classes.plot}>
                    {lines.map((line) => (
                        <div
                            key={line}
                            className={classes.line}
                            style={{ bottom: `${(line / top) * 100}%` }}
                            aria-hidden
                        >
                            <span className={classes.scale}>{formatShort(line / 100)}</span>
                        </div>
                    ))}
                    <div className={classes.parts}>
                        {parts.map((part) => {
                            const columns = series.map(({ name, color }, index) => (
                                <span
                                    key={name}
                                    className={classes.column}
                                    style={{
                                        background: color,
                                        height: `${(height(part.amounts[index] ?? '0') / top) * 100}%`,
                                    }}
                                />
                            ));
                            const look = {
                                className: classes.part,
                                'data-chosen': (!hasMouse && part === shown) || undefined,
                                onClick: (event: MouseEvent) => {
                                    if (!hasMouse) {
                                        event.preventDefault();
                                        setChosen(part.key);
                                    }
                                },
                            };

                            return (
                                <Tooltip
                                    key={part.key}
                                    disabled={!hasMouse}
                                    events={{ hover: true, focus: true, touch: false }}
                                    label={
                                        <>
                                            <Text size="sm" fw={650}>
                                                {part.title}
                                            </Text>
                                            {amountsOf(part).map(({ name, color, amount }) => (
                                                <Group key={name} gap={6}>
                                                    <span className={classes.stroke} style={{ background: color }} />
                                                    <Text size="sm">
                                                        <b>{amount}</b> {name}
                                                    </Text>
                                                </Group>
                                            ))}
                                            {part.href && <Text size="xs">{t('Click to see the entries')}</Text>}
                                        </>
                                    }
                                >
                                    {part.href ? (
                                        <Link
                                            href={part.href}
                                            aria-label={`${part.title}: ${amountsOf(part)
                                                .map(({ name, amount }) => `${name} ${amount}`)
                                                .join(', ')}`}
                                            {...look}
                                        >
                                            {columns}
                                        </Link>
                                    ) : (
                                        <div aria-hidden {...look}>
                                            {columns}
                                        </div>
                                    )}
                                </Tooltip>
                            );
                        })}
                    </div>
                </div>
                <div className={classes.names} data-many={parts.length > 6 || undefined} aria-hidden>
                    {parts.map((part) => (
                        <div key={part.key} className={classes.name}>
                            {part.short}
                        </div>
                    ))}
                </div>
            </div>
            {!hasMouse && shown && (
                <div className={`${classes.shown} no-print`} aria-live="polite">
                    <Text fw={650}>{shown.title}</Text>
                    {amountsOf(shown).map(({ name, color, amount }) => (
                        <Group key={name} gap={8}>
                            <span className={classes.key} style={{ background: color }} />
                            <Text>
                                {name}: <b>{amount}</b>
                            </Text>
                        </Group>
                    ))}
                    {shown.href && (
                        <Button component={Link} href={shown.href} variant="light" fullWidth mt="xs">
                            {t('See these entries')}
                        </Button>
                    )}
                </div>
            )}
            <VisuallyHidden>
                <Table>
                    <caption>{label}</caption>
                    <thead>
                        <tr>
                            <th>{first}</th>
                            {series.map(({ name }) => (
                                <th key={name}>{name}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {parts.map((part) => (
                            <tr key={part.key}>
                                <th>{part.title}</th>
                                {part.amounts.map((amount, index) => (
                                    <td key={index}>{formatMoney(amount)}</td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </Table>
            </VisuallyHidden>
        </figure>
    );
}

/** What is largest, with every amount written beside its name. A line with an address opens what it is made of. */
export function BarList({
    items,
    color,
}: {
    items: { key: string | number; name: string; value: number; text: string; href?: string }[];
    color: string;
}) {
    const most = Math.max(...items.map((item) => item.value), 1);

    return (
        <div className={classes.bars}>
            {items.map((item) => {
                const content = (
                    <>
                        <Group justify="space-between" gap="sm" wrap="nowrap">
                            <Text size="sm">{item.name}</Text>
                            <Text size="sm" fw={600} style={{ whiteSpace: 'nowrap' }}>
                                {item.text}
                            </Text>
                        </Group>
                        <div className={classes.track} aria-hidden>
                            {item.value > 0 && (
                                <div
                                    className={classes.bar}
                                    style={{ background: color, width: `${(item.value / most) * 100}%` }}
                                />
                            )}
                        </div>
                    </>
                );

                return item.href ? (
                    <Link key={item.key} href={item.href} className={classes.opens}>
                        {content}
                    </Link>
                ) : (
                    <div key={item.key} className={classes.still}>
                        {content}
                    </div>
                );
            })}
        </div>
    );
}
