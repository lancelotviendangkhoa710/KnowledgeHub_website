import { ROLE_LABEL, roleText, STATUS_LABEL } from '@/app/(app)/admin/users/usersText';
import type { AccountUser, AssignableRole, UserStatus } from '@/lib/accountClient';
import type { AdminAgentProposal } from '@/lib/agentWorkflowClient';

// The server summary is English with raw codes, so the page words the change from action and value.
const roleName = (value: string) => ROLE_LABEL[value as AssignableRole] ?? value;
const statusName = (value: string) => STATUS_LABEL[value as UserStatus] ?? value;

export function change(proposal: AdminAgentProposal, target: AccountUser) {
  return proposal.action === 'change_user_role'
    ? { field: 'Vai trò', from: roleText(target.roles), to: roleName(proposal.value) }
    : { field: 'Trạng thái', from: statusName(target.status), to: statusName(proposal.value) };
}

export function effect(proposal: AdminAgentProposal, target: AccountUser): string {
  if (proposal.action === 'change_user_role') {
    // The API returns early for the same role and keeps the sessions.
    if (target.roles.length === 1 && target.roles[0] === proposal.value) return 'Tài khoản đã có vai trò này nên không có gì thay đổi.';
    const grant = proposal.value === 'admin' ? 'Cấp toàn quyền quản trị. '
      : proposal.value === 'contributor' && !target.roles.includes('admin') ? 'Cấp quyền viết khóa học. ' : '';
    return `${grant}Người này sẽ bị đăng xuất để nhận quyền mới.`;
  }
  return proposal.value === 'active' ? 'Người này sẽ đăng nhập được.' : 'Người này sẽ bị đăng xuất và không đăng nhập được.';
}

/** Granting or revoking admin needs the acting admin's password (the API enforces it too). */
export function needsPassword(proposal: AdminAgentProposal, target: AccountUser): boolean {
  return proposal.action === 'change_user_role' && (proposal.value === 'admin' || target.roles.includes('admin'));
}

export function doneText(proposal: AdminAgentProposal, target: AccountUser): string {
  const { field, to } = change(proposal, target);
  return `Đã đổi ${field.toLowerCase()} của ${target.name} thành ${to}.`;
}
