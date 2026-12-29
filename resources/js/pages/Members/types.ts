import type { FeeState } from '@/components/FeeCalendar';
import type { Entry, MemberStatus, MemberSummary, Named } from '@/types';

import type { MemberTypes } from './Form';
import type { Login } from './LoginCard';

/** What MemberController::details() sends. */
export type MemberDetails = MemberSummary & {
    name_en: string | null;
    name_bn: string;
    father_name: string | null;
    mother_name: string | null;
    date_of_birth: string | null;
    gender: string | null;
    mobile: string | null;
    alt_mobile: string | null;
    email: string | null;
    occupation: string | null;
    emergency_name: string | null;
    emergency_mobile: string | null;
    present_village: string | null;
    present_post: string | null;
    present_thana: string | null;
    present_district: string | null;
    permanent_village: string | null;
    permanent_post: string | null;
    permanent_thana: string | null;
    permanent_district: string | null;
    joined_on: string;
    member_type_id: number;
    notes: string | null;
    nid: string | null;
};

export type Responsibility = {
    kind: 'committee' | 'advisor' | 'team';
    id: number | null;
    place: string;
    place_bn: string;
    role: string;
    role_bn: string;
    started_on: string;
    ended_on: string | null;
};
export type Document = { id: number; title: string; mime: string; size: number; added_at: string };
type StatusChange = {
    id: number;
    from: MemberStatus | null;
    to: MemberStatus;
    on: string;
    reason: string | null;
    hearing_note: string | null;
    by: string | null;
};
/** What MemberController::show() sends. */
export type MemberPage = {
    member: MemberDetails & {
        type: Named;
        has_nid: boolean;
        approved_by: string | null;
        approved_at: string | null;
        user: string | null;
        imported: boolean;
    };
    types: MemberTypes;
    /** Null for someone who may not see users. */
    login: Login | null;
    /** Null for someone who may not see activities. */
    activities:
        | {
              id: number;
              name: string;
              starts_on: string;
              status: string;
              duty: string | null;
              participated: boolean | null;
          }[]
        | null;
    next_statuses: MemberStatus[];
    responsibilities: Responsibility[];
    past: Responsibility[];
    status_history: StatusChange[];
    type_history: { id: number; to: Named; on: string; by: string | null }[];
    documents: Document[] | null;
    contributions: { total: string; entries: Entry[] } | null;
    fees: { owed: string; months: number } | null;
    /** The newest twelve months. */
    fee_months: FeeState[];
    may_pay: boolean;
};
