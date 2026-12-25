<?php

namespace App\Enums;

/**
 * Every permission in the system, as listed in docs/04-permission-matrix.md.
 * Each phase adds the cases of its own modules.
 */
enum Ability: string
{
    case MembersView = 'members.view';
    case MembersCreate = 'members.create';
    case MembersUpdate = 'members.update';
    case MembersApprove = 'members.approve';
    case MembersChangeStatus = 'members.change_status';
    case MembersSensitive = 'members.sensitive';
    case MembersExport = 'members.export';
    case AdvisorsView = 'advisors.view';
    case AdvisorsManage = 'advisors.manage';
    case CommitteesView = 'committees.view';
    case CommitteesManage = 'committees.manage';
    case TeamsView = 'teams.view';
    case TeamsManage = 'teams.manage';
    case MeetingsView = 'meetings.view';
    case MeetingsManage = 'meetings.manage';
    case ActivitiesView = 'activities.view';
    case ActivitiesManage = 'activities.manage';
    case TransactionsView = 'transactions.view';
    case TransactionsExport = 'transactions.export';
    case IncomeCreate = 'income.create';
    case IncomePost = 'income.post';
    case ExpensesCreate = 'expenses.create';
    case ExpensesApprove = 'expenses.approve';
    case ExpensesPost = 'expenses.post';
    case TransfersCreate = 'transfers.create';
    case ReversalsRequest = 'reversals.request';
    case ReversalsApprove = 'reversals.approve';
    case BeneficiariesView = 'beneficiaries.view';
    case BeneficiariesManage = 'beneficiaries.manage';
    case AccountsView = 'accounts.view';
    case AccountsManage = 'accounts.manage';
    case AccountsIdentifiers = 'accounts.identifiers';
    case AccountsReconcile = 'accounts.reconcile';
    case BooksLock = 'books.lock';
    case FeesView = 'fees.view';
    case FeesCollect = 'fees.collect';
    case FeesExempt = 'fees.exempt';
    case ReportsMembers = 'reports.members';
    case ReportsActivities = 'reports.activities';
    case ReportsFees = 'reports.fees';
    case ReportsFinance = 'reports.finance';
    case ImportsMembers = 'imports.members';
    case SetupOrganization = 'setup.organization';
    case SetupFinance = 'setup.finance';
    case SettingsManage = 'settings.manage';
    case UsersView = 'users.view';
    case UsersManage = 'users.manage';
    case RolesManage = 'roles.manage';
    case AuditView = 'audit.view';

    /** A gate, not a permission: whoever puts members somewhere must be able to find them. */
    public const CHOOSE_MEMBERS = 'choose-members';

    /** A gate that only a Super Admin passes, so it cannot be given to a role. */
    public const MAINTAIN = 'maintain';

    /** A gate, not a permission: a receipt of a fee also opens for those who may see or take fees. */
    public const SEE_RECEIPT = 'see-receipt';

    /** @return list<self> */
    public static function thatChooseMembers(): array
    {
        return [self::MembersView, self::AdvisorsManage, self::CommitteesManage, self::TeamsManage, self::UsersManage, self::IncomeCreate, self::ActivitiesManage, self::ReportsFees, self::ReportsFinance];
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_column(self::cases(), 'value');
    }
}
