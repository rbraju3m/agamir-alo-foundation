import { formatDigits, nameOf, t } from '@/lib/i18n';
import type { MemberSummary } from '@/types';

import { SearchSelect } from './SearchSelect';

export type FoundMember = MemberSummary & { mobile?: string | null; email?: string | null };

type Props = {
    label: string;
    description?: string;
    value: number | null;
    onChange: (id: number | null) => void;
    error?: string;
    required?: boolean;
    /** Everyone in the register, not only active members. */
    all?: boolean;
    initial?: MemberSummary | null;
    /** Also gives the mobile number and email, to someone who may add users. */
    onFound?: (member: FoundMember) => void;
    /** Only tells who was chosen. */
    onChosen?: (member: FoundMember) => void;
};

/** Finds a member by name, number or mobile. */
export function MemberSelect({ all = false, onChosen, ...rest }: Props) {
    return (
        <SearchSelect<FoundMember>
            {...rest}
            onFound={rest.onFound ?? onChosen}
            url="/members/choices"
            params={{ ...(all && { all: '1' }), ...(rest.onFound && { contact: '1' }) }}
            placeholder={t('Type a name, number or mobile')}
            labelFor={(member) => `${formatDigits(String(member.member_no))} – ${nameOf(member)}`}
        />
    );
}
