import { locale } from './i18n';

/** Something that was found and opened. */
export type Recent = { kind: string; label: string; hint?: string; href: string };

const PREFIX = 'recent.';
const MOST = 6;
/** For each person and language, and only until the browser is closed: phones are shared. */
const keyOf = (user: number) => `${PREFIX}${user}.${locale}`;

export function recentOf(user: number): Recent[] {
    try {
        return JSON.parse(sessionStorage.getItem(keyOf(user)) ?? '[]') as Recent[];
    } catch {
        return [];
    }
}

export function remember(user: number, { kind, label, hint, href }: Recent) {
    const others = recentOf(user).filter((item) => item.href !== href);

    try {
        const items = [{ kind, label, hint, href }, ...others].slice(0, MOST);
        sessionStorage.setItem(keyOf(user), JSON.stringify(items));
    } catch {
        // A browser that keeps nothing still finds everything.
    }
}

/** After signing out, so that no names stay behind for the next person. */
export function forgetRecent() {
    try {
        Object.keys(sessionStorage)
            .filter((key) => key.startsWith(PREFIX))
            .forEach((key) => sessionStorage.removeItem(key));
    } catch {
        // Nothing was kept.
    }
}
