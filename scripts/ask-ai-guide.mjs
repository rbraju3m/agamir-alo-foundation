/*
 * Sends the user guide (pages/Guide/content.ts) to the "Ask AI" program on Cloudflare, which answers from it alone.
 * Run it on your own computer after the guide or the name of a button has changed:
 *
 *     npm run ask-ai:guide -- --show      shows what would be sent, and sends nothing
 *     npm run ask-ai:guide
 *
 * It reads ASK_AI_URL and ASK_AI_TOKEN from .env.
 */
import fs from 'node:fs';
import path from 'node:path';

import { createServer } from 'vite';

const root = path.resolve(import.meta.dirname, '..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const bangla = JSON.parse(read('lang/bn.json'));
/** As many as the search model takes at once. */
const AT_ONCE = 10;

const vite = await createServer({
    configFile: false,
    root,
    logLevel: 'error',
    appType: 'custom',
    server: { middlewareMode: true, hmr: false, ws: false, watch: null },
    optimizeDeps: { noDiscovery: true },
});
const { topics } = await vite.ssrLoadModule('/resources/js/pages/Guide/content.ts');
await vite.close();

// The names in the menu, by the address of the page.
const menu = Object.fromEntries(
    [...read('resources/js/lib/nav.ts').matchAll(/label: t\('([^']+)'\),(?:\s*short: [^,]+,)?\s*href: '([^'?]+)'/g)].map(
        ([, label, href]) => [href, label],
    ),
);

const blocksIn = (language) => {
    const button = (key) => (language === 'bn' ? bangla[key] : key);
    const say = (words) => words[language].replace(/\{([^}]+)\}/g, (_, key) => `"${button(key)}"`);

    return topics.flatMap((topic) =>
        topic.parts.map((part) => {
            const abilities = [...(topic.abilities ?? []), ...(part.abilities ?? [])];
            const lines = [
                `Subject: ${say(topic.title)}${part.title ? `: ${say(part.title)}` : ''}`,
                topic.href && `Page: ${menu[topic.href] ? `"${button(menu[topic.href])}" in the menu, address ` : ''}${topic.href}`,
                abilities.length > 0 && 'A permission is needed. Whoever does not see this page or button asks an administrator.',
                abilities.some((ability) => /^(activities|meetings)\./.test(ability)) &&
                    'This part of the application can be switched off, and then nobody sees it.',
                say(topic.intro),
                ...part.steps.map((step, index) => `${index + 1}. ${say(step)}`),
                ...(topic.notes ?? []).map((note) => `Note: ${say(note)}`),
            ];

            return { topic: topic.id, title: say(topic.title), text: lines.filter(Boolean).join('\n') };
        }),
    );
};

const guide = { bn: blocksIn('bn'), en: blocksIn('en') };

if (process.argv.includes('--show')) {
    for (const [language, blocks] of Object.entries(guide)) {
        const longest = Math.max(...blocks.map(({ text }) => Buffer.byteLength(text)));
        console.log(`${language}: ${blocks.length} blocks, the longest has ${longest} bytes. The first:\n\n${blocks[0].text}\n`);
    }

    process.exit();
}

process.loadEnvFile(path.join(root, '.env'));
const { ASK_AI_URL: url, ASK_AI_TOKEN: token } = process.env;

if (!url || !token) {
    console.error('Write ASK_AI_URL and ASK_AI_TOKEN in .env first. See workers/ask-ai/README.md.');
    process.exit(1);
}

for (const [language, blocks] of Object.entries(guide)) {
    for (let from = 0; from < blocks.length; from += AT_ONCE) {
        const response = await fetch(`${url.replace(/\/$/, '')}/guide`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Authorization: `Bearer ${token}` },
            body: JSON.stringify({
                language,
                from,
                last: from + AT_ONCE >= blocks.length,
                blocks: blocks.slice(from, from + AT_ONCE),
            }),
        });

        if (!response.ok) {
            console.error(`Cloudflare answered ${response.status}: ${await response.text()}`);
            process.exit(1);
        }
    }

    console.log(`${language}: ${blocks.length} blocks sent.`);
}

console.log('Cloudflare needs about a minute before it answers from the new guide.');
