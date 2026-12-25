import { ActionIcon, Button, Group, List, Paper, SimpleGrid, Text, Title, Tooltip } from '@mantine/core';
import { IconPencil, IconPlus, IconTrash } from '@tabler/icons-react';
import { useState } from 'react';

import { ConfirmModal } from '@/components/ConfirmModal';
import { PageHeader } from '@/components/PageHeader';
import { formatNumber, nameOf, t } from '@/lib/i18n';
import { shownAbilityGroups } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';

import { RoleForm, type Role } from './RoleForm';

export default function Roles({ roles }: { roles: Role[] }) {
    const [editing, setEditing] = useState<Role | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Role | null>(null);

    return (
        <>
            <PageHeader title={t('Roles and permissions')} section={t('Administration')}>
                <Button leftSection={<IconPlus size={18} aria-hidden />} onClick={() => setEditing('new')}>
                    {t('Add role')}
                </Button>
            </PageHeader>
            <SimpleGrid cols={{ base: 1, sm: 2, xl: 3 }}>
                {roles.map((role) => (
                    <Paper key={role.id} p="lg">
                        <Group justify="space-between" wrap="nowrap" align="flex-start">
                            <div>
                                <Title order={2} size="h4">
                                    {nameOf(role)}
                                </Title>
                                <Text size="sm" c="dimmed">
                                    {t('Users: :count', { count: formatNumber(role.users_count) })}
                                </Text>
                            </div>
                            {role.may_edit && (
                                <Group gap={4} wrap="nowrap">
                                    <Tooltip label={t('Edit')}>
                                        <ActionIcon
                                            variant="subtle"
                                            aria-label={`${t('Edit')}: ${nameOf(role)}`}
                                            onClick={() => setEditing(role)}
                                        >
                                            <IconPencil size={18} />
                                        </ActionIcon>
                                    </Tooltip>
                                    {!role.is_built_in && role.users_count === 0 && (
                                        <Tooltip label={t('Delete')}>
                                            <ActionIcon
                                                variant="subtle"
                                                color="red"
                                                aria-label={`${t('Delete')}: ${nameOf(role)}`}
                                                onClick={() => setDeleting(role)}
                                            >
                                                <IconTrash size={18} />
                                            </ActionIcon>
                                        </Tooltip>
                                    )}
                                </Group>
                            )}
                        </Group>
                        <Abilities role={role} />
                    </Paper>
                ))}
            </SimpleGrid>
            {editing && <RoleForm role={editing === 'new' ? null : editing} onDone={() => setEditing(null)} />}
            <ConfirmModal
                title={t('Delete role')}
                text={t('Delete the role :name?', { name: deleting ? nameOf(deleting) : '' })}
                button={t('Delete')}
                action={deleting && { method: 'delete', url: `/roles/${deleting.id}` }}
                onClose={() => setDeleting(null)}
            />
        </>
    );
}

function Abilities({ role }: { role: Role }) {
    const { isHidden } = useAuth();

    if (role.is_super_admin) {
        return <Text mt="md">{t('Everything. This role cannot be changed.')}</Text>;
    }

    const labels = shownAbilityGroups(isHidden)
        .flatMap((group) => group.abilities)
        .filter(({ name }) => role.abilities.includes(name));

    return labels.length === 0 ? (
        <Text mt="md" c="dimmed">
            {t('No permissions yet.')}
        </Text>
    ) : (
        <List mt="md" size="sm" spacing={4}>
            {labels.map(({ name, label }) => (
                <List.Item key={name}>{label}</List.Item>
            ))}
        </List>
    );
}
