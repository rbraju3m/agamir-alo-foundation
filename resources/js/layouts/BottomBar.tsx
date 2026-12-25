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
                    <item.icon size={22} stroke={1.7} aria-hidden />
                    <Text fz={11} fw="inherit" truncate maw="100%">
                        {item.short ?? item.label}
                    </Text>
                </UnstyledButton>
            ))}
            <UnstyledButton className={classes.item} aria-expanded={isOpen} onClick={onMore}>
                <IconMenu2 size={22} stroke={1.7} aria-hidden />
                <Text fz={11}>{t('More')}</Text>
            </UnstyledButton>
        </AppShell.Footer>
    );
}
