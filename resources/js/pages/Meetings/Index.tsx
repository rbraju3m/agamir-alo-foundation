import { Link, router } from '@inertiajs/react';
import { Alert, Anchor, Button, Group, Paper, Select, Stack, Table, Text } from '@mantine/core';
import { IconPlus } from '@tabler/icons-react';
import { useState } from 'react';

import { EmptyState } from '@/components/EmptyState';
import { ListFooter } from '@/components/ListFooter';
import { PageHeader } from '@/components/PageHeader';
import { PhoneTable } from '@/components/PhoneTable';
import { StatusBadge } from '@/components/StatusBadge';
import { formatDate, formatNumber, nameOf, t } from '@/lib/i18n';
import { useAsked } from '@/lib/useAsked';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary, Paginated } from '@/types';

import { MeetingForm, type CommitteeChoice, type Meeting } from './MeetingForm';

type Reminder = {
    id: number;
    meeting_id: number;
    held_on: string;
    member: MemberSummary;
    committee: CommitteeChoice;
};
type Props = {
    meetings: Paginated<Meeting & { present: number; people: number }>;
    filters: { committee: string };
    committees: CommitteeChoice[];
    reminders: Reminder[];
};

export default function Meetings({ meetings, filters, committees, reminders }: Props) {
    const { can } = useAuth();
    const [adding, setAdding] = useState(useAsked() !== null);

    return (
        <>
            <PageHeader title={t('Meetings')} section={t('Organization')}>
                {can('meetings.manage') && committees.length > 0 && (
                    <Button leftSection={<IconPlus size={18} aria-hidden />} onClick={() => setAdding(true)}>
                        {t('Add meeting')}
                    </Button>
                )}
            </PageHeader>
            <Stack>
                {reminders.length > 0 && (
                    <Alert color="orange" title={t('An explanation is needed')}>
                        <Text size="sm" mb="xs">
                            {t('These people missed two or more meetings in a row and have not explained it.')}
                        </Text>
                        {reminders.map((reminder) => (
                            <Text key={reminder.id} size="sm">
                                <Anchor component={Link} href={`/meetings/${reminder.meeting_id}`} size="sm" fw={600}>
                                    {nameOf(reminder.member)}
                                </Anchor>{' '}
                                · {nameOf(reminder.committee)} · {formatDate(reminder.held_on)}
                            </Text>
                        ))}
                    </Alert>
                )}
                <Paper>
                    <Group p="md">
                        <Select
                            aria-label={t('Committee')}
                            placeholder={t('Every committee')}
                            clearable
                            w={{ base: '100%', xs: 320 }}
                            data={committees.map((committee) => ({
                                value: String(committee.id),
                                label: nameOf(committee),
                            }))}
                            value={filters.committee || null}
                            onChange={(committee) =>
                                router.get('/meetings', committee ? { committee } : {}, {
                                    preserveState: true,
                                    replace: true,
                                })
                            }
                        />
                    </Group>
                    {meetings.data.length === 0 ? (
                        <EmptyState
                            text={
                                committees.length === 0
                                    ? t('Start a committee first. Then its meetings can be written here.')
                                    : t('No meeting has been written down yet.')
                            }
                        />
                    ) : (
                        <PhoneTable minWidth={720}>
                            <Table highlightOnHover>
                                <Table.Thead>
                                    <Table.Tr>
                                        <Table.Th>{t('Subject')}</Table.Th>
                                        <Table.Th>{t('Date')}</Table.Th>
                                        <Table.Th>{t('Place')}</Table.Th>
                                        <Table.Th>{t('Present')}</Table.Th>
                                        <Table.Th>{t('Status')}</Table.Th>
                                    </Table.Tr>
                                </Table.Thead>
                                <Table.Tbody>
                                    {meetings.data.map((meeting) => (
                                        <Table.Tr key={meeting.id}>
                                            <Table.Td>
                                                <Anchor
                                                    component={Link}
                                                    href={`/meetings/${meeting.id}`}
                                                    fw={600}
                                                    c="inherit"
                                                >
                                                    {meeting.title}
                                                </Anchor>
                                                <Text size="sm" c="dimmed">
                                                    {nameOf(meeting.committee)}
                                                </Text>
                                            </Table.Td>
                                            <Table.Td>{formatDate(meeting.held_on)}</Table.Td>
                                            <Table.Td>{meeting.place ?? '–'}</Table.Td>
                                            <Table.Td>
                                                {meeting.status === 'held'
                                                    ? t(':present of :people', {
                                                          present: formatNumber(meeting.present),
                                                          people: formatNumber(meeting.people),
                                                      })
                                                    : '–'}
                                            </Table.Td>
                                            <Table.Td>
                                                <StatusBadge status={meeting.status} />
                                            </Table.Td>
                                        </Table.Tr>
                                    ))}
                                </Table.Tbody>
                            </Table>
                        </PhoneTable>
                    )}
                    <ListFooter list={meetings} />
                </Paper>
            </Stack>
            {adding && <MeetingForm meeting={null} committees={committees} onClose={() => setAdding(false)} />}
        </>
    );
}
