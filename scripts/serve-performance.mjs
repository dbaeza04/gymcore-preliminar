import { spawn } from 'node:child_process'
import { mkdir } from 'node:fs/promises'
import { createServer, request } from 'node:http'
import { setTimeout as sleep } from 'node:timers/promises'

const [rawPort, rawWorkers, cache] = process.argv.slice(2)
const port = Number(rawPort)
const count = Number(rawWorkers)
if (!port || !count || !cache || port + count > 65535) throw new Error('Invalid performance server configuration.')
await mkdir(cache, { recursive: true })
const ports = Array.from({ length: count }, (_, i) => port + i + 1)
const workers = ports.map(workerPort => {
  const handler = '../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php'
  const child = spawn('php', ['-d', 'extension=pdo_sqlite', '-d', 'zend_extension=opcache', '-d',
    'opcache.enable_cli=1', '-d', 'opcache.validate_timestamps=0', '-d', 'opcache.file_cache=' + cache, '-S', '127.0.0.1:' + workerPort, handler],
  { windowsHide: true, stdio: 'ignore' })
  return child
})
function stop() {
  for (const worker of workers) worker.kill()
  process.exit()
}
process.on('exit', () => { for (const worker of workers) worker.kill() })
process.on('SIGINT', stop)
process.on('SIGTERM', stop)

for (const workerPort of ports) {
  let ready = false
  for (let i = 0; i < 30 && !ready; i++) {
    await sleep(250)
    ready = await fetch('http://127.0.0.1:' + workerPort + '/api/health/ready', { signal: AbortSignal.timeout(1500) })
      .then(response => response.ok).catch(() => false)
  }
  if (!ready) throw new Error('PHP worker did not start on port ' + workerPort)
}

let next = 0
createServer((incoming, outgoing) => {
  const upstream = request({ hostname: '127.0.0.1', port: ports[next], path: incoming.url,
    method: incoming.method, headers: { ...incoming.headers, connection: 'close' }, agent: false }, reply => {
    outgoing.writeHead(reply.statusCode, reply.headers)
    reply.pipe(outgoing)
  })
  next = (next + 1) % ports.length
  upstream.on('error', () => {
    if (!outgoing.headersSent) outgoing.writeHead(502)
    outgoing.end()
  })
  incoming.pipe(upstream)
}).listen(port, '127.0.0.1', () => console.log('GymCore performance server at http://127.0.0.1:' + port + ' (' + count + ' PHP workers with OPcache)'))
