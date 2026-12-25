import { Group, Stack, Table, Text, Tooltip, VisuallyHidden } from '@mantine/core';

import { formatMoney, formatShort } from '@/lib/i18n';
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

/** Amounts of money over time, side by side for up to two series. */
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
            <div aria-hidden>
                <div className={classes.plot}>
                    {lines.map((line) => (
                        <div key={line} className={classes.line} style={{ bottom: `${(line / top) * 100}%` }}>
                            <span className={classes.scale}>{formatShort(line / 100)}</span>
                        </div>
                    ))}
                    <div className={classes.parts}>
                        {parts.map((part) => (
                            <Tooltip
                                key={part.key}
                                events={{ hover: true, focus: true, touch: true }}
                                label={
                                    <>
                                        <Text size="sm" fw={650}>
                                            {part.title}
                                        </Text>
                                        {series.map(({ name }, index) => (
                                            <Text key={name} size="sm">
                                                {name}: {formatMoney(part.amounts[index] ?? '0.00')}
                                            </Text>
                                        ))}
                                    </>
                                }
                            >
                                <div className={classes.part}>
                                    {series.map(({ name, color }, index) => (
                                        <div
                                            key={name}
                                            className={classes.column}
                                            style={{
                                                background: color,
                                                height: `${(height(part.amounts[index] ?? '0') / top) * 100}%`,
                                            }}
                                        />
                                    ))}
                                </div>
                            </Tooltip>
                        ))}
                    </div>
                </div>
                <div className={classes.names} data-many={parts.length > 6 || undefined}>
                    {parts.map((part) => (
                        <div key={part.key} className={classes.name}>
                            {part.short}
                        </div>
                    ))}
                </div>
            </div>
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

/** What is largest, with every amount written beside its name. */
export function BarList({
    items,
    color,
}: {
    items: { key: string | number; name: string; value: number; text: string }[];
    color: string;
}) {
    const most = Math.max(...items.map((item) => item.value), 1);

    return (
        <Stack gap="sm">
            {items.map((item) => (
                <div key={item.key}>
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
                </div>
            ))}
        </Stack>
    );
}
