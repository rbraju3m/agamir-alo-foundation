import type { Ability } from '@/types';

import { t, type Text } from './i18n';

export const abilityGroups: { title: string; abilities: { name: Ability; label: string }[] }[] = [
    {
        title: t('Members'),
        abilities: [
            { name: 'members.view', label: t('See members') },
            { name: 'members.create', label: t('Add members') },
            { name: 'members.update', label: t('Change details and type of members') },
            { name: 'members.approve', label: t('Approve or reject new members') },
            { name: 'members.change_status', label: t('Change the status of members') },
            { name: 'members.sensitive', label: t('See and change NID and documents') },
            { name: 'members.export', label: t('Download member lists and member reports') },
            { name: 'imports.members', label: t('Import old member records') },
        ],
    },
    {
        title: t('Committees'),
        abilities: [
            { name: 'committees.view', label: t('See committees') },
            { name: 'committees.manage', label: t('Change committees') },
        ],
    },
    {
        title: t('Advisory council'),
        abilities: [
            { name: 'advisors.view', label: t('See advisors') },
            { name: 'advisors.manage', label: t('Change advisors') },
        ],
    },
    {
        title: t('Teams'),
        abilities: [
            { name: 'teams.view', label: t('See teams') },
            { name: 'teams.manage', label: t('Change teams') },
        ],
    },
    {
        title: t('Meetings'),
        abilities: [
            { name: 'meetings.view', label: t('See meetings and attendance') },
            { name: 'meetings.manage', label: t('Change meetings and record attendance') },
        ],
    },
    {
        title: t('Activities'),
        abilities: [
            { name: 'activities.view', label: t('See activities') },
            { name: 'activities.manage', label: t('Change activities and who takes part') },
        ],
    },
    {
        title: t('Income and expenses'),
        abilities: [
            { name: 'transactions.view', label: t('See income, expenses and transfers') },
            { name: 'transactions.export', label: t('Download income, expenses, fee and finance reports') },
            { name: 'income.create', label: t('Write drafts of income') },
            { name: 'income.post', label: t('Post income') },
            { name: 'expenses.create', label: t('Write expenses and send them for approval') },
            { name: 'expenses.approve', label: t('Approve or return expenses of others') },
            { name: 'expenses.post', label: t('Post approved expenses') },
            { name: 'transfers.create', label: t('Move money between accounts') },
            { name: 'reversals.request', label: t('Ask to reverse an entry') },
            { name: 'reversals.approve', label: t('Approve reversals that others asked for') },
        ],
    },
    {
        title: t('Accounts'),
        abilities: [
            { name: 'accounts.view', label: t('See accounts, balances and statements') },
            { name: 'accounts.manage', label: t('Add and change accounts') },
            { name: 'accounts.identifiers', label: t('See full account numbers') },
            { name: 'accounts.reconcile', label: t('Compare accounts with statements') },
            { name: 'books.lock', label: t('Lock and open finished months') },
        ],
    },
    {
        title: t('Monthly fees'),
        abilities: [
            { name: 'fees.view', label: t('See monthly fees and who owes them') },
            { name: 'fees.collect', label: t('Take monthly fees') },
            { name: 'fees.exempt', label: t('Exempt members from fees and waive months') },
        ],
    },
    {
        title: t('People we help'),
        abilities: [
            { name: 'beneficiaries.view', label: t('See who received help') },
            { name: 'beneficiaries.manage', label: t('Add and change people who receive help') },
        ],
    },
    {
        title: t('Reports'),
        abilities: [
            { name: 'reports.members', label: t('Open member reports') },
            { name: 'reports.activities', label: t('Open activity reports') },
            { name: 'reports.fees', label: t('Open fee reports') },
            { name: 'reports.finance', label: t('Open finance reports') },
        ],
    },
    {
        title: t('Settings'),
        abilities: [
            { name: 'setup.organization', label: t('Change member types, positions, activity types and team rules') },
            { name: 'setup.finance', label: t('Change categories, payment methods, funds and fee rates') },
            { name: 'settings.manage', label: t('Change organization settings') },
        ],
    },
    {
        title: t('Users and roles'),
        abilities: [
            { name: 'users.view', label: t('See users') },
            { name: 'users.manage', label: t('Add, change and deactivate users') },
            { name: 'roles.manage', label: t('Change roles and permissions') },
            { name: 'audit.view', label: t('See the audit log') },
        ],
    },
];

export const moduleLabels: Record<string, Text> = {
    access: 'Sign-in',
    members: 'Members',
    committees: 'Committees',
    advisors: 'Advisory council',
    teams: 'Teams',
    meetings: 'Meetings',
    activities: 'Activities',
    reports: 'Reports',
    finance: 'Income and expenses',
    fees: 'Monthly fees',
    accounts: 'Account',
    beneficiaries: 'People we help',
    finance_setup: 'Categories and funds',
    imports: 'Import members',
    setup: 'Types, positions and teams',
    users: 'Users',
    roles: 'Roles and permissions',
    settings: 'Settings',
};

