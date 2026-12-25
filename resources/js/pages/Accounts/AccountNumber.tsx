import { Alert, Anchor, Group, Text } from '@mantine/core';
import { useState } from 'react';

import { t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';

/** The last digits, and the whole number only when someone asks. Each time is written to the audit log. */
export function AccountNumber({ id, masked }: { id: number; masked: string }) {
    const { can } = useAuth();
    const [full, setFull] = useState<string | null>(null);
    const [failed, setFailed] = useState(false);
    const show = async () => {
        try {
            const response = await fetch(`/accounts/${id}/identifier`, { headers: { Accept: 'application/json' } });

            if (!response.ok) {
                throw new Error(String(response.status));
            }

            setFull(((await response.json()) as { identifier: string }).identifier);
            setFailed(false);
        } catch {
            setFailed(true);
        }
    };

    return (
        <>
            <Group gap="xs">
                <Text size="sm">{full ?? masked}</Text>
                {can('accounts.identifiers') && (
                    <Anchor
                        component="button"
                        type="button"
                        size="sm"
                        className="no-print"
                        onClick={() => (full === null ? void show() : setFull(null))}
                    >
                        {full === null ? t('Show') : t('Hide')}
                    </Anchor>
                )}
            </Group>
            {failed && <Alert color="red">{t('Something went wrong')}</Alert>}
        </>
    );
}
