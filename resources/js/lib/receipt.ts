import { monthsText } from '@/components/FeeMonths';
import { partyText } from '@/components/PartyName';
import type { Entry, FeeMonth } from '@/types';

import { formatDate, formatDigits, formatMoney, nameOf, t } from './i18n';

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

const WIDTH = 1080;
const EDGE = 80;

/** The receipt as a picture, made in the browser so that it is sent nowhere before someone chooses to. */
export async function receiptPicture(entry: Received, inWords: string, from: string, logo: string): Promise<File> {
    const body = getComputedStyle(document.body);
    const colour = body.getPropertyValue('--mantine-primary-color-filled').trim();
    const font = (size: number, weight = 400) => `${weight} ${size}px ${body.fontFamily}`;
    const facts: [string, string][] = [
        [t('Received from'), partyText(entry.party)],
        [t('What for'), whatFor(entry)],
        [t('Date'), formatDate(entry.date)],
        [t('Receipt number'), formatDigits(entry.document ?? '')],
    ];
    const words = t('In words: :words', { words: inWords });
    const image = new Image();
    image.src = logo;
    // A canvas does not wait for a font by itself.
    await Promise.all([
        image.decode(),
        ...[400, 700].map((weight) => document.fonts.load(font(40, weight), `${from}${words}${facts.join('')}`)),
    ]);

    const canvas = document.createElement('canvas');
    const pen = canvas.getContext('2d');

    if (!pen) {
        throw new Error('This browser cannot draw a picture.');
    }

    /** Writes in as many lines as it takes, and gives the place below them. */
    const write = (text: string, x: number, y: number, size: number, weight: number, centred = false) => {
        pen.font = font(size, weight);
        pen.textAlign = centred ? 'center' : 'left';
        const room = WIDTH - EDGE - (centred ? EDGE : x);
        const lines: string[] = [];

        for (const word of text.split(/\s+/)) {
            const longer = [lines.at(-1), word].filter(Boolean).join(' ');

            if (lines.length > 0 && pen.measureText(longer).width <= room) {
                lines[lines.length - 1] = longer;
            } else {
                lines.push(word);
            }
        }
        lines.forEach((line, index) => pen.fillText(line, x, y + index * size * 1.5));

        return y + lines.length * size * 1.5;
    };
    // Always like paper, also for someone who works with a dark screen.
    const draw = () => {
        pen.fillStyle = '#fff';
        pen.fillRect(0, 0, WIDTH, canvas.height);
        pen.fillStyle = colour;
        pen.fillRect(0, 0, WIDTH, 24);
        pen.textBaseline = 'top';
        const scale = 200 / Math.max(image.naturalWidth, image.naturalHeight);
        const [width, height] = [image.naturalWidth * scale, image.naturalHeight * scale];
        pen.drawImage(image, (WIDTH - width) / 2, 70 + (200 - height) / 2, width, height);
        pen.fillStyle = '#222';
        let y = write(from, WIDTH / 2, 300, 50, 700, true);
        y = write(t('Money receipt'), WIDTH / 2, y, 38, 400, true) + 20;
        pen.fillStyle = colour;
        y = write(formatMoney(entry.amount), WIDTH / 2, y, 110, 700, true);
        pen.fillStyle = '#222';
        y = write(words, WIDTH / 2, y, 34, 400, true) + 40;

        for (const [label, value] of facts.filter(([, text]) => text !== '')) {
            pen.fillStyle = '#ddd';
            pen.fillRect(EDGE, y, WIDTH - 2 * EDGE, 2);
            pen.fillStyle = '#666';
            const below = write(label, EDGE, y + 24, 34, 400);
            pen.fillStyle = '#222';
            y = Math.max(below, write(value, 420, y + 24, 38, 700)) + 14;
        }

        pen.fillStyle = colour;

        return write(t('Thank you.'), WIDTH / 2, y + 40, 44, 700, true) + 50;
    };
    // The first time only to learn how high it is.
    canvas.width = WIDTH;
    canvas.height = Math.ceil(draw());
    draw();
    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'));

    if (!blob) {
        throw new Error('This browser cannot save a picture.');
    }

    return new File([blob], `${entry.document ?? 'receipt'}.png`, { type: 'image/png' });
}
