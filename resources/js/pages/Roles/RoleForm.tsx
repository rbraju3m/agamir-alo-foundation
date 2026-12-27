import { useForm } from '@inertiajs/react';
import { Checkbox, Input, Paper, SimpleGrid, Stack, TextInput } from '@mantine/core';

import { FormModal } from '@/components/FormModal';
import { t } from '@/lib/i18n';
import { shownAbilityGroups } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';
import type { Named } from '@/types';

export type Role = Named & {
    id: number;
    is_super_admin: boolean;
    is_built_in: boolean;
    users_count: number;
    abilities: string[];
    may_edit: boolean;
};

export function RoleForm({ role, onDone }: { role: Role | null; onDone: () => void }) {
    const { can, isHidden } = useAuth();
    const form = useForm({ name: role?.name ?? '', name_bn: role?.name_bn ?? '', abilities: role?.abilities ?? [] });
    const toggleAll = (names: string[], on: boolean) => {
        const others = form.data.abilities.filter((name) => !names.includes(name));
        form.setData('abilities', on ? [...others, ...names] : others);
    };

    return (
        <FormModal
            title={role ? t('Edit role') : t('Add role')}
            size="xl"
            busy={form.processing}
            onClose={onDone}
            onSubmit={() =>
                form.submit(role ? 'put' : 'post', role ? `/roles/${role.id}` : '/roles', {
                    preserveScroll: true,
                    onSuccess: onDone,
                })
            }
        >
            <SimpleGrid cols={{ base: 1, xs: 2 }}>
                <TextInput
                    label={t('Name in Bangla')}
                    required
                    data-autofocus
                    value={form.data.name_bn}
                    onChange={(event) => form.setData('name_bn', event.currentTarget.value)}
                    error={form.errors.name_bn}
                />
                <TextInput
                    label={t('Name in English')}
                    required
                    disabled={role?.is_built_in}
                    value={form.data.name}
                    onChange={(event) => form.setData('name', event.currentTarget.value)}
                    error={form.errors.name}
                />
            </SimpleGrid>
            {/* Not a Checkbox.Group: inside one, the box of a heading never shows that all below it are ticked. */}
            <Input.Wrapper
                role="group"
                aria-label={t('What this role may do')}
                labelElement="div"
                label={t('What this role may do')}
                description={t('You can only give access that you have yourself.')}
                error={form.errors.abilities}
            >
                <SimpleGrid cols={{ base: 1, xs: 2 }} mt="xs">
                    {shownAbilityGroups(isHidden).map((group) => {
                        // "All" leaves what this user cannot give as it is.
                        const names = group.abilities.map(({ name }) => name).filter((name) => can(name));
                        const chosen = names.filter((name) => form.data.abilities.includes(name)).length;
                        const all = names.length > 0 && chosen === names.length;

                        return (
                            <Paper key={group.title} p="sm" shadow="none">
                                <Checkbox
                                    label={group.title}
                                    fw={600}
                                    checked={all}
                                    indeterminate={chosen > 0 && !all}
                                    disabled={names.length === 0}
                                    onChange={() => toggleAll(names, !all)}
                                />
                                <Stack gap="xs" mt="sm" pl="lg">
                                    {group.abilities.map(({ name, label }) => (
                                        <Checkbox
                                            key={name}
                                            label={label}
                                            checked={form.data.abilities.includes(name)}
                                            disabled={!can(name)}
                                            onChange={(event) => toggleAll([name], event.currentTarget.checked)}
                                        />
                                    ))}
                                </Stack>
                            </Paper>
                        );
                    })}
                </SimpleGrid>
            </Input.Wrapper>
        </FormModal>
    );
}
