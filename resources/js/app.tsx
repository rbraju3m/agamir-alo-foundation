import '@fontsource-variable/noto-sans-bengali';
import '@mantine/core/styles.css';
import '@mantine/dates/styles.css';
import '@mantine/notifications/styles.css';
import 'dayjs/locale/bn';
import './fonts.css';
import './app.css';

import { createInertiaApp, router, type ResolvedComponent } from '@inertiajs/react';
import { DatesProvider } from '@mantine/dates';
import { Notifications } from '@mantine/notifications';
import { createRoot } from 'react-dom/client';

import { AppearanceProvider } from './components/AppearanceProvider';
import { AppLayout } from './layouts/AppLayout';
import { locale } from './lib/i18n';
import { startInstalling } from './lib/installApp';

startInstalling();

const pages = import.meta.glob<{ default: ResolvedComponent }>('./pages/**/*.tsx');

// Signing in can change the language, and the texts are chosen while the page loads.
router.on('success', (event) => {
    if (event.detail.page.props.locale !== locale) {
        window.location.reload();
    }
});

void createInertiaApp({
    resolve: async (name) => {
        const load = pages[`./pages/${name}.tsx`];

        if (!load) {
            throw new Error(`There is no page called ${name}.`);
        }

        const page = (await load()).default;

        if (!name.startsWith('Auth/') && name !== 'Error') {
            page.layout ??= AppLayout;
        }

        return page;
    },
    setup({ el, App, props }) {
        if (el) {
            createRoot(el).render(
                <AppearanceProvider
                    // An address that does not exist answers without the usual props.
                    initial={props.initialPage.props.appearance ?? { color: 'green', mode: 'light' }}
                >
                    <Notifications position="top-right" />
                    <DatesProvider settings={{ locale, firstDayOfWeek: 0, weekendDays: [5] }}>
                        <App {...props} />
                    </DatesProvider>
                </AppearanceProvider>,
            );
        }
    },
    progress: { color: '#fbbf24' },
});
