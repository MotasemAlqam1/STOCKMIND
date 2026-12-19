import { ArrowRight, ArrowUp, BarChart3, Boxes, Building2, Check, ClipboardList, Languages, LayoutDashboard, Menu, Minus, Package, Plus, ShieldCheck, Sparkles, Truck, Warehouse } from 'lucide-react'
import { useEffect, useLayoutEffect, useRef, useState } from 'react'
import { Link } from 'react-router'
import { Brand, LinkButton } from '../../components/ui'
import { PreferencesControls } from '../../components/PreferencesControls'
import { useAuth, useLocale, useTheme } from '../../context/contexts'
import { SessionDestination } from '../auth/CompanyAccess'
import { landingCopy } from './copy'
import './landing.css'

const sections = ['home', 'features', 'how-it-works', 'pricing']
const sectionTargets = [...sections, 'faq']
const featureIcons = [Warehouse, Boxes, ClipboardList, Truck, BarChart3, ClipboardList, Sparkles, ShieldCheck]
const moduleIcons = [Boxes, Truck, BarChart3, Sparkles]
const problemIcons = [Package, Boxes, ClipboardList, Truck, Warehouse, LayoutDashboard]
const stepIcons = [Building2, ShieldCheck, Check, Warehouse, BarChart3]
// Static public reference from backend/database/seeders/PlanSeeder.php.
const plans = [
  { price: 29, limits: [1, 5, 500], forecast: false, ai: false },
  { price: 59, limits: [5, 20, 5000], forecast: true, ai: false },
  { price: 99, limits: [null, null, null], forecast: true, ai: true },
]

function Header({ copy }) {
  const headerRef = useRef(null)
  const [activeSection, setActiveSection] = useState('home')
  useLayoutEffect(() => {
    const header = headerRef.current
    const landing = header.closest('.landing')
    const sectionElements = sections.map(id => document.getElementById(id))
    let frame = 0
    const updateNavigation = () => {
      frame = 0
      const marker = header.getBoundingClientRect().bottom + 16
      const atBottom = window.scrollY + window.innerHeight >= document.documentElement.scrollHeight - 2
      let current = 'home'
      for (const section of sectionElements.slice(1)) {
        if (section.getBoundingClientRect().top <= marker) current = section.id
      }
      header.toggleAttribute('data-scrolled', window.scrollY > 8)
      setActiveSection(window.scrollY <= 8 ? 'home' : atBottom ? 'pricing' : current)
    }
    const scheduleUpdate = () => {
      if (!frame) frame = requestAnimationFrame(updateNavigation)
    }
    const updateOffset = () => {
      landing.style.setProperty('--landing-nav-height', header.getBoundingClientRect().height + 'px')
      scheduleUpdate()
    }
    const openFragment = () => {
      const id = window.location.hash.slice(1)
      const target = sectionTargets.includes(id) ? document.getElementById(id) : null
      if (!target) return
      target.focus({ preventScroll: true })
      target.scrollIntoView({ block: 'start', behavior: 'instant' })
      scheduleUpdate()
    }
    updateOffset()
    const observer = new ResizeObserver(updateOffset)
    observer.observe(header, { box: 'border-box' })
    observer.observe(landing)
    const initialScroll = requestAnimationFrame(openFragment)
    window.addEventListener('scroll', scheduleUpdate, { passive: true })
    window.addEventListener('resize', scheduleUpdate)
    window.addEventListener('hashchange', openFragment)
    return () => {
      observer.disconnect()
      cancelAnimationFrame(initialScroll)
      cancelAnimationFrame(frame)
      window.removeEventListener('scroll', scheduleUpdate)
      window.removeEventListener('resize', scheduleUpdate)
      window.removeEventListener('hashchange', openFragment)
    }
  }, [])

  const sectionLinks = sections.map((section, index) => <a key={section} href={'#' + section} aria-current={activeSection === section ? 'location' : undefined}>{copy.nav[index]}</a>)
  const authLinks = <>
    <Link className="button button-ghost" to="/login">{copy.login}</Link>
    <LinkButton to="/register-company">{copy.register}<ArrowRight className="directional" size={15} aria-hidden="true" /></LinkButton>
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
          <summary className="icon-button" aria-label={copy.menu}><Menu size={21} aria-hidden="true" /></summary>
          <nav aria-label={copy.menu} onClick={event => {
            if (event.target.closest('a')) event.currentTarget.parentElement.open = false
          }}>{sectionLinks}<div>{authLinks}</div></nav>
        </details>
      </div>
    </div>
  </header>
}

