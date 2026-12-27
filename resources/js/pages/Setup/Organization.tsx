import { useForm } from '@inertiajs/react';
import { Button, Checkbox, NumberInput, Stack } from '@mantine/core';
import { IconPencil } from '@tabler/icons-react';
import { useState } from 'react';

import { Card } from '@/components/Card';
import { Facts } from '@/components/Facts';
import { FormModal } from '@/components/FormModal';
import { PageHeader } from '@/components/PageHeader';
import { formatNumber, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';

import { ItemList, type Item } from './ItemList';

type Props = {
    types: Item[];
    positions: Item[];
    activity_types: Item[];
    teams: { default_size: number; allow_several: boolean };
};

export default function OrganizationSetup({ types, positions, activity_types, teams }: Props) {
    const { isHidden } = useAuth();

    return (
        <>
            <PageHeader title={t('Types, positions and teams')} section={t('Settings')} />
            <Stack maw={960}>
                <ItemList
                    title={t('Member types')}
                    text={t('A type decides whether monthly fees apply. It does not depend on a position or team.')}
                    items={types}
                    url="/setup/member-types"
                />
                <ItemList
                    title={t('Committee positions')}
                    text={t('A position never gives access to the system by itself.')}
                    items={positions}
                    url="/setup/positions"
                    withDuty
                    flags={[
                        {
                            name: 'is_exclusive',
                            label: 'One holder at a time',
                            text: 'Only one person in a committee can hold it, such as the President.',
                        },
                        {
                            name: 'can_combine',
                            label: 'Can be combined',
                            text: 'Its holder may have a second position that can be combined too.',
                        },
                    ]}
                />
                {!isHidden('activities.view') && (
                    <ItemList
                        title={t('Activity types')}
                        text={t('What kind of work an activity is, such as health camps or winter clothes.')}
                        items={activity_types}
                        url="/setup/activity-types"
                    />
                )}
                <TeamRules teams={teams} />
            </Stack>
        </>
    );
}

function TeamRules({ teams }: { teams: Props['teams'] }) {
    const [editing, setEditing] = useState(false);

    return (
        <Card
            title={t('Rules for teams')}
            action={
                <Button
                    variant="light"
                    leftSection={<IconPencil size={18} aria-hidden />}
                    onClick={() => setEditing(true)}
                >
                    {t('Edit')}
                </Button>
            }
        >
            <Facts
                facts={[
                    [t('Usual team size'), formatNumber(teams.default_size)],
                    [t('A member may be in several teams'), teams.allow_several ? t('Yes') : t('No')],
                ]}
            />
            {editing && <TeamRulesForm teams={teams} onClose={() => setEditing(false)} />}
        </Card>
    );
}

function TeamRulesForm({ teams, onClose }: { teams: Props['teams']; onClose: () => void }) {
    const form = useForm({ default_size: teams.default_size as number | string, allow_several: teams.allow_several });

    return (
        <FormModal
            title={t('Rules for teams')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.put('/setup/teams', { preserveScroll: true, onSuccess: onClose })}
        >
            <NumberInput
                label={t('Usual team size')}
                description={t('Offered for a new team, with the leader. Each team can have its own size.')}
                required
                min={1}
                max={500}
                allowDecimal={false}
                value={form.data.default_size}
                onChange={(size) => form.setData('default_size', size)}
                error={form.errors.default_size}
            />
            <Checkbox
                label={t('A member may be in several teams')}
                checked={form.data.allow_several}
                onChange={(event) => form.setData('allow_several', event.currentTarget.checked)}
                error={form.errors.allow_several}
            />
        </FormModal>
    );
}
