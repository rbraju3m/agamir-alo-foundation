import { formatDate, formatMoney, formatMonth, formatNumber, t } from './i18n';
import { toPaisa } from './money';
import { drawPicture } from './picture';

/** As App\Services\Reports\FinanceReports::ofMonth() sends it. */
export type MonthInShort = {
    month: string;
    /** Today, while the month is not over. */
    until: string | null;
    income: string;
    expense: string;
    /** What the money was spent on, the most first. */
    spent: { name: string; amount: string }[];
    cash: string;
    /** How many of those who had to pay the fee of this month have paid all of it. Null when it was charged to nobody. */
    fees: { paid: number; all: number } | null;
};
export type Shown = { cash: boolean; fees: boolean };

const feesText = ({ paid, all }: { paid: number; all: number }) =>
    t(':paid of :all members have paid the fee of this month', { paid: formatNumber(paid), all: formatNumber(all) });

const title = ({ month, until }: MonthInShort) =>
    until ? `${formatMonth(month)} (${t('until :date', { date: formatDate(until) })})` : formatMonth(month);

/** The same in words: what is sent beside the picture, and read to someone who cannot see it. */
export const monthText = (month: MonthInShort, shown: Shown, from: string): string =>
    [
        `${from} – ${title(month)}`,
        `${t('Money that came in')}: ${formatMoney(month.income)}`,
        `${t('Money that was spent')}: ${formatMoney(month.expense)}`,
        shown.cash && `${t('Cash at month end')}: ${formatMoney(month.cash)}`,
        shown.fees && month.fees && feesText(month.fees),
        t('Thank you all for being with us.'),
    ]
        .filter(Boolean)
        .join('\n');

/** The month on one picture for everyone. It names nobody: neither who was helped nor who has not paid (rule F31). */
export const monthPicture = (month: MonthInShort, shown: Shown, from: string, logo: string): Promise<File> =>
    drawPicture({
        from,
        logo,
        fileName: `${month.month.slice(0, 7)}.png`,
        draw: (pen, start) => {
            const { left, right, colour } = pen;
            const width = right - left;
            const most = Math.max(1, ...month.spent.map(({ amount }) => toPaisa(amount) ?? 0));
            const large = (label: string, amount: string, y: number) => {
                pen.line(y);
                pen.write(formatMoney(amount), y + 22, { size: 60, weight: 700, align: 'right', colour });

                return pen.write(label, y + 36, { size: 40, weight: 700 }) + 34;
            };
            let y = pen.write(title(month), start, { size: 44, align: 'center' }) + 40;
            y = large(t('Money that came in'), month.income, y);
            y = large(t('Money that was spent'), month.expense, y);

            for (const { name, amount } of month.spent) {
                pen.write(formatMoney(amount), y, { size: 34, align: 'right' });
                y = pen.write(name, y, { size: 34 }) + 4;
                pen.box(left, y, width, 12, '#eee');
                // Below zero when more was reversed than spent.
                pen.box(left, y, (width * Math.max(0, toPaisa(amount) ?? 0)) / most, 12, colour);
                y += 34;
            }

            if (shown.cash) {
                y += 16;
                pen.box(left, y, width, 130, colour);
                pen.write(t('Cash at month end'), y + 48, { size: 38, weight: 700, colour: '#fff', x: left + 32 });
                pen.write(formatMoney(month.cash), y + 38, {
                    size: 56,
                    weight: 700,
                    colour: '#fff',
                    x: right - 32,
                    align: 'right',
                });
                y += 130;
            }

            if (shown.fees && month.fees) {
                y = pen.write(feesText(month.fees), y + 40, { size: 38, align: 'center' });
            }

            return (
                pen.write(t('Thank you all for being with us.'), y + 40, {
                    size: 44,
                    weight: 700,
                    align: 'center',
                    colour,
                }) + 50
            );
        },
    });
