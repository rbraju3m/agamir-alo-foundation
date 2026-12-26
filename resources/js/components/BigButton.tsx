import { Link } from '@inertiajs/react';
import { Paper, SimpleGrid, Text, ThemeIcon } from '@mantine/core';
import type { Icon } from '@tabler/icons-react';
import type { ReactNode } from 'react';

import classes from './BigButton.module.css';

type Props = { label: string; href: string; icon: Icon; color: string };

/** A page to go to, known by its picture and colour, for people who read little. Put it in BigButtons. */
export function BigButton({ label, href, icon: Picture, color }: Props) {
    return (
        <Paper component={Link} href={href} className={`lift ${classes.button}`}>
            <ThemeIcon size={64} radius="xl" color={color} aria-hidden>
                <Picture size={36} stroke={1.8} />
            </ThemeIcon>
            <Text fw={700} fz="lg" ta="center" lh={1.35}>
                {label}
            </Text>
        </Paper>
    );
}

export const BigButtons = ({ children }: { children: ReactNode }) => (
    <SimpleGrid cols={{ base: 2, sm: 3 }} spacing="sm" className="no-print">
        {children}
    </SimpleGrid>
);
