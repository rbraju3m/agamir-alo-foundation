import { Link } from '@inertiajs/react';

import classes from './ReportCards.module.css';

type Row = {
    cells: string[];
    href?: string | null;
    style?: 'heading' | 'total';
    /** Shows what the amounts of a row without a link are made of. */
    onOpen?: () => void;
};
type Props = {
    /** The titles of the columns. */
    titles: string[];
    /** The column that names a row, and the one that matters most in it. */
    main: number;
    amount: number;
    /** The first column counts the rows, and stands before the name. */
    isNumbered: boolean;
    rows: Row[];
};

/** The rows of a report on a phone, where a wide table would hide its amounts at the side. */
export function ReportCards({ titles, main, amount, isNumbered, rows }: Props) {
    return rows.map(({ cells, href, style, onOpen }, index) => {
        // A line without a name, such as a total, is named by its first word.
        const at = cells[main] ? main : cells.findIndex((cell) => cell !== '');
        const serial = isNumbered && cells[0] ? `${cells[0]}. ` : '';
        const title = `${serial}${cells[at] ?? ''}`;
        const facts = cells.flatMap((cell, column) =>
            cell !== '' && column !== at && column !== amount && !(isNumbered && column === 0)
                ? [{ title: titles[column] ?? '', cell }]
                : [],
        );

        return (
            <div key={index} className={classes.row} data-style={style}>
                <div className={classes.main}>
                    {href ? (
                        <Link href={href} className={classes.title}>
                            {title}
                        </Link>
                    ) : onOpen ? (
                        <button type="button" className={classes.title} onClick={onOpen}>
                            {title}
                        </button>
                    ) : (
                        <span className={classes.title}>{title}</span>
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
