import { Link } from '@inertiajs/react';
import { AppShell, Text, UnstyledButton } from '@mantine/core';
import { IconMenu2 } from '@tabler/icons-react';

import { t } from '@/lib/i18n';
import type { NavItem } from '@/lib/nav';

import classes from './BottomBar.module.css';

/** What people do most on a phone comes first. */
const FIRST = [
    '/dashboard',
    '/members',
    '/fees/collection',
    '/transactions',
    '/activities',
    '/teams',
    '/fees',
    '/meetings',
];

/** What the work is mostly about stands out. */
const MAIN = '/fees/collection';

type Props = { items: NavItem[]; current?: string; onMore: () => void; isOpen: boolean };

/** The menu of a phone, under the thumb: four pages, and the whole menu behind "More". */
export function BottomBar({ items, current, onMore, isOpen }: Props) {
    const shown = FIRST.flatMap((href) => items.find((item) => item.href === href) ?? []).slice(0, 4);

    return (
        <AppShell.Footer hiddenFrom="md" className={classes.bar} component="nav" aria-label={t('Main pages')}>
            {shown.map((item) => (
                <UnstyledButton
                    key={item.href}
                    component={Link}
                    href={item.href}
                    className={classes.item}
                    data-active={item.href === current || undefined}
                    aria-current={item.href === current ? 'page' : undefined}
                >
                    <span className={item.href === MAIN ? classes.main : undefined}>
                        <item.icon size={26} stroke={1.7} aria-hidden />
                    </span>
                    <Text fz={14} fw="inherit" lh={1.3} truncate maw="100%">
                        {item.short ?? item.label}
                    </Text>
                </UnstyledButton>
            ))}
            <UnstyledButton className={classes.item} aria-expanded={isOpen} onClick={onMore}>
                <span>
                    <IconMenu2 size={26} stroke={1.7} aria-hidden />
                </span>
                <Text fz={14} lh={1.3}>
                    {t('More')}
                </Text>
            </UnstyledButton>
        </AppShell.Footer>
    );
}
