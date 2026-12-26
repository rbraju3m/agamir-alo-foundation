import { Paper, Text } from '@mantine/core';
import type { ReactNode } from 'react';

import classes from './Review.module.css';

/** What was chosen, to read once more before it is saved. `title` says it as one sentence. */
export function Review({ title, amount, facts }: { title: string; amount: string; facts: [string, ReactNode][] }) {
    return (
        <Paper p="md" bg="var(--mantine-primary-color-light)">
            <Text fw={600}>{title}</Text>
            <Text fz={34} fw={700} lh={1.4}>
                {amount}
            </Text>
            <dl className={classes.facts}>
                {facts.map(([label, value]) => (
                    <div key={label}>
                        <dt>{label}</dt>
                        <dd>{value || '–'}</dd>
                    </div>
                ))}
            </dl>
        </Paper>
    );
}
