import type { Appearance } from './lib/appearance';

export type Ability =
    | 'members.view'
    | 'members.create'
    | 'members.update'
    | 'members.approve'
    | 'members.change_status'
    | 'members.sensitive'
    | 'members.export'
    | 'advisors.view'
    | 'advisors.manage'
    | 'committees.view'
    | 'committees.manage'
    | 'teams.view'
    | 'teams.manage'
    | 'meetings.view'
    | 'meetings.manage'
    | 'activities.view'
    | 'activities.manage'
    | 'transactions.view'
    | 'transactions.export'
    | 'income.create'
    | 'income.post'
    | 'expenses.create'
    | 'expenses.approve'
    | 'expenses.post'
    | 'transfers.create'
    | 'reversals.request'
    | 'reversals.approve'
    | 'beneficiaries.view'
    | 'beneficiaries.manage'
    | 'accounts.view'
    | 'accounts.manage'
    | 'accounts.identifiers'
    | 'accounts.reconcile'
    | 'books.lock'
    | 'setup.finance'
    | 'fees.view'
    | 'fees.collect'
    | 'fees.exempt'
    | 'reports.members'
    | 'reports.activities'
    | 'reports.fees'
    | 'reports.finance'
    | 'imports.members'
    | 'setup.organization'
    | 'settings.manage'
    | 'users.view'
    | 'users.manage'
    | 'roles.manage'
    | 'audit.view';

/** Sent to every page by app/Http/Middleware/HandleInertiaRequests.php. */
export type SharedProps = {
    locale: 'bn' | 'en';
    organization: { name_bn: string; name_en: string; logo: string | null };
    auth: {
        id: number;
        name: string;
        photo: string | null;
        is_super_admin: boolean;
        must_change_password: boolean;
        can: Ability[];
    } | null;
    /** What belongs to a part that is switched off, for everyone. */
    hidden: Ability[];
    flash: { success: string | null; error: string | null; link: string | null };
    maintenance: { message: string | null; until: string | null } | null;
    /** Where a phone can open the application, if it can. */
    phone_url: string | null;
    /** Whether "Ask AI" is set up. */
    ask_ai: boolean;
    /** What the bell has not shown yet: how many, and the newest of them. */
    news: News;
    appearance: Appearance;
};

export type Named = { name: string; name_bn: string | null };

export type MemberStatus = 'pending' | 'active' | 'inactive' | 'suspended' | 'resigned' | 'rejected' | 'deceased';

/** What App\Models\Member::summary() sends. */
export type MemberSummary = Named & { id: number; member_no: number; status: MemberStatus; photo: string | null };

/** Something to choose from a list. */
export type Choice = Named & { id: number };

export type EntryType = 'income' | 'expense' | 'transfer_in' | 'transfer_out';

export type EntryStage = 'draft' | 'waiting' | 'approved' | 'posted' | 'reversed' | 'cancelled';

/** What App\Models\Transaction::summary() sends. Amounts are text, so they stay exact. */
export type Entry = {
    id: number;
    code: string;
    document: string | null;
    type: EntryType;
    stage: EntryStage;
    is_reversal: boolean;
    date: string;
    amount: string;
    effect: string;
    account: Named;
    category: Named | null;
    fund: Named;
    activity: { id: number; name: string } | null;
    method: Named | null;
    /** "hidden" is someone who received help, for a user who may not know who. */
    party:
        | { kind: 'member' | 'beneficiary' | 'other'; id: number | null; name: string; name_bn: string | null }
        | { kind: 'hidden' }
        | null;
    reference_no: string | null;
    description: string | null;
};

export type News = { count: number; last: number };

/** One line under the bell, as App\Services\Notices::describe() sends it. `lib/notices.ts` has the words. */
export type Notice = {
    id: number;
    kind: string;
    at: string;
    is_read: boolean;
    actor: string | null;
    entry: Entry | null;
    member: MemberSummary | null;
    reason: string | null;
    /** What a reminder is about, as it is now. */
    waits: { count: number; total?: string; people?: (Choice & { amount: string | null })[] } | null;
};

/** The part of a fee payment that covers one month. */
export type FeeMonth = { month: string; amount: string; is_part: boolean };

/** A page of a list, as Laravel's paginate() sends it. */
export type Paginated<T> = { data: T[]; current_page: number; last_page: number; total: number; from: number | null };

declare module '@inertiajs/core' {
    interface InertiaConfig {
        sharedPageProps: SharedProps;
    }
}
