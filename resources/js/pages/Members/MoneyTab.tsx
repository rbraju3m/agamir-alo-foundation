import { Link, router } from '@inertiajs/react';
import { Anchor, Box, Stack, Text } from '@mantine/core';

import { Card } from '@/components/Card';
import { EntryTable } from '@/components/EntryTable';
import { FeeCalendar } from '@/components/FeeCalendar';
import { formatMoney, formatNumber, t } from '@/lib/i18n';

import type { MemberPage } from './types';

/** The monthly fees of the last year, and everything the member gave. */
export function MoneyTab({ member, fees, fee_months, contributions }: MemberPage) {
    return (
        <Stack>
            {fees && (
                <Card
                    title={t('Monthly fees')}
                    action={
                        <Anchor component={Link} href={`/fees/members/${member.id}`} className="no-print" size="sm">
                            {t('Fee history')}
                        </Anchor>
                    }
                >
                    <Text>
                        {fees.months === 0
                            ? t('Owes nothing')
                            : t('Owes :amount for :count months.', {
                                  amount: formatMoney(fees.owed),
                                  count: formatNumber(fees.months),
                              })}
                    </Text>
                    {fee_months.length > 0 && (
                        <Box mt="md">
                            <FeeCalendar
                                months={fee_months}
                                onOpen={() => router.visit(`/fees/members/${member.id}`)}
                            />
                        </Box>
                    )}
                </Card>
            )}
            {contributions && (
                <Card
                    title={t('Contributions')}
                    action={<Text fw={650}>{t('Total: :count', { count: formatMoney(contributions.total) })}</Text>}
                >
                    {contributions.entries.length === 0 ? (
                        <Text c="dimmed">{t('Nothing has been recorded yet.')}</Text>
                    ) : (
                        <>
                            <EntryTable entries={contributions.entries} hide={['party']} />
                            <Anchor
                                component={Link}
                                href={`/transactions?member=${member.id}`}
                                className="no-print"
                                size="sm"
                            >
                                {t('See all')}
                            </Anchor>
                        </>
                    )}
                </Card>
            )}
        </Stack>
    );
}
