import { ArrowRight, BarChart3, Boxes, Building2, Check, ClipboardList, LayoutDashboard, Menu, Minus, Package, Plus, ShieldCheck, Sparkles, Truck, Warehouse } from 'lucide-react'
import { useLayoutEffect, useRef } from 'react'
import { Link } from 'react-router'
import { Brand, LinkButton } from '../../components/ui'
import { PreferencesControls } from '../../components/PreferencesControls'
import { useAuth, useLocale } from '../../context/contexts'
import { SessionDestination } from '../auth/CompanyAccess'
import { landingCopy } from './copy'
import './landing.css'

const sections = ['home', 'features', 'how-it-works', 'pricing']
const icons = [Warehouse, Boxes, Truck, BarChart3, ClipboardList, Sparkles, ShieldCheck]
const featured = [0, 3, 4, 5]
const operational = [1, 2, 6]
// Public reference values from backend/database/seeders/PlanSeeder.php.
const plans = [
  { price: 29, limits: [1, 5, 500], forecast: false, ai: false },
  { price: 59, limits: [5, 20, 5000], forecast: true, ai: false },
  { price: 99, limits: [null, null, null], forecast: true, ai: true },
]

function Header({ copy }) {
  const headerRef = useRef(null)
  useLayoutEffect(() => {
    const header = headerRef.current
    const landing = header.closest('.landing')
    const updateOffset = () => {
      landing.style.setProperty('--landing-nav-height', header.getBoundingClientRect().height + 'px')
    }
    updateOffset()
    const observer = new ResizeObserver(updateOffset)
    observer.observe(header, { box: 'border-box' })

    // A direct link can arrive before React has mounted its fragment target.
    const initialSection = window.location.hash.slice(1)
    const target = sections.includes(initialSection) ? document.getElementById(initialSection) : null
    const initialWorkflow = initialSection === 'how-it-works' ? target : null
    const clearInitialWorkflow = () => {
      initialWorkflow.removeAttribute('data-initial-target')
      const section = window.location.hash.slice(1)
      if (sections.includes(section)) document.getElementById(section)?.scrollIntoView({ block: 'start' })
    }
    if (initialWorkflow) {
      initialWorkflow.setAttribute('data-initial-target', '')
      window.addEventListener('hashchange', clearInitialWorkflow, { once: true })
    }
    const initialScroll = target && requestAnimationFrame(() => {
      target.focus({ preventScroll: true })
      target.scrollIntoView({ block: 'start', behavior: 'instant' })
    })

    return () => {
      observer.disconnect()
      if (initialScroll) cancelAnimationFrame(initialScroll)
      initialWorkflow?.removeAttribute('data-initial-target')
      window.removeEventListener('hashchange', clearInitialWorkflow)
    }
  }, [])

  const sectionLinks = sections.map((section, index) => <a key={section} href={'#' + section}>{copy.nav[index]}</a>)
  const authLinks = <>
    <Link className="button button-ghost" to="/login">{copy.login}</Link>
    <LinkButton to="/register-company">{copy.register}</LinkButton>
  </>
  return <header className="landing-header" ref={headerRef}>
    <div className="landing-container landing-header-inner">
      <a href="#home" className="landing-brand"><Brand /></a>
      <nav className="landing-desktop-nav" aria-label={copy.menu}>{sectionLinks}</nav>
      <div className="landing-header-actions">
        <PreferencesControls />
        <div className="landing-desktop-auth">{authLinks}</div>
        <details className="landing-menu" onKeyDown={event => {
          if (event.key === 'Escape' && event.currentTarget.open) {
            event.currentTarget.open = false
            event.currentTarget.querySelector('summary').focus()
          }
        }}>
          <summary className="icon-button" aria-label={copy.menu}><Menu size={20} aria-hidden="true" /></summary>
          <nav aria-label={copy.menu} onClick={event => {
            if (event.target.closest('a')) event.currentTarget.parentElement.open = false
          }}>{sectionLinks}<div>{authLinks}</div></nav>
        </details>
      </div>
    </div>
  </header>
}

function Preview({ labels }) {
  const { number } = useLocale()
  return <figure className="landing-preview">
    <figcaption><LayoutDashboard size={15} aria-hidden="true" />{labels.caption}</figcaption>
    <div className="landing-preview-window" aria-hidden="true">
      <div className="landing-preview-rail">
        <span><Package size={17} /></span><span><LayoutDashboard size={16} /></span>
        <span><Boxes size={16} /></span><span><Truck size={16} /></span><span><BarChart3 size={16} /></span>
      </div>
      <div className="landing-preview-body">
        <div className="landing-preview-heading"><strong>{labels.title}</strong><span>{labels.warehouse}</span></div>
        <div className="landing-preview-data">
          {[132, 4, 1].map((value, index) => <div key={labels.metrics[index]}>
            <span>{labels.metrics[index]}</span><bdi>{number(value)}</bdi>
          </div>)}
        </div>
        <div className="landing-preview-trend">
          <div><strong>{labels.demand}</strong><span>{labels.period}</span></div>
          <div className="landing-preview-chart">{[31, 55, 42, 67, 49, 81, 66].map(height =>
            <span key={height} style={{ blockSize: height + '%' }} />)}</div>
        </div>
        <table className="landing-preview-table">
          <thead><tr><th>{labels.part}</th><th>{labels.balance}</th><th>{labels.status}</th></tr></thead>
          <tbody>{labels.rows.map(([part, sku, quantity, status], index) => <tr key={sku}>
            <td>{part}<span className="landing-preview-sku"><bdi>{sku}</bdi></span></td><td>{number(quantity)}</td>
            <td><span className={index === 0 ? 'preview-in-stock' : 'preview-reorder'}>{status}</span></td>
          </tr>)}</tbody>
        </table>
      </div>
    </div>
  </figure>
}

