import { useForm } from '@inertiajs/react';
import {
    ActionIcon,
    Badge,
    Button,
    Checkbox,
    Group,
    NumberInput,
    Paper,
    Switch,
    Table,
    Text,
    Textarea,
    TextInput,
    Title,
    Tooltip,
} from '@mantine/core';
import { IconPencil, IconPlus, IconTrash } from '@tabler/icons-react';
import { useState } from 'react';

import { PhoneTable } from '@/components/PhoneTable';
import { ConfirmModal } from '@/components/ConfirmModal';
import { FormModal } from '@/components/FormModal';
import { StatusBadge } from '@/components/StatusBadge';
import { textField } from '@/lib/form';
import { t, type Text as Label } from '@/lib/i18n';

type FlagName = 'is_exclusive' | 'can_combine' | 'is_restricted';
type Flag = { name: FlagName; label: Label; text: Label };
export type Item = {
    id: number;
    name_bn: string;
    name_en: string | null;
    sort_order: number;
    is_active: boolean;
    is_used: boolean;
    /** What the holder of a position does. */
    duty?: string | null;
    /** The system needs it, so it stays active. */
    is_fixed?: boolean;
} & Partial<Record<FlagName, boolean>>;

type ListProps = {
    title: string;
    text: string;
    items: Item[];
    url: string;
    flags?: Flag[];
    type?: string;
    withDuty?: boolean;
};

/** A list that people set up: names, order, active or not, and some yes-or-no choices. */
export function ItemList({ title, text, items, url, flags = [], type, withDuty = false }: ListProps) {
    const [editing, setEditing] = useState<Item | 'new' | null>(null);
    const [deleting, setDeleting] = useState<Item | null>(null);

    return (
        <Paper>
            <Group justify="space-between" p="md" wrap="nowrap" align="flex-start">
                <div>
                    <Title order={2} size="h4">
                        {title}
                    </Title>
                    <Text size="sm" c="dimmed">
                        {text}
                    </Text>
                </div>
                <Button
                    variant="light"
                    style={{ flexShrink: 0 }}
                    leftSection={<IconPlus size={18} aria-hidden />}
                    onClick={() => setEditing('new')}
                >
                    {t('Add')}
                </Button>
            </Group>
            <PhoneTable minWidth={560}>
                <Table>
                    <Table.Tbody>
                        {items.map((item) => (
                            <Table.Tr key={item.id}>
                                <Table.Td>
                                    <Text fw={600}>{item.name_bn}</Text>
                                    {item.name_en && (
                                        <Text size="sm" c="dimmed">
                                            {item.name_en}
                                        </Text>
                                    )}
                                    {item.duty && <Text size="sm">{item.duty}</Text>}
                                </Table.Td>
                                <Table.Td>
                                    <Group gap={6}>
                                        {flags
                                            .filter(({ name }) => item[name])
                                            .map(({ name, label }) => (
                                                <Badge key={name}>{t(label)}</Badge>
                                            ))}
                                    </Group>
                                </Table.Td>
                                <Table.Td>
                                    <StatusBadge status={item.is_active ? 'active' : 'inactive'} />
                                </Table.Td>
                                <Table.Td>
                                    <Group gap={4} justify="flex-end" wrap="nowrap">
                                        <Tooltip label={t('Edit')}>
                                            <ActionIcon
                                                variant="subtle"
                                                aria-label={`${t('Edit')}: ${item.name_bn}`}
                                                onClick={() => setEditing(item)}
                                            >
                                                <IconPencil size={18} />
                                            </ActionIcon>
                                        </Tooltip>
                                        {!item.is_used && (
                                            <Tooltip label={t('Delete')}>
                                                <ActionIcon
                                                    variant="subtle"
                                                    color="red"
                                                    aria-label={`${t('Delete')}: ${item.name_bn}`}
                                                    onClick={() => setDeleting(item)}
                                                >
                                                    <IconTrash size={18} />
                                                </ActionIcon>
                                            </Tooltip>
                                        )}
                                    </Group>
                                </Table.Td>
                            </Table.Tr>
                        ))}
                    </Table.Tbody>
                </Table>
            </PhoneTable>
            {editing && (
                <ItemForm
                    item={editing === 'new' ? null : editing}
                    next={Math.max(0, ...items.map((item) => item.sort_order)) + 1}
                    title={title}
                    url={url}
                    flags={flags}
                    type={type}
                    withDuty={withDuty}
                    onClose={() => setEditing(null)}
                />
            )}
            <ConfirmModal
                title={t('Delete')}
                text={t('Delete “:name”?', { name: deleting?.name_bn ?? '' })}
                button={t('Delete')}
                action={deleting && { method: 'delete', url: `${url}/${deleting.id}` }}
                onClose={() => setDeleting(null)}
            />
        </Paper>
    );
}

type FormProps = {
    item: Item | null;
    next: number;
    title: string;
    url: string;
    flags: Flag[];
    type?: string;
    withDuty: boolean;
    onClose: () => void;
};

function ItemForm({ item, next, title, url, flags, type, withDuty, onClose }: FormProps) {
    const form = useForm({
        name_bn: item?.name_bn ?? '',
        name_en: item?.name_en ?? '',
        sort_order: (item?.sort_order ?? next) as number | string,
        is_active: item?.is_active ?? true,
        is_exclusive: item?.is_exclusive ?? false,
        can_combine: item?.can_combine ?? false,
        is_restricted: item?.is_restricted ?? false,
        duty: item?.duty ?? '',
        ...(type && { type }),
    });

    return (
        <FormModal
            title={title}
            size="md"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.submit(item ? 'put' : 'post', item ? `${url}/${item.id}` : url, {
                    preserveScroll: true,
                    onSuccess: onClose,
                })
            }
        >
            <TextInput {...textField(form, 'name_bn', 'Name in Bangla')} required data-autofocus />
            <TextInput {...textField(form, 'name_en', 'Name in English')} />
            {withDuty && <Textarea {...textField(form, 'duty', 'Duty')} autosize minRows={2} maxLength={500} />}
            <NumberInput
                label={t('Order')}
                required
                min={0}
                max={9999}
                allowDecimal={false}
                value={form.data.sort_order}
                onChange={(order) => form.setData('sort_order', order)}
                error={form.errors.sort_order}
            />
            {flags.map(({ name, label, text }) => (
                <Checkbox
                    key={name}
                    label={t(label)}
                    description={t(text)}
                    // Money keeps the purpose it was given for.
                    disabled={name === 'is_restricted' && item?.is_used}
                    checked={form.data[name]}
                    onChange={(event) => form.setData(name, event.currentTarget.checked)}
                    error={form.errors[name]}
                />
            ))}
            <Switch
                label={t('Active')}
                description={t('An inactive one cannot be chosen any more. Records that have it stay.')}
                disabled={item?.is_fixed}
                checked={form.data.is_active}
                onChange={(event) => form.setData('is_active', event.currentTarget.checked)}
                error={form.errors.is_active}
            />
        </FormModal>
    );
}
