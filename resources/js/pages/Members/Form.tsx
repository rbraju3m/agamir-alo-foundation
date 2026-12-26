import { useForm } from '@inertiajs/react';
import {
    Alert,
    Avatar,
    Button,
    Checkbox,
    FileInput,
    Group,
    Select,
    SimpleGrid,
    Stack,
    Text,
    Textarea,
    TextInput,
} from '@mantine/core';
import { IconCamera } from '@tabler/icons-react';
import type { ReactNode } from 'react';

import { ChoiceTiles } from '@/components/ChoiceTiles';
import { DateField } from '@/components/DateField';
import { FormModal } from '@/components/FormModal';
import { MoreDetails } from '@/components/MoreDetails';
import { dateField, textField } from '@/lib/form';
import { formatDigits, nameOf, t, today } from '@/lib/i18n';
import { genderLabels } from '@/lib/labels';
import { useAuth } from '@/lib/useAuth';
import type { Named } from '@/types';

import type { MemberDetails } from './types';

export type MemberTypes = (Named & { id: number })[];
type Props = {
    member: MemberDetails | null;
    types: MemberTypes;
    /** For a new member. */
    nextNumber?: number;
    onClose: () => void;
};

/** Asked at once. Everything else opens with "More details". */
const FIRST = new Set([
    'name_bn',
    'father_name',
    'mobile',
    'member_type_id',
    'photo',
    'remove_photo',
    'confirm_duplicate',
]);

