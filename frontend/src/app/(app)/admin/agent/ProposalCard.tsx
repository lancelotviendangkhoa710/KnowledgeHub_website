import admin from '@/components/content/admin/admin.module.css';
import type { AccountUser } from '@/lib/accountClient';
import type { AdminAgentProposal } from '@/lib/agentWorkflowClient';
import { change, effect, needsPassword } from './proposalText';
import styles from './agent.module.css';

type Props = {
  proposal: AdminAgentProposal;
  target: AccountUser;
  password: string;
  busy: boolean;
  onPassword: (value: string) => void;
  onConfirm: () => void;
  onCancel: () => void;
};

export default function ProposalCard({ proposal, target, password, busy, onPassword, onConfirm, onCancel }: Props) {
  const { field, from, to } = change(proposal, target);
  const withPassword = needsPassword(proposal, target);
  const expires = new Date(proposal.expires_at).toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });

  return (
    <section className={`${admin.panel} ${styles.proposal}`} aria-labelledby="agent-proposal">
      <div className={`${admin.panelH} ${styles.head}`}>
        <span id="agent-proposal">Đề xuất cần bạn xác nhận</span>
        <span className={styles.aside}>Hết hạn lúc {expires}</span>
      </div>
      <form className={admin.panelB} onSubmit={(event) => { event.preventDefault(); onConfirm(); }}>
        <dl className={styles.details}>
          <div><dt>Tài khoản</dt><dd><b>{proposal.target_name}</b><small>{target.email}</small></dd></div>
          <div><dt>Thay đổi</dt><dd>{field} từ <b>{from}</b> sang <b>{to}</b></dd></div>
          <div><dt>Tóm tắt</dt><dd>{effect(proposal, target)}</dd></div>
        </dl>
        {withPassword && (
          <div className={admin.field}>
            <label htmlFor="agent-password">Mật khẩu của bạn</label>
            <input id="agent-password" type="password" autoComplete="current-password" required value={password} disabled={busy} onChange={(event) => onPassword(event.target.value)} />
            <small>Bắt buộc khi cấp hoặc thu hồi quyền Quản trị viên.</small>
          </div>
        )}
        <div className={admin.btns}>
          <button className={admin.btn} type="submit" disabled={busy}>{busy ? 'Đang thực hiện...' : 'Thực hiện thay đổi'}</button>
          <button className={`${admin.btn} ${admin.ghost}`} type="button" disabled={busy} onClick={onCancel}>Hủy đề xuất</button>
        </div>
      </form>
    </section>
  );
}
