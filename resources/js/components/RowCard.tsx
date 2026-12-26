import { Link } from '@inertiajs/react';
import { Text } from '@mantine/core';
import type { ReactNode } from 'react';

import classes from './RowCard.module.css';

type Props = {
    href: string;
    /** A picture or a face. */
    left: ReactNode;
    title: string;
    /** Under the title, in small letters. */
    lines?: ReactNode;
    /** Usually an amount. */
    right?: ReactNode;
    /** What can be pressed on its own, below everything else. */
    children?: ReactNode;
};

/** One line of a list on a phone. All of it opens the record. */
export function RowCard({ href, left, title, lines, right, children }: Props) {
    return (
        <div className={classes.row} data-row>
            <div className={classes.main}>
                {left}
                <div className={classes.words}>
                    <Link href={href} className={classes.title}>
                        {title}
                    </Link>
                    <Text component="div" size="sm" c="dimmed" lh={1.45}>
                        {lines}
                    </Text>
                </div>
                <div className={classes.right}>{right}</div>
            </div>
            {children && <div className={classes.buttons}>{children}</div>}
        </div>
    );
}
