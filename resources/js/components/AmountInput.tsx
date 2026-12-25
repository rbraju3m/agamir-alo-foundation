import { TextInput, type TextInputProps } from '@mantine/core';

/** Taka, typed with Bangla or English digits. It stays text all the way, so no amount is ever rounded. */
export function AmountInput(props: TextInputProps) {
    return <TextInput inputMode="decimal" autoComplete="off" leftSection="৳" placeholder="0" {...props} />;
}
