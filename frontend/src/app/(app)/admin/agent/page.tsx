'use client';

import Link from 'next/link';
import { useEffect, useRef, useState } from 'react';
import type { FormEvent } from 'react';
import { AdminChecking, AdminGate } from '@/components/content/admin/AdminGate';
import AdminTabs from '@/components/content/admin/AdminTabs';
import admin from '@/components/content/admin/admin.module.css';
import { AccountUser, adminUserClient, errorMessage } from '@/lib/accountClient';
import { agentWorkflowClient } from '@/lib/agentWorkflowClient';
import type { AdminAgentProposal } from '@/lib/agentWorkflowClient';
import { translateServerMessage } from '@/lib/serverMessages';
import { useAgentAccess } from '@/lib/useAgentAccess';
import AccountPicker from './AccountPicker';
import ProposalCard from './ProposalCard';
import { doneText, needsPassword } from './proposalText';
import styles from './agent.module.css';

type Pending = { actorId: string; target: AccountUser; data: AdminAgentProposal };

const failure = (caught: unknown, fallback: string) => translateServerMessage(errorMessage(caught, fallback));

export default function AdminAgentPage() {
  const { user, checking } = useAgentAccess();
  const [search, setSearch] = useState('');
  const [list, setList] = useState<{ ownerId: string; users: AccountUser[] } | null>(null);
  const [searching, setSearching] = useState(true);
  const [refresh, setRefresh] = useState(0);
  const [targetId, setTargetId] = useState('');
  const [instruction, setInstruction] = useState('');
  const [pending, setPending] = useState<Pending | null>(null);
  const [password, setPassword] = useState('');
  const [busy, setBusy] = useState<'plan' | 'confirm' | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [notice, setNotice] = useState<string | null>(null);
  // Only the newest account listing may write results.
  const listRequest = useRef(0);

  const actorId = user?.id;
  const allowed = user?.roles?.includes('admin') ?? false;
  const users = list && list.ownerId === actorId ? list.users.filter((entry) => entry.id !== actorId) : [];
  const target = users.find((entry) => entry.id === targetId) ?? null;
  const proposal = pending && pending.actorId === actorId ? pending : null;

  useEffect(() => {
    if (!allowed || !actorId) return;
    const requestId = ++listRequest.current;
    setSearching(true);
    const timer = setTimeout(() => {
      adminUserClient.list({ search: search.trim() || undefined, page: 1 }).then((response) => {
        if (requestId !== listRequest.current) return;
        setList({ ownerId: actorId, users: response.data });
        setSearching(false);
      }).catch((caught) => {
        if (requestId !== listRequest.current) return;
        setList(null); // stale roles must not decide whether the password is asked
        setError(failure(caught, 'Không tìm được tài khoản.'));
        setSearching(false);
      });
    }, search ? 300 : 0);
    return () => clearTimeout(timer);
  }, [search, refresh, allowed, actorId]);

  function discard() {
    setPending(null);
    setPassword('');
  }

  async function plan(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!allowed || !target || instruction.trim().length < 5 || busy) return;
    setBusy('plan');
    setError(null);
    setNotice(null);
    discard();
    try {
      const response = await agentWorkflowClient.planAdminAction(instruction.trim(), target.id);
      setPending({ actorId: user!.id, target, data: response.data });
    } catch (caught) {
      setError(failure(caught, 'Không lập được đề xuất. Hãy ghi cụ thể vai trò hoặc trạng thái mới.'));
    } finally {
      setBusy(null);
    }
  }

  async function confirm() {
    if (!allowed || !proposal || busy) return;
    setBusy('confirm');
    setError(null);
    try {
      await agentWorkflowClient.confirmAdminAction(proposal.data.approval_id, password || undefined);
      setNotice(doneText(proposal.data, proposal.target));
      discard();
      setInstruction('');
      setTargetId('');
      setRefresh((version) => version + 1); // the list must show the new role or status
    } catch (caught) {
      setError(failure(caught, 'Không thực hiện được. Hãy tạo đề xuất mới nếu thông tin đã thay đổi hoặc hết hạn.'));
      // An invalid password can be retried against the same approval; only a
      // consumed, expired or stale approval has to be thrown away.
      const { status, errors } = caught as { status?: number; errors?: Record<string, string[]> };
      if (status !== 422) discard();
      // Asked for a password we did not show: the target became admin after the list was loaded.
      else if (errors?.current_password && !needsPassword(proposal.data, proposal.target)) {
        setPending({ ...proposal, target: { ...proposal.target, roles: ['admin'] } });
      }
    } finally {
      setBusy(null);
    }
  }

  if (checking) return <AdminChecking />;
  if (!user) {
    return (
      <AdminGate title="Cần đăng nhập" text="Đăng nhập bằng tài khoản quản trị để dùng trợ lý.">
        <Link className={admin.btn} href="/login?redirect=/admin/agent">Đăng nhập</Link>
      </AdminGate>
    );
  }
  if (!allowed) return <AdminGate alert title="Không có quyền" text="Chỉ Quản trị viên mới dùng được trợ lý quản trị." />;

  return (
    <div className={admin.wrap}>
      <AdminTabs />
      <p className={admin.lead}>Mô tả thay đổi bạn muốn cho một tài khoản. Trợ lý chỉ lập đề xuất, bạn xem lại rồi mới thực hiện.</p>

      <div className={styles.columns}>
        <AccountPicker
          search={search}
          users={users}
          searching={searching}
          selected={target}
          disabled={busy !== null}
          onSearch={(value) => { setSearch(value); setTargetId(''); setError(null); discard(); }}
          onSelect={(id) => { setTargetId(id); setNotice(null); discard(); }}
        />
        <form className={admin.panel} onSubmit={(event) => void plan(event)} noValidate>
          <div className={admin.panelH}>Yêu cầu</div>
          <div className={admin.panelB}>
            <div className={`${admin.field} ${styles.request}`}>
              <label htmlFor="agent-request">Bạn muốn thay đổi gì?</label>
              <textarea id="agent-request" rows={3} maxLength={500} value={instruction} disabled={busy !== null} onChange={(event) => { setInstruction(event.target.value); discard(); }} placeholder="Ví dụ: chuyển tài khoản này thành Người viết" />
              <small>Chỉ đổi vai trò giữa Người học, Người viết, Quản trị viên, hoặc đổi trạng thái tài khoản. Hệ thống kiểm tra lại quyền khi bạn xác nhận.</small>
            </div>
            <button className={admin.btn} type="submit" disabled={busy !== null || !target || instruction.trim().length < 5}>{busy === 'plan' ? 'Đang lập đề xuất...' : 'Lập đề xuất'}</button>
          </div>
        </form>
      </div>

      {error && <p className={`${admin.notice} ${styles.below}`} role="alert">{error}</p>}
      {notice && <p className={`${admin.info} ${styles.below} ${styles.done}`} role="status">{notice}</p>}
      {proposal && (
        <ProposalCard
          proposal={proposal.data}
          target={proposal.target}
          password={password}
          busy={busy !== null}
          onPassword={setPassword}
          onConfirm={() => void confirm()}
          onCancel={discard}
        />
      )}
    </div>
  );
}