function navigateLandingSection(event) {
  if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return
  const link = event.target.closest('a[href^="#"]')
  if (!link) return
  const id = link.hash.slice(1)
  if (!sectionTargets.includes(id) && id !== 'landing-content') return
  const target = document.getElementById(id)
  if (!target || !event.currentTarget.contains(target)) return
  event.preventDefault()
  if (window.location.hash) history.replaceState(history.state, '', window.location.pathname + window.location.search)
  target.focus({ preventScroll: true })
  if (id === 'home') window.scrollTo({ top: 0, behavior: 'auto' })
  else target.scrollIntoView({ block: 'start', behavior: 'auto' })
}

function SectionLead({ title, intro }) {
  return <div className="landing-section-lead"><h2>{title}</h2><p>{intro}</p></div>
}

function Footer({ copy }) {
  const { language, setLanguage, t } = useLocale()
  const nextLanguage = language === 'en' ? 'ar' : 'en'
  const languageName = nextLanguage === 'ar' ? 'العربية' : 'English'
  const year = new Intl.NumberFormat(language, { useGrouping: false }).format(new Date().getFullYear())
  return <footer className="landing-footer">
    <div className="landing-container">
      <div className="landing-footer-grid">
        <div className="landing-footer-brand">
          <a href="#home"><Brand /></a>
          <p className="landing-footer-tagline">{copy.headline.join(' ')}</p>
          <p className="landing-footer-description">{copy.footer}</p>
        </div>
        <nav aria-label={copy.footerNav}>
          <h2>{copy.footerNav}</h2>
          <a href="#features">{copy.nav[1]}</a>
          <a href="#how-it-works">{copy.nav[2]}</a>
          <a href="#pricing">{copy.nav[3]}</a>
          <a href="#faq">{copy.footerFaq}</a>
        </nav>
        <nav aria-label={copy.footerAccount}>
          <h2>{copy.footerAccount}</h2>
          <Link to="/login">{copy.login}</Link>
          <Link to="/register-company">{copy.cta}</Link>
        </nav>
      </div>
      <div className="landing-footer-bottom">
        <p className="landing-copyright"><bdi>© {year} STOCKMIND.</bdi> {copy.footerCopyright}</p>
        <div className="landing-footer-actions">
          <button type="button" className="language-button landing-footer-language" aria-label={`${t('Switch language')} · ${languageName}`} onClick={() => setLanguage(nextLanguage)}>
            <Languages size={18} aria-hidden="true" /><span lang={nextLanguage}>{languageName}</span>
          </button>
          <a href="#home" className="button button-secondary landing-back-to-top"><ArrowUp size={18} aria-hidden="true" />{copy.footerTop}</a>
        </div>
      </div>
    </div>
  </footer>
}

function StockTable({ labels }) {
  const { number } = useLocale()
  return <table className="landing-preview-table">
    <thead><tr><th>{labels.part}</th><th>{labels.balance}</th><th>{labels.status}</th></tr></thead>
    <tbody>{labels.rows.map(([part, sku, quantity, status], index) => <tr key={sku}>
      <td><span className="landing-part-cell"><span className="landing-part-icon"><Package size={16} /></span><span>{part}<small><bdi>{sku}</bdi></small></span></span></td>
      <td><bdi>{number(quantity)}</bdi></td>
      <td><span className={index === 0 ? 'landing-status landing-status-good' : 'landing-status landing-status-warn'}>{status}</span></td>
    </tr>)}</tbody>
  </table>
}

