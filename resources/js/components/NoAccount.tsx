import { Link } from '@inertiajs/react';
import { Button, Modal, Stack, Text, ThemeIcon } from '@mantine/core';
import { IconPlus, IconWallet } from '@tabler/icons-react';

import { t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';

/** Opens in place of a form about money while there is no active account, because that form could never be finished. */
export function NoAccount({ onClose }: { onClose: () => void }) {
    const { can } = useAuth();
    const title = t('First add where the money is kept');

    return (
        <Modal opened onClose={onClose} size="sm" aria-label={title}>
            <Stack align="center" gap="xs" ta="center" pb="xs">
                <ThemeIcon size={88} radius={44} variant="light" aria-hidden>
                    <IconWallet size={52} stroke={1.7} />
                </ThemeIcon>
                <Text fz="xl" fw={700} mt="xs">
                    {title}
                </Text>
                <Text>{t('Such as cash in hand, a bank account or a bKash number. This is done only once.')}</Text>
                {!can('accounts.manage') && <Text fw={600}>{t('Ask an administrator to add it.')}</Text>}
            </Stack>
            <Stack gap="sm" mt="md">
                {can('accounts.manage') && (
                    <Button
                        component={Link}
                        href="/accounts?add=1"
                        size="lg"
                        leftSection={<IconPlus size={24} aria-hidden />}
                    >
                        {t('Add account')}
                    </Button>
                )}
                <Button size="lg" variant="default" onClick={onClose}>
                    {t('Close')}
                </Button>
            </Stack>
        </Modal>
    );
}
