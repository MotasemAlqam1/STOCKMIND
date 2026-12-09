import { Route, Routes, useParams } from 'react-router'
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
  return area === 'orders' ? <Routes>
    <Route index element={<OrderList />} />
    <Route path="new" element={<OrderEditor />} />
    <Route path=":id" element={<OrderRoute />} />
    <Route path=":id/edit" element={<OrderRoute edit />} />
    <Route path="*" element={<NotFoundPage />} />
  </Routes> : <Routes>
    <Route index element={<ShipmentList />} />
    <Route path="new" element={<Arrival />} />
    <Route path=":id" element={<ShipmentRoute />} />
    <Route path=":id/inspection" element={<ShipmentRoute step="inspection" />} />
    <Route path=":id/allocations" element={<ShipmentRoute step="allocations" />} />
    <Route path="*" element={<NotFoundPage />} />
  </Routes>
}