function DemandChart({ labels, forecast = false }) {
  const { number } = useLocale()
  const observations = [5, 9, 7, 12, 8, 14, 10]
  const values = forecast ? [...observations, 9, 9, 9] : observations
  return <div className="landing-chart">
    <div className="landing-visual-heading"><strong>{forecast ? labels.forecast : labels.demand}</strong><small>{forecast ? labels.sample : labels.period}</small></div>
    <div className="landing-chart-plot" dir="ltr">
      <div className="landing-chart-axis">{[15, 10, 5, 0].map(value => <span key={value}>{number(value)}</span>)}</div>
      <div className="landing-chart-bars">{values.map((value, index) => <div className={index >= observations.length ? 'landing-projected' : ''} key={index} style={{ '--bar-height': value / 15 * 100 + '%' }}>
        <span /><small>{number(index + 1)}</small>
      </div>)}</div>
    </div>
    {forecast && <div className="landing-chart-legend"><span>{labels.actual}</span><span>{labels.projected}</span></div>}
  </div>
}

function DashboardPreview({ caption, alt }) {
  const { language } = useLocale()
  const { theme } = useTheme()
  return <figure className="landing-preview">
    <div className="landing-preview-frame">
      <img src={`${import.meta.env.BASE_URL}demo/company-${language}-${theme}.jpg`} alt={alt} width="1280" height="760" fetchPriority="high" />
    </div>
    <figcaption><span aria-hidden="true" />{caption}</figcaption>
  </figure>
}

function LabeledRows({ items, icons }) {
  return <div className="landing-labeled-rows">{items.map((item, index) => {
    const Icon = icons[index]
    return <div key={item}><Icon size={17} /><span>{item}</span></div>
  })}</div>
}

function AssistantPreview({ labels }) {
  return <div className="landing-chat">
    <div className="landing-chat-question">{labels.question}</div>
    <div className="landing-chat-answer"><Sparkles size={18} /><div><p>{labels.answer}</p><small>{labels.source}</small></div></div>
    <small className="landing-chat-note"><ShieldCheck size={14} />{labels.readOnly}</small>
  </div>
}

function FeatureVisual({ index, labels }) {
  const { number } = useLocale()
  switch (index) {
    case 0:
      return <div className="landing-location-tree">{labels.locationLabels.map((label, item) => {
        const Icon = [Warehouse, LayoutDashboard, Boxes][item]
        return <div key={label} style={{ '--tree-indent': item * 16 + 'px' }}><Icon size={18} /><span>{label}</span><Check size={15} /></div>
      })}</div>
    case 1:
      return <div className="landing-stock-flow">{labels.movements.map((label, item) => <div key={label}><span>{label}</span><bdi className={item === 2 ? 'landing-movement-out' : ''}>{['+','↔','−'][item]} {number([24, 12, 8][item])}</bdi></div>)}</div>
    case 2:
      return <LabeledRows items={labels.purchaseLabels} icons={[Building2, ClipboardList, Check]} />
    case 3:
      return <LabeledRows items={labels.inspection} icons={[Package, Check, Warehouse]} />
    case 4:
      return <DemandChart labels={labels} forecast />
    case 5:
      return <LabeledRows items={labels.suppliers} icons={[Building2, Truck, Boxes]} />
    case 6:
      return <AssistantPreview labels={labels} />
    case 7:
      return <LabeledRows items={labels.roles} icons={[ShieldCheck, Warehouse, ClipboardList]} />
  }
}

function Features({ copy }) {
  return <section className="landing-section landing-container" id="features" tabIndex={-1}>
    <SectionLead title={copy.featuresTitle} intro={copy.featuresIntro} />
    <div className="landing-bento">
      {copy.features.map(([title, detail], index) => {
        const Icon = featureIcons[index]
        return <article className={'landing-feature-card landing-feature-' + index} key={index}>
          <div className="landing-feature-copy"><span className="landing-feature-icon"><Icon size={21} aria-hidden="true" /></span><h3>{title}</h3><p>{detail}</p></div>
          <div className="landing-feature-visual" aria-hidden="true"><FeatureVisual index={index} labels={copy.preview} /></div>
        </article>
      })}
    </div>
    <p className="landing-example-note">{copy.preview.caption}</p>
  </section>
}

