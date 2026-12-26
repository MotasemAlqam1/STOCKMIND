import { useEffect, useId, useLayoutEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import { AlertCircle, ArrowLeft, ArrowRight, ArrowUpRight, CheckCircle2, Eye, EyeOff, Inbox, LoaderCircle, Package, X } from 'lucide-react'
import { useLocale } from '../context/contexts'
import { resultCountLabel } from '../utils/resultCount.mjs'

export function Brand() {
  return <div className="brand"><span className="brand-mark"><Package size={19} aria-hidden="true" /></span><span>STOCKMIND</span></div>
}

export function Button({ variant = 'primary', busy, children, disabled, type = 'button', ...props }) {
  return <button type={type} className={'button button-' + variant} disabled={disabled || busy} aria-busy={busy || undefined} {...props}>
    {busy && <LoaderCircle size={16} className="spinner" aria-hidden="true" />}{children}
  </button>
}

export function LinkButton({ to, variant = 'primary', children }) {
  return <Link className={'button button-' + variant} to={to}>{children}</Link>
}

export function IconButton({ title, children, ...props }) {
  return <button type="button" className="icon-button" aria-label={title} title={title} {...props}>{children}</button>
}

export function PageHeader({ title, description, actions, back, backLabel = 'Back to list' }) {
  const { t } = useLocale()
  return <header className="page-heading">
    <div>{back && <Link className="back-link" to={back}><ArrowLeft size={15} className="directional" />{t(backLabel)}</Link>}
      <h1>{typeof title === 'string' ? t(title) : title}</h1>{description && <p>{t(description)}</p>}
    </div>
    {actions && <div className="page-actions">{actions}</div>}
  </header>
}

export function Card({ title, actions, children, className = '' }) {
  const { t } = useLocale()
  return <section className={'card ' + className}>
    {(title || actions) && <header className="card-heading">{title && <h2>{t(title)}</h2>}{actions}</header>}
    {children}
  </section>
}

export function MetricCard({ label, value, detail, icon: Icon, tone, to }) {
  const { t, number } = useLocale()
  const content = <>
    <div className="dashboard-stat-head">
      <span className={'stat-icon stat-' + tone}><Icon size={17} aria-hidden="true" /></span>
      {to && <ArrowUpRight size={16} className="directional metric-link-icon" aria-hidden="true" />}
    </div>
    <span className="stat-label">{t(label)}</span>
    <strong><bdi>{number(value)}</bdi></strong>
    {detail && <span className="stat-detail">{detail}</span>}
  </>
  return to ? <Link className="stat-card metric-card" to={to}>{content}</Link> : <div className="stat-card metric-card">{content}</div>
}

export function Badge({ value }) {
  const { t } = useLocale()
  const good = ['active', 'approved', 'confirmed', 'paid', 'read', 'received', 'succeeded']
  const warn = ['pending', 'scheduled', 'submitted', 'partially_received', 'partially_refunded', 'unread']
  const bad = ['rejected', 'suspended', 'expired', 'failed', 'invalid']
  const tone = good.includes(value) ? 'good' : warn.includes(value) ? 'warn' : bad.includes(value) ? 'bad' : 'neutral'
  return <span className={'badge badge-' + tone}><span aria-hidden="true" />{value ? t(value) : '—'}</span>
}

export function Field({ label, error, hint, children }) {
  const id = useId()
  const { t, language } = useLocale()
  const message = Array.isArray(error) ? error[0] : error
  const descriptionId = id + '-description'
  return <div className="field">
    <label htmlFor={id}>{t(label)}</label>
    {children({ id, 'aria-invalid': message ? true : undefined, 'aria-describedby': message || hint ? descriptionId : undefined })}
    {(message || hint) && <span id={descriptionId} className={message ? 'field-error' : 'muted'}>
      {message ? (language === 'ar' ? t(message) === message ? t('Review this field.') : t(message) : message) : t(hint)}
    </span>}
  </div>
}

export function InputField({ label, error, hint, ...props }) {
  return <Field label={label} error={error} hint={hint}>{field => <input {...field} {...props} />}</Field>
}

export function TextareaField({ label, error, ...props }) {
  return <Field label={label} error={error}>{field => <textarea {...field} {...props} />}</Field>
}

export function SelectField({ label, error, children, ...props }) {
  return <Field label={label} error={error}>{field => <select {...field} {...props}>{children}</select>}</Field>
}

export function PasswordField({ label = 'Password', error, hint, ...props }) {
  const [visible, setVisible] = useState(false)
  const { t } = useLocale()
  return <Field label={label} error={error} hint={hint}>{field => <div className="password-input">
    <input {...field} {...props} className="managed-password" dir="ltr" type={visible ? 'text' : 'password'} />
    <IconButton title={t(visible ? 'Hide password' : 'Show password')} aria-pressed={visible} onClick={() => setVisible(value => !value)}>
      {visible ? <EyeOff size={18} /> : <Eye size={18} />}
    </IconButton>
  </div>}</Field>
}

export function ActionError({ error }) {
  const { t } = useLocale()
  if (!error) return null
  return <div className="notice notice-error" role="alert"><AlertCircle size={18} aria-hidden="true" /><span>{t(error.message)}</span></div>
}

export function Submit({ action, children, disabled, variant, value }) {
  const { t } = useLocale()
  const [cleared, setCleared] = useState(null)
  const retryAt = action.error?.retryAt

  useEffect(() => {
    if (!retryAt) return
    const timer = setTimeout(() => setCleared(retryAt), Math.max(0, retryAt - Date.now()))
    return () => clearTimeout(timer)
  }, [retryAt])

  return <Button type="submit" value={value} variant={variant} busy={action.busy} disabled={disabled || Boolean(retryAt && cleared !== retryAt)}>{t(children)}</Button>
}

export function Loading({ compact = false }) {
  const { t } = useLocale()
  return <div role="status" className={compact ? 'inline-loading' : 'skeletons'} aria-label={t('Loading')}>
    {compact ? <><LoaderCircle size={18} className="spinner" /> {t('Loading')}</> : <><div /><div /><div /></>}
  </div>
}

export function Empty({ title = 'No records found', detail, icon: Icon = Inbox, action }) {
  const { t } = useLocale()
  return <div className="empty"><span className="empty-icon"><Icon size={22} aria-hidden="true" /></span>
    <strong>{t(title)}</strong>{detail && <span>{t(detail)}</span>}{action}</div>
}

export function ResourceError({ error, onRetry }) {
  const { t } = useLocale()
  const [cleared, setCleared] = useState(null)
  const retryAt = error?.retryAt
  useEffect(() => {
    if (!retryAt) return
    const timer = setTimeout(() => setCleared(retryAt), Math.max(0, retryAt - Date.now()))
    return () => clearTimeout(timer)
  }, [retryAt])
  const safeRetry = onRetry && (!error.status || error.status === 429 || error.status >= 500)
  return <div className="resource-error"><ActionError error={error} />
    {safeRetry && <Button variant="secondary" disabled={Boolean(retryAt && cleared !== retryAt)} onClick={onRetry}>{t('Retry')}</Button>}
  </div>
}

export function ResourceState({ resource, children, compact = false }) {
  if (resource.loading) return <Loading compact={compact} />
  if (resource.error) return <ResourceError error={resource.error} onRetry={resource.refresh} />
  return resource.data == null ? null : children(resource.data)
}

export function Feedback({ message }) {
  const { t } = useLocale()
  return message ? <div className="notice notice-success" role="status"><CheckCircle2 size={18} aria-hidden="true" />{t(message)}</div> : null
}

export function DataTable({ columns, rows, label = 'Results table' }) {
  const { t } = useLocale()
  if (!rows.length) return <Empty />
  return <div className="table-scroll" tabIndex={0} role="region" aria-label={t(label)}>
    <table><thead><tr>{columns.map(column => <th key={column.label} scope="col" data-align={column.align} data-wide={column.wide || undefined}>{t(column.label)}</th>)}</tr></thead>
      <tbody>{rows.map(row => <tr key={row.id}>{columns.map(column => <td key={column.label} data-align={column.align} data-wide={column.wide || undefined}>{column.render(row)}</td>)}</tr>)}</tbody>
    </table>
  </div>
}

export function Pagination({ page, last, total, onPage, loading }) {
  const { t, number, language } = useLocale()
  return <div className="pagination">
    <span>{t(resultCountLabel(total, language), { count: number(total) })}</span>
    <nav aria-label={t('Pagination')}>
      <IconButton title={t('Previous page')} disabled={loading || page <= 1} onClick={() => onPage(page - 1)}><ArrowLeft size={16} className="directional" /></IconButton>
      <span>{t('Page {page} of {last}', { page: number(page), last: number(last) })}</span>
      <IconButton title={t('Next page')} disabled={loading || page >= last} onClick={() => onPage(page + 1)}><ArrowRight size={16} className="directional" /></IconButton>
    </nav>
  </div>
}

export function Details({ items }) {
  const { t } = useLocale()
  return <dl className="details-grid">{items.map(([label, value]) => <div key={label}><dt>{t(label)}</dt><dd>{value ?? '—'}</dd></div>)}</dl>
}

export function Dialog({ id, title, onClose, children, busy = false, wide = false }) {
  const ref = useRef(null)
  const headingId = useId()
  const { t } = useLocale()
  useLayoutEffect(() => {
    const node = ref.current
    const trigger = document.activeElement
    if (!node.open) node.showModal()
    return () => {
      if (node.open) node.close()
      if (trigger instanceof HTMLElement && trigger.isConnected && trigger !== document.body) {
        trigger.focus()
      }
    }
  }, [])

  return <dialog id={id} ref={ref} aria-labelledby={headingId} className={'dialog' + (wide ? ' dialog-wide' : '')}
    onCancel={event => { event.preventDefault(); if (!busy) onClose() }}>
    <div className="dialog-heading"><h2 id={headingId}>{t(title)}</h2>
      <IconButton title={t('Close')} onClick={onClose} disabled={busy}><X size={20} /></IconButton></div>
    {children}
  </dialog>
}