function Pricing({ copy }) {
  const { language, number } = useLocale()
  const price = new Intl.NumberFormat(language, { style: 'currency', currency: 'USD', currencyDisplay: 'code', maximumFractionDigits: 0 })
  return <section className="landing-section landing-band landing-pricing" id="pricing" tabIndex={-1}>
    <div className="landing-container">
      <h2>{copy.pricingTitle}</h2>
      <p className="landing-note">{copy.pricingNote}</p>
      <div className="landing-grid landing-plans">{plans.map((plan, index) => <article className="landing-card" key={plan.price}>
        <h3>{copy.plans[index]}</h3>
        <p className="landing-price"><bdi>{price.format(plan.price)}</bdi> <span>{copy.month}</span></p>
        <dl>{copy.limits.map((label, limit) => <div key={label}><dt>{label}</dt>
          <dd>{plan.limits[limit] === null ? copy.unlimited : number(plan.limits[limit])}</dd></div>)}</dl>
        <dl className="landing-plan-entitlements">{[[copy.forecast, plan.forecast], [copy.ai, plan.ai]].map(([label, included]) => <div key={label}>
          <dt>{label}</dt><dd className={included ? 'entitlement-on' : 'entitlement-off'}>
            {included ? <Check size={14} aria-hidden="true" /> : <Minus size={14} aria-hidden="true" />}
            {included ? copy.included : copy.unavailable}
          </dd>
        </div>)}</dl>
        <LinkButton to="/register-company" variant={index === 1 ? 'primary' : 'secondary'}>{copy.cta}</LinkButton>
      </article>)}</div>
      <p className="landing-note">{copy.terms}</p>
    </div>
  </section>
}

function FeatureCards({ copy, indices, secondary = false }) {
  return <div className={'landing-grid ' + (secondary ? 'landing-feature-secondary' : 'landing-feature-primary')}>
    {indices.map(index => {
      const [title, detail] = copy.features[index]
      const Icon = icons[index]
      return <article className="landing-card" key={title}>
        <span className="landing-feature-icon"><Icon size={20} aria-hidden="true" /></span>
        <h3>{title}</h3><p>{detail}</p>
      </article>
    })}
  </div>
}

export default function LandingPage() {
  const auth = useAuth()
  const { language, number } = useLocale()
  const copy = landingCopy[language]
  if (auth.authenticated || auth.phase === 'forbidden') return <SessionDestination />

  return <div className="landing" id="home" tabIndex={-1}>
    <a className="skip-link" href="#landing-content">{copy.skip}</a>
    <Header copy={copy} />
    <main id="landing-content" tabIndex={-1}>
      <section className="landing-hero">
        <div className="landing-container landing-hero-inner">
          <div>
            <p className="landing-eyebrow"><Building2 size={17} aria-hidden="true" />{copy.eyebrow}</p>
            <h1>{language === 'ar' ? <>{copy.headline[0]} <span className="landing-title-phrase">{copy.headline[1]}</span> {copy.headline[2]}</> : copy.headline}</h1>
            <p className="landing-intro">{copy.intro}</p>
            <div className="landing-cta">
              <LinkButton to="/register-company">{copy.cta}<ArrowRight className="directional" size={17} aria-hidden="true" /></LinkButton>
              <a href="#features" className="button button-secondary">{copy.explore}</a>
            </div>
          </div>
          <Preview labels={copy.preview} />
        </div>
      </section>
      <section className="landing-section landing-band">
        <div className="landing-container">
          <h2>{copy.problemsTitle}</h2>
          <div className="landing-grid landing-problems">{copy.problems.map(([title, detail]) => <article key={title}>
            <h3>{title}</h3><p>{detail}</p>
          </article>)}</div>
        </div>
      </section>
      <section className="landing-section landing-container" id="features" tabIndex={-1}>
        <h2>{copy.featuresTitle}</h2>
        <FeatureCards copy={copy} indices={featured} />
        <FeatureCards copy={copy} indices={operational} secondary />
      </section>
      <section className="landing-section landing-workflow" id="how-it-works" tabIndex={-1}>
        <div className="landing-container landing-workflow-inner">
          <h2>{copy.stepsTitle}</h2>
          <ol role="list">{copy.steps.map((step, index) => <li key={step}><span aria-hidden="true">{number(index + 1)}</span>{step}</li>)}</ol>
        </div>
      </section>
      <Pricing copy={copy} />
      <section className="landing-section landing-container">
        <h2>{copy.faqTitle}</h2>
        <div className="landing-faq">{copy.faq.map(([question, answer]) => <details key={question}>
          <summary>{question}<Plus size={17} className="landing-faq-toggle" aria-hidden="true" /></summary>
          <p>{answer}</p>
        </details>)}</div>
      </section>
      <section className="landing-container landing-closing">
        <h2>{copy.final}</h2>
        <LinkButton to="/register-company">{copy.cta}<ArrowRight className="directional" size={17} aria-hidden="true" /></LinkButton>
      </section>
    </main>
    <footer className="landing-container landing-footer">
      <a href="#home"><Brand /></a><p>{copy.footer}</p><Link to="/login">{copy.login}</Link>
    </footer>
  </div>
}