function ModulePreview({ index, labels }) {
  const Icon = moduleIcons[index]
  return <div className="landing-module-window" aria-hidden="true">
    <div className="landing-module-top"><span><Icon size={18} />{[labels.title, labels.order, labels.forecast, labels.assistant][index]}</span><small>{labels.sample}</small></div>
    {index === 0 && <div className="landing-module-content"><StockTable labels={labels} /><FeatureVisual index={1} labels={labels} /></div>}
    {index === 1 && <div className="landing-module-content landing-module-purchase">
      <div><ClipboardList size={25} /><strong>{labels.order}</strong><span className="landing-status landing-status-good">{labels.orderStatus}</span></div>
      <ArrowRight className="directional landing-module-arrow" size={22} />
      <div><Truck size={25} /><strong>{labels.shipmentTitle}</strong><span className="landing-status landing-status-good">{labels.confirmed}</span><small>{labels.fulfilment}</small></div>
      <LabeledRows items={labels.inspection} icons={[Package, Check, Warehouse]} />
    </div>}
    {index === 2 && <div className="landing-module-content"><DemandChart labels={labels} forecast /><div className="landing-module-recommendation"><span><ClipboardList size={20} /></span><div><strong>{labels.reorder}</strong><small>{labels.forecastNote}</small></div></div></div>}
    {index === 3 && <div className="landing-module-content"><AssistantPreview labels={labels} /></div>}
  </div>
}

function Showcase({ copy }) {
  const [active, setActive] = useState(0)
  const [, title, detail] = copy.showcase[active]
  return <section className="landing-section landing-showcase">
    <div className="landing-container">
      <SectionLead title={copy.showcaseTitle} intro={copy.showcaseIntro} />
      <div className="landing-showcase-grid">
        <div className="landing-module-options" role="group" aria-label={copy.showcaseTitle}>{copy.showcase.map(([name], index) => {
          const Icon = moduleIcons[index]
          return <button type="button" key={index} aria-pressed={active === index} onClick={() => setActive(index)}>
            <Icon size={20} aria-hidden="true" /><span>{name}</span><ArrowRight className="directional" size={17} aria-hidden="true" />
          </button>
        })}</div>
        <div className="landing-module-panel" aria-live="polite">
          <div className="landing-module-description"><h3>{title}</h3><p>{detail}</p></div>
          <ModulePreview index={active} labels={copy.preview} />
        </div>
      </div>
    </div>
  </section>
}

function Pricing({ copy }) {
  const { language, number } = useLocale()
  const price = new Intl.NumberFormat(language, { style: 'currency', currency: 'USD', currencyDisplay: 'code', maximumFractionDigits: 0 })
  return <section className="landing-section landing-pricing" id="pricing" tabIndex={-1}>
    <div className="landing-container">
      <SectionLead title={copy.pricingTitle} intro={copy.pricingNote} />
      <div className="landing-plans">{plans.map((plan, index) => <article className="landing-plan" key={plan.price}>
        <div><h3>{copy.plans[index]}</h3><p>{copy.planDescriptions[index]}</p></div>
        <p className="landing-price"><bdi>{price.format(plan.price)}</bdi> <span>{copy.month}</span></p>
        <dl>{copy.limits.map((label, limit) => <div key={label}><dt>{label}</dt>
          <dd>{plan.limits[limit] === null ? copy.unlimited : number(plan.limits[limit])}</dd></div>)}</dl>
        <dl className="landing-plan-entitlements">{[[copy.forecast, plan.forecast], [copy.ai, plan.ai]].map(([label, included]) => <div key={label}>
          <dt>{label}</dt><dd className={included ? 'entitlement-on' : 'entitlement-off'}>
            {included ? <Check size={15} aria-hidden="true" /> : <Minus size={15} aria-hidden="true" />}
            {included ? copy.included : copy.unavailable}
          </dd>
        </div>)}</dl>
        <LinkButton to="/register-company" variant={index === 1 ? 'primary' : 'secondary'}>{copy.cta}<ArrowRight className="directional" size={16} aria-hidden="true" /></LinkButton>
      </article>)}</div>
      <p className="landing-note">{copy.terms}</p>
    </div>
  </section>
}