export const eventLabels: Record<string, Text> = {
    created: 'Added',
    updated: 'Changed',
    deleted: 'Deleted',
    roles_changed: 'Roles changed',
    status_changed: 'Status changed',
    type_changed: 'Type changed',
    assigned: 'Given a place',
    position_changed: 'Position changed',
    ended: 'Place ended',
    removed: 'Removed from a draft',
    responsibilities_ended: 'All places ended',
    document_added: 'Document added',
    document_deleted: 'Document deleted',
    exported: 'List downloaded',
    people_added: 'People added',
    person_removed: 'Person removed',
    participation_recorded: 'Written who took part',
    attendance_recorded: 'Attendance recorded',
    explained: 'Absence explained',
    import_uploaded: 'File uploaded',
    import_accepted: 'Import accepted',
    import_undone: 'Import undone',
    import_discarded: 'File discarded',
    submitted: 'Sent for approval',
    approved: 'Approved',
    returned: 'Returned',
    posted: 'Posted',
    cancelled: 'Cancelled',
    transferred: 'Money moved',
    reversal_requested: 'Reversal asked for',
    reversal_refused: 'Reversal refused',
    reversed: 'Cancelled as wrong',
    opening_changed: 'Opening balance changed',
    identifier_seen: 'Account number seen',
    reconciled: 'Compared with a statement',
    dues_created: 'Months charged',
    dues_removed: 'Charged months taken back',
    due_settled: 'Rest of an old month no longer asked for',
    due_waived: 'Month waived',
    due_restored: 'Month charged again',
    permissions_changed: 'Permissions changed',
    signed_in: 'Signed in',
    signed_out: 'Signed out',
    sign_in_failed: 'Sign-in failed',
};

export const fieldLabels: Record<string, Text> = {
    name: 'Name',
    name_bn: 'Name in Bangla',
    name_en: 'Name in English',
    email: 'Email',
    mobile: 'Mobile number',
    password: 'Password',
    is_active: 'Active',
    must_change_password: 'Must change password',
    roles: 'Roles',
    permissions: 'Permissions',
    address_bn: 'Address in Bangla',
    address_en: 'Address in English',
    registration_no: 'Registration number',
    logo_path: 'Logo',
    member_no: 'Member number',
    member_id: 'Linked member',
    father_name: "Father's name",
    mother_name: "Mother's name",
    date_of_birth: 'Date of birth',
    gender: 'Gender',
    alt_mobile: 'Second mobile number',
    present_village: 'Present: village or house',
    present_post: 'Present: post office',
    present_thana: 'Present: thana',
    present_district: 'Present: district',
    permanent_village: 'Permanent: village or house',
    permanent_post: 'Permanent: post office',
    permanent_thana: 'Permanent: thana',
    permanent_district: 'Permanent: district',
    nid: 'NID number',
    nid_encrypted: 'NID number',
    photo_path: 'Photo',
    occupation: 'Occupation',
    emergency_name: 'Emergency contact',
    emergency_mobile: 'Mobile of emergency contact',
    joined_on: 'Joined on',
    fee_from: 'First month of fees',
    member_type: 'Member type',
    status: 'Status',
    notes: 'Notes',
    description: 'Description',
    effective_on: 'Date',
    member: 'Member',
    position: 'Position',
    designation: 'Designation',
    team_role: 'Role in the team',
    started_on: 'From',
    ended_on: 'To',
    starts_on: 'Starts on',
    ends_on: 'Ends on',
    formed_on: 'Formed on',
    size: 'Size',
    default_size: 'Usual team size',
    allow_several: 'A member may be in several teams',
    is_exclusive: 'One holder at a time',
    can_combine: 'Can be combined',
    sort_order: 'Order',
    type: 'Type',
    responsibilities: 'Responsibilities',
    document: 'Document',
    transaction_type: 'Type',
    transaction_date: 'Date',
    amount: 'Amount',
    account: 'Account',
    to_account: 'To account',
    category: 'Category',
    fund: 'Fund',
    payment_method: 'Payment method',
    beneficiary: 'Person who received help',
    party_name: 'From or to',
    reference_no: 'bKash, cheque or bill number',
    document_no: 'Receipt or voucher',
    is_historical: 'From old records',
    details: 'With details',
    provider: 'Bank or service',
    identifier_encrypted: 'Account number',
    opened_on: 'Opened on',
    opening: 'Opening balance',
    as_of: 'Date',
    statement_balance: 'Statement or counted cash',
    book_balance: 'Balance in the system',
    difference: 'Difference',
    locked_until: 'Books locked until',
    is_restricted: 'Only for its purpose',
    address: 'Address',
    effective_from: 'First month',
    is_applicable: 'Members of this type pay a fee',
    from_month: 'First month',
    to_month: 'Last month',
    reason: 'Reason',
    start_month: 'First month that is charged',
    max_advance: 'Months people may pay ahead',
    months: 'Months',
    rows: 'Rows',
    imported: 'Imported',
    skipped: 'Skipped',
    committee: 'Committee',
    title: 'Subject',
    place: 'Place',
    location: 'Place',
    minutes: 'Minutes and decisions',
    held_on: 'Date',
    explanation: 'Explanation',
    present: 'Present',
    absent: 'Absent',
    excused: 'Excused',
    activity: 'Activity',
    activity_type: 'Activity type',
    estimated_budget: 'Estimated budget',
    teams: 'Teams',
    responsible_teams: 'Responsible teams',
    members: 'Members',
    duty: 'Duty',
    took_part: 'Took part',
    did_not_take_part: 'Did not take part',
    not_marked: 'Not marked',
    is_on: 'Maintenance mode',
    message: 'Message for the others',
    until: 'Expected back on',
    report: 'Report',
    format: 'Kind of file',
    device: 'Device',
    from: 'From',
    to: 'To',
};

