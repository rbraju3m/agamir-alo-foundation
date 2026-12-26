import { nameOf, t } from '@/lib/i18n';
import { pictureOf } from '@/lib/pictures';
import type { Choice } from '@/types';

import { ChoiceTiles } from './ChoiceTiles';

type Props = {
    accounts: Choice[];
    methods: Choice[];
    account: string | null;
    method: string | null;
    accountLabel: string;
    onAccount: (id: string) => void;
    onMethod: (id: string) => void;
    errors: Partial<Record<string, string>>;
};

export const tilesOf = (items: Choice[]) =>
    items.map((item) => ({ value: String(item.id), label: nameOf(item), icon: pictureOf(item) }));

/** How money was given, and in which account it is kept. */
export function PlaceStep(props: Props) {
    const { accounts, methods, account, method, accountLabel, onAccount, onMethod, errors } = props;

    return (
        <>
            <ChoiceTiles
                label={t('How was it paid?')}
                items={tilesOf(methods)}
                value={method}
                onChange={onMethod}
                error={errors.payment_method_id}
            />
            <ChoiceTiles
                label={accountLabel}
                items={tilesOf(accounts)}
                value={account}
                onChange={onAccount}
                error={errors.financial_account_id}
            />
        </>
    );
}
