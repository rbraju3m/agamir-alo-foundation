import { useEffect, useState, type ReactNode } from 'react';

import classes from './Dawn.module.css';

/** The sun rises once each time the application is opened, not again after a wrong password or on the next page. */
let hasRisen = false;

const birds = [
    { x: 130, y: 556, size: 1 },
    { x: 188, y: 530, size: 0.75 },
    { x: 218, y: 572, size: 0.6 },
];

/** The first light, after the name of the foundation: the sun rises behind hills and birds fly past. Its text is white. */
export function Dawn({ className = '', children }: { className?: string; children: ReactNode }) {
    const [still] = useState(hasRisen);

    useEffect(() => {
        hasRisen = true;
    }, []);

    return (
        <div className={`${classes.sky} ${className}`} data-still={still || undefined}>
            <svg className={classes.picture} viewBox="0 0 600 760" preserveAspectRatio="xMidYMax slice" aria-hidden>
                <defs>
                    <linearGradient id="dawn-sky" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0.35" stopColor="#fbbf24" stopOpacity="0" />
                        <stop offset="0.72" stopColor="#f59e0b" stopOpacity="0.5" />
                        <stop offset="0.85" stopColor="#fde08d" stopOpacity="0.75" />
                    </linearGradient>
                    <radialGradient id="dawn-glow">
                        <stop offset="0" stopColor="#fde08d" stopOpacity="0.85" />
                        <stop offset="0.45" stopColor="#fbbf24" stopOpacity="0.3" />
                        <stop offset="1" stopColor="#fbbf24" stopOpacity="0" />
                    </radialGradient>
                </defs>
                <rect className={classes.light} width="600" height="800" fill="url(#dawn-sky)" />
                <g className={classes.sun}>
                    <circle className={classes.glow} cx="400" cy="600" r="300" fill="url(#dawn-glow)" />
                    <circle className={classes.ring} cx="400" cy="600" r="128" />
                    <circle className={classes.ring} cx="400" cy="600" r="104" />
                    <circle cx="400" cy="600" r="80" fill="#fbbf24" />
                </g>
                <path className={classes.far} d="M0 672 Q110 590 240 650 T470 632 T600 650 V800 H0 Z" />
                <g className={classes.birds}>
                    {birds.map(({ x, y, size }) => (
                        <g key={x} transform={`translate(${x} ${y}) scale(${size})`}>
                            <path className={classes.bird} d="M-20 0 Q-10 -13 0 0 Q10 -13 20 0" />
                        </g>
                    ))}
                </g>
                <path className={classes.near} d="M0 728 Q150 650 330 712 T600 690 V800 H0 Z" />
            </svg>
            {children}
        </div>
    );
}
