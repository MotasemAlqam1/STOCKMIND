import { useState } from 'react'
import { useLocale } from '../../context/contexts'
import { Rotor } from '../../components/PartsIcons'

const text = {
  ar: {
    item: 'قرص فرامل', example: 'مثال استلام', stages: ['الوصول', 'الفحص', 'التأكيد'],
    notes: ['وصلت ٥ قطع. الرصيد الحالي ١١ قطعة.', 'قُبلت ٤ قطع ورُفضت قطعة. الرصيد ما زال ١١.', 'أُضيفت ٤ قطع بحركة واحدة. الرصيد الآن ١٥.'],
  },
  en: {
    item: 'Brake rotor', example: 'Sample receipt', stages: ['Arrival', 'Inspection', 'Confirmation'],
    notes: ['5 units delivered. On hand: 11.', '4 accepted, 1 rejected. Still 11 on hand.', '4 posted in one movement. Now 15 on hand.'],
  },
}

export default function ReceiptDemo() {
  const { language } = useLocale()
  const [step, setStep] = useState(0)
  const { item, example, stages, notes } = text[language]
  return <figure className="receipt-demo">
    <img alt="" width="1120" height="747" fetchPriority="high"
      src={import.meta.env.BASE_URL + 'demo/rotor.webp'}
      srcSet={import.meta.env.BASE_URL + 'demo/rotor-small.webp 600w, ' + import.meta.env.BASE_URL + 'demo/rotor.webp 1120w'}
      sizes="(max-width: 960px) 92vw, (max-width: 1400px) 49vw, 650px" />
    <figcaption>
      <div className="receipt-title"><Rotor /><strong>{item}</strong><span>{example}</span></div>
      <div role="group" aria-label={example}>
        {stages.map((label, i) => <button key={label} type="button" aria-pressed={step === i}
          onClick={() => setStep(i)}>{label}</button>)}
      </div>
      <p role="status" aria-atomic="true">{notes[step]}</p>
    </figcaption>
  </figure>
}
