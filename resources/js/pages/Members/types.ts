import type { MemberSummary } from '@/types';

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
