/*
 * Takes the pictures of the user guide again, in Bangla and English, after a screen has changed.
 *
 *     npm run build
 *     npm install --no-save playwright-core      (once; it is not a part of the project)
 *     node scripts/guide-pictures.mjs            (or with the names of some pictures: … fee-find members)
 *
 * It needs Google Chrome, and it EMPTIES the test database (agamir_alo_test), which GuideSeeder fills with made-up
 * people. The numbers in a picture follow the order of the list here and of the steps in Guide/content.ts.
 */
import { spawn, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const root = path.resolve(import.meta.dirname ?? path.dirname(new URL(import.meta.url).pathname), '..');
const folder = path.join(root, 'resources/js/pages/Guide');
const bangla = JSON.parse(fs.readFileSync(path.join(root, 'lang/bn.json'), 'utf8'));
const php = process.env.PHP ?? 'php8.2';
const port = 8132;
const base = `http://127.0.0.1:${port}`;
const only = process.argv.slice(2);
// The real owner of the software is added on every visit to the sign-in page, and must not be in a picture.
const owner = ['owner_name', 'owner_email'].map((key) => {
    const found = fs.readFileSync(path.join(root, 'config/foundation.php'), 'utf8').match(new RegExp(`'${key}' => '([^']+)'`));
    if (!found) throw new Error(`config/foundation.php has no ${key}, so it cannot be hidden.`);

    return found[1];
});
const { chromium } = await import(process.env.PLAYWRIGHT ?? 'playwright-core');

const settings = (language) => ({
    ...process.env,
    APP_ENV: 'local',
    APP_DEBUG: 'true',
    APP_LOCALE: language,
    APP_URL: base,
    DB_CONNECTION: 'mysql',
    DB_DATABASE: 'agamir_alo_test',
    CACHE_STORE: 'array',
    SESSION_DRIVER: 'file',
    SESSION_COOKIE: 'guide',
    SESSION_DOMAIN: '',
    SESSION_SECURE_COOKIE: 'false',
    MAIL_MAILER: 'array',
    QUEUE_CONNECTION: 'sync',
    PHP_CLI_SERVER_WORKERS: '6',
});

/** Every picture: the page, what is done there first, and what the numbers point at. */
const pictures = (t) => {
    const button = (page, text) => page.getByRole('button', { name: t(text), exact: true });
    const link = (page, text) => page.getByRole('link', { name: t(text), exact: true });
    const field = (page, text) => page.locator('form').getByLabel(t(text));
    const submit = (page) => page.locator('form button[type=submit]');
    const tile = (page, text) => page.locator('form label', { hasText: text }).first();
    const form = (page) => page.locator('form');
    // The form takes no second tap for a moment, against double taps.
    const next = async (page) => {
        await page.waitForTimeout(700);
        await submit(page).click();
        await page.waitForTimeout(250);
    };
    const firstMember = (page) => button(page, 'Take fee').or(page.getByRole('button', { name: `${t('Take fee')}:` }));
    const cash = t.language === 'bn' ? 'হাতে নগদ' : 'Cash in hand';
    const takeFee = async (page, steps = 0) => {
        await firstMember(page).nth(1).click();
        if (steps > 0) {
            await tile(page, t('All that is unpaid')).click();
            await next(page);
        }
        if (steps > 1) {
            await tile(page, cash).click();
            await next(page);
        }
        if (steps > 2) {
            await next(page);
        }
    };
    const write = async (page, category, steps = 0, party = t.language === 'bn' ? 'মাহবুব আলম' : 'Mahbub Alam') => {
        await field(page, 'Amount').first().fill(t.language === 'bn' ? '৫০০' : '500');
        await tile(page, category).click();
        if (steps > 0) {
            await next(page);
            await form(page).locator('input[maxlength="150"]').fill(party);
        }
        if (steps > 1) {
            await next(page);
            await tile(page, cash).click();
            await next(page);
        }
    };
    const donation = t.language === 'bn' ? 'সাধারণ অনুদান' : 'General Donation';
    const medical = t.language === 'bn' ? 'চিকিৎসা সহায়তা' : 'Medical Assistance';
    const card = (page, text) => page.locator('main .mantine-Paper-root', { hasText: t(text) }).first();
    const order = (page) => page.locator('main').getByRole('combobox', { name: t('Order of the list') });
    // The panel in which someone decides about what waits.
    const panel = (page) => page.getByRole('dialog');
    // Its name also says how many are new.
    const bell = (page) => page.locator('header').getByRole('button', { name: new RegExp(`^${t('Notifications')}`) });
    const check = async (page) => {
        await page.locator('main button:visible', { hasText: t('Check') }).first().click();
        await button(panel(page), 'Approve').waitFor();
    };
    const inputs = (page) => page.locator('main input:visible');
    const summary = (page) => form(page).locator('dl').locator('..');
    const bar = (page) => page.getByRole('navigation', { name: t('Main pages') });
    // Lines of a table, or the short lines that stand there on a phone.
    const rows = (page) => page.locator('main tbody tr:visible, main [data-row]:visible');

    return {
        'sign-in': { guest: true, url: '/login', height: 880, marks: (p) => [p.locator('[autocomplete=username]'), p.locator('[autocomplete=current-password]'), button(p, 'Show the password'), p.getByText(t('Stay signed in')), button(p, 'Sign in'), p.locator('a[href^="tel:"]')] },
        home: { url: '/dashboard', marks: (p) => [p.locator('main section a').first(), p.locator('header').getByRole('button', { name: t('Search') }).first(), bell(p), p.locator('header [aria-haspopup=menu]').last(), button(p, 'Help'), bar(p).locator('a').first(), bar(p).locator('button').last()] },
        'home-computer': { url: '/dashboard', width: 1280, height: 720, marks: (p) => [p.locator('nav a').nth(1), p.locator('header').getByRole('button', { name: t('Search') }).first(), p.locator('header').getByRole('button', { name: t.language === 'bn' ? 'English' : 'বাংলা' }), p.locator('header [aria-haspopup=menu]').last()] },
        notices: { url: '/dashboard', height: 760, first: async (p) => { await bell(p).click(); await link(panel(p), 'See all notifications').waitFor(); }, marks: (p) => [null, panel(p).locator('[data-unread]').first(), null, button(panel(p), 'Mark all as read'), link(panel(p), 'See all notifications')] },
        account: { url: '/account', height: 900, marks: (p) => [button(p, 'Change password'), card(p, 'Your details'), button(p, 'Change photo'), card(p, 'Colours')] },
        'fee-find': { url: '/fees/collection', marks: (p) => [p.getByPlaceholder(t('Search by name or number')), firstMember(p).nth(1)] },
        'fee-amount': { url: '/fees/collection', height: 600, first: (p) => takeFee(p), marks: (p) => [tile(p, t('One month')), tile(p, t('All that is unpaid')), tile(p, t('Another amount')), submit(p)] },
        'fee-place': { url: '/fees/collection', height: 960, first: async (p) => { await takeFee(p, 1); await tile(p, cash).click(); }, marks: (p) => [form(p).locator('label', { has: p.locator('input') }).first(), tile(p, cash), submit(p)] },
        'fee-check': { url: '/fees/collection', height: 860, first: (p) => takeFee(p, 2), marks: (p) => [summary(p), tile(p, t('Yesterday')), button(p, 'Previous step'), submit(p)] },
        'fee-done': { last: true, url: '/fees/collection', height: 700, first: (p) => takeFee(p, 3), marks: (p) => [p.getByRole('dialog').locator('a', { hasText: t('Send on WhatsApp') }), p.getByRole('dialog').locator('a, button', { hasText: t('See the receipt') }), p.getByRole('dialog').locator('a, button', { hasText: t('Take from someone else') })] },
        'fee-several': { url: '/fees/collection', height: 900, first: (p) => button(p, 'Take from several members').click(), marks: (p) => [field(p, 'Date').first(), field(p, 'Received in account').first(), field(p, 'How was it paid?').first(), form(p).locator('input[inputmode=decimal]').first()] },
        'income-amount': { url: '/transactions?add=income', height: 640, first: (p) => write(p, donation), marks: (p) => [field(p, 'Amount').first(), tile(p, donation), submit(p)] },
        'income-who': { url: '/transactions?add=income', height: 740, first: (p) => write(p, donation, 1), marks: (p) => [tile(p, t('Someone else')), form(p).locator('input[maxlength="150"]'), tile(p, t('Today'))] },
        'income-check': { url: '/transactions?add=income', height: 900, first: (p) => write(p, donation, 2), marks: (p) => [summary(p), form(p).locator('label', { has: p.locator('input[type=radio]') }).last(), button(p, 'More details (not required)'), submit(p)] },
        'expense-amount': { url: '/transactions?add=expense', height: 1000, first: (p) => write(p, medical), marks: (p) => [field(p, 'Amount').first(), tile(p, medical), submit(p)] },
        'expense-check': { url: '/transactions?add=expense', height: 900, first: (p) => write(p, medical, 2, t.language === 'bn' ? 'সেবা ফার্মেসি' : 'Seba Pharmacy'), marks: (p) => [summary(p), button(p, 'More details (not required)'), submit(p)] },
        entries: { url: '/transactions', height: 900, marks: (p) => [p.getByRole('radiogroup').first(), p.getByPlaceholder(t('Name, number or description')), p.locator('main').getByRole('combobox', { name: t('Period') }), button(p, 'More filters'), rows(p).first()] },
        receipt: { url: '/transactions?type=income', height: 900, first: async (p) => { await rows(p).first().locator('a').first().click(); await link(p, 'Receipt').click(); await p.waitForURL('**/receipt'); }, marks: (p) => [link(p, 'Send on WhatsApp'), button(p, 'Print'), link(p, 'Back')] },
        fees: { url: '/fees', height: 900, marks: (p) => [card(p, 'Unpaid monthly fees'), p.getByPlaceholder(t('Search by name, number or mobile')), order(p), rows(p).first().locator('a').first(), rows(p).first().locator('a[href*="collection"]'), rows(p).first().locator('a[href^="tel:"]')] },
        'fee-member': { url: '/fees', height: 900, first: async (p) => { await rows(p).first().locator('a').first().click(); await p.waitForURL('**/fees/members/*'); }, marks: (p) => [card(p, 'Owes now'), p.locator('main [data-state]').first()] },
        members: { url: '/members', height: 860, marks: (p) => [p.locator('main label', { hasText: t('Active') }).or(p.locator('main button', { hasText: t('Active') })).first(), p.getByPlaceholder(t('Search by name, number or mobile')), order(p), p.locator('main a[href*="/members/"]').first(), p.getByRole('button', { name: t.language === 'bn' ? /– মেনু$/ : /^Menu of/ }).first()] },
        'member-form': { url: '/members?add=1', height: 800, marks: (p) => [field(p, 'Name in Bangla').first(), field(p, 'Mobile number').first(), form(p).locator('label', { has: p.locator('input[type=radio]') }).first(), form(p).getByText(t('Take or choose a photo')), button(p, 'More details (not required)'), submit(p)] },
        member: { url: '/members/1', height: 820, marks: (p) => [link(p.locator('main'), 'Take fee'), link(p, 'Call'), link(p, 'Fee history'), button(p.locator('main'), 'More'), p.getByRole('tablist')] },
        'approve-expense': { url: '/transactions?stage=waiting', height: 760, first: check, marks: (p) => [null, panel(p).getByText('৳').first(), button(panel(p), 'Approve'), button(panel(p), 'Return')] },
        'approve-member': { url: '/members?status=pending', height: 760, first: check, marks: (p) => [null, button(panel(p), 'Approve'), button(panel(p), 'Reject')] },
        reversal: { url: '/transactions?type=income', height: 760, first: async (p) => { await rows(p).first().locator('a').first().click(); await p.waitForURL(/transactions\/\d+$/); }, marks: (p) => [button(p, 'Ask for a reversal')] },
        accounts: { url: '/accounts', height: 760, marks: (p) => [card(p, 'Money in all accounts'), p.locator('main .mantine-Paper-root').nth(1), link(p, 'Statement').first()] },
        compare: { url: '/accounts/1/statement', height: 640, first: (p) => button(p, 'Compare balance').click(), marks: (p) => [null, field(p, 'Statement or counted cash').first(), field(p, 'Reason').first()] },
        transfer: { url: '/transactions', height: 860, first: (p) => button(p, 'Move money').click(), marks: (p) => [field(p, 'From account').first(), field(p, 'To account').first(), field(p, 'Amount').first()] },
        people: { url: '/beneficiaries', height: 620, marks: (p) => [button(p, 'Add person'), p.getByPlaceholder(t('Type a name or mobile')), rows(p).first().locator('a').first()] },
        report: { url: '/reports/finance/statement', height: 860, marks: (p) => [button(p, 'This year'), p.locator('main a[href="/reports/finance"]').first(), button(p, 'View PDF'), p.locator('main button', { hasText: t('Download') }).first()] },
        'share-month': { url: '/reports/finance/monthly', height: 1240, first: async (p) => { await button(p, 'Share a month').click(); await p.getByRole('dialog').locator('img').waitFor(); }, marks: (p) => [p.getByRole('dialog').getByRole('combobox'), p.getByRole('dialog').getByText(t('Show the cash at month end')), p.getByRole('dialog').locator('img'), p.getByRole('dialog').getByRole('link', { name: t('Save the picture') })] },
        committee: { url: '/committees/1', height: 900, marks: (p) => [button(p, 'Add member'), inputs(p).first(), button(p, 'Start committee')] },
        advisors: { url: '/advisors', height: 640, marks: (p) => [p.getByRole('tab').last(), p.locator('main a[href*="/members/"]').first()] },
        team: { url: '/teams/1', height: 900, marks: (p) => [button(p, 'Add member'), button(p, 'Activate'), rows(p).first()] },
        users: { url: '/users', height: 760, marks: (p) => [button(p, 'Add user'), rows(p).first()] },
        'user-form': { url: '/users', height: 1060, first: (p) => button(p, 'Add user').click(), marks: (p) => [field(p, 'Linked member').first(), field(p, 'Mobile number').first(), field(p, 'Temporary password').first(), form(p).locator('input[type=checkbox]').nth(2).locator('xpath=ancestor::*[contains(@class,"mantine-Checkbox-root")]')] },
        roles: { url: '/roles', height: 860, marks: (p) => [button(p, 'Add role'), p.getByText(t.language === 'bn' ? /^ব্যবহারকারী:/ : /^Users:/).nth(1), p.getByRole('button', { name: `${t('Edit')}:` }).first()] },
        import: { url: '/imports/members', height: 860, marks: (p) => [link(p, 'Empty Excel file'), button(p, 'Upload')] },
        'fee-rates': { url: '/setup/fees', height: 900, marks: (p) => [card(p, 'When fees are charged'), button(p, 'Add rate'), p.locator('main').getByText('৳').first()] },
        foundation: { url: '/settings', height: 1000, marks: (p) => [button(p, 'Edit').first(), p.getByText(t.language === 'bn' ? '০১৭০০০০০০০০' : '01700000000').first(), card(p, 'Parts in use')] },
        'sign-ins': { url: '/sign-ins', height: 760, marks: (p) => [inputs(p).first(), rows(p).first().locator('td').nth(1), rows(p).first().locator('a').first()] },
        log: { url: '/audit-log', height: 860, marks: (p) => [inputs(p).first(), inputs(p).nth(3), rows(p).first()] },
    };
};

/** Puts made-up words in place of the owner's name and email. No picture is taken when one of them is still there. */
const hideOwner = async (page, name) => {
    await page.evaluate(
        ([real, shown]) => {
            const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
            while (walker.nextNode()) {
                real.forEach((text, index) => {
                    walker.currentNode.data = walker.currentNode.data.replaceAll(text, shown[index]);
                });
            }
        },
        [owner, [name, 'owner@example.org']],
    );
    const text = (await page.evaluate(() => document.body.innerText)).toLowerCase();
    if (owner.some((one) => text.includes(one.toLowerCase()))) throw new Error('the owner of the software can be seen');
};

/** Draws the numbers over the page. They stand at the right corner of what they point at, and never outside the picture. */
const number = (page, boxes) =>
    page.evaluate((all) => {
        const layer = document.createElement('div');
        layer.style.cssText = 'position:absolute;inset:0;z-index:99999;pointer-events:none;height:0';
        all.forEach((box) => {
            const at = { x: box.x + scrollX, y: box.y + scrollY };
            const frame = document.createElement('div');
            frame.style.cssText = `position:absolute;left:${at.x - 3}px;top:${at.y - 3}px;width:${box.width + 6}px;height:${box.height + 6}px;border:3px solid #d9480f;border-radius:12px;box-sizing:border-box`;
            const badge = document.createElement('div');
            badge.textContent = box.label;
            // On the right, because words start on the left.
            const left = Math.min(at.x + box.width - 5, document.documentElement.clientWidth - 32);
            badge.style.cssText = `position:absolute;left:${left}px;top:${Math.max(at.y - 16, 2)}px;width:30px;height:30px;border-radius:50%;background:#d9480f;color:#fff;font:700 18px/26px var(--mantine-font-family);text-align:center;border:2px solid #fff;box-sizing:border-box;box-shadow:0 1px 4px #0006`;
            layer.append(frame, badge);
        });
        document.body.append(layer);
    }, boxes);

/** Chrome itself turns the picture into WebP, which is a fifth of the size of a PNG. */
const small = (page, png) =>
    page.evaluate(async (data) => {
        const image = new Image();
        image.src = `data:image/png;base64,${data}`;
        await image.decode();
        const canvas = document.createElement('canvas');
        canvas.width = image.width;
        canvas.height = image.height;
        canvas.getContext('2d').drawImage(image, 0, 0);

        return canvas.toDataURL('image/webp', 0.8).split(',')[1];
    }, png.toString('base64'));

const sizesFile = path.join(folder, 'pictures.json');
const sizes = fs.existsSync(sizesFile) ? JSON.parse(fs.readFileSync(sizesFile, 'utf8')) : {};
const failed = [];

async function take(browser, language) {
    const seeded = spawnSync(php, ['artisan', 'db:seed', '--class=GuideSeeder', '--force'], { cwd: root, env: settings(language), encoding: 'utf8' });

    if (seeded.status !== 0) {
        throw new Error(seeded.stdout + seeded.stderr);
    }

    const translate = Object.assign((text) => (language === 'bn' ? (bangla[text] ?? text) : text), { language });
    const all = Object.entries(pictures(translate)).filter(([name]) => only.length === 0 || only.includes(name));
    const look = { deviceScaleFactor: 2, locale: language === 'bn' ? 'bn-BD' : 'en-GB', timezoneId: 'Asia/Dhaka', reducedMotion: 'reduce' };
    const first = await browser.newContext(look);
    const page = await first.newPage();
    await page.goto(`${base}/login`);
    await page.fill('[autocomplete=username]', '01700000001');
    await page.fill('[autocomplete=current-password]', 'password1');
    await page.click('button[type=submit]');
    await page.waitForURL('**/dashboard');
    const signedIn = await first.storageState();
    const blank = await first.newPage();
    fs.mkdirSync(path.join(folder, 'pictures', language), { recursive: true });

    const shoot = async ([name, picture]) => {
        const width = picture.width ?? 390;
        const context = await browser.newContext({ ...look, viewport: { width, height: picture.height ?? 844 }, isMobile: width < 700, hasTouch: width < 700, storageState: picture.guest ? undefined : signedIn });
        const page = await context.newPage();
        page.setDefaultTimeout(8000);

        try {
            if (picture.guest && language === 'en') {
                await page.goto(base + picture.url);
                await page.getByText('English').first().click();
                await page.waitForTimeout(1000);
            }
            await page.goto(base + picture.url);
            await page.waitForTimeout(500);
            await picture.first?.(page);
            await page.waitForTimeout(500);
            await page.evaluate(() => document.activeElement?.blur());
            await hideOwner(page, language === 'bn' ? 'তানভীর আহমেদ' : 'Tanvir Ahmed');
            const boxes = [];
            for (const [index, mark] of picture.marks(page).entries()) {
                // A step that is done on the page before has nothing to point at here.
                if (mark === null) continue;
                const box = await mark.boundingBox();
                if (!box) throw new Error(`nothing to point at for number ${index + 1}`);
                boxes.push({ ...box, label: language === 'bn' ? '০১২৩৪৫৬৭৮৯'[index + 1] : String(index + 1) });
            }
            await number(page, boxes);
            const png = await page.screenshot({ fullPage: picture.full ?? false });
            fs.writeFileSync(path.join(folder, 'pictures', language, `${name}.webp`), Buffer.from(await small(blank, png), 'base64'));
            sizes[name] = { ...sizes[name], [language]: [png.readUInt32BE(16) / 2, png.readUInt32BE(20) / 2] };
        } catch (error) {
            failed.push(`${language} ${name}: ${error.message.split('\n').slice(0, 4).join(' ')}`);
            if (process.env.DEBUG_PICTURES) await page.screenshot({ path: path.join(process.env.DEBUG_PICTURES, `${language}-${name}.png`) });
        } finally {
            await context.close();
        }
    };

    // Five at a time. What saves something comes after the others, so that it does not show in their pictures.
    const waiting = all.filter(([, picture]) => !picture.last);
    await Promise.all(Array.from({ length: 5 }, async () => { while (waiting.length > 0) await shoot(waiting.shift()); }));
    for (const one of all.filter(([, picture]) => picture.last)) await shoot(one);
    await first.close();
}

const server = spawn(php, ['-S', `127.0.0.1:${port}`, '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'], { cwd: path.join(root, 'public'), env: settings('bn'), stdio: 'ignore', detached: true });
const browser = await chromium.launch({ channel: 'chrome' });

try {
    await new Promise((resolve) => setTimeout(resolve, 1000));
    for (const language of ['bn', 'en']) await take(browser, language);
    fs.writeFileSync(sizesFile, `${JSON.stringify(Object.fromEntries(Object.entries(sizes).sort(([a], [b]) => a.localeCompare(b))), null, 4)}\n`);
} finally {
    await browser.close();
    process.kill(-server.pid);
}

if (failed.length > 0) {
    console.error(failed.join('\n'));
    process.exitCode = 1;
}
console.log(`${Object.keys(sizes).length} pictures in both languages.`);
