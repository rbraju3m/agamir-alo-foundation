import bn from '../../../lang/bn.json';

export type Text = keyof typeof bn;

/** Fixed while a page is loaded; app.tsx loads the page again when the language changes. */
export const locale = document.documentElement.lang === 'en' ? 'en' : 'bn';

const region = locale === 'bn' ? 'bn-BD' : 'en-GB';
const numbers = new Intl.NumberFormat(locale === 'bn' ? 'bn-BD' : 'en-IN');
const dateTimes = new Intl.DateTimeFormat(region, {
    dateStyle: 'medium',
    timeStyle: 'short',
    hour12: true,
    timeZone: 'Asia/Dhaka',
});

const dates = new Intl.DateTimeFormat(region, { dateStyle: 'medium', timeZone: 'UTC' });

/** The English text is the key; its Bangla is in lang/bn.json. `:name` is replaced by the value of that name. */
export function t(text: Text, values: Record<string, string | number> = {}): string {
    return Object.entries(values).reduce(
        (result, [name, value]) => result.replaceAll(`:${name}`, String(value)),
        locale === 'bn' ? bn[text] : text,
    );
}

/** The name in the reader's language, for records that have both. */
export const nameOf = (named: { name: string; name_bn: string | null }) =>
    locale === 'bn' ? (named.name_bn ?? named.name) : named.name;

export const formatNumber = (value: number) => numbers.format(value);

const money = new Intl.NumberFormat(locale === 'bn' ? 'bn-BD' : 'en-IN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

/** An amount such as "1500.00", which stays text so that nothing is rounded. Whole taka show without decimals. */
export const formatMoney = (amount: string) => {
    const shown = money.format(amount.replace('-', '') as Intl.StringNumericLiteral).replace(/\.[0০]{2}$/, '');

    return `${amount.startsWith('-') ? '−' : ''}৳${shown}`;
};

export const formatDateTime = (iso: string) => dateTimes.format(new Date(iso));

/** A date without a time, sent as 2026-12-25. */
export const formatDate = (date: string | null) => (date ? dates.format(new Date(`${date}T00:00:00Z`)) : '–');

const days = new Intl.DateTimeFormat(region, { dateStyle: 'full', timeZone: 'UTC' });

/** With the day of the week: "Friday, 25 December 2026". */
export const formatDay = (date: string) => days.format(new Date(`${date}T00:00:00Z`));

const months = new Intl.DateTimeFormat(region, { month: 'long', year: 'numeric', timeZone: 'UTC' });

const shortMonths = new Intl.DateTimeFormat(region, { month: 'short', timeZone: 'UTC' });

const monthNames = new Intl.DateTimeFormat(region, { month: 'long', timeZone: 'UTC' });

/** "January" for 2026-01-01, where the year stands above it. */
export const formatMonthOnly = (month: string) => monthNames.format(new Date(`${month.slice(0, 10)}T00:00:00Z`));

/** "Jan" for 2026-01-01, under a chart. */
export const formatMonthShort = (month: string) => shortMonths.format(new Date(`${month.slice(0, 10)}T00:00:00Z`));

const short = new Intl.NumberFormat(locale === 'bn' ? 'bn-BD' : 'en-IN', {
    notation: 'compact',
    maximumFractionDigits: 1,
});

/** "1.5L" for 150000 taka, only for the scale of a chart. */
export const formatShort = (taka: number) => short.format(taka);

/** "January 2026" for 2026-01-01. */
export const formatMonth = (month: string) => months.format(new Date(`${month.slice(0, 10)}T00:00:00Z`));

/** From one date to another. Without an end, only the start or the word given for it. */
export const formatPeriod = (from: string, to: string | null, open?: string) =>
    [formatDate(from), to ? formatDate(to) : open].filter(Boolean).join(' – ');

const ago = new Intl.RelativeTimeFormat(region, { numeric: 'auto' });

/** "5 minutes ago" or "yesterday", and after a week the date. */
export const formatAgo = (iso: string) => {
    const minutes = Math.floor((Date.now() - new Date(iso).getTime()) / 60000);

    if (minutes < 1) {
        return t('Just now');
    }

    return minutes < 60
        ? ago.format(-minutes, 'minute')
        : minutes < 1440
          ? ago.format(-Math.floor(minutes / 60), 'hour')
          : minutes < 10080
            ? ago.format(-Math.floor(minutes / 1440), 'day')
            : formatDateTime(iso);
};

/** Today in Bangladesh, as 2026-12-25. */
export const today = () => new Intl.DateTimeFormat('sv-SE', { timeZone: 'Asia/Dhaka' }).format(new Date());

/** The day before today in Bangladesh, which has no summer time. */
export const yesterday = () =>
    new Date(new Date(`${today()}T00:00:00Z`).getTime() - 86400000).toISOString().slice(0, 10);

/** Mobile numbers and the like: the digits only, without grouping. */
export const formatDigits = (value: string) =>
    locale === 'bn' ? value.replace(/\d/g, (digit) => '০১২৩৪৫৬৭৮৯'[Number(digit)] ?? digit) : value;
