import { Link } from '@inertiajs/react';
import { Paper, Text, ThemeIcon } from '@mantine/core';
import type { Icon } from '@tabler/icons-react';
import type { ReactNode } from 'react';

import classes from './BigButton.module.css';

type Props = { label: string; href: string; icon: Icon; color: string };

/**
 * A page to go to, known by its picture and colour, for people who read little. Put it in BigButtons. On a computer the
 * picture stands beside the word, so that there is room for the figures below.
 */
export function BigButton({ label, href, icon: Picture, color }: Props) {
    return (
        <Paper component={Link} href={href} className={`lift ${classes.button}`}>
            <ThemeIcon className={classes.picture} radius="xl" color={color} aria-hidden>
                <Picture stroke={1.8} />
            </ThemeIcon>
            <Text className={classes.word}>{label}</Text>
        </Paper>
    );
}

export const BigButtons = ({ children }: { children: ReactNode }) => (
    <div className={`${classes.buttons} no-print`}>{children}</div>
);
