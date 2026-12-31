import { Avatar, Checkbox, FileInput, Group } from '@mantine/core';
import { IconCamera } from '@tabler/icons-react';

import { t } from '@/lib/i18n';

type Props = {
    /** The form of the page, which has these two fields among its own. */
    form: {
        data: { photo: File | null; remove_photo: boolean };
        errors: { photo?: string };
        setData: ((field: 'photo', value: File | null) => void) & ((field: 'remove_photo', value: boolean) => void);
    };
    /** The photo that is shown now. */
    current?: string | null;
    /** Not when the photo belongs to another record, such as the member of a user. */
    removable?: boolean;
    size?: 'sm' | 'lg';
};

/** Takes or chooses the photo of a person. */
export function PhotoField({ form, current, removable = false, size = 'sm' }: Props) {
    return (
        <>
            <Group align="flex-end">
                {current && <Avatar src={current} size={64} radius="md" alt={t('Photo')} />}
                <FileInput
                    flex={1}
                    size={size}
                    label={t('Photo')}
                    description={t('PNG, JPG or WebP, up to 5 MB.')}
                    placeholder={t('Take or choose a photo')}
                    leftSection={<IconCamera size={24} aria-hidden />}
                    accept="image/png,image/jpeg,image/webp"
                    clearable
                    value={form.data.photo}
                    onChange={(photo) => form.setData('photo', photo)}
                    error={form.errors.photo}
                />
            </Group>
            {removable && (
                <Checkbox
                    label={t('Remove the photo')}
                    checked={form.data.remove_photo}
                    onChange={(event) => form.setData('remove_photo', event.currentTarget.checked)}
                />
            )}
        </>
    );
}
