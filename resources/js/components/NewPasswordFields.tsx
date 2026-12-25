import { PasswordInput } from '@mantine/core';

import { t } from '@/lib/i18n';

type Values = { password: string; password_confirmation: string };
type Props = {
    data: Values;
    errors: Partial<Record<keyof Values, string>>;
    onChange: (field: keyof Values, value: string) => void;
};

export function NewPasswordFields({ data, errors, onChange }: Props) {
    return (
        <>
            <PasswordInput
                label={t('New password')}
                description={t('At least 8 characters, with letters and numbers.')}
                autoComplete="new-password"
                required
                value={data.password}
                onChange={(event) => onChange('password', event.currentTarget.value)}
                error={errors.password}
            />
            <PasswordInput
                label={t('New password again')}
                autoComplete="new-password"
                required
                value={data.password_confirmation}
                onChange={(event) => onChange('password_confirmation', event.currentTarget.value)}
                error={errors.password_confirmation}
            />
        </>
    );
}
