/** What someone typed, in whole paisa, or null when it is not an amount. The server reads it the same way and decides. */
export function toPaisa(typed: string): number | null {
    const clean = typed.replace(/[০-৯]/g, (digit) => String('০১২৩৪৫৬৭৮৯'.indexOf(digit))).replace(/[৳,\s]/g, '');
    const parts = /^(\d{1,11})(?:\.(\d{1,2}))?$/.exec(clean);

    return parts ? Number(parts[1]) * 100 + Number((parts[2] ?? '').padEnd(2, '0')) : null;
}

export const fromPaisa = (paisa: number) => `${Math.floor(paisa / 100)}.${String(paisa % 100).padStart(2, '0')}`;
