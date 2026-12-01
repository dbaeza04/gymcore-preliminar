import { useState, type FormEvent } from 'react'
import { useMutation } from '@tanstack/react-query'
import { put } from '../api/client'
import Modal from './Modal'
import type { Product } from '../types'

type InventoryValues = Partial<{ stock: number; price: number }>

export default function ProductInventoryEditor({ product, onClose, onSaved, onRefresh }: {
  product: Product
  onClose: () => void
  onSaved: (product: Product) => void
  onRefresh: () => void
}) {
  const [stock, setStock] = useState(String(product.stock))
  const [price, setPrice] = useState(String(product.price))
  const save = useMutation({
    mutationFn: (body: InventoryValues & { expected: InventoryValues }) =>
      put<{ product: Product }>('/admin/products/' + product.id, body),
    onSuccess: result => onSaved(result.product),
    onError: onRefresh,
  })

  const stockChanged = Number(stock) !== Number(product.stock)
  const priceChanged = Number(price) !== Number(product.price)

  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    if (save.isPending || (!stockChanged && !priceChanged)) return

    const changes: InventoryValues = {}
    const expected: InventoryValues = {}
    if (stockChanged) {
      changes.stock = Number(stock)
      expected.stock = Number(product.stock)
    }
    if (priceChanged) {
      changes.price = Number(price)
      expected.price = Number(product.price)
    }

    save.mutate({ ...changes, expected })
  }

  return <Modal title={'Editar ' + product.name} onClose={() => { if (!save.isPending) onClose() }}>
    <form className="stack-form" onSubmit={submit}>
      <p className="muted">SKU: {product.sku}</p>
      <div className="form-grid">
        <label>Stock disponible<input required type="number" min="0" max="4294967295" step="1"
          value={stock} onChange={event => setStock(event.target.value)}/></label>
        <label>Precio (MXN)<input required type="number" min="0" max="99999999.99" step="0.01"
          value={price} onChange={event => setPrice(event.target.value)}/></label>
      </div>
      {save.error && <p className="error-text" role="alert">{save.error.message}</p>}
      <div className="inline-actions">
        <button type="button" className="secondary-button" disabled={save.isPending} onClick={onClose}>Cancelar</button>
        <button className="primary-button" disabled={save.isPending || (!stockChanged && !priceChanged)}>
          {save.isPending ? 'Guardando…' : 'Guardar cambios'}
        </button>
      </div>
    </form>
  </Modal>
}
