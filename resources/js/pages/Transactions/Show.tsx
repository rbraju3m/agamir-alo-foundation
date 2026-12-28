import { Link, useForm } from '@inertiajs/react';
import { Alert, Anchor, Button, FileInput, Group, Menu, Paper, SimpleGrid, Stack, Text, Timeline } from '@mantine/core';
import {
    IconArrowBackUp,
    IconCheck,
    IconFile,
    IconPencil,
    IconPlus,
    IconPrinter,
    IconSend,
    IconTrash,
} from '@tabler/icons-react';
import { useState, type ReactNode } from 'react';

import { Card } from '@/components/Card';
import { ConfirmModal } from '@/components/ConfirmModal';
import { Effect } from '@/components/EntryTable';
import { FeeMonths } from '@/components/FeeMonths';
import { Facts } from '@/components/Facts';
import { FormModal } from '@/components/FormModal';
import { MoreMenu } from '@/components/MoreMenu';
import { PageHeader } from '@/components/PageHeader';
import { PartyName, partyText } from '@/components/PartyName';
import { ReasonModal } from '@/components/ReasonModal';
import { StatusBadge } from '@/components/StatusBadge';
import { formatDate, formatDateTime, formatDigits, formatMoney, formatNumber, nameOf, t } from '@/lib/i18n';
import { entryTypeLabels, eventLabels, labelOf, stageLabels } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';
import type { Entry, FeeMonth } from '@/types';

import { EntryForm, type Draft, type EntryChoices } from './Form';
import { RowButton } from '@/components/RowButton';

type Reference = { id: number; code: string };
type Request = {
    id: number;
    reason: string;
    status: 'waiting' | 'approved' | 'refused';
    by: string | null;
    at: string;
    decided_by: string | null;
    decided_at: string | null;
    note: string | null;
    is_mine: boolean;
};
type FileInfo = { id: number; name: string; mime: string; size: number };
type Props = {
    entry: Entry & {
        return_reason: string | null;
        cancel_reason: string | null;
        approved_by: string | null;
        twin: Entry | null;
        reverses: Reference | null;
        reversal: Reference | null;
        has_receipt: boolean;
        is_historical: boolean;
        months: FeeMonth[];
        over_budget: boolean;
    };
    files: FileInfo[] | null;
    requests: Request[];
    form: EntryChoices | null;
    draft: Draft | null;
    may_approve: boolean;
    reversal_overdraws: boolean;
    history: { id: number; event: string; at: string; by: string | null; reason: string | null }[];
};
type Step = 'post' | 'submit' | 'approve' | 'reverse';

