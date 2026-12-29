import { Stack, Text, ThemeIcon } from '@mantine/core';
import { IconInbox } from '@tabler/icons-react';
import type { ReactNode } from 'react';

/** Says that there is nothing here. `action` is the way out, such as a button that clears the filters. */
export function EmptyState({ text, action }: { text: string; action?: ReactNode }) {
    return (
        <Stack align="center" gap="sm" py={48} px="md">
            <ThemeIcon size={72} radius="50%" variant="light">
                <IconInbox size={36} stroke={1.5} aria-hidden />
            </ThemeIcon>
            <Text c="dimmed" ta="center">
                {text}
            </Text>
            {action}
        </Stack>
    );
}