export const statusLabels: Record<string, Text> = {
    pending: 'Pending',
    active: 'Active',
    inactive: 'Inactive',
    suspended: 'Suspended',
    resigned: 'Resigned',
    rejected: 'Rejected',
    deceased: 'Deceased',
    draft: 'Draft',
    ended: 'Ended',
    forming: 'Forming',
    uploaded: 'Choose the columns',
    checked: 'Being checked',
    accepted: 'Imported',
    reversed: 'Undone',
    discarded: 'Discarded',
    valid: 'Ready',
    error: 'Has a problem',
    duplicate: 'Possible duplicate',
    skipped: 'Skipped',
    imported: 'Imported',
    planned: 'Planned',
    ongoing: 'Ongoing',
    completed: 'Completed',
    held: 'Held',
    cancelled: 'Cancelled',
    present: 'Present',
    absent: 'Absent',
    excused: 'Excused',
};

export const genderLabels: Record<string, Text> = { male: 'Male', female: 'Female', other: 'Other' };

export const entryTypeLabels: Record<string, Text> = {
    income: 'Income',
    expense: 'Money spent',
    transfer_in: 'Transfer in',
    transfer_out: 'Transfer out',
};

export const stageLabels: Record<string, Text> = {
    draft: 'Draft',
    waiting: 'Waiting for approval',
    approved: 'Approved',
    posted: 'Posted',
    reversed: 'Cancelled as wrong',
    cancelled: 'Cancelled',
    reversal_waiting: 'Reversal waiting',
    refused: 'Refused',
};

export const dueLabels: Record<string, Text> = {
    paid: 'Paid',
    partial: 'Partly paid',
    unpaid: 'Unpaid',
    waived: 'Fee waived',
};

export const accountTypeLabels: Record<string, Text> = { cash: 'Cash', bank: 'Bank account', mobile: 'Mobile banking' };

/** Values that are saved as a word and shown as a label. */
const valueLabels: Record<string, Record<string, Text>> = {
    status: statusLabels,
    gender: genderLabels,
    type: { executive: 'Executive committee', sub: 'Sub-committee', ...accountTypeLabels, ...entryTypeLabels },
    transaction_type: entryTypeLabels,
    team_role: { leader: 'Leader', member: 'Member' },
};

const abilityLabels = new Map<string, string>(
    abilityGroups.flatMap((group) => group.abilities.map(({ name, label }): [string, string] => [name, label])),
);

/** The label of a known name, or the name itself for one that was logged by a later version. */
export const labelOf = (labels: Record<string, Text>, name: string) => {
    const text = labels[name];

    return text ? t(text) : name;
};

export const showValue = (value: unknown, field = ''): string => {
    const label = typeof value === 'string' ? valueLabels[field]?.[value] : undefined;

    if (label) {
        return t(label);
    }

    if (value === null || value === undefined || value === '') {
        return '–';
    }

    if (typeof value === 'boolean') {
        return value ? t('Yes') : t('No');
    }

    if (Array.isArray(value)) {
        return value.length === 0
            ? '–'
            : value.map((item) => abilityLabels.get(String(item)) ?? String(item)).join(', ');
    }

    return String(value);
};

/** Without the parts that are switched off. */
export const shownAbilityGroups = (isHidden: (ability: Ability) => boolean) =>
    abilityGroups
        .map((group) => ({ ...group, abilities: group.abilities.filter(({ name }) => !isHidden(name)) }))
        .filter((group) => group.abilities.length > 0);

export const groupTitles = {
    members: 'Member reports',
    activities: 'Activity reports',
    fees: 'Fee reports',
    finance: 'Finance reports',
} satisfies Record<string, Text>;
