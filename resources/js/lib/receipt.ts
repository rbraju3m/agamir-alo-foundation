import { monthsText } from '@/components/FeeMonths';
import { partyText } from '@/components/PartyName';
import type { Entry, FeeMonth } from '@/types';

import { formatDate, formatDigits, formatMoney, nameOf, t } from './i18n';
import { drawPicture } from './picture';

/** Income with its number, as the page of a receipt and the page of taking fees get it. */
export type Received = Entry & {
    months: FeeMonth[];
    /** Of the member who paid, for those who may see it. */
    mobile: string | null;
};

const whatFor = ({ category, months }: Received) =>
    [category && nameOf(category), months.length > 0 && `(${monthsText(months)})`].filter(Boolean).join(' ');

/** What is sent to the giver: one person, who may have given a fee and a donation (rule F30). */
export function receiptText(entries: Received[], from: string): string {
    const first = entries[0];
    const name = first ? partyText(first.party) : '';

    return [
        name === '' ? t('Thank you.') : t('Thank you, :name.', { name }),
        '',
        ...entries.flatMap((entry) => [
            `${whatFor(entry)}: ${formatMoney(entry.amount)}`,
            `${t('Receipt number')}: ${formatDigits(entry.document ?? '')}`,
        ]),
        `${t('Date')}: ${formatDate(first?.date ?? null)}`,
        '',
        `– ${from}`,
    ].join('\n');
}

/** Opens WhatsApp with the words ready: at the chat of this number, or else WhatsApp asks to whom. */
export const whatsappLink = (text: string, mobile: string | null) =>
    `https://wa.me/${mobile ? `88${mobile}` : ''}?text=${encodeURIComponent(text)}`;

/** The receipt as a picture. */
export const receiptPicture = (entry: Received, inWords: string, from: string, logo: string): Promise<File> =>
    drawPicture({
        from,
        logo,
        fileName: `${entry.document ?? 'receipt'}.png`,
        draw: (pen, start) => {
            const { colour } = pen;
            const facts: [string, string][] = [
                [t('Received from'), partyText(entry.party)],
                [t('What for'), whatFor(entry)],
                [t('Date'), formatDate(entry.date)],
                [t('Receipt number'), formatDigits(entry.document ?? '')],
            ];
            let y = pen.write(t('Money receipt'), start, { size: 38, align: 'center' }) + 20;
            y = pen.write(formatMoney(entry.amount), y, { size: 110, weight: 700, align: 'center', colour });
            y = pen.write(t('In words: :words', { words: inWords }), y, { size: 34, align: 'center' }) + 40;

            for (const [label, value] of facts.filter(([, text]) => text !== '')) {
                pen.line(y);
                const below = pen.write(label, y + 24, { size: 34, colour: '#666' });
                y = Math.max(below, pen.write(value, y + 24, { size: 38, weight: 700, x: 420 })) + 14;
            }

            return pen.write(t('Thank you.'), y + 40, { size: 44, weight: 700, align: 'center', colour }) + 50;
        },
    });
