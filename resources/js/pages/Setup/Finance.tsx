import { Stack } from '@mantine/core';

import { PageHeader } from '@/components/PageHeader';
import { t } from '@/lib/i18n';

import { ItemList, type Item } from './ItemList';

type Props = { income: Item[]; expense: Item[]; methods: Item[]; funds: Item[] };

export default function FinanceSetup({ income, expense, methods, funds }: Props) {
    return (
        <>
            <PageHeader title={t('Categories and funds')} section={t('Settings')} />
            <Stack maw={960}>
                <ItemList
                    title={t('Categories of income')}
                    text={t('What people give money for.')}
                    items={income}
                    url="/setup/categories"
                    type="income"
                />
                <ItemList
                    title={t('Categories of expense')}
                    text={t('What the foundation spends money on.')}
                    items={expense}
                    url="/setup/categories"
                    type="expense"
                />
                <ItemList
                    title={t('Payment methods')}
                    text={t('How money is handed over. Where it is kept is an account.')}
                    items={methods}
                    url="/setup/payment-methods"
                />
                <ItemList
                    title={t('Funds')}
                    text={t('Keeps money with a special purpose apart, such as Zakat.')}
                    items={funds}
                    url="/setup/funds"
                    flags={[
                        {
                            name: 'is_restricted',
                            label: 'Only for its purpose',
                            text: 'Its money cannot be used for other expenses. This is fixed once the fund is used.',
                        },
                    ]}
                />
            </Stack>
        </>
    );
}
