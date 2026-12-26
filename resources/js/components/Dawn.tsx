import { useEffect, useState, type CSSProperties, type ReactNode } from 'react';

import classes from './Dawn.module.css';

/** The sun rises once each time the application is opened, not again after a wrong password or on the next page. */
let hasRisen = false;

const birds = [
    { x: 130, y: 556, size: 1 },
    { x: 188, y: 530, size: 0.75 },
    { x: 218, y: 572, size: 0.6 },
];

/** The lower a star stands, the sooner the light hides it. */
const stars = [
    [48, 70, 2.2],
    [122, 168, 1.5],
    [196, 42, 1.8],
    [262, 214, 2.1],
    [318, 96, 1.5],
    [372, 178, 1.7],
    [430, 58, 2.3],
    [486, 232, 1.6],
    [548, 126, 2],
    [84, 298, 1.7],
    [350, 318, 2],
    [566, 330, 1.7],
    [230, 408, 2],
    [300, 452, 1.7],
    [418, 424, 2.3],
    [508, 470, 1.8],
    [566, 428, 2.1],
    [356, 516, 1.6],
] as const;

const clouds = [
    { x: 250, y: 470, size: 0.8, time: 46 },
    { x: 500, y: 512, size: 0.6, time: 60 },
    { x: 90, y: 372, size: 1.05, time: 74 },
];

/** Small lights that go up from the hills. */
const lights = [60, 118, 176, 236, 292, 350, 412, 470, 528, 574];

/** The top of the near hill, which the people stand on. It is the same curve as the last path of the picture. */
const groundAt = (x: number) => 698 + ((x - 330) / 330) ** 2 * 42;

/** Seven people in the colours of the seven hands in the logo. */
const people = [
    { color: '#ef4444', size: 1 },
    { color: '#fb923c', size: 0.94 },
    { color: '#fde047', size: 0.74 },
    { color: '#38bdf8', size: 1.04 },
    { color: '#f9a8d4', size: 0.96 },
    { color: '#c084fc', size: 0.72 },
    { color: '#f8fafc', size: 1 },
].map((person, index) => ({ ...person, x: 180 + index * 40, y: groundAt(180 + index * 40) }));

/** Where two people hold hands, between them. The first and the last wave with the free hand. */
const handAt = (index: number) => {
    const [left, right] = [people[index], people[index + 1]];

    return left && right ? { x: (left.x + right.x) / 2, y: (left.y + right.y) / 2 - 43 } : null;
};

const after = (seconds: number) => ({ '--after': `${seconds}s` }) as CSSProperties;

function Person({ index }: { index: number }) {
    const { color, size, x, y } = people[index]!;
    const shoulder = -31 * size;
    const arm = (hand: { x: number; y: number } | null, side: number) => (
        <path
            className={hand ? classes.arm : `${classes.arm} ${classes.wave}`}
            style={{ transformOrigin: `${side * 4}px ${shoulder}px` }}
            d={`M${side * 4} ${shoulder} L${hand ? `${hand.x - x} ${hand.y - y}` : `${side * 17} ${shoulder - 21}`}`}
        />
    );

    return (
        <g transform={`translate(${x} ${y})`}>
            <g className={classes.person} style={{ ...after(1.7 + index * 0.16), color }}>
                <g className={classes.sway}>
                    {arm(handAt(index - 1), -1)}
                    {arm(handAt(index), 1)}
                    <g transform={`scale(${size})`}>
                        <path d="M-10 12 L-6 -29 Q0 -37 6 -29 L10 12 Z" fill="currentColor" />
                        <circle cy="-44" r="7.5" fill="#3b2314" />
                    </g>
                </g>
            </g>
        </g>
    );
}

function Palm({ x, y, size, wait }: { x: number; y: number; size: number; wait: number }) {
    return (
        <g transform={`translate(${x} ${y}) scale(${size})`}>
            <g className={classes.palm} style={after(-wait)}>
                <path d="M-5 14 Q4 -50 -7 -112 L-2 -113 Q12 -50 6 14 Z" />
                {[-168, -138, -98, -62, -28, 8].map((turn) => (
                    <path
                        key={turn}
                        transform={`translate(-5 -112) rotate(${turn})`}
                        d="M0 0 Q26 -17 56 7 Q27 -3 0 4 Z"
                    />
                ))}
            </g>
        </g>
    );
}

