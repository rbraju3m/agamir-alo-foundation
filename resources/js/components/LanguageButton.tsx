import { router } from '@inertiajs/react';
import { Button } from '@mantine/core';
import { IconLanguage } from '@tabler/icons-react';

import { locale } from '@/lib/i18n';

export function LanguageButton() {
    const other = locale === 'bn' ? 'en' : 'bn';

    return (
        <Button
            variant="subtle"
            size="compact-md"
            lang={other}
            leftSection={<IconLanguage size={18} aria-hidden />}
            onClick={() => router.put('/locale', { locale: other }, { preserveScroll: true })}
        >
            {other === 'bn' ? 'বাংলা' : 'English'}
        </Button>
    );
}
