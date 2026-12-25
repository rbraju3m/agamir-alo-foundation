import { ActionIcon, Tooltip } from '@mantine/core';
import { useFullscreenDocument } from '@mantine/hooks';
import { IconMaximize, IconMinimize } from '@tabler/icons-react';

import { t } from '@/lib/i18n';

/** Not shown where the browser cannot do it, such as on an iPhone. */
export function FullScreenButton() {
    const { toggle, fullscreen } = useFullscreenDocument();
    const label = fullscreen ? t('Leave full screen') : t('Full screen');

    if (!document.fullscreenEnabled) {
        return null;
    }

    return (
        <Tooltip label={label}>
            <ActionIcon variant="subtle" size="lg" aria-label={label} onClick={() => void toggle()}>
                {fullscreen ? <IconMinimize size={20} /> : <IconMaximize size={20} />}
            </ActionIcon>
        </Tooltip>
    );
}
