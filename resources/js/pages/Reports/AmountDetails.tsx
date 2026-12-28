import { Link } from '@inertiajs/react';
import { Anchor, HoverCard, ScrollArea, Text, UnstyledButton } from '@mantine/core';

import { formatMoney, formatNumber, t } from '@/lib/i18n';

import classes from './AmountDetails.module.css';

/** What an amount is made of. */
export type Detail = {
    lines: { label: string; text: string; value: string; href: string | null }[];
    total: string;
    /** How many lines were left out. */
    more: number;
    /** The report with all of them. */
    href: string | null;
};

/** The lines of an amount with their sum, for a window. */
export function DetailLines({ detail }: { detail: Detail }) {
    return (
        <ul className={classes.lines}>
            {detail.lines.map(({ label, text, value, href }, index) => (
                <li key={index}>
                    <div className={classes.name}>
                        {href ? (
                            <Anchor component={Link} href={href} c="inherit" size="sm" fw={600}>
                                {label}
                            </Anchor>
                        ) : (
                            <Text size="sm" fw={600}>
                                {label}
                            </Text>
                        )}
                        {text && (
                            <Text size="xs" c="dimmed">
                                {text}
                            </Text>
                        )}
                    </div>
                    <Text size="sm" className={classes.value}>
                        {formatMoney(value)}
                    </Text>
                </li>
            ))}
        </ul>
    );
}

/** The sum under the lines, and the way to the whole list. */
export function DetailTotal({ detail }: { detail: Detail }) {
    return (
        <>
            <div className={classes.total}>
                <span>{t('Total')}</span>
                <span className={classes.value}>{formatMoney(detail.total)}</span>
            </div>
            {detail.more > 0 && (
                <Text size="xs" c="dimmed" mt={4}>
                    {t(':count more are in the whole list.', { count: formatNumber(detail.more) })}
                </Text>
            )}
            {detail.href && (
                <Anchor component={Link} href={detail.href} size="sm" mt={6} display="inline-block">
                    {t('See all')}
                </Anchor>
            )}
        </>
    );
}

/** An amount that shows what it is made of under the mouse, with the keyboard, or by a touch. */
export function AmountDetails({ text, title, detail }: { text: string; title: string; detail: Detail }) {
    return (
        <HoverCard
            width={360}
            position="left"
            withArrow
            shadow="lg"
            openDelay={120}
            interactive
            events={{ hover: true, focus: true, touch: true }}
        >
            <HoverCard.Target>
                <UnstyledButton className={classes.amount}>{text}</UnstyledButton>
            </HoverCard.Target>
            <HoverCard.Dropdown ta="left" fw={400} aria-label={title}>
                <Text fw={700} mb={4}>
                    {title}
                </Text>
                <ScrollArea.Autosize mah="min(22rem, 50vh)" type="auto" offsetScrollbars="present">
                    <DetailLines detail={detail} />
                </ScrollArea.Autosize>
                <DetailTotal detail={detail} />
            </HoverCard.Dropdown>
        </HoverCard>
    );
}
