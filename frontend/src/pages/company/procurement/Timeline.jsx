import { useLocale } from '../../../context/contexts'
import { shipmentStage } from '../../../utils/workflow.mjs'

const orders = ['draft', 'pending_approval', 'approved', 'ordered', 'partially_received', 'received']
const shipping = ['Arrival recorded', 'Inspection saved', 'Allocation completed', 'confirmed']

export function Timeline({ order, shipment }) {
  const { t } = useLocale()
  const steps = order ? orders : shipping
  const position = order ? orders.indexOf(order.status) : shipmentStage(shipment)
  if (position < 0) return <strong role="status">{t((order ?? shipment).status)}</strong>
  return <ol className="workflow-timeline" aria-label={t('Progress')}>
    {steps.map((step, index) => <li key={step} aria-current={position === index ? 'step' : undefined}
      data-complete={position > index}>
      <span aria-hidden="true">{position > index ? '✓' : index + 1}</span> {t(step)}
    </li>)}
  </ol>
}
