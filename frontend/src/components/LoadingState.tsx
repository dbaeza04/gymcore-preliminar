export default function LoadingState({ label = 'Cargando contenido' }: { label?: string }) {
  return <div className="loading-state" role="status">
    <span className="sr-only">{label}</span>
    <div className="loading-placeholder" aria-hidden="true"><i/><i/><i/></div>
  </div>
}
