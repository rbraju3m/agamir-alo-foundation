import { Stack, Text, ThemeIcon } from '@mantine/core';
import { IconInbox } from '@tabler/icons-react';

export function EmptyState({ text }: { text: string }) {
    return (
        <Stack align="center" gap="sm" py={48}>
            <ThemeIcon size={72} radius="50%" variant="light">
                <IconInbox size={36} stroke={1.5} aria-hidden />
            </ThemeIcon>
            <Text c="dimmed" ta="center" px="md">
                {text}
            </Text>
        </Stack>
    );
}