export default function EntryPage(props: Props) {
    const { entry, files, requests, form, draft, may_approve, reversal_overdraws, history } = props;
    const [editing, setEditing] = useState(false);
    const { can } = useAuth();
    const [step, setStep] = useState<Step | null>(null);
    const [asking, setAsking] = useState<'cancel' | 'return' | 'request' | 'refuse' | null>(null);
    const isIncome = entry.type === 'income';
    const base = `${isIncome ? '/income' : '/expenses'}/${entry.id}`;
    const isEntry = (isIncome || entry.type === 'expense') && !entry.is_reversal;
    const mayWrite = isEntry && can(isIncome ? 'income.create' : 'expenses.create');
    const isDraft = ['draft', 'waiting', 'approved'].includes(entry.stage);
    const waiting = requests.find((request) => request.status === 'waiting');
    // What can be done next with this entry, in large buttons below the amount.
    const maySubmit = entry.stage === 'draft' && !isIncome && mayWrite;
    const mayApprove = may_approve && can('expenses.approve');
    const mayReturn = ['waiting', 'approved'].includes(entry.stage) && can('expenses.approve');
    const mayPost =
        isEntry &&
        (isIncome ? entry.stage === 'draft' && can('income.post') : entry.stage === 'approved' && can('expenses.post'));
    const mayEditDraft = entry.stage === 'draft' && mayWrite;
    const hasSteps = maySubmit || mayApprove || mayReturn || mayPost || mayEditDraft;
    const amount = formatMoney(entry.amount);
    const steps = {
        post: {
            title: t('Post'),
            text: t('After posting, :amount counts in the accounts. It can no longer be changed, only reversed.', {
                amount,
            }),
            url: `${base}/post`,
        },
        submit: { title: t('Send for approval'), text: t('Someone else will check it.'), url: `${base}/submit` },
        approve: {
            title: t('Approve'),
            text: t('Approve this expense of :amount?', { amount }),
            url: `${base}/approve`,
        },
        reverse: {
            title: t('Approve reversal'),
            text: reversal_overdraws
                ? t('The account no longer has this money. After the reversal its balance will be below zero.')
                : t('An opposite entry of :amount will be posted today. Both stay in the books.', { amount }),
            url: `/reversal-requests/${waiting?.id}/approve`,
        },
    } satisfies Record<Step, { title: string; text: string; url: string }>;
    const questions = {
        cancel: {
            title: t('Cancel draft'),
            text: t('The draft stays in the list as cancelled.'),
            url: `${base}/cancel`,
            button: t('Cancel draft'),
        },
        return: {
            title: t('Return expense'),
            text: t('Write what must be corrected.'),
            url: `${base}/return`,
            button: t('Return'),
        },
        request: {
            title: t('Ask for a reversal'),
            text: t(
                'Someone else must approve it. Then an opposite entry is posted, and you can enter the correct one.',
            ),
            url: `/transactions/${entry.id}/reversal-request`,
            button: t('Ask for a reversal'),
        },
        refuse: {
            title: t('Refuse reversal'),
            text: t('The entry stays as it is.'),
            url: `/reversal-requests/${waiting?.id}/refuse`,
            button: t('Refuse'),
        },
    };

    return (
        <>
            <PageHeader title={formatDigits(entry.code)} section={t('Income and expenses')}>
                {entry.has_receipt && (
                    <Button
                        component={Link}
                        href={`/transactions/${entry.id}/receipt`}
                        variant="default"
                        leftSection={<IconPrinter size={18} aria-hidden />}
                    >
                        {isIncome ? t('Receipt') : t('Voucher')}
                    </Button>
                )}
                {entry.stage === 'posted' && !entry.is_reversal && !waiting && can('reversals.request') && (
                    <Button variant="outline" color="red" onClick={() => setAsking('request')}>
                        {t('Ask for a reversal')}
                    </Button>
                )}
                {isDraft && mayWrite && (
                    <MoreMenu>
                        {entry.stage !== 'draft' && (
                            <Menu.Item leftSection={<IconPencil size={20} />} onClick={() => setEditing(true)}>
                                {t('Edit')}
                            </Menu.Item>
                        )}
                        <Menu.Item
                            color="red"
                            leftSection={<IconTrash size={20} />}
                            onClick={() => setAsking('cancel')}
                        >
                            {t('Cancel draft')}
                        </Menu.Item>
                    </MoreMenu>
                )}
            </PageHeader>
            <Stack>
                {entry.stage === 'waiting' && !may_approve && can('expenses.approve') && (
                    <Alert color="yellow">
                        {t('Someone else must approve this expense, because you wrote or submitted it.')}
                    </Alert>
                )}
                {entry.over_budget && isDraft && (
                    <Alert color="orange">{t('With this expense, the activity costs more than its budget.')}</Alert>
                )}
                {entry.return_reason && entry.stage === 'draft' && (
                    <Alert color="orange" title={t('Returned for correction')}>
                        {entry.return_reason}
                    </Alert>
                )}
                {entry.cancel_reason && (
                    <Alert color="gray" title={t('Cancelled')}>
                        {entry.cancel_reason}
                    </Alert>
                )}
                {waiting && (
                    <Alert color="orange" title={t('Reversal waiting for approval')}>
                        <Text size="sm">{waiting.reason}</Text>
                        <Text size="sm" c="dimmed">
                            {[waiting.by, formatDateTime(waiting.at)].filter(Boolean).join(' · ')}
                        </Text>
                        {can('reversals.approve') && (
                            <Group mt="sm">
                                <Button size="sm" variant="outline" color="red" onClick={() => setAsking('refuse')}>
                                    {t('Refuse')}
                                </Button>
                                {waiting.is_mine ? (
                                    <Text size="sm">{t('Someone else must approve what you asked for.')}</Text>
                                ) : (
                                    <Button size="sm" onClick={() => setStep('reverse')}>
                                        {t('Approve reversal')}
                                    </Button>
                                )}
                            </Group>
                        )}
                    </Alert>
                )}
                {entry.reversal && (
                    <Alert color="gray">
                        {t('This entry was reversed by')} <EntryLink to={entry.reversal} />
                    </Alert>
                )}
                {entry.reverses && (
                    <Alert color="gray">
                        {t('This is the reversal of')} <EntryLink to={entry.reverses} />
                    </Alert>
                )}
                <Paper p="lg">
                    <Group justify="space-between">
                        <div>
                            <Text c="dimmed">
                                {labelOf(entryTypeLabels, entry.type)}
                                {entry.is_reversal && ` · ${t('Correction')}`}
                            </Text>
                            <Text fz={34} lh={1.3}>
                                <Effect entry={entry} />
                            </Text>
                        </div>
                        <StatusBadge status={entry.stage} labels={stageLabels} />
                    </Group>
                    <Text fz="lg" fw={600} mt="xs">
                        {entry.category && nameOf(entry.category)}
                    </Text>
                    <Text c="dimmed">
                        {[partyText(entry.party), nameOf(entry.account), formatDate(entry.date)]
                            .filter(Boolean)
                            .join(' · ')}
                    </Text>
                    {hasSteps && (
                        <SimpleGrid cols={{ base: 1, xs: 2 }} mt="lg" maw={560} className="no-print">
                            {maySubmit && (
                                <Button
                                    size="lg"
                                    leftSection={<IconSend size={22} aria-hidden />}
                                    onClick={() => setStep('submit')}
                                >
                                    {t('Send for approval')}
                                </Button>
                            )}
                            {mayApprove && (
                                <Button
                                    size="lg"
                                    leftSection={<IconCheck size={22} aria-hidden />}
                                    onClick={() => setStep('approve')}
                                >
                                    {t('Approve')}
                                </Button>
                            )}
                            {mayPost && (
                                <Button
                                    size="lg"
                                    leftSection={<IconCheck size={22} aria-hidden />}
                                    onClick={() => setStep('post')}
                                >
                                    {t('Post')}
                                </Button>
                            )}
                            {mayReturn && (
                                <Button
                                    size="lg"
                                    variant="outline"
                                    color="red"
                                    leftSection={<IconArrowBackUp size={22} aria-hidden />}
                                    onClick={() => setAsking('return')}
                                >
                                    {t('Return')}
                                </Button>
                            )}
                            {mayEditDraft && (
                                <Button
                                    size="lg"
                                    variant="default"
                                    leftSection={<IconPencil size={22} aria-hidden />}
                                    onClick={() => setEditing(true)}
                                >
                                    {t('Edit')}
                                </Button>
                            )}
                        </SimpleGrid>
                    )}
                </Paper>
                <SimpleGrid cols={{ base: 1, lg: 2 }}>
                    <Card title={t('Details')}>
                        <Facts
                            short
                            facts={[
                                [t('Date'), formatDate(entry.date)],
                                ...(entry.document
                                    ? [
                                          [
                                              isIncome ? t('Receipt number') : t('Voucher number'),
                                              formatDigits(entry.document),
                                          ] as [string, string],
                                      ]
                                    : []),
                                ...(entry.category
                                    ? ([
                                          [t('Category'), nameOf(entry.category)],
                                          [
                                              isIncome ? t('Received from') : t('Paid to'),
                                              <PartyName key="party" party={entry.party} />,
                                          ],
                                          [t('Payment method'), entry.method && nameOf(entry.method)],
                                      ] as [string, string][])
                                    : []),
                                ...(entry.months.length > 0
                                    ? ([[t('Months'), <FeeMonths key="months" months={entry.months} />]] as [
                                          string,
                                          ReactNode,
                                      ][])
                                    : []),
                                [t('Account'), nameOf(entry.account)],
                                ...(entry.twin
                                    ? ([
                                          [
                                              entry.twin.type === 'transfer_in' ? t('To account') : t('From account'),
                                              nameOf(entry.twin.account),
                                          ],
                                      ] as [string, string][])
                                    : []),
                                [t('Fund'), nameOf(entry.fund)],
                                ...(entry.activity
                                    ? ([
                                          [
                                              t('Activity'),
                                              can('activities.view') ? (
                                                  <Anchor
                                                      key="activity"
                                                      component={Link}
                                                      href={`/activities/${entry.activity.id}`}
                                                  >
                                                      {entry.activity.name}
                                                  </Anchor>
                                              ) : (
                                                  entry.activity.name
                                              ),
                                          ],
                                      ] as [string, ReactNode][])
                                    : []),
                                [t('bKash, cheque or bill number'), entry.reference_no],
                                [t('Description'), entry.description],
                                ...(entry.is_historical
                                    ? [
                                          [
                                              t('From old records'),
                                              t('Written in the old books, so it has no receipt or voucher number.'),
                                          ] as [string, string],
                                      ]
                                    : []),
                                ...(entry.approved_by
                                    ? [[t('Approved by'), entry.approved_by] as [string, string]]
                                    : []),
                            ]}
                        />
                    </Card>
                    <Stack>
                        {isEntry && (
                            <Files entry={entry} base={base} files={files} mayAdd={mayWrite} isDraft={isDraft} />
                        )}
                        {history.length > 0 && (
                            <Card title={t('What happened')}>
                                <Timeline bulletSize={14} lineWidth={2} active={0}>
                                    {history.map((line) => (
                                        <Timeline.Item key={line.id} title={labelOf(eventLabels, line.event)}>
                                            <Text size="sm" c="dimmed">
                                                {[formatDateTime(line.at), line.by].filter(Boolean).join(' · ')}
                                            </Text>
                                            {line.reason && <Text size="sm">{line.reason}</Text>}
                                        </Timeline.Item>
                                    ))}
                                </Timeline>
                            </Card>
                        )}
                    </Stack>
                </SimpleGrid>
            </Stack>
            <ConfirmModal
                title={step ? steps[step].title : ''}
                text={step ? steps[step].text : ''}
                button={step ? steps[step].title : ''}
                color={step === 'reverse' ? 'red' : 'green'}
                action={step && { method: 'post', url: steps[step].url }}
                onClose={() => setStep(null)}
            />
            {editing && form && draft && (
                <EntryForm
                    kind={isIncome ? 'income' : 'expense'}
                    entry={draft}
                    choices={form}
                    onClose={() => setEditing(false)}
                />
            )}
            {asking && <ReasonModal {...questions[asking]} onClose={() => setAsking(null)} />}
        </>
    );
}

