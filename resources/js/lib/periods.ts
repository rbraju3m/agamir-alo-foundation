import { t, today } from './i18n';

export type Period = { label: string; from: string; to: string };

/** The day before the first of a month is written as day 0. Months count from 0. */
const day = (year: number, month: number, date: number) =>
    new Date(Date.UTC(year, month, date)).toISOString().slice(0, 10);

/** First and last day of common periods, for one click. */
export const periods = (): Period[] => {
    const [year, month] = today().split('-').map(Number) as [number, number];

    return [
        { label: t('This month'), from: day(year, month - 1, 1), to: today() },
        { label: t('Previous month'), from: day(year, month - 2, 1), to: day(year, month - 1, 0) },
        { label: t('This year'), from: day(year, 0, 1), to: today() },
        { label: t('Last year'), from: day(year - 1, 0, 1), to: day(year - 1, 11, 31) },
    ];
};

/** The whole month of 2026-01-01, or the whole year of 2026: what a column of a chart stands for. */
export const wholeOf = (part: string) => {
    const [year = 0, month] = part.split('-').map(Number);
    const [from, end] =
        month === undefined ? [day(year, 0, 1), day(year, 11, 31)] : [day(year, month - 1, 1), day(year, month, 0)];

    // Nothing is entered for a day to come, and so this month is "This month" in the list too.
    return { from, to: end > today() ? today() : end };
};
