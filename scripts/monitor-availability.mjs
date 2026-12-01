import { appendFile, readFile } from 'node:fs/promises'
import { setTimeout as sleep } from 'node:timers/promises'

const [target, logPath, rawInterval = '60', rawSamples = '0'] = process.argv.slice(2)
if (!target || !logPath) throw new Error('Usage: node scripts/monitor-availability.mjs <ready URL> <jsonl log> [interval seconds] [sample count; 0 = continuous]')

const interval = Number(rawInterval)
const sampleCount = Number(rawSamples)
if (!Number.isSafeInteger(interval) || interval < 1 || !Number.isSafeInteger(sampleCount) || sampleCount < 0) {
  throw new Error('Provide a positive interval and a non-negative sample count.')
}

const zone = process.env.GYM_TIME_ZONE || 'America/Mexico_City'
const opens = process.env.GYM_OPENS ?? '00:00'
const closes = process.env.GYM_CLOSES ?? '24:00'
const days = (process.env.GYM_OPEN_DAYS ?? 'Mon,Tue,Wed,Thu,Fri,Sat,Sun').split(',')
const calendar = new Intl.DateTimeFormat('en-CA', {
  timeZone: zone, weekday: 'short', year: 'numeric', month: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23',
})
function localTime(time) {
  const parts = Object.fromEntries(calendar.formatToParts(new Date(time)).map(part => [part.type, part.value]))
  return { month: parts.year + '-' + parts.month, day: parts.weekday, clock: parts.hour + ':' + parts.minute }
}

function duringService(time) {
  const local = localTime(time)
  return days.includes(local.day) && local.clock >= opens && local.clock < closes
}

async function sample() {
  const started = Date.now()
  if (!duringService(started)) return

  let status
  let ok = false
  try {
    const reply = await fetch(target, { cache: 'no-store', signal: AbortSignal.timeout(5000) })
    status = reply.status
    ok = reply.ok && (await reply.json()).status === 'ok'
  } catch (error) {
    status ??= error.name
  }
  const entry = { time: new Date(started).toISOString(), status, ok, ms: Date.now() - started }
  await appendFile(logPath, JSON.stringify(entry) + '\n')
  console.log(JSON.stringify(entry))
}

if (target === 'report') {
  const records = (await readFile(logPath, 'utf8')).trim().split(/\r?\n/).filter(Boolean).map(JSON.parse)
  const months = {}
  const spacing = interval * 1000
  const buckets = new Set()
  for (const record of records) {
    const bucket = Math.floor(Date.parse(record.time) / spacing)
    if (buckets.has(bucket)) continue
    buckets.add(bucket)
    const key = localTime(record.time).month
    const totals = months[key] ??= { total: 0, ok: 0, first: record.time, last: record.time }
    totals.total++
    if (record.ok) totals.ok++
    totals.last = record.time
  }
  for (const [month, totals] of Object.entries(months)) {
    const [year, number] = month.split('-').map(Number)
    const start = Date.UTC(year, number - 1, 1) - 86400000
    const end = Date.UTC(year, number, 1) + 86400000
    let expected = 0
    // The schedule is specified to the minute. Count seconds only for intervals below one minute.
    const step = interval < 60 && 60 % interval === 0 ? 60000 : spacing
    for (let time = Math.ceil(start / step) * step; time < end; time += step) {
      if (localTime(time).month === month && duringService(time)) expected += step / spacing
    }
    console.log(JSON.stringify({ month, ...totals, expected, observed_percent: 100 * totals.total / expected,
      sample_availability_percent: 100 * totals.ok / totals.total }))
  }
} else {
  for (let i = 0; sampleCount === 0 || i < sampleCount; i++) {
    const began = Date.now()
    await sample()
    if (sampleCount === 0 || i + 1 < sampleCount) await sleep(Math.max(0, interval * 1000 - (Date.now() - began)))
  }
}
