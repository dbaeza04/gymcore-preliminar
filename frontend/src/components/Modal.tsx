import { useEffect, useId, useRef, type ReactNode } from 'react'
import { X } from 'lucide-react'

export default function Modal({ title, onClose, children }: {
  title: string
  onClose: () => void
  children: ReactNode
}) {
  const ref = useRef<HTMLDialogElement>(null)
  const titleId = useId()

  useEffect(() => {
    const dialog = ref.current
    dialog?.showModal()
    return () => dialog?.close()
  }, [])

  return <dialog
    ref={ref}
    className="modal-card app-dialog"
    aria-labelledby={titleId}
    onCancel={event => {
      event.preventDefault()
      onClose()
    }}
    onClick={event => {
      if (event.target !== event.currentTarget) return
      const { top, bottom, left, right } = event.currentTarget.getBoundingClientRect()
      if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) onClose()
    }}
  >
    <header className="modal-header">
      <h2 id={titleId}>{title}</h2>
      <button type="button" className="icon-button" onClick={onClose} aria-label="Cerrar"><X size={20}/></button>
    </header>
    {children}
  </dialog>
}