/**
 * The first light, after the name of the foundation: the stars fade, the sun rises behind the hills, and people come
 * over the hill hand in hand. Its text is white.
 */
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
                    <radialGradient id="dawn-ray" gradientUnits="userSpaceOnUse" cx="0" cy="0" r="400">
                        <stop offset="0.2" stopColor="#fff3c4" stopOpacity="0.34" />
                        <stop offset="1" stopColor="#fde08d" stopOpacity="0" />
                    </radialGradient>
                    <radialGradient id="dawn-sun" cx="0.4" cy="0.35">
                        <stop offset="0" stopColor="#fff3c4" />
                        <stop offset="0.55" stopColor="#fcd34d" />
                        <stop offset="1" stopColor="#fbbf24" />
                    </radialGradient>
                </defs>
                {stars.map(([x, y, size], index) => (
                    <g key={x} opacity={Math.max(0, 0.85 - y / 460)}>
                        <circle className={classes.star} style={after(-index * 0.7)} cx={x} cy={y} r={size} />
                    </g>
                ))}
                <g className={classes.night}>
                    {stars.map(([x, y, size]) => (
                        <circle key={x} cx={x} cy={y} r={size} fill="white" />
                    ))}
                    <path className={classes.falling} d="M0 0 L-46 -17" />
                </g>
                <rect className={classes.light} width="600" height="800" fill="url(#dawn-sky)" />
                <g className={classes.sun}>
                    <g transform="translate(400 600)">
                        <g className={classes.rays}>
                            {Array.from({ length: 12 }, (_, index) => (
                                <path
                                    key={index}
                                    transform={`rotate(${index * 30})`}
                                    d={index % 2 ? 'M0 0 L400 -30 V30 Z' : 'M0 0 L300 -15 V15 Z'}
                                    fill="url(#dawn-ray)"
                                />
                            ))}
                        </g>
                    </g>
                    <circle className={classes.glow} cx="400" cy="600" r="300" fill="url(#dawn-glow)" />
                    <circle className={classes.ring} cx="400" cy="600" r="128" />
                    <circle className={classes.ring} cx="400" cy="600" r="104" />
                    <circle cx="400" cy="600" r="80" fill="url(#dawn-sun)" />
                </g>
                {clouds.map(({ x, y, size, time }) => (
                    <g key={x} transform={`translate(${x} ${y}) scale(${size})`}>
                        <path
                            className={classes.cloud}
                            style={{ animationDuration: `3s, ${time}s` }}
                            d="M-62 14 Q-66 -6 -42 -8 Q-34 -30 -8 -25 Q10 -42 32 -22 Q60 -24 62 -2 Q80 2 74 14 Z"
                        />
                    </g>
                ))}
                <path className={classes.far} d="M0 672 Q110 590 240 650 T470 632 T600 650 V800 H0 Z" />
                <g className={classes.birds}>
                    {birds.map(({ x, y, size }) => (
                        <g key={x} transform={`translate(${x} ${y}) scale(${size})`}>
                            <path className={classes.bird} d="M-20 0 Q-10 -13 0 0 Q10 -13 20 0" />
                        </g>
                    ))}
                </g>
                {lights.map((x, index) => (
                    <circle
                        key={x}
                        className={classes.mote}
                        style={{ ...after(3 + ((index * 7) % 10) * 0.9), animationDuration: `${7 + (index % 4)}s` }}
                        cx={x}
                        cy={690}
                        r={index % 3 === 0 ? 3.4 : 2.3}
                    />
                ))}
                {people.map(({ x }, index) => (
                    <Person key={x} index={index} />
                ))}
                <g className={classes.near}>
                    <g transform={`translate(88 ${groundAt(88)})`}>
                        <path d="M-24 14 V-20 H24 V14 Z M-34 -17 L0 -47 L34 -17 Z" />
                        <rect className={classes.lamp} x="-6" y="-13" width="12" height="13" rx="1.5" />
                    </g>
                    <Palm x={134} y={groundAt(134)} size={0.62} wait={1.5} />
                    <Palm x={520} y={groundAt(520)} size={1} wait={0} />
                    <Palm x={556} y={groundAt(556)} size={0.74} wait={2.4} />
                    <path d="M0 740 Q165 698 330 698 Q495 698 660 740 V800 H0 Z" />
                </g>
            </svg>
            {children}
        </div>
    );
}
