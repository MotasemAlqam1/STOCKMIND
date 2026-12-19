import { Component, Suspense, useEffect, useRef } from 'react'
import { useLocation } from 'react-router'
import { useLocale } from '../context/contexts'
import { Button, Card, Loading } from './ui'

function RouteLoadError({ fullPage }) {
  const { t } = useLocale()
  const message = useRef(null)
  useEffect(() => { message.current?.focus() }, [])

  const content = <Card><div className="empty">
    <div role="alert" className="stack compact-gap" ref={message} tabIndex={-1}>
      <strong>{t('Unable to load this page')}</strong>
      <p>{t('Reload this page to try again.')}</p>
    </div>
    <Button onClick={() => window.location.reload()}>{t('Reload page')}</Button>
  </div></Card>
  return fullPage ? <main className="screen-center">{content}</main> : content
}

class RouteErrorBoundary extends Component {
  state = { failed: false, pathname: this.props.pathname }

  static getDerivedStateFromError() {
    return { failed: true }
  }

  static getDerivedStateFromProps({ pathname }, state) {
    return pathname !== state.pathname ? { failed: false, pathname } : null
  }

  render() {
    return this.state.failed ? <RouteLoadError fullPage={this.props.fullPage} /> : this.props.children
  }
}

export function RouteLoadBoundary({ children, fullPage = false }) {
  const { pathname } = useLocation()
  return <RouteErrorBoundary pathname={pathname} fullPage={fullPage}>
    <Suspense fallback={<Loading />}>{children}</Suspense>
  </RouteErrorBoundary>
}
