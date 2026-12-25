import { Button, Stack, Text } from '@mantine/core';
import { IconPencil } from '@tabler/icons-react';
import { useState } from 'react';

import { Card } from '@/components/Card';
import { EntryTable } from '@/components/EntryTable';
import { Facts } from '@/components/Facts';
import { PageHeader } from '@/components/PageHeader';
import { formatDigits, formatMoney, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { Entry } from '@/types';

import { PersonForm, type Person } from './PersonForm';

type Props = { person: Person & { has_nid: boolean }; help: { total: string; entries: Entry[] } | null };

export default function Beneficiary({ person, help }: Props) {
    const { can } = useAuth();
    const [editing, setEditing] = useState(false);

    return (
        <>
            <PageHeader title={person.name} section={t('People we help')}>
                {can('beneficiaries.manage') && (
                    <Button
                        variant="default"
                        leftSection={<IconPencil size={18} aria-hidden />}
                        onClick={() => setEditing(true)}
                    >
                        {t('Edit')}
                    </Button>
                )}
            </PageHeader>
            <Stack>
                <Card title={t('Details')}>
                    <Facts
                        facts={[
                            [t('Mobile number'), person.mobile && formatDigits(person.mobile)],
                            [t('Address'), person.address],
                            [
                                t('NID number'),
                                person.nid ? formatDigits(person.nid) : person.has_nid ? t('Recorded') : null,
                            ],
                            [t('Notes'), person.notes],
                        ]}
                    />
                </Card>
                {help && (
                    <Card
                        title={t('Help received')}
                        action={<Text fw={650}>{t('Total: :count', { count: formatMoney(help.total) })}</Text>}
                    >
                        {help.entries.length === 0 ? (
                            <Text c="dimmed">{t('Nothing has been recorded yet.')}</Text>
                        ) : (
                            <EntryTable entries={help.entries} hide={['party']} />
                        )}
                    </Card>
                )}
            </Stack>
            {editing && <PersonForm person={person} onClose={() => setEditing(false)} />}
        </>
    );
}
