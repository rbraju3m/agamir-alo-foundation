import { useForm } from '@inertiajs/react';
import { Alert, Badge, Button, Group, SegmentedControl, SimpleGrid, Stack, Table, Text, Textarea } from '@mantine/core';
import { IconChecklist, IconPencil, IconPrinter } from '@tabler/icons-react';
import { useState } from 'react';

import { Card } from '@/components/Card';
import { DateField } from '@/components/DateField';
import { Facts } from '@/components/Facts';
import { FormModal } from '@/components/FormModal';
import { MemberName } from '@/components/MemberName';
import { PageHeader } from '@/components/PageHeader';
import { PhoneTable } from '@/components/PhoneTable';
import { StatusBadge } from '@/components/StatusBadge';
import { dateField, textField } from '@/lib/form';
import { formatDate, nameOf, t, today } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary } from '@/types';

import { MeetingForm, type Meeting } from './MeetingForm';

type Mark = 'present' | 'absent' | 'excused';
type Person = {
    member: MemberSummary;
    attendance_id: number | null;
    status: Mark | null;
    explanation: string | null;
    explained_on: string | null;
};
type Props = {
    meeting: Meeting;
    people: Person[];
    /** Marks that still need an explanation. */
    reminders: number[];
};

export default function MeetingPage({ meeting, people, reminders }: Props) {
    const { can } = useAuth();
    const [open, setOpen] = useState<'edit' | 'attendance' | null>(null);
    const [explaining, setExplaining] = useState<Person | null>(null);
    const mayChange = can('meetings.manage');
    const held = meeting.status === 'held';
    const mayMark = mayChange && meeting.status !== 'cancelled' && meeting.held_on <= today() && people.length > 0;

    return (
        <>
            <PageHeader title={meeting.title} section={t('Meetings')}>
                <Button
                    variant="default"
                    leftSection={<IconPrinter size={18} aria-hidden />}
                    onClick={() => window.print()}
                >
                    {t('Print')}
                </Button>
                {mayChange && (
                    <Button
                        variant={mayMark ? 'default' : 'filled'}
                        leftSection={<IconPencil size={18} aria-hidden />}
                        onClick={() => setOpen('edit')}
                    >
                        {t('Edit')}
                    </Button>
                )}
                {mayMark && (
                    <Button leftSection={<IconChecklist size={18} aria-hidden />} onClick={() => setOpen('attendance')}>
                        {held ? t('Correct attendance') : t('Record attendance')}
                    </Button>
                )}
            </PageHeader>
            <Stack>
                <Card title={t('Details')} action={<StatusBadge status={meeting.status} />}>
                    <Facts
                        facts={[
                            [t('Committee'), nameOf(meeting.committee)],
                            [t('Date'), formatDate(meeting.held_on)],
                            [t('Place'), meeting.place],
                            [t('Minutes and decisions'), meeting.minutes],
                        ]}
                    />
                </Card>
                <Card title={t('Attendance')}>
                    {people.length === 0 ? (
                        <Text c="dimmed">{t('Nobody was in the committee on that day.')}</Text>
                    ) : (
                        <PhoneTable minWidth={600}>
                            <Table>
                                <Table.Thead>
                                    <Table.Tr>
                                        <Table.Th>{t('Member')}</Table.Th>
                                        <Table.Th>{t('Attendance')}</Table.Th>
                                        <Table.Th>{t('Explanation')}</Table.Th>
                                    </Table.Tr>
                                </Table.Thead>
                                <Table.Tbody>
                                    {people.map((person, index) => (
                                        <Table.Tr key={person.member.id}>
                                            <Table.Td>
                                                <MemberName member={person.member} serial={index + 1} />
                                            </Table.Td>
                                            <Table.Td>
                                                {person.status ? (
                                                    <StatusBadge status={person.status} />
                                                ) : (
                                                    <Text c="dimmed">{t('Not marked')}</Text>
                                                )}
                                            </Table.Td>
                                            <Table.Td>
                                                {person.explanation && (
                                                    <Text size="sm">
                                                        {person.explanation} ({formatDate(person.explained_on)})
                                                    </Text>
                                                )}
                                                <Group gap="xs">
                                                    {person.attendance_id !== null &&
                                                        reminders.includes(person.attendance_id) && (
                                                            <Badge color="orange">{t('Needed')}</Badge>
                                                        )}
                                                    {mayChange && person.status && person.status !== 'present' && (
                                                        <Button
                                                            className="no-print"
                                                            variant="subtle"
                                                            size="compact-sm"
                                                            aria-label={`${t('Explanation')}: ${nameOf(person.member)}`}
                                                            onClick={() => setExplaining(person)}
                                                        >
                                                            {person.explanation ? t('Change') : t('Write explanation')}
                                                        </Button>
                                                    )}
                                                </Group>
                                            </Table.Td>
                                        </Table.Tr>
                                    ))}
                                </Table.Tbody>
                            </Table>
                        </PhoneTable>
                    )}
                </Card>
            </Stack>
            {open === 'edit' && <MeetingForm meeting={meeting} onClose={() => setOpen(null)} />}
            {open === 'attendance' && (
                <AttendanceForm meeting={meeting} people={people} onClose={() => setOpen(null)} />
            )}
            {explaining && (
                <ExplanationForm meeting={meeting} person={explaining} onClose={() => setExplaining(null)} />
            )}
        </>
    );
}