function EntryLink({ to }: { to: Reference }) {
    return (
        <Anchor component={Link} href={`/transactions/${to.id}`} size="sm" fw={600}>
            {formatDigits(to.code)}
        </Anchor>
    );
}

type FilesProps = { entry: Entry; base: string; files: FileInfo[] | null; mayAdd: boolean; isDraft: boolean };

function Files({ entry, base, files, mayAdd, isDraft }: FilesProps) {
    const [adding, setAdding] = useState(false);
    const [deleting, setDeleting] = useState<FileInfo | null>(null);

    return (
        <Card
            title={t('Bills or slips')}
            action={
                mayAdd &&
                entry.stage !== 'cancelled' && (
                    <Button
                        variant="subtle"
                        size="compact-sm"
                        leftSection={<IconPlus size={16} aria-hidden />}
                        onClick={() => setAdding(true)}
                    >
                        {t('Add')}
                    </Button>
                )
            }
        >
            {files === null && <Text c="dimmed">{t('Only those who may see people we help can open these.')}</Text>}
            {files?.length === 0 && <Text c="dimmed">{t('No files yet.')}</Text>}
            <Stack gap="sm">
                {files?.map((file) => (
                    <Group key={file.id} justify="space-between" wrap="nowrap">
                        <Group gap="sm" wrap="nowrap">
                            <IconFile size={20} aria-hidden />
                            <Anchor
                                href={`/transactions/${entry.id}/attachments/${file.id}`}
                                target="_blank"
                                style={{ overflowWrap: 'anywhere' }}
                            >
                                {file.name}
                            </Anchor>
                            <Text size="sm" c="dimmed" style={{ whiteSpace: 'nowrap' }}>
                                {t(':size KB', { size: formatNumber(Math.ceil(file.size / 1024)) })}
                            </Text>
                        </Group>
                        {isDraft && mayAdd && (
                            <RowButton
                                label={t('Delete')}
                                of={file.name}
                                icon={IconTrash}
                                color="red"
                                onClick={() => setDeleting(file)}
                            />
                        )}
                    </Group>
                ))}
            </Stack>
            {adding && <FileForm url={`${base}/attachments`} onClose={() => setAdding(false)} />}
            <ConfirmModal
                title={t('Delete')}
                text={t('Delete “:name” and its file? This cannot be undone.', { name: deleting?.name ?? '' })}
                button={t('Delete')}
                action={deleting && { method: 'delete', url: `${base}/attachments/${deleting.id}` }}
                onClose={() => setDeleting(null)}
            />
        </Card>
    );
}

function FileForm({ url, onClose }: { url: string; onClose: () => void }) {
    const form = useForm({ files: [] as File[] });

    return (
        <FormModal
            title={t('Bills or slips')}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() => form.post(url, { preserveScroll: true, onSuccess: onClose })}
        >
            <FileInput
                label={t('File')}
                description={t('PDF, PNG, JPG or WebP, up to 10 MB.')}
                placeholder={t('Choose files')}
                accept="application/pdf,image/png,image/jpeg,image/webp"
                required
                multiple
                value={form.data.files}
                onChange={(files) => form.setData('files', files)}
                error={Object.values(form.errors)[0]}
            />
        </FormModal>
    );
}