function GuestLanding({ copy }) {
  const { number } = useLocale()
  const landingRef = useRef(null)
  useEffect(() => {
    if (!('IntersectionObserver' in window) || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return
    const observer = new IntersectionObserver(entries => {
      for (const entry of entries) {
        if (entry.isIntersecting) {
          entry.target.classList.add('landing-revealed')
          observer.unobserve(entry.target)
        }
      }
    }, { threshold: 0.1 })
    landingRef.current.querySelectorAll('.landing-section-lead, .landing-feature-card, .landing-plan').forEach(element => observer.observe(element))
    return () => observer.disconnect()
  }, [])
  return <div className="landing" id="home" tabIndex={-1} ref={landingRef} onClick={navigateLandingSection}>
    <a className="skip-link" href="#landing-content">{copy.skip}</a>
    <Header copy={copy} />
    <main id="landing-content" tabIndex={-1}>
      <section className="landing-hero">
        <div className="landing-container landing-hero-inner">
          <div className="landing-hero-copy">
            <h1>{copy.headline[0]} <span>{copy.headline[1]}</span></h1>
            <p className="landing-intro">{copy.intro}</p>
            <div className="landing-cta">
              <LinkButton to="/register-company">{copy.cta}<ArrowRight className="directional" size={18} aria-hidden="true" /></LinkButton>
              <a href="#features" className="button button-secondary">{copy.explore}</a>
            </div>
            <p className="landing-audience"><ShieldCheck size={18} aria-hidden="true" />{copy.audience}</p>
          </div>
          <DashboardPreview caption={copy.dashboardCaption} alt={copy.dashboardAlt} />
        </div>
        <div className="landing-container landing-pillars">{copy.pillars.map((pillar, index) => {
          const Icon = [Warehouse, Boxes, BarChart3][index]
          return <div key={pillar}><Icon size={23} aria-hidden="true" /><span>{pillar}</span></div>
        })}</div>
      </section>
      <section className="landing-section landing-problem-band">
        <div className="landing-container landing-problem-layout">
          <SectionLead title={copy.problemsTitle} intro={copy.problemsIntro} />
          <div className="landing-problems">{copy.problems.map(([title, detail], index) => {
            const Icon = problemIcons[index]
            return <article key={title}><Icon size={21} aria-hidden="true" /><div><h3>{title}</h3><p>{detail}</p></div></article>
          })}</div>
        </div>
      </section>
      <Features copy={copy} />
      <Showcase copy={copy} />
      <section className="landing-section landing-workflow" id="how-it-works" tabIndex={-1}>
        <div className="landing-container">
          <SectionLead title={copy.stepsTitle} intro={copy.stepsIntro} />
          <ol role="list">{copy.steps.map(([title, detail], index) => {
            const Icon = stepIcons[index]
            return <li key={title}><div className="landing-step-icon"><Icon size={23} aria-hidden="true" /><span>{number(index + 1)}</span></div><h3>{title}</h3><p>{detail}</p></li>
          })}</ol>
        </div>
      </section>
      <Pricing copy={copy} />
      <section className="landing-section landing-container landing-faq-layout" id="faq" tabIndex={-1}>
        <SectionLead title={copy.faqTitle} intro={copy.faqIntro} />
        <div className="landing-faq">{copy.faq.map(([question, answer]) => <details key={question}>
          <summary>{question}<Plus size={19} className="landing-faq-toggle" aria-hidden="true" /></summary>
          <p>{answer}</p>
        </details>)}</div>
      </section>
      <section className="landing-container landing-closing">
        <div><h2>{copy.final}</h2><p>{copy.finalIntro}</p></div>
        <LinkButton to="/register-company">{copy.cta}<ArrowRight className="directional" size={18} aria-hidden="true" /></LinkButton>
      </section>
    </main>
    <Footer copy={copy} />
  </div>
}

export default function LandingPage() {
  const auth = useAuth()
  const { language } = useLocale()
  if (auth.authenticated || auth.phase === 'forbidden') return <SessionDestination />
  return <GuestLanding copy={landingCopy[language]} />
}