function AttendanceForm({ meeting, people, onClose }: { meeting: Meeting; people: Person[]; onClose: () => void }) {
    const form = useForm({
        marks: people.map(({ member, status }) => ({ member_id: member.id, status: status ?? '' })),
    });
    const error = Object.values(form.errors as Record<string, string>)[0];
    const mark = (status: string, id?: number) =>
        form.setData((data) => ({
            ...data,
            marks: data.marks.map((line) => (id === undefined || line.member_id === id ? { ...line, status } : line)),
        }));

    return (
        <FormModal
            title={t('Attendance')}
            busy={form.processing}
            disabled={form.data.marks.some((line) => line.status === '')}
            onClose={onClose}
            onSubmit={() =>
                form.put(`/meetings/${meeting.id}/attendance`, { preserveScroll: true, onSuccess: onClose })
            }
        >
            {error && <Alert color="red">{error}</Alert>}
            <Group justify="space-between">
                <Text size="sm" c="dimmed">
                    {t('Mark everyone. It can be corrected later.')}
                </Text>
                <Button variant="light" size="sm" onClick={() => mark('present')}>
                    {t('Everyone was present')}
                </Button>
            </Group>
            {people.map(({ member }, index) => (
                <SimpleGrid key={member.id} cols={{ base: 1, xs: 2 }} spacing="sm">
                    <MemberName member={member} />
                    <SegmentedControl
                        aria-label={`${t('Attendance')}: ${nameOf(member)}`}
                        value={form.data.marks[index]?.status ?? ''}
                        onChange={(status) => mark(status, member.id)}
                        data={[
                            { value: 'present', label: t('Present') },
                            { value: 'absent', label: t('Absent') },
                            { value: 'excused', label: t('Excused') },
                        ]}
                    />
                </SimpleGrid>
            ))}
        </FormModal>
    );
}

function ExplanationForm({ meeting, person, onClose }: { meeting: Meeting; person: Person; onClose: () => void }) {
    const form = useForm({
        explanation: person.explanation ?? '',
        explained_on: (person.explained_on ?? today()) as string | null,
    });

    return (
        <FormModal
            title={`${t('Explanation')}: ${nameOf(person.member)}`}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.put(`/meetings/${meeting.id}/attendance/${person.attendance_id}/explanation`, {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <Textarea
                {...textField(form, 'explanation', 'Explanation')}
                required
                autosize
                minRows={3}
                maxLength={1000}
                data-autofocus
            />
            <DateField {...dateField(form, 'explained_on', 'Explained on')} required maxDate={today()} />
        </FormModal>
    );
}
