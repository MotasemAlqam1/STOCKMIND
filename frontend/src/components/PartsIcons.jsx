function Mark({ children, size = 20, ...attrs }) {
  return <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor"
    strokeWidth="1.7" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...attrs}>{children}</svg>
}

export function Rotor(props) {
  return <Mark {...props}>
    <circle cx="12" cy="12" r="9.5" /><circle cx="12" cy="12" r="4.5" />
    <path d="M12 4.7v.6m0 13.4v.6M4.7 12h.6m13.4 0h.6M12 12h.01" />
  </Mark>
}

export function Rack(props) {
  return <Mark {...props}>
    <path d="M3 3v18M21 3v18M3 10h18M3 19h18M6 10V4h7v6m-3-6v2M7 19v-6h10v6m-5-6v2" />
  </Mark>
}

export function Inbound(props) {
  return <Mark {...props}>
    <path d="M12 2v11m-4-4 4 4 4-4M6 8 3 15v6h18v-6l-3-7M3 15h5l1.5 2h5l1.5-2h5" />
  </Mark>
}

export function Outbound(props) {
  return <Mark {...props}>
    <path d="M12 13V2M8 6l4-4 4 4M6 9l-3 6v6h18v-6l-3-6M3 15h5l1.5 2h5l1.5-2h5" />
  </Mark>
}
