import { formatMoney, formatMonth, t } from '@/lib/i18n';
import type { FeeMonth } from '@/types';

/** Such as "January 2026, February 2026 (part: ৳200)". */
export const monthsText = (months: FeeMonth[]): string =>
    months
        .map(({ month, amount, is_part }) =>
            is_part
                ? t(':month (part: :amount)', { month: formatMonth(month), amount: formatMoney(amount) })
                : formatMonth(month),
        )
        .join(', ');

/** The same as an element. */
export function FeeMonths({ months }: { months: FeeMonth[] }) {
    return <>{monthsText(months)}</>;
}
