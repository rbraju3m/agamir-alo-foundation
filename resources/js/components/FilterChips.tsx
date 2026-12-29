import { Button, Group } from '@mantine/core';
import { IconX } from '@tabler/icons-react';

import { t } from '@/lib/i18n';

export type Chip = { label: string; value: string; onRemove: () => void };

/** What a list is narrowed down to. Each one can be taken away on its own, or all of them at once. */
export function FilterChips({ chips, onClear }: { chips: Chip[]; onClear: () => void }) {
    return (
        chips.length > 0 && (
            <Group gap="xs" className="no-print" role="group" aria-label={t('Chosen filters')}>
                {chips.map(({ label, value, onRemove }) => (
                    <Button
                        key={label}
                        variant="light"
                        size="compact-md"
                        radius="xl"
                        px="sm"
                        maw="100%"
                        rightSection={<IconX size={16} aria-hidden />}
                        aria-label={t('Remove :filter', { filter: `${label}: ${value}` })}
                        onClick={onRemove}
                    >
                        {label}: {value}
                    </Button>
                ))}
                <Button variant="subtle" color="gray" size="compact-md" onClick={onClear}>
                    {t('Clear all')}
                </Button>
            </Group>
        )
    );
}
