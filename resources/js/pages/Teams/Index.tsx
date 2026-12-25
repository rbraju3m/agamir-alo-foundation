import { Link } from '@inertiajs/react';
import { Anchor, Badge, Button, Group, Paper, Progress, SimpleGrid, Text, Title } from '@mantine/core';
import { IconPlus } from '@tabler/icons-react';
import { useState } from 'react';

import { EmptyState } from '@/components/EmptyState';
import { MemberName } from '@/components/MemberName';
import { PageHeader } from '@/components/PageHeader';
import { StatusBadge } from '@/components/StatusBadge';
import { formatNumber, nameOf, t } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary } from '@/types';

import { TeamForm, type Team } from './TeamForm';

type Row = Team & { people: number; leader: MemberSummary | null; incomplete: boolean; without_leader: boolean };

export default function Teams({ teams, people, default_size }: { teams: Row[]; people: number; default_size: number }) {
    const { can } = useAuth();
    const [adding, setAdding] = useState(false);
    const count = (test: (team: Row) => boolean) => formatNumber(teams.filter(test).length);

    return (
        <>
            <PageHeader title={t('Teams')} section={t('Organization')}>
                {can('teams.manage') && (
                    <Button leftSection={<IconPlus size={18} aria-hidden />} onClick={() => setAdding(true)}>
                        {t('Add team')}
                    </Button>
                )}
            </PageHeader>
            {teams.length === 0 ? (
                <Paper>
                    <EmptyState text={t('There are no teams yet.')} />
                </Paper>
            ) : (
                <>
                    <Paper p="md" mb="md">
                        <Group gap="xl">
                            {[
                                [t('All teams'), count(() => true)],
                                [t('Active'), count((team) => team.status === 'active')],
                                [t('Inactive'), count((team) => team.status === 'inactive')],
                                [t('People in teams'), formatNumber(people)],
                                [t('Incomplete'), count((team) => team.incomplete)],
                                [t('Teams without a leader'), count((team) => team.without_leader)],
                            ].map(([label, value]) => (
                                <div key={label}>
                                    <Text size="sm" c="dimmed">
                                        {label}
                                    </Text>
                                    <Text fw={700} fz="lg">
                                        {value}
                                    </Text>
                                </div>
                            ))}
                        </Group>
                    </Paper>
                    <SimpleGrid cols={{ base: 1, sm: 2, xl: 3 }}>
                        {teams.map((team) => (
                            <Paper key={team.id} p="lg">
                                <Group justify="space-between" mb="md" wrap="nowrap" align="flex-start">
                                    <Title order={2} size="h4">
                                        <Anchor component={Link} href={`/teams/${team.id}`} inherit c="inherit">
                                            {nameOf(team)}
                                        </Anchor>
                                    </Title>
                                    <StatusBadge status={team.status} />
                                </Group>
                                {team.leader ? (
                                    <MemberName member={team.leader} warn />
                                ) : (
                                    <Text c="dimmed">{t('No leader')}</Text>
                                )}
                                <Group justify="space-between" mt="md" mb={6}>
                                    <Text size="sm">
                                        {t(':count of :size people', {
                                            count: formatNumber(team.people),
                                            size: formatNumber(team.size),
                                        })}
                                    </Text>
                                    {team.incomplete && <Badge color="yellow">{t('Incomplete')}</Badge>}
                                </Group>
                                <Progress
                                    value={(team.people / team.size) * 100}
                                    aria-label={t('People')}
                                    color={team.incomplete ? 'gold.4' : 'green'}
                                />
                            </Paper>
                        ))}
                    </SimpleGrid>
                </>
            )}
            {adding && <TeamForm team={null} defaultSize={default_size} onClose={() => setAdding(false)} />}
        </>
    );
}
