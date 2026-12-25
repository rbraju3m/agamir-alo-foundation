import { useForm } from '@inertiajs/react';
import { ActionIcon, Button, Group, Paper, Table, Tabs, Text, Textarea, TextInput, Tooltip } from '@mantine/core';
import { IconCalendarOff, IconPencil, IconPlus } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { DateField } from '@/components/DateField';
import { EmptyState } from '@/components/EmptyState';
import { EndModal } from '@/components/EndModal';
import { FormModal } from '@/components/FormModal';
import { MemberName } from '@/components/MemberName';
import { MemberSelect } from '@/components/MemberSelect';
import { PageHeader } from '@/components/PageHeader';
import { dateField, textField } from '@/lib/form';
import { formatPeriod, formatNumber, nameOf, t, today } from '@/lib/i18n';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary } from '@/types';

type Advisor = {
    id: number;
    member: MemberSummary;
    designation: string;
    started_on: string;
    ended_on: string | null;
    end_reason: string | null;
    notes: string | null;
};

export default function Advisors({ current, former }: { current: Advisor[]; former: Advisor[] }) {
    const { can } = useAuth();
    const [editing, setEditing] = useState<Advisor | 'new' | null>(null);
    const [ending, setEnding] = useState<Advisor | null>(null);
    const list = (advisors: Advisor[], empty: string) =>
        advisors.length === 0 ? (
            <EmptyState text={empty} />
        ) : (
            <PhoneTable minWidth={680}>
                <Table>
                    <Table.Thead>
                        <Table.Tr>
                            <Table.Th>{t('Name')}</Table.Th>
                            <Table.Th>{t('Designation')}</Table.Th>
                            <Table.Th>{t('Period')}</Table.Th>
                            <Table.Th />
                        </Table.Tr>
                    </Table.Thead>
                    <Table.Tbody>
                        {advisors.map((advisor) => (
                            <Table.Tr key={advisor.id}>
                                <Table.Td>
                                    <MemberName member={advisor.member} warn={advisor.ended_on === null} />
                                </Table.Td>
                                <Table.Td>
                                    {advisor.designation}
                                    {advisor.notes && (
                                        <Text size="sm" c="dimmed">
                                            {advisor.notes}
                                        </Text>
                                    )}
                                </Table.Td>
                                <Table.Td>
                                    {formatPeriod(advisor.started_on, advisor.ended_on, t('now'))}
                                    {advisor.end_reason && (
                                        <Text size="sm" c="dimmed">
                                            {advisor.end_reason}
                                        </Text>
                                    )}
                                </Table.Td>
                                <Table.Td>
                                    {can('advisors.manage') && (
                                        <Group gap={4} justify="flex-end" wrap="nowrap">
                                            <Tooltip label={t('Edit')}>
                                                <ActionIcon
                                                    variant="subtle"
                                                    aria-label={`${t('Edit')}: ${nameOf(advisor.member)}`}
                                                    onClick={() => setEditing(advisor)}
                                                >
                                                    <IconPencil size={18} />
                                                </ActionIcon>
                                            </Tooltip>
                                            {advisor.ended_on === null && (
                                                <Tooltip label={t('End')}>
                                                    <ActionIcon
                                                        variant="subtle"
                                                        color="red"
                                                        aria-label={`${t('End')}: ${nameOf(advisor.member)}`}
                                                        onClick={() => setEnding(advisor)}
                                                    >
                                                        <IconCalendarOff size={18} />
                                                    </ActionIcon>
                                                </Tooltip>
                                            )}
                                        </Group>
                                    )}
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </PhoneTable>
        );

    return (
        <>
            <PageHeader title={t('Advisory council')} section={t('Organization')}>
                {can('advisors.manage') && (
                    <Button leftSection={<IconPlus size={18} aria-hidden />} onClick={() => setEditing('new')}>
                        {t('Add advisor')}
                    </Button>
                )}
            </PageHeader>
            <Paper>
                <Tabs defaultValue="current">
                    <Tabs.List px="md" pt="xs">
                        <Tabs.Tab value="current">
                            {t('Current (:count)', { count: formatNumber(current.length) })}
                        </Tabs.Tab>
                        <Tabs.Tab value="former">
                            {t('Former (:count)', { count: formatNumber(former.length) })}
                        </Tabs.Tab>
                    </Tabs.List>
                    <Tabs.Panel value="current">{list(current, t('There are no advisors now.'))}</Tabs.Panel>
                    <Tabs.Panel value="former">{list(former, t('There are no former advisors.'))}</Tabs.Panel>
                </Tabs>
            </Paper>
            {editing && <AdvisorForm advisor={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
            {ending && (
                <EndModal
                    title={t('End assignment')}
                    text={`${nameOf(ending.member)}: ${ending.designation}`}
                    url={`/advisors/${ending.id}/end`}
                    onClose={() => setEnding(null)}
                />
            )}
        </>
    );
}

function AdvisorForm({ advisor, onClose }: { advisor: Advisor | null; onClose: () => void }) {
    const form = useForm({
        member_id: advisor?.member.id ?? null,
        designation: advisor?.designation ?? 'উপদেষ্টা',
        started_on: (advisor?.started_on ?? today()) as string | null,
        ended_on: null as string | null,
        notes: advisor?.notes ?? '',
    });

    return (
        <FormModal
            title={advisor ? t('Edit advisor') : t('Add advisor')}
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.submit(advisor ? 'put' : 'post', advisor ? `/advisors/${advisor.id}` : '/advisors', {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            {advisor ? (
                <Text fw={600}>{nameOf(advisor.member)}</Text>
            ) : (
                <MemberSelect
                    label={t('Member')}
                    required
                    all
                    value={form.data.member_id}
                    onChange={(id) => form.setData('member_id', id)}
                    error={form.errors.member_id}
                />
            )}
            <TextInput {...textField(form, 'designation', 'Designation')} required />
            {!advisor && (
                <Group grow align="flex-start">
                    <DateField {...dateField(form, 'started_on', 'From')} required maxDate={today()} />
                    <DateField
                        {...dateField(form, 'ended_on', 'To')}
                        description={t('Only for a former advisor.')}
                        inputWrapperOrder={['label', 'input', 'description', 'error']}
                        clearable
                        maxDate={today()}
                    />
                </Group>
            )}
            <Textarea {...textField(form, 'notes', 'Notes')} autosize minRows={2} />
        </FormModal>
    );
}
