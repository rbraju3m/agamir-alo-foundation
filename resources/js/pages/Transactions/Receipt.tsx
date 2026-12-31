import { Link, usePage } from '@inertiajs/react';
import { Badge, Button, Divider, Group, Paper, SimpleGrid, Text, Title } from '@mantine/core';
import { IconArrowLeft, IconPrinter } from '@tabler/icons-react';
import type { ReactNode } from 'react';

import { FeeMonths } from '@/components/FeeMonths';
import { Facts } from '@/components/Facts';
import { Logo } from '@/components/Logo';
import { PageHeader } from '@/components/PageHeader';
import { PartyName } from '@/components/PartyName';
import { SendPictureButton, WhatsAppButton } from '@/components/SendReceipt';
import { formatDate, formatDigits, formatMoney, locale, nameOf, t } from '@/lib/i18n';
import type { Received } from '@/lib/receipt';
import { useAuth } from '@/lib/useAuth';

type Props = {
    entry: Received & {
        created_by: string | null;
        approved_by: string | null;
        posted_by: string | null;
    };
    in_words: string;
    organization_details: {
        address_bn: string | null;
        address_en: string | null;
        mobile: string | null;
        email: string | null;
        registration_no: string | null;
    };
};

/** A money receipt for income, or a voucher for an expense, made for paper. */
export default function Receipt({ entry, in_words, organization_details: details }: Props) {
    const { organization } = usePage().props;
    const { can } = useAuth();
    const isIncome = entry.type === 'income';
    // Not a voucher, which can name a person who received help, and not a receipt that counts no more (rule F30).
    const maySend = isIncome && entry.stage === 'posted';
    const title = isIncome ? t('Money receipt') : t('Expense voucher');
    const address =
        locale === 'bn' ? (details.address_bn ?? details.address_en) : (details.address_en ?? details.address_bn);
    const signatures = isIncome
        ? [t('Giver'), `${t('Received by')}${entry.posted_by ? `: ${entry.posted_by}` : ''}`]
        : [
              t('Receiver'),
              `${t('Written by')}${entry.created_by ? `: ${entry.created_by}` : ''}`,
              `${t('Approved by')}${entry.approved_by ? `: ${entry.approved_by}` : ''}`,
          ];

    return (
        <>
            <div className="no-print">
                <PageHeader title={title} section={t('Income and expenses')}>
                    {can('transactions.view') && (
                        <Button
                            component={Link}
                            href={`/transactions/${entry.id}`}
                            variant="default"
                            leftSection={<IconArrowLeft size={18} aria-hidden />}
                        >
                            {t('Back')}
                        </Button>
                    )}
                    {maySend && <SendPictureButton entry={entry} inWords={in_words} />}
                    <Button
                        variant={maySend ? 'default' : 'filled'}
                        leftSection={<IconPrinter size={18} aria-hidden />}
                        onClick={() => window.print()}
                    >
                        {t('Print')}
                    </Button>
                    {maySend && <WhatsAppButton entries={[entry]} />}
                </PageHeader>
            </div>
            <Paper p="xl" maw={760}>
                <Group wrap="nowrap" align="flex-start">
                    <Logo size={96} />
                    <div>
                        <Title order={2} size="h3">
                            {nameOf({ name: organization.name_en, name_bn: organization.name_bn })}
                        </Title>
                        {address && <Text size="sm">{address}</Text>}
                        <Text size="sm" c="dimmed">
                            {[
                                details.mobile && formatDigits(details.mobile),
                                details.email,
                                details.registration_no && `${t('Registration number')}: ${details.registration_no}`,
                            ]
                                .filter(Boolean)
                                .join(' · ')}
                        </Text>
                    </div>
                </Group>
                <Divider my="md" />
                <Group justify="space-between" mb="md">
                    <Group gap="sm">
                        <Text fw={700} fz="lg">
                            {title}
                        </Text>
                        {entry.stage === 'reversed' && (
                            <Badge color="red" variant="outline" size="lg">
                                {t('Reversed')}
                            </Badge>
                        )}
                    </Group>
                    <div>
                        <Text fw={600}>{formatDigits(entry.document ?? '')}</Text>
                        <Text size="sm">{formatDate(entry.date)}</Text>
                    </div>
                </Group>
                <Facts
                    facts={[
                        [isIncome ? t('Received from') : t('Paid to'), <PartyName key="party" party={entry.party} />],
                        [t('What for'), entry.category && nameOf(entry.category)],
                        ...(entry.months.length > 0
                            ? [[t('Months'), <FeeMonths key="months" months={entry.months} />] as [string, ReactNode]]
                            : []),
                        [t('Fund'), nameOf(entry.fund)],
                        [t('Payment method'), entry.method && nameOf(entry.method)],
                        ...(entry.reference_no
                            ? [[t('Reference number'), entry.reference_no] as [string, string]]
                            : []),
                        ...(entry.description ? [[t('Description'), entry.description] as [string, string]] : []),
                    ]}
                />
                <Paper p="md" my="md" radius="md">
                    <Text fz={28} fw={700} lh={1.3}>
                        {formatMoney(entry.amount)}
                    </Text>
                    <Text>{t('In words: :words', { words: in_words })}</Text>
                </Paper>
                <SimpleGrid cols={signatures.length} mt={72}>
                    {signatures.map((signature) => (
                        <Text
                            key={signature}
                            size="sm"
                            ta="center"
                            pt={6}
                            style={{ borderTop: '1px solid currentColor' }}
                        >
                            {signature}
                        </Text>
                    ))}
                </SimpleGrid>
            </Paper>
        </>
    );
}
