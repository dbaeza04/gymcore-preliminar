import { readFile } from 'node:fs/promises'
import { performance } from 'node:perf_hooks'

const [base, fixturePath] = process.argv.slice(2)
if (!base || !fixturePath) throw new Error('Usage: node scripts/measure-performance.mjs <API origin> <fixture.json>')
const fixture = JSON.parse(await readFile(fixturePath, 'utf8'))
const numeric = values => [...values].sort((a, b) => a - b)
const percentile = (sorted, p) => Math.round(sorted[Math.ceil(sorted.length * p) - 1])

async function request(path, token, body) {
  const started = performance.now()
  try {
    const result = await fetch(new URL(path, base), {
      method: body ? 'POST' : 'GET',
      headers: { Accept: 'application/json', Authorization: 'Bearer ' + token, 'Content-Type': 'application/json' },
      signal: AbortSignal.timeout(45000),
      body: body ? JSON.stringify(body) : undefined,
    })
    await result.arrayBuffer()
    return { ms: performance.now() - started, status: result.status, ok: result.ok }
  } catch (error) {
    return { ms: performance.now() - started, status: error.cause?.code ?? error.name, ok: false }
  }
}

async function measure(path, tokens, body) {
  const began = performance.now()
  const samples = await Promise.all(tokens.map(token => request(path, token, body)))
  const elapsed = performance.now() - began
  const times = numeric(samples.map(sample => sample.ms))
  const status = {}
  for (const sample of samples) status[sample.status] = (status[sample.status] ?? 0) + 1
  return { method: body ? 'POST' : 'GET', path, concurrent: tokens.length, elapsed_ms: Math.round(elapsed),
    p50_ms: percentile(times, 0.5), p95_ms: percentile(times, 0.95), max_ms: percentile(times, 1),
    errors: samples.filter(sample => !sample.ok).length, status }
}

const paths = ['/api/access/status', '/api/my/routines', '/api/dashboard']
for (const path of paths) {
  for (const token of fixture.tokens.slice(0, 16)) await request(path, token)
}
const baseline = []
for (const path of paths) {
  const samples = []
  for (const token of fixture.tokens.slice(0, 10)) samples.push(await request(path, token))
  const times = numeric(samples.map(sample => sample.ms))
  baseline.push({ path, samples: samples.length, p95_ms: percentile(times, 0.95), max_ms: percentile(times, 1),
    errors: samples.filter(sample => !sample.ok).length })
}
const concurrent = []
for (const path of paths) concurrent.push(await measure(path, fixture.tokens))
const workout = { duration_seconds: 120, sets: [{ exercise_id: fixture.exercise_id, set_number: 1, weight_kg: 10, reps: 8, completed: true }] }
const trainingWrite = await measure('/api/workouts', fixture.tokens.slice(0, 10), workout)
const criteria = {
  at_200_users_within_1500_ms: concurrent.slice(0, 2).every(result => !result.errors && result.max_ms <= 1500),
  sample_with_10000_records_each_within_2000_ms: [...baseline, trainingWrite].every(result => !result.errors && result.max_ms <= 2000),
}
console.log(JSON.stringify({ run_at: new Date().toISOString(), attendance_records: fixture.attendance_records,
  workout_records: fixture.workout_records, baseline, concurrent, training_write: trainingWrite, criteria }, null, 2))
if (Object.values(criteria).includes(false) || concurrent.some(result => result.errors)) process.exitCode = 1
