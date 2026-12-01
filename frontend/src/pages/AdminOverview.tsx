import { useState, type ChangeEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { CalendarDays, ChevronDown, Clock3, Package, Users, Wallet, ArrowRight, LogIn } from 'lucide-react'
import { Bar, BarChart, CartesianGrid, Line, LineChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { api } from '../api/client'
import CapacityCard from '../components/CapacityCard'
import LoadingState from '../components/LoadingState'
import StatCard from '../components/StatCard'
import type { Dashboard, GymReport } from '../types'

type Period = GymReport['period']

const periods = { day: 'Día', week: 'Semana', month: 'Mes', year: 'Año' } satisfies Record<Period, string>
const money = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' })
const calendar = new Intl.DateTimeFormat('es-MX', { dateStyle: 'long', timeZone: 'UTC' })
const monthName = new Intl.DateTimeFormat('es-MX', { month: 'short', timeZone: 'UTC' })
const asDate = (value: string) => new Date(value + 'T00:00:00Z')
const tooltipStyle = { background: '#1c1c1e', border: '1px solid #3a3a3c', borderRadius: 12 }
const axisStroke = '#949498'

function bucketLabel(bucket: string, period: Period) {
  if (period === 'day') return bucket + ':00'
  if (period === 'year') return monthName.format(asDate(bucket + '-01'))

  return bucket.slice(8) + '/' + bucket.slice(5, 7)
}

export default function AdminOverview({ onNavigate }: { onNavigate: (section: string) => void }) {
  const [period, setPeriod] = useState<Period>('day')
  const query = useQuery({
    queryKey: ['dashboard', 'admin', period],
    queryFn: () => api<Dashboard & { report: GymReport }>('/dashboard?period=' + period),
    refetchInterval: 15000,
  })
  const report = query.data?.report
  const points = report?.series.map(point => ({ ...point, label: bucketLabel(point.bucket, report.period) }))
  const changePeriod = (event: ChangeEvent<HTMLSelectElement>) => setPeriod(event.target.value as Period)

  return <>
    <div className="page-title">
      <div>
        <h1>Resumen del gimnasio</h1>
        {report && <p className="muted" aria-live="polite">{report.from === report.through
          ? calendar.format(asDate(report.from))
          : calendar.format(asDate(report.from)) + ' al ' + calendar.format(asDate(report.through))}</p>}
      </div>
      <label className="date-chip dashboard-period">
        <CalendarDays size={18} aria-hidden="true"/>
        <select aria-label="Periodo de estadísticas" value={period} onChange={changePeriod}>
          {Object.entries(periods).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
        </select>
        <ChevronDown size={16} aria-hidden="true"/>
      </label>
    </div>
    {query.isPending && <LoadingState label="Cargando estadísticas"/>}
    {query.isError && <section className="panel">
      <p className="error-text" role="alert">No se pudieron cargar las estadísticas del periodo.</p>
      <button className="secondary-button" onClick={() => void query.refetch()}>Reintentar</button>
    </section>}
    {query.data && report && <>
      <div className="stats-grid">
        <StatCard label="Ingresos del periodo" value={money.format(report.revenue)} detail="Pagos confirmados" icon={Wallet}/>
        <StatCard label="Entradas registradas" value={report.visits} detail="Accesos durante el periodo" icon={LogIn}/>
        <StatCard label="Socios con membresía" value={report.members} detail="Con vigencia durante el periodo" icon={Users}/>
        <StatCard label="Vencimientos" value={report.expirations} detail="Membresías que terminan en el periodo" icon={Clock3} accent="orange"/>
      </div>
      <div className="dashboard-grid">
        <section className="panel chart-panel">
          <h2>Flujo de acceso</h2>
          <div className="chart-wrap"><ResponsiveContainer width="100%" height="100%">
            <BarChart data={points} accessibilityLayer>
              <CartesianGrid strokeDasharray="3 3" stroke="#3a3a3c" vertical={false}/>
              <XAxis dataKey="label" stroke={axisStroke} minTickGap={22}/>
              <YAxis stroke={axisStroke} allowDecimals={false}/>
              <Tooltip contentStyle={tooltipStyle}/>
              <Bar dataKey="visits" name="Entradas" fill="#f5f5f7" radius={[5, 5, 0, 0]}/>
            </BarChart>
          </ResponsiveContainer></div>
        </section>
        <section className="panel chart-panel">
          <h2>Ingresos (MXN)</h2>
          <div className="chart-wrap"><ResponsiveContainer width="100%" height="100%">
            <LineChart data={points} accessibilityLayer>
              <CartesianGrid strokeDasharray="3 3" stroke="#3a3a3c" vertical={false}/>
              <XAxis dataKey="label" stroke={axisStroke} minTickGap={22}/>
              <YAxis stroke={axisStroke}/>
              <Tooltip contentStyle={tooltipStyle} formatter={value => money.format(Number(value))}/>
              <Line type="monotone" dataKey="revenue" name="Ingresos" stroke="#f5f5f7" strokeWidth={2.5} dot={false}/>
            </LineChart>
          </ResponsiveContainer></div>
        </section>
        <section className="panel">
          <h2>Ocupación actual</h2>
          <CapacityCard capacity={query.data.capacity}/>
          <button className="text-action" onClick={() => onNavigate('access')}>Administrar accesos <ArrowRight size={15}/></button>
        </section>
        <section className="panel">
          <h2>Inventario actual</h2>
          <StatCard label="Stock bajo" value={report.low_stock} detail="Productos activos por reponer" icon={Package} accent="red"/>
          <button className="text-action" onClick={() => onNavigate('store')}>Ver inventario <ArrowRight size={15}/></button>
        </section>
      </div>
    </>}
  </>
}
