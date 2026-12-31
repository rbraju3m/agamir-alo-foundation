import { useForm } from '@inertiajs/react';
import { Alert, Checkbox, PasswordInput, SimpleGrid, Stack, Text, TextInput } from '@mantine/core';

import { FormModal } from '@/components/FormModal';
import { MemberSelect, type FoundMember } from '@/components/MemberSelect';
import { PhotoField } from '@/components/PhotoField';
import { nameOf, t } from '@/lib/i18n';
import { shownAbilityGroups } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';
import type { MemberSummary, Named } from '@/types';

export type User = {
    id: number;
    name: string;
    email: string | null;
    mobile: string | null;
    member: MemberSummary | null;
    /** Their own, or else the one of the member. */
    photo: string | null;
    has_own_photo: boolean;
    is_active: boolean;
    roles: (Named & { id: number })[];
    may_manage: boolean;
    is_owner: boolean;
};

export type RoleChoice = Named & { id: number; may_give: boolean; is_super_admin: boolean; abilities: string[] };

type Props = {
    user: User | null;
    roles: RoleChoice[];
    onDone: () => void;
    /** A new account for this member. */
    member?: FoundMember;
};

export function UserForm({ user, roles, onDone, member }: Props) {
    const { user: viewer } = useAuth();
    const own = user !== null && user.id === viewer?.id;
    const form = useForm({
        name: user?.name ?? (member ? nameOf(member) : ''),
        email: user?.email ?? member?.email ?? '',
        mobile: user?.mobile ?? member?.mobile ?? '',
        member_id: user?.member?.id ?? member?.id ?? null,
        password: '',
        roles: user?.roles.map((role) => String(role.id)) ?? [],
        photo: null as File | null,
        remove_photo: false,
    });
    // A photo can only be sent with POST, and a form with a file leaves out an empty list.
    form.transform((data) => ({
        ...data,
        roles: data.roles.length > 0 ? data.roles : '',
        ...(user && { _method: 'put' }),
    }));

    return (
        <FormModal
            title={user ? t('Edit user') : member ? t('Give a login account') : t('Add user')}
            busy={form.processing}
            onClose={onDone}
            onSubmit={() =>
                form.post(user ? `/users/${user.id}` : '/users', { preserveScroll: true, onSuccess: onDone })
            }
        >
            {user?.is_owner && (
                <Alert color="gray">
                    {t('This is the account of the software owner. Its email, roles and access always stay.')}
                </Alert>
            )}
            <MemberSelect
                label={t('Linked member')}
                description={t('If this user is also a member of the foundation.')}
                all
                initial={user?.member ?? member}
                onFound={(found) =>
                    // Only what is still empty.
                    form.setData((data) => ({
                        ...data,
                        member_id: found.id,
                        name: data.name || nameOf(found),
                        mobile: data.mobile || (found.mobile ?? ''),
                        email: data.email || (found.email ?? ''),
                    }))
                }
                value={form.data.member_id}
                onChange={(id) => form.setData('member_id', id)}
                error={form.errors.member_id}
            />
            <TextInput
                label={t('Name')}
                required
                data-autofocus
                value={form.data.name}
                onChange={(event) => form.setData('name', event.currentTarget.value)}
                error={form.errors.name}
            />
            <SimpleGrid cols={{ base: 1, xs: 2 }}>
                <TextInput
                    label={t('Mobile number')}
                    inputMode="tel"
                    value={form.data.mobile}
                    onChange={(event) => form.setData('mobile', event.currentTarget.value)}
                    error={form.errors.mobile}
                />
                <TextInput
                    label={t('Email')}
                    type="email"
                    disabled={user?.is_owner}
                    value={form.data.email}
                    onChange={(event) => form.setData('email', event.currentTarget.value)}
                    error={form.errors.email}
                />
            </SimpleGrid>
            <PhotoField form={form} current={user?.photo} removable={user?.has_own_photo} />
            {!own && (
                <PasswordInput
                    label={user ? t('New temporary password') : t('Temporary password')}
                    description={
                        user
                            ? t('Leave empty to keep the current one. A new one signs the user out.')
                            : t('The user must choose their own password at the first sign-in.')
                    }
                    autoComplete="new-password"
                    required={!user}
                    value={form.data.password}
                    onChange={(event) => form.setData('password', event.currentTarget.value)}
                    error={form.errors.password}
                />
            )}
            <Checkbox.Group
                label={t('Roles')}
                description={own ? t('You cannot change your own roles.') : undefined}
                value={form.data.roles}
                onChange={(value) => form.setData('roles', value)}
                error={form.errors.roles}
            >
                <SimpleGrid cols={{ base: 1, xs: 2 }} mt="xs">
                    {roles
                        // Only the owner is a Super Admin. From anyone else who has the role, it can only be taken.
                        .filter((role) => !role.is_super_admin || user?.roles.some(({ id }) => id === role.id))
                        .map((role) => (
                            <Checkbox
                                key={role.id}
                                value={String(role.id)}
                                label={nameOf(role)}
                                disabled={own || !(role.may_give || (role.is_super_admin && viewer?.is_super_admin))}
                            />
                        ))}
                </SimpleGrid>
            </Checkbox.Group>
            {!own && <Access roles={roles.filter((role) => form.data.roles.includes(String(role.id)))} />}
        </FormModal>
    );
}

/** What the chosen roles allow together, so that nobody has to look it up. */
function Access({ roles }: { roles: RoleChoice[] }) {
    const { isHidden } = useAuth();

    if (roles.some((role) => role.is_super_admin)) {
        return <Alert color="orange">{t('A Super Admin may do everything.')}</Alert>;
    }

    const held = new Set(roles.flatMap((role) => role.abilities));
    const groups = shownAbilityGroups(isHidden)
        .map(({ title, abilities }) => ({ title, labels: abilities.filter(({ name }) => held.has(name)) }))
        .filter(({ labels }) => labels.length > 0);

    return (
        <Alert color="gray" title={t('What this user may do')}>
            {groups.length === 0 ? (
                <Text size="sm">{t('Only sign in and see the dashboard and their own account. Choose a role.')}</Text>
            ) : (
                <Stack gap={4}>
                    {groups.map(({ title, labels }) => (
                        <Text key={title} size="sm">
                            <b>{title}:</b> {labels.map(({ label }) => label).join(', ')}
                        </Text>
                    ))}
                </Stack>
            )}
        </Alert>
    );
}
