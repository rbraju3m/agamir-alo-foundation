import { VisuallyHidden } from '@mantine/core';
import { useReducedMotion } from '@mantine/hooks';
import { useEffect, useState } from 'react';

import { formatMoney } from '@/lib/i18n';
import { fromPaisa, toPaisa } from '@/lib/money';

const TIME = 900;
/** What was shown last, so that it counts on from there after money came in, and not from zero on each visit. */
let before = 0;

/** An amount that counts up to what it is. */
export function CountUp({ amount }: { amount: string }) {
    // Less than nothing is not counted, only shown.
    const end = toPaisa(amount) ?? 0;
    const still = useReducedMotion(undefined, { getInitialValueInEffect: false });
    const [shown, setShown] = useState(still ? end : before);

    useEffect(() => {
        const start = before;
        const from = performance.now();
        let frame = 0;

        if (still || start === end) {
            before = end;

            return;
        }

        const step = (now: number) => {
            const part = Math.min(1, Math.max(0, now - from) / TIME);
            // Whole taka on the way, and exactly the amount at the end.
            setShown(part === 1 ? end : Math.round(((end - start) * (1 - (1 - part) ** 3) + start) / 100) * 100);

            if (part < 1) {
                frame = requestAnimationFrame(step);
            } else {
                before = end;
            }
        };
        frame = requestAnimationFrame(step);

        return () => cancelAnimationFrame(frame);
    }, [end, still]);

    return (
        <>
            <span aria-hidden>{still || shown === end ? formatMoney(amount) : formatMoney(fromPaisa(shown))}</span>
            <VisuallyHidden>{formatMoney(amount)}</VisuallyHidden>
        </>
    );
}