/** Adds a member, or changes the details of one. */
export function MemberForm({ member, types, nextNumber = 1, onClose }: Props) {
    const { can } = useAuth();
    const form = useForm({
        member_no: '',
        name_bn: member?.name_bn ?? '',
        name_en: member?.name_en ?? '',
        father_name: member?.father_name ?? '',
        mother_name: member?.mother_name ?? '',
        date_of_birth: member?.date_of_birth ?? null,
        gender: member?.gender ?? null,
        mobile: member?.mobile ?? '',
        alt_mobile: member?.alt_mobile ?? '',
        email: member?.email ?? '',
        occupation: member?.occupation ?? '',
        emergency_name: member?.emergency_name ?? '',
        emergency_mobile: member?.emergency_mobile ?? '',
        present_village: member?.present_village ?? '',
        present_post: member?.present_post ?? '',
        present_thana: member?.present_thana ?? '',
        present_district: member?.present_district ?? '',
        permanent_village: member?.permanent_village ?? '',
        permanent_post: member?.permanent_post ?? '',
        permanent_thana: member?.permanent_thana ?? '',
        permanent_district: member?.permanent_district ?? '',
        joined_on: (member?.joined_on ?? today()) as string | null,
        member_type_id: String(member?.member_type_id ?? types[0]?.id ?? ''),
        notes: member?.notes ?? '',
        nid: member?.nid ?? '',
        photo: null as File | null,
        remove_photo: false,
        confirm_duplicate: false,
    });
    const copyAddress = () =>
        form.setData((data) => ({
            ...data,
            permanent_village: data.present_village,
            permanent_post: data.present_post,
            permanent_thana: data.present_thana,
            permanent_district: data.present_district,
        }));

    return (
        <FormModal
            title={member ? t('Edit member') : t('Add member')}
            size="xl"
            busy={form.processing}
            onClose={onClose}
            onSubmit={() =>
                form.post(member ? `/members/${member.id}` : '/members', { preserveScroll: true, onSuccess: onClose })
            }
        >
            <TextInput {...textField(form, 'name_bn', 'Name in Bangla')} required size="lg" data-autofocus />
            <TextInput {...textField(form, 'father_name', "Father's name")} size="lg" />
            <TextInput {...textField(form, 'mobile', 'Mobile number')} inputMode="tel" size="lg" />
            <ChoiceTiles
                label={t('Member type')}
                items={types.map((type) => ({ value: String(type.id), label: nameOf(type) }))}
                value={form.data.member_type_id}
                onChange={(type) => form.setData('member_type_id', type)}
                error={form.errors.member_type_id}
            />
            <Group align="flex-end">
                {member?.photo && <Avatar src={member.photo} size={64} radius="md" alt={t('Photo')} />}
                <FileInput
                    flex={1}
                    size="lg"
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
            {member?.photo && (
                <Checkbox
                    label={t('Remove the photo')}
                    checked={form.data.remove_photo}
                    onChange={(event) => form.setData('remove_photo', event.currentTarget.checked)}
                />
            )}
            <MoreDetails opened={member !== null} hasError={Object.keys(form.errors).some((name) => !FIRST.has(name))}>
                <Section title={t('Person')}>
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <TextInput {...textField(form, 'name_en', 'Name in English')} />
                        <TextInput {...textField(form, 'mother_name', "Mother's name")} />
                        <DateField {...dateField(form, 'date_of_birth', 'Date of birth')} clearable maxDate={today()} />
                        <Select
                            label={t('Gender')}
                            clearable
                            data={Object.entries(genderLabels).map(([value, label]) => ({ value, label: t(label) }))}
                            value={form.data.gender}
                            onChange={(gender) => form.setData('gender', gender)}
                            error={form.errors.gender}
                        />
                        <TextInput {...textField(form, 'occupation', 'Occupation')} />
                        {can('members.sensitive') && (
                            <TextInput
                                {...textField(form, 'nid', 'NID number')}
                                inputMode="numeric"
                                autoComplete="off"
                            />
                        )}
                    </SimpleGrid>
                </Section>
                <Section title={t('Contact')}>
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <TextInput {...textField(form, 'alt_mobile', 'Second mobile number')} inputMode="tel" />
                        <TextInput {...textField(form, 'email', 'Email')} type="email" />
                        <TextInput {...textField(form, 'emergency_name', 'Emergency contact')} />
                        <TextInput
                            {...textField(form, 'emergency_mobile', 'Mobile of emergency contact')}
                            inputMode="tel"
                        />
                    </SimpleGrid>
                </Section>
                <Section title={t('Present address')}>
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <TextInput {...textField(form, 'present_village', 'Village, house or road')} />
                        <TextInput {...textField(form, 'present_post', 'Post office')} />
                        <TextInput {...textField(form, 'present_thana', 'Thana or upazila')} />
                        <TextInput {...textField(form, 'present_district', 'District')} />
                    </SimpleGrid>
                </Section>
                <Section
                    title={t('Permanent address')}
                    action={
                        <Button variant="subtle" size="compact-sm" onClick={copyAddress}>
                            {t('Same as present')}
                        </Button>
                    }
                >
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <TextInput {...textField(form, 'permanent_village', 'Village, house or road')} />
                        <TextInput {...textField(form, 'permanent_post', 'Post office')} />
                        <TextInput {...textField(form, 'permanent_thana', 'Thana or upazila')} />
                        <TextInput {...textField(form, 'permanent_district', 'District')} />
                    </SimpleGrid>
                </Section>
                <Section title={t('Membership')}>
                    <SimpleGrid cols={{ base: 1, sm: 2 }}>
                        <TextInput
                            {...textField(form, 'member_no', 'Member number')}
                            inputMode="numeric"
                            {...(member
                                ? { value: formatDigits(String(member.member_no)), disabled: true }
                                : {
                                      description: t('Leave empty to use the next number: :number', {
                                          number: formatDigits(String(nextNumber)),
                                      }),
                                  })}
                        />
                        <DateField {...dateField(form, 'joined_on', 'Joined on')} required maxDate={today()} />
                    </SimpleGrid>
                    <Textarea {...textField(form, 'notes', 'Notes')} autosize minRows={2} />
                </Section>
            </MoreDetails>
            {form.errors.confirm_duplicate && (
                <Alert color="orange" title={form.errors.confirm_duplicate}>
                    <Checkbox
                        label={t('This is another person. Add them anyway.')}
                        checked={form.data.confirm_duplicate}
                        onChange={(event) => form.setData('confirm_duplicate', event.currentTarget.checked)}
                    />
                </Alert>
            )}
        </FormModal>
    );
}

function Section({ title, action, children }: { title: string; action?: ReactNode; children: ReactNode }) {
    return (
        <Stack gap="xs">
            <Group justify="space-between">
                <Text fw={650} fz="lg" component="h3" m={0}>
                    {title}
                </Text>
                {action}
            </Group>
            <Stack>{children}</Stack>
        </Stack>
    );
}
