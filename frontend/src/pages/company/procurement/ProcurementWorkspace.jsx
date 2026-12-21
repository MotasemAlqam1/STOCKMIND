import { Route, Routes, useParams } from 'react-router'
import { useAuth } from '../../../context/contexts'
import { canOpenPurchaseOrderForm, canReceiveShipment } from '../../../context/workspaceAccess.mjs'
import { CompanyAccessDenied } from '../../auth/CompanyAccess'
import { NotFoundPage } from '../../auth/AuthPages'
import { OrderDetail, OrderEditor, OrderList } from './PurchasingOrders'
import { Arrival, ShipmentDetail, ShipmentList } from './Shipments'
import { Worksheet } from './ShipmentWorksheets'
import './procurement.css'

function OrderRoute({ edit = false }) {
  const { id } = useParams()
  return edit ? <OrderEditor key={id} id={id} /> : <OrderDetail key={id} id={id} />
}

function ShipmentRoute({ step }) {
  const { id } = useParams()
  return step ? <Worksheet key={id + step} id={id} step={step} /> : <ShipmentDetail key={id} id={id} />
}

export default function ProcurementWorkspace({ area }) {
  const { access } = useAuth()
  return area === 'orders' ? <Routes>
    <Route index element={<OrderList />} />
    <Route path="new" element={canOpenPurchaseOrderForm(access) ? <OrderEditor /> : <CompanyAccessDenied />} />
    <Route path=":id" element={<OrderRoute />} />
    <Route path=":id/edit" element={canOpenPurchaseOrderForm(access, true) ? <OrderRoute edit /> : <CompanyAccessDenied />} />
    <Route path="*" element={<NotFoundPage />} />
  </Routes> : <Routes>
    <Route index element={<ShipmentList />} />
    <Route path="new" element={canReceiveShipment(access) ? <Arrival /> : <CompanyAccessDenied />} />
    <Route path=":id" element={<ShipmentRoute />} />
    <Route path=":id/inspection" element={canReceiveShipment(access, 'inspection') ? <ShipmentRoute step="inspection" /> : <CompanyAccessDenied />} />
    <Route path=":id/allocations" element={canReceiveShipment(access, 'allocations') ? <ShipmentRoute step="allocations" /> : <CompanyAccessDenied />} />
    <Route path="*" element={<NotFoundPage />} />
  </Routes>
}
