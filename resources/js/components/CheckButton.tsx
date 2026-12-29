import { Button } from '@mantine/core';
import { IconEyeCheck } from '@tabler/icons-react';

import { t } from '@/lib/i18n';

/** Opens the panel in which someone decides about what waits. `of` is its name, for a screen reader. */
export function CheckButton({ of, onClick }: { of: string; onClick: () => void }) {
    return (
        <Button
            className="no-print"
            leftSection={<IconEyeCheck size={20} aria-hidden />}
            aria-label={`${t('Check')}: ${of}`}
            onClick={onClick}
        >
            {t('Check')}
        </Button>
    );
}
