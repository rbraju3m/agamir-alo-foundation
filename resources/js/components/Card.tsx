import { Group, Paper, Title } from '@mantine/core';
import type { ReactNode } from 'react';

/** A part of a page with its own title. */
export function Card({ title, action, children }: { title: string; action?: ReactNode; children: ReactNode }) {
    return (
        <Paper p={{ base: 'md', sm: 'lg' }}>
            <Group justify="space-between" mb="md">
                <Title order={2} size="h4">
                    {title}
                </Title>
                {action}
            </Group>
            {children}
        </Paper>
    );
}
