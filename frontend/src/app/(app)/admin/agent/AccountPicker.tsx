import { roleText, STATUS_LABEL, STATUS_TONE } from '@/app/(app)/admin/users/usersText';
import admin from '@/components/content/admin/admin.module.css';
import type { AccountUser } from '@/lib/accountClient';
import styles from './agent.module.css';

type Props = {
  search: string;
  users: AccountUser[];
  searching: boolean;
  selected: AccountUser | null;
  disabled: boolean;
  onSearch: (value: string) => void;
  onSelect: (id: string) => void;
};

export default function AccountPicker({ search, users, searching, selected, disabled, onSearch, onSelect }: Props) {
  return (
    <section className={admin.panel} aria-labelledby="agent-accounts">
      <div className={`${admin.panelH} ${styles.head}`}>
        <span id="agent-accounts">Tài khoản</span>
        <span className={styles.aside}>{selected?.name ?? 'Chưa chọn'}</span>
      </div>
      <div className={admin.panelB}>
        <label className={`${admin.search} ${styles.search}`}>
          <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
          <input value={search} maxLength={100} disabled={disabled} autoComplete="off" placeholder="Tìm theo tên hoặc email" aria-label="Tìm tài khoản theo tên hoặc email" onChange={(event) => onSearch(event.target.value)} />
        </label>
        {searching ? (
          <p className={styles.hint} role="status">Đang tìm tài khoản...</p>
        ) : users.length === 0 ? (
          <p className={styles.hint} role="status">Không tìm thấy tài khoản.</p>
        ) : (
          <ul className={styles.list} aria-label="Kết quả tìm tài khoản">
            {users.map((user) => (
              <li key={user.id}>
                <label className={styles.row}>
                  <input type="radio" name="agent-target" checked={selected?.id === user.id} disabled={disabled} onChange={() => onSelect(user.id)} />
                  <span className={styles.who}><b>{user.name}</b><small>{user.email}</small></span>
                  <span className={styles.meta}>
                    {roleText(user.roles)}
                    <span className={`${admin.st} ${admin[STATUS_TONE[user.status]]}`}>{STATUS_LABEL[user.status]}</span>
                  </span>
                </label>
              </li>
            ))}
          </ul>
        )}
      </div>
    </section>
  );
}
