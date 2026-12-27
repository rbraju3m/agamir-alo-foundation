import { Link } from '@inertiajs/react';

import classes from './ReportCards.module.css';

type Row = { cells: string[]; href?: string | null; style?: 'heading' | 'total' };
type Props = {
    /** The titles of the columns. */
    titles: string[];
    /** The column that names a row, and the one that matters most in it. */
    main: number;
    amount: number;
    rows: Row[];
};

/** The rows of a report on a phone, where a wide table would hide its amounts at the side. */
export function ReportCards({ titles, main, amount, rows }: Props) {
    return rows.map(({ cells, href, style }, index) => {
        // A line without a name, such as a total, is named by its first word.
        const at = cells[main] ? main : cells.findIndex((cell) => cell !== '');
        const facts = cells.flatMap((cell, column) =>
            cell !== '' && column !== at && column !== amount ? [{ title: titles[column] ?? '', cell }] : [],
        );

        return (
            <div key={index} className={classes.row} data-style={style}>
                <div className={classes.main}>
                    {href ? (
                        <Link href={href} className={classes.title}>
                            {cells[at]}
                        </Link>
                    ) : (
                        <span className={classes.title}>{cells[at]}</span>
                    )}
                    {amount !== at && <span className={classes.amount}>{cells[amount]}</span>}
                </div>
                {facts.length > 0 && (
                    <dl className={classes.facts}>
                        {facts.map(({ title, cell }) => (
                            <div key={title}>
                                <dt>{title}:</dt>
                                <dd>{cell}</dd>
                            </div>
                        ))}
                    </dl>
                )}
            </div>
        );
    });
}
