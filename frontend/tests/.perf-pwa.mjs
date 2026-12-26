import { createServer } from "node:http"
// UI regression checks with isolated API fixtures; no requests reach a real backend.
// Set CATALOG_FAVORITES=1 to run only the favorites scenario.
// Set CATALOG_IDENTITY=1 for identity verification and returning to interrupted forms.
// Set CATALOG_PROFILE=1 to check both account dashboards at ten screen sizes.
// Set CATALOG_ADMIN=1 for the administration dashboard and booking details.
// Set CATALOG_DEPOSITS=1 for provider, client and admin deposit actions.
// Set CATALOG_CLAIMS=1 for missed pickup, counteroffer and admin review.
// Set CATALOG_NOTICES=1 for the inbox, preferences and cancellation withdrawal.
// Set CATALOG_CONTRACTS=1 for checkout and reservation document previews.
// Set CATALOG_DISCOUNTS=1 for discounts, deposit, calendar and checkout.
// Run Vite first. Optionally set CATALOG_CDP to an existing Chrome debugging URL.
import assert from 'node:assert/strict'
import { spawn } from 'node:child_process'
import { existsSync } from 'node:fs'
import { mkdir, readFile, writeFile } from 'node:fs/promises'
import path from 'node:path'
import { setTimeout as delay } from 'node:timers/promises'
import { formatDate, hour, localFields, midnight, shift } from '../src/utils/calendar.js'


const outputs = new URL('../dist/', import.meta.url)
const shell = await readFile(new URL('index.html', outputs), 'utf8')
const initialWorker = await readFile(new URL('sw.js', outputs), 'utf8')
let release = 1
let offline = false
let missingChunk = ''
const mime = { '.js':'text/javascript', '.css':'text/css', '.woff2':'font/woff2', '.webp':'image/webp', '.webmanifest':'application/manifest+json' }
const server = createServer(async (req, res) => {
  const { pathname } = new URL(req.url, 'http://127.0.0.1')
  if (offline) {
    res.destroy()
    return
  }
  res.setHeader('Cache-Control', 'no-store')
  if (pathname.startsWith('/api/')) {
    res.writeHead(pathname.endsWith('/me') ? 401 : 200, { 'Content-Type': 'application/json' })
    res.end(JSON.stringify({ release }))
    return
  }
  if (['/', '/auth', '/profile', '/map', '/company/1'].includes(pathname)) {
    res.writeHead(200, { 'Content-Type': 'text/html' })
    res.end(shell.replace('<html ', '<html data-release="' + release + '" '))
    return
  }
  if (pathname === '/sw.js') {
    res.writeHead(200, { 'Content-Type': 'text/javascript' })
    res.end(initialWorker.replace(/offline\.html",revision:"[a-f0-9]+"/, 'offline.html",revision:"test' + release + '"') + '\n//' + release)
    return
  }
  if (pathname === '/offline.html') {
    res.writeHead(200, { 'Content-Type': 'text/html' })
    res.end(await readFile(new URL('offline.html', outputs)))
    return
  }
  if (missingChunk && pathname.startsWith(`/assets/${missingChunk}-`) && pathname.endsWith('.js')) {
    res.writeHead(404).end()
    return
  }
  try {
    const file = await readFile(new URL('.' + pathname, outputs))
    res.writeHead(200, { 'Content-Type': mime[path.extname(pathname)] || 'application/octet-stream' })
    res.end(file)
  } catch {
    res.writeHead(404).end()
  }
})
await new Promise(resolve => server.listen(0, '127.0.0.1', resolve))
const base = 'http://127.0.0.1:' + server.address().port

const captchaEnabled = process.env.CATALOG_TURNSTILE === '1'
const captchaScript = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
const protectedActions = {
  '/api/auth/register': 'register',
  '/oauth/google/role': 'register',
  '/api/auth/forgot-password': 'forgot_password',
  '/api/auth/verification/resend': 'verification_resend',
  '/api/contact': 'contact',
  '/api/support/invoice': 'invoice_recovery',
  '/api/reports': 'report',
}
// The browser suite has no keys or network access to Stripe. Simulate the
// Stripe.js boundary independently from the backend reservation fixture.
const stripeFixture = `
  window.Stripe = () => ({
    elements(options) {
      window.paymentQA = { options, methods: {} }
      return {
        update(options) { window.paymentQA.options = options },
        create(kind, config) {
          window.paymentQA.methods[kind] = config
          const listeners = {}
          return {
            on(name, fn) { listeners[name] = fn },
            mount(host) {
              host.dataset.element = kind
              listeners.ready({ availablePaymentMethods: {} })
            },
            destroy() {},
          }
        },
        async submit() { return {} },
      }
    },
    async confirmPayment() {
      if (!window.paymentQA.retry) {
        window.paymentQA.retry = true
        return { error: { type: 'card_error', message: 'Test decline' } }
      }
      return { paymentIntent: { status: 'succeeded' } }
    },
  })
`
let intentRequests = 0
const captchaFixture = `
  (() => {
    let id = 0;
    const widgets = new Map();
    const find = action => [...widgets.values()].find(widget => widget.options.action === action);
    const solve = widget => widget.options.callback(widget.options.action + ':' + crypto.randomUUID());
    window.turnstileQA = {
      pause: false,
      options: action => find(action)?.options,
      solve: action => solve(find(action)),
      expire: action => find(action).options['expired-callback'](),
      timeout: action => find(action).options['timeout-callback'](),
      widgetCount: () => widgets.size,
    };
    const schedule = widget => queueMicrotask(() => {
      if (widgets.has(widget.id) && !window.turnstileQA.pause) solve(widget);
    });
    window.turnstile = {
      render(element, options) {
        const widget = { id: ++id, options };
        widgets.set(widget.id, widget);
        schedule(widget);
        return widget.id;
      },
      reset(id) { schedule(widgets.get(id)); },
      remove(id) { widgets.delete(id); },
    };
  })();
`
const artifacts = path.resolve('node_modules/.cache/catalog-qa')
await mkdir(artifacts, { recursive: true })
let browser
let endpoint = process.env.CATALOG_CDP
if (!endpoint) {
  const executable = process.env.CATALOG_BROWSER_PATH || ['C:/Program Files/Google/Chrome/Application/chrome.exe', 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'].find(candidate => existsSync(candidate))
  assert.ok(executable, 'Set CATALOG_BROWSER_PATH to a Chromium browser')
  const profile = path.join(artifacts, `profile-${Date.now()}`)
  browser = spawn(executable, ['--headless=new', '--disable-gpu', '--no-sandbox', '--remote-debugging-port=0', `--user-data-dir=${profile}`, '--no-first-run', '--no-default-browser-check', 'about:blank'], { windowsHide: true, stdio: 'ignore' })
  for (let attempt = 0; attempt < 100; attempt++) {
    try {
      const port = (await readFile(path.join(profile, 'DevToolsActivePort'), 'utf8')).split('\n')[0]
      endpoint = `http://127.0.0.1:${port}`
      break
    } catch {
      await delay(100)
    }
  }
}
assert.ok(endpoint, 'Chrome debugging endpoint did not start')
const target = await fetch(`${endpoint}/json/new?${encodeURIComponent(`${base}/map`)}`, { method: 'PUT' }).then(response => response.json())
const socket = new WebSocket(target.webSocketDebuggerUrl)
await new Promise((resolve, reject) => {
  socket.addEventListener('open', resolve, { once: true })
  socket.addEventListener('error', reject, { once: true })
})
let sequence = 0
const pending = new Map()
const failures = []
const writes = []
let bookingLists = 0
let failBookings = false
const photoReads = []
const spentCaptchaTokens = new Set()
let rejectContactOnce = false
let showPickupReservations = false
let transportFixture = 'default'
let bookingSequence = 300
let latestBooking
let preferences = { email_reminders: true, email_updates: true }
let inbox = []
const signing = {
  enabled: true, is_demo: true, session: null, status: 'unsigned', history: [], count: 0,
  parties: { nomnieks: 'unsigned', iznomatajs: 'unsigned' }, signatures: {}, sha256: 'a'.repeat(64),
}
let signingLifetime = 120_000
const reportSigning = structuredClone(signing)
const report = {
  status: 'waiting', version: 1, revision: 0, number: 'ER-NA-00000301', contract: 'ER-NL-00000301', booking: 301,
  planned: '22/12/26 15:05', end: '25/12/26 15:05', early: true, available: true, location: 'Rīga',
  schema: {
    readings: ['km', 'charge'], conditions: ['body', 'interior', 'wheels', 'cleanliness', 'damage', 'faults'],
    categories: ['front', 'left', 'damage'], equipment: ['keys', 'documents', 'firstAid', 'triangle', 'cable'],
  },
  parties: { iznomatajs: { name: 'SIA Īre', email: 'test@example.test' }, nomnieks: { name: 'Ирина Тестова' } },
  vehicle: { veids: 'Auto', marka: 'Test', modelis: 'Model', degvielas_veids: 'Elektro' },
  inspection: { owner: {}, client: {}, photos: [] }, versions: [], history: [],
}

const returnSigning = structuredClone(signing)
const returnReport = {
  ...structuredClone(report), returning: true, number: 'ER-AA-00000301', handover: report.number,
  planned: '2026-12-22T13:05:00Z', started: '2026-12-22T12:55:00Z', end: '2026-12-25T13:05:00Z',
  early: false, overdue: true, clauses: { 10: { ru: '10. Возврат', lv: '10. Atdošana', en: '10. Return' } },
}

function handoverFixture (url, request, report, reportSigning) {
  const role = signIn.persona.loma === providerRole ? 'iznomatajs' : 'nomnieks'
  if (url.pathname.includes('/paraksti')) {
    const result = advanceSigning(request, reportSigning)
    if (result.count === 2) {
      Object.assign(report, { status: 'completed', available: false })
      if (report.returning) report.signedAt = '2026-12-26T14:00:00Z'
      else report.actual = '22/12/26 14:55'
    }
    return result
  }
  if (url.pathname.endsWith('/review')) {
    const document = { ...agreementFixture('lv', request).document, title: report.returning ? 'Atdošanas akts' : 'Nodošanas akts', photos: [] }
    if (report.returning) document.sections.push({
      title: 'Salīdzinošā apskate', comparison: [['Virsbūve', 'Iepriekšējais stāvoklis', 'A'.repeat(100)]], paragraphs: [],
    })
    return { version: 1, document, review: { token: 'review-lv', sha256: reportSigning.sha256 } }
  }
  if (request.method === 'POST') {
    if (new Headers(request.headers).get('content-type').includes('multipart/form-data')) {
      report.inspection.photos.push({ role, id: 1, category: 'front' })
    } else {
      const body = JSON.parse(request.postData)
      assert.equal(body.revision, report.revision)
      if (body.action === 'receive') {
        assert.ok(report.returning && !report.actual)
        Object.assign(report, { actual: '2026-12-26T12:35:00Z', status: 'draft', overdue: false })
      } else {
        if (body.action !== 'save') assert.equal(body.early, report.returning ? undefined : true)
        report.status = { submit: 'review', approve: 'signing', save: 'draft' }[body.action]
        report.inspection[role === 'iznomatajs' ? 'owner' : 'client'] = body.fields
      }
    }
    report.revision++
  }
  return { ...report, role }
}

function agreementFixture (locale, request) {
  if (locale === 'paraksti') {
    return advanceSigning(request, signing)
  }
  const result = { document: {
    locale, number: latestBooking.ligums.numurs, reference: 'Rezervācija #301 · 16/12/26 15:05 · Europe/Riga · v1.0',
    title: { lv: 'Transportlīdzekļa nomas līgums', ru: 'Договор аренды транспортного средства', en: 'Vehicle rental agreement' }[locale],
    warning: 'Projekts juridiskai pārbaudei pirms komerciālas lietošanas.', status: 'DEMO / NAV PARAKSTĪTS',
    sections: [
      { title: '1. Līguma puses', parties: [['Iznomātājs', 'SIA Īre', [['E-pasts', 'w'.repeat(65) + '@example.test']]], ['Nomnieks', 'Ирина Тестова', []]] },
      { title: '3. Nomas periods', fields: [['Saņemšana', '16/12/26 15:05 (+02:00)']] },
      { title: '4. Nomas maksa un norēķinu kārtība', rows: [['Nomas maksa pēc atlaides', '999999.99 EUR'], ['Kopā maksāšanai', '999999.99 EUR']] },
      { title: '5. Drošības nauda', note: ['Piezīme', '<img src=x>' + 'Ю'.repeat(500)] },
      { title: '20. Pušu paraksti', signatures: ['Iznomātājs', 'Nomnieks'] },
    ],
  } }
  if (locale === 'lv' && latestBooking.ligums.signing) {
    result.review = { token: 'review-lv', sha256: signing.sha256 }
  }
  return result
}

function advanceSigning (request, signing) {
  const role = signIn.persona.loma === providerRole ? 'iznomatajs' : 'nomnieks'
  const time = '21/12/26 15:05'
  if (signing.session && Date.parse(signing.session.expires_at) <= Date.now()) {
    signing.session = null
    signing.parties[role] = 'expired'
    signing.history[0].status = 'expired'
  }
  if (request.method === 'POST') {
    const body = JSON.parse(request.postData)
    if (body.method) {
      assert.deepEqual(body, { review: 'review-lv', consent: true, method: body.method })
      const card = body.method === 'eid'
      signing.session = {
        id: 'demo-session', step: card ? 'insert' : 'ready', method: body.method,
        challenge: card ? 'DEMO-ABC01234' : '0123', expires_at: new Date(Date.now() + signingLifetime).toISOString(),
      }
      signing.parties[role] = 'pending'
      signing.history.unshift({ role, method: body.method, time, status: 'pending' })
    } else if (['connect', 'check'].includes(body.action)) {
      signing.session.step = body.action === 'connect' ? 'connected' : 'ready'
    } else {
      if (body.action === 'confirm') {
        assert.equal(signing.session.step, 'ready')
        signing.count++
        signing.signatures[role] = { method: signing.session.method, name: role === 'nomnieks' ? 'Ирина Тестова' : 'SIA Īre', signed_at: time }
        signing.status = signing.count === 2 ? 'completed' : 'waiting_iznomatajs'
        if (signing.count === 2) {
          signing.final_sha256 = 'f'.repeat(64)
        }
        signing.parties[role] = 'signed'
      } else {
        assert.equal(body.action, 'reject')
        signing.status = 'rejected'
        signing.parties[role] = 'rejected'
      }
      signing.history[0].status = signing.parties[role]
      signing.session = null
    }
  }
  if (signing.session) {
    signing.session.server_time = new Date().toISOString()
  }
  return { ...signing, role, can_sign: !signing.signatures[role] }
}
let calendarBlock
let calendarNow
let takenDay
const documentsFromServiceWorker = new Map()
let identitySession
const signIn = { scenario: null, persona: null, pending: null, selectedRole: null, language: null, lastProfile: null }
const deletion = { blockers: 0, conflict: false, google: false, confirmed: false, checks: 0 }
const recovery = { requestLimit: false, invalidLink: false }
const verification = { resendStatus: 202, confirmCode: 'invalid_verification_link', active: false, autoPersona: null, resetRequired: false }
const googleIdentity = { vards: 'Anna', uzvards: 'Ozola', epasts: 'anna@example.com' }
const providerRole = 'pakalpojumu_sniedzejs'
const savedVehicles = new Set()
let favoriteWrites = 0
let rejectFavorite = false
const adminQueries = []
const adminUser = { persona_id: 18, vards: 'QA', uzvards: 'User', epasts: 'qa@example.test',
  loma: 'klients', verified_at: '2026-11-01T12:00:00Z', created_at: '2026-11-01T12:00:00Z', active_restrictions: 0 }
function signedInPersona (role, completed = false) {
  return {
    ...googleIdentity,
    loma: role,
    persona_id: 99,
    profile_completed: completed,
    profile_missing_fields: ['kontakttalrunis', ...(role === 'klients'
      ? ['lietotajvards']
      : ['registracijas_numurs', 'iela', 'majas_numurs', 'pilseta', 'pasta_indekss'])],
    ...(role === 'klients' ? { klients: { klients_id: 99 } } : { pakalpojumu_sniedzejs: { sniedzejs_id: 99 } }),
  }
}

function verificationResponse (postData) {
  const { interactive, auto_login: autoLogin } = JSON.parse(postData)
  const code = verification.confirmCode === 'verification_interaction_required' && interactive ? 'email_verified' : verification.confirmCode
  const responseCode = {
    email_verified: 200,
    verification_interaction_required: 409,
    verification_link_expired: 410,
    invalid_verification_link: 422,
    verification_unavailable: 503,
  }[code]

  verification.active = responseCode === 200
  if (!verification.active) {
    return { responseCode, result: { code } }
  }
  if (autoLogin && verification.autoPersona) {
    signIn.persona = verification.autoPersona
    return { responseCode, result: { code, token: 'activation-auto-token', persona: signIn.persona } }
  }
  return { responseCode, result: { code, password_reset_required: verification.resetRequired, active_session: Boolean(signIn.persona) } }
}

const types = ['Automašīna', 'Motocikls', 'Kvadracikls', 'Laiva', 'Velosipēds', 'Furgons'].map((nosaukums, index) => ({ veids_id: index + 1, nosaukums }))
const providerCoordinates = [[56.95, 24.1], [56.96, 24.12], [56.94, 24.09], [56.58, 21.08], [56.59, 21.09], [56.6, 21.1], [56.61, 21.11]]
const pickupAddress = { address: 'Brīvības iela 10', city: 'Rīga', postalCode: 'LV-1010' }
const fullPickupAddress = 'Brīvības iela 10, Rīga, LV-1010'
const photoFixture = 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAABCAIAAAB7QOjdAAAAD0lEQVR4nGNkaGhgYGAAAASOAQIcpy90AAAAAElFTkSuQmCC'
const publicPhotos = '/api/transport/1/public-photos'
const testDiscounts = process.env.CATALOG_DISCOUNTS === '1'
const depositQuote = { deposit_cents: 12550, deposit_terms: 'Return clean' }
const discountedQuote = { subtotal: '20.00', discount_percent: 10, discount_amount: '2.00', rental_total: '18.00', ...depositQuote, total: '143.50' }
const vehicles = Array.from({ length: 12 }, (_, index) => ({
  ...(testDiscounts && index === 0 ? depositQuote : {}),
  discounts_enabled: (testDiscounts || process.env.CATALOG_FAVORITES === '1') && index === 0,
  discounts: index === 0 ? [{ minimum: 4, unit: 'hour', percent: 10 }, { minimum: 7, unit: 'day', percent: 20 }] : [],
  transportlidzeklis_id: index + 1,
  sniedzejs_id: index < 6 ? 1 : index - 4,
  marka: index === 0 ? 'Toyota' : (index === 1 ? 'Honda' : `Brand ${index + 1}`),
  modelis: index === 0 ? 'Corolla' : (index === 1 ? 'CB500' : 'Touring'),
  veids_id: index % types.length + 1,
  veids: types[index % types.length],
  atrumkarba: index % 2 === 0 ? 'Automāts' : 'Mehānika',
  degvielas_veids: index % 2 === 0 ? 'Elektro' : 'Benzīns',
  dienas_nomas_cena: 20 + index * 5,
  registracijas_numurs: `QA-${index + 1}`,
  statuss: index === 10 ? 'neaktivs' : (index === 11 ? 'aiznemts' : 'pieejams'),
  vaditaja_apliecibas_kategorija: ({ 0: 'B', 1: 'A2', 3: 'NONE', 6: 'B' })[index] ?? null,
  photos_count: index === 0 ? 2 : (index === 3 ? 1 : 0),
  primary_photo_url: index === 0 ? `${publicPhotos}/21` : (index === 3 ? '/api/transport/4/public-photos/99' : null),
  atsauksmju_skaits: 3,
  videjais_vertejums: 4.7,
  rezervacijas: [],
  sniedzejs: { sniedzejs_id: index < 6 ? 1 : index - 4, persona: { vards: 'Rental', uzvards: String(index < 6 ? 1 : index - 4) } },
  pickup_location: { ...pickupAddress, latitude: providerCoordinates[index < 6 ? 0 : index - 5][0], longitude: providerCoordinates[index < 6 ? 0 : index - 5][1] },
}))

function catalogResponse (method) {
  if (method === 'POST') {
    return { responseCode: 201, result: vehicles[0] }
  }
  if (transportFixture === 'error') {
    return { responseCode: 503, result: {} }
  }
  if (transportFixture === 'pagination') {
    const extraListings = Array.from({ length: 7 }, (_, index) => ({
      ...vehicles[1], transportlidzeklis_id: 100 + index, modelis: `Extra ${index + 1}`,
    }))
    return { responseCode: 200, result: [...vehicles, ...extraListings] }
  }
  return { responseCode: 200, result: vehicles }
}

function bookingFixture (pathname, request) {
  if (failBookings && request.method === 'GET') return { result: {}, responseCode: 503 }
  if (takenDay && pathname === '/api/rezervacijas' && request.method === 'POST') {
    return { result: { message: 'Conflict' }, responseCode: 409 }
  }
  const result = bookingResponse(pathname, request)
  return { result, responseCode: result.pending_id ? 409 : 200 }
}

function bookingResponse (pathname, { method, postData }) {
  if (method === 'GET' && pathname === `/api/rezervacijas/${bookingSequence}`) {
    return { ...latestBooking, server_time: new Date().toISOString() }
  }
  if (method === 'GET') {
    bookingLists++
    const reservations = [{
      rezervacija_id: 1, apmaksas_statuss: 'apmaksata', kopa_summa: '99.98', invoice_available: true,
      sakuma_laiks: '2025-10-01T10:00:00Z', beigu_laiks: '2025-10-03T10:00:00Z',
      maksajumi: [{ maksajums_id: 1, rezervacija_id: 1, summa: '99.98', currency: 'eur', payment_method: 'legacy',
        statuss: 'apstiprinats', created_at: '2025-09-10T12:00:00Z' }],
      transporta_snapshot: { marka: 'Volkswagen', modelis: 'Golf' },
      transportlidzeklis: { marka: 'Audi', modelis: 'A4', sniedzejs: { persona_deleted: true, persona: null } },
      klients: { persona_deleted: true, persona: null },
    }]
    if (process.env.CATALOG_PROFILE === '1') {
      Object.assign(reservations[0].maksajumi[0], {
        payment_method: 'google_pay', is_test: true, refund_status: 'partial',
        refunds: [{ status: 'succeeded', amount_cents: 500, refunded_at: '2025-09-10T12:05:00Z' }],
      })
    }
    if (showPickupReservations) {
      const upcoming = {
        transportlidzeklis: vehicles[0],
        sakuma_laiks: new Date(Date.now() + 86_400_000).toISOString(),
        beigu_laiks: new Date(Date.now() + 172_800_000).toISOString(),
        kopa_summa: '49.99',
      }
      reservations.push(
        { ...upcoming, rezervacija_id: 2, apmaksas_statuss: 'apmaksata', pickup_location: pickupAddress },
        { ...upcoming, rezervacija_id: 3, apmaksas_statuss: 'neapmaksata', pickup_location: pickupAddress,
          reservation_status: 'pending_payment', server_time: new Date().toISOString(), expires_at: new Date(Date.now() + 120_000).toISOString() },
        { ...upcoming, rezervacija_id: 4, apmaksas_statuss: 'apmaksata' },
      )
    }
    if (latestBooking) {
      reservations.push({ ...latestBooking, server_time: new Date().toISOString() })
    }
    return reservations
  }
  if (pathname === '/api/rezervacijas/quote') {
    const period = JSON.parse(postData)
    return {
      quote_token: 'a'.repeat(64), unit: 'day', units: 1, unit_price: '20.00',
      paid_until: period.beigu_laiks, total: '20.00', duration_seconds: 86_400,
      ...(testDiscounts && { ...discountedQuote, duration_seconds: 14400, unit: 'hour', units: 4, unit_price: '5.00', settings: vehicles[0] }),
    }
  }
  if (pathname === '/api/rezervacijas' && method === 'POST') {
    assert.equal(JSON.parse(postData).quote_token, 'a'.repeat(64))
    if (latestBooking?.reservation_status === 'pending_payment') {
      return { pending_id: latestBooking.rezervacija_id, message: 'Continue payment' }
    }
    latestBooking = {
      deposit: testDiscounts ? { statuss: 'awaiting_payment', amount_cents: 12550 } : null,
      ...JSON.parse(postData),
      transportlidzeklis: vehicles.find(item => item.transportlidzeklis_id === JSON.parse(postData).transportlidzeklis_id),
      pricing_snapshot: bookingResponse('/api/rezervacijas/quote', { method, postData }),
      expires_at: new Date(Date.now() + 900_000).toISOString(),
      reservation_status: 'pending_payment',
      rezervacija_id: ++bookingSequence,
      kopa_summa: testDiscounts ? discountedQuote.total : '20.00',
      apmaksas_statuss: 'neapmaksata',
    }
    return latestBooking
  }
  if (pathname === `/api/rezervacijas/${bookingSequence}/payment-intent` && method === 'POST') {
    intentRequests++
    if (bookingSequence === 301 && intentRequests > 1) return { status: 'processing' }
    return { status: 'requires_payment_method', publishable_key: 'pk_test_browser', client_secret: 'fixture' }
  }
  if (pathname === `/api/rezervacijas/${bookingSequence}` && method === 'DELETE') {
    latestBooking = null
    return { reservation_status: 'cancelled' }
  }
  return {}
}

function send (method, params = {}) {
  const id = ++sequence
  return new Promise((resolve, reject) => {
    pending.set(id, { resolve, reject })
    socket.send(JSON.stringify({ id, method, params }))
  })
}
socket.addEventListener('message', async event => {
  const message = JSON.parse(event.data)
  if (message.id) {
    const promise = pending.get(message.id)
    pending.delete(message.id)
    if (message.error) {
      promise?.reject(new Error(JSON.stringify(message.error)))
    } else {
      promise?.resolve(message.result)
    }
  } else if (message.method === 'Runtime.consoleAPICalled' && message.params.type === 'error') {
    failures.push(message.params.args.map(arg => arg.value || arg.description))
  } else if (message.method === 'Runtime.exceptionThrown') {
    failures.push(message.params.exceptionDetails)
  } else if (message.method === 'Network.responseReceived' && message.params.type === 'Document') {
    const { url, fromServiceWorker } = message.params.response
    documentsFromServiceWorker.set(url, fromServiceWorker)
  } else if (message.method === 'Fetch.requestPaused') {
    const { requestId, request } = message.params
    try {
      const url = new URL(request.url)
      if (url.origin === 'https://www.google.com' && url.pathname === '/maps/dir/') {
        await send('Fetch.fulfillRequest', {
          requestId,
          responseCode: 200,
          responseHeaders: [{ name: 'Content-Type', value: 'text/html' }],
          body: Buffer.from('<title>External navigation destination</title>').toString('base64'),
        })
        return
      }
      if (request.url === captchaScript || url.hostname === 'js.stripe.com') {
        await send('Fetch.fulfillRequest', {
          requestId,
          responseCode: 200,
          responseHeaders: [{ name: 'Content-Type', value: 'application/javascript' }],
          body: Buffer.from(request.url === captchaScript ? captchaFixture : stripeFixture).toString('base64'),
        })
        return
      }
      let result = {}
      let responseCode = 200
      let responseBody
      const responseHeaders = [{ name: 'Content-Type', value: 'application/json' }]
      if (request.method !== 'GET' && request.method !== 'OPTIONS') {
        const headers = new Headers(request.headers)
        writes.push({
          method: request.method,
          path: url.pathname,
          body: request.postData,
          language: headers.get('accept-language'),
          authorization: headers.get('authorization'),
          contentType: headers.get('content-type'),
        })
      }
      const challengedLogin = url.pathname === '/api/auth/login' && signIn.scenario === 'admin-login'
      const action = challengedLogin ? 'login' : protectedActions[url.pathname]
      const body = captchaEnabled && action && request.postData ? JSON.parse(request.postData) : {}
      if (captchaEnabled && action && body.turnstile_token) {
        assert.match(body.turnstile_token, new RegExp(`^${action}:`))
        assert.ok(!spentCaptchaTokens.has(body.turnstile_token), 'A CAPTCHA token was sent twice')
        spentCaptchaTokens.add(body.turnstile_token)
      } else if (captchaEnabled && protectedActions[url.pathname] && request.method === 'POST') {
        assert.fail(`Missing CAPTCHA for ${url.pathname}`)
      }
      if (url.pathname === '/api/notifications/preferences') {
        if (request.method === 'PUT') preferences = JSON.parse(request.postData)
        result = preferences
      } else if (url.pathname.startsWith('/api/notifications')) {
        if (request.method === 'PATCH') {
          for (const item of inbox) {
            if (url.pathname.endsWith('/read') || url.pathname.endsWith('/' + item.id)) item.read = true
          }
        }
        result = { items: inbox, unread: inbox.filter(item => !item.read).length, more: false }
      } else if (url.pathname === '/api/auth/me') {
        result = { persona: signIn.persona, google_pending: signIn.pending }
        responseCode = signIn.persona || signIn.pending ? 200 : 401
      } else if (url.pathname === '/api/auth/register') {
        const { email } = JSON.parse(request.postData)
        responseCode = 201
        result = { code: 'verification_required', email, mail_status: 'sent', retry_after: 60 }
      } else if (url.pathname === '/api/auth/login') {
        if (captchaEnabled && challengedLogin && !body.turnstile_token) {
          responseCode = 422
          result = { code: 'captcha_required' }
        } else if (signIn.scenario === 'admin-login') {
          signIn.persona = signedInPersona('administrators', true)
          result = { token: 'admin-token', persona: signIn.persona }
        } else if (signIn.scenario === 'blocked-login') {
          responseCode = 403
          result = { code: 'account_blocked', reason: 'QA account hold', ends_at: null }
        } else if (verification.active) {
          signIn.persona = signedInPersona('klients', true)
          result = { token: 'verified-token', persona: signIn.persona }
        } else {
          responseCode = 403
          result = { code: 'email_not_verified' }
        }
      } else if (url.pathname === '/api/admin/bookings/' + latestBooking?.rezervacija_id) {
        result = latestBooking
      } else if (url.pathname === '/api/admin/bookings/301/history') {
        result = { last_page: 1, data: [{ source: 'booking', event: 'created', at: latestBooking.sakuma_laiks }] }
      } else if (url.pathname === '/api/admin/deposits/301') {
        result = { ...latestBooking.deposit, rezervacija: latestBooking }
      } else if (url.pathname === '/api/admin/bookings' && (process.env.CATALOG_CONTRACTS || process.env.CATALOG_ADMIN)) {
        adminQueries.push(Object.fromEntries(url.searchParams))
        result = { last_page: 1, data: [latestBooking] }
      } else if (url.pathname === '/api/admin/claims') {
        result = { last_page: 1, data: [{ ...latestBooking.claim, rezervacija: latestBooking }] }
      } else if (url.pathname.startsWith('/api/rezervacijas/301/claim') || url.pathname.startsWith('/api/admin/claims/301/')) {
        if (request.method === 'POST') {
          applyClaimAction(url.pathname.split('/').pop())
        }
        result = { booking: latestBooking, claim: latestBooking.claim, can_review: latestBooking.claim?.statuss === 'partial' || !!latestBooking.claim?.priority_at, comparison: latestBooking.comparison }
      } else if (url.pathname === '/api/admin/deposits') {
        result = { last_page: 1, data: [{ ...latestBooking.deposit, rezervacija: latestBooking }] }
      } else if (request.method === 'POST' && (url.pathname.startsWith('/api/rezervacijas/301/deposit/') || url.pathname === '/api/admin/deposits/301/resolve')) {
        const name = url.pathname.split('/').pop()
        const statuss = { complete: 'awaiting_return', request: 'requested', dispute: 'disputed', resolve: 'refunding' }[name]
        result = latestBooking.deposit
        result.statuss = statuss
        if (name === 'request') Object.assign(result, { requested_cents: 5000, evidence: [{ id: 21, mime_type: 'image/png' }] })
        if (name === 'resolve') result.retained_cents = 2500
        result.history.push({ id: result.history.length + 1, event: statuss, reason: 'QA evidence', role: signIn.persona.loma, created_at: new Date().toISOString() })
      } else if (url.pathname === '/api/admin/dashboard') {
        const days = Number(url.searchParams.get('days') || 30)
        result = {
          users: 8, roles: { klients: 5, pakalpojumu_sniedzejs: 2 }, new_registrations: 3, vehicles: 9, active_vehicles: 7,
          hidden_vehicles: 2, bookings: { apmaksata: 4, neapmaksata: 2 }, confirmed_payment_volume: '140.00', test_payment_volume: '20.00',
          lifecycle: { overdue: 1, upcoming: 2, completed: 14, cancelled: 3, inUse: 4, no_show: 1 }, open_claims: 3, conflicts: 1, urgent: 1, disputes: 2,
          money: { test: { rental_cents: 19003, deposit_cents: 10200, refunded_cents: 4500 } },
          active_restrictions: 1, open_reports: 2, recent_bookings: [], recent_actions: [],
          series: Array.from({ length: days }, (_, day) => ({
            date: new Date(Date.UTC(2026, 10, 25 - days + day)).toISOString().slice(0, 10),
            registrations: day % 4, bookings: day % 6, live: day % 3, test: day % 7, legacy: 0,
          })),
        }
      } else if (url.pathname === '/api/admin/users') {
        adminQueries.push(Object.fromEntries(url.searchParams))
        result = { last_page: 2, data: url.searchParams.get('page') === '2' ? [] : [adminUser] }
      } else if (url.pathname === '/api/admin/users/18') {
        result = { user: adminUser, bookings: 0, vehicles: 0, reviews: 0, reports: 0, audit: 0, restrictions: { data: [], last_page: 1, current_page: 1 } }
      } else if (url.pathname === '/api/admin/users/18/restrictions') {
        responseCode = 201
        result = { ierobezojums_id: 1 }
      } else if (url.pathname === '/api/admin/vehicles') {
        const incomplete = url.searchParams.get('missing_photos') === '1' || url.searchParams.get('missing_licence') === '1'
        result = { last_page: 1, data: incomplete ? [vehicles[2]] : [vehicles[0], vehicles[2]] }
      } else if (url.pathname === '/api/admin/vehicles/1') {
        result = vehicles[0]
      } else if (url.pathname === '/api/admin/vehicles/1/photos') {
        result = [21, 22].map(foto_id => ({ foto_id }))
      } else if (/^\/api\/admin\/vehicles\/1\/photos\/(21|22)$/.test(url.pathname)) {
        responseHeaders[0].value = 'image/png'
        responseBody = photoFixture
      } else if (url.pathname.startsWith('/api/admin/')) {
        result = { last_page: 1, data: [] }
      } else if (url.pathname === '/api/auth/verification/resend') {
        responseCode = verification.resendStatus
        result = {
          code: { 200: 'verification_mail_sent', 202: 'verification_requested', 503: 'mail_unavailable' }[responseCode],
          retry_after: 60,
        }
        if (responseCode === 503) {
          responseHeaders.push({ name: 'Retry-After', value: '1' })
        }
      } else if (url.pathname === '/api/auth/verification/confirm') {
        ({ result, responseCode } = verificationResponse(request.postData))
      } else if (url.pathname === '/api/auth/forgot-password') {
        await delay(800)
        responseCode = recovery.requestLimit ? 429 : 200
      } else if (url.pathname === '/api/auth/reset-password') {
        if (recovery.invalidLink) {
          responseCode = 422
          result = { code: 'invalid_reset_link' }
        }
      } else if (url.pathname === '/api/contact' && rejectContactOnce) {
        rejectContactOnce = false
        responseCode = 419
        result = { message: 'Session expired' }
      } else if (url.pathname === '/oauth/google/start') {
        signIn.selectedRole = url.searchParams.get('role')
        signIn.language = url.searchParams.get('lang')
        let destination = '/profile?google=ok'
        if (signIn.scenario === 'cancelled') {
          destination = '/auth?google=cancelled'
        } else if (signIn.scenario === 'returning') {
          signIn.persona = signedInPersona(providerRole, true)
        } else if (signIn.selectedRole && !captchaEnabled) {
          signIn.persona = signedInPersona(signIn.selectedRole)
        } else {
          signIn.pending = { ...googleIdentity, purpose: 'role', loma: signIn.selectedRole }
          destination = '/profile?google=role'
        }
        responseCode = 302
        responseHeaders.push({ name: 'Location', value: destination })
      } else if (url.pathname === '/oauth/google/role') {
        signIn.persona = signedInPersona(JSON.parse(request.postData).loma)
        signIn.pending = null
        result = { next: '/profile?google=ok' }
      } else if (url.pathname === '/oauth/google/deletion') {
        deletion.confirmed = true
        result = { authorization_url: '/profile?delete_google=ok' }
      } else if (url.pathname.startsWith('/api/profile/identity')) {
        const { method, action } = JSON.parse(request.postData || '{}')
        if (method) {
          identitySession = {
            is_demo: true, method, status: 'pending', session_id: 'qa-session',
            challenge: method === 'smart_id' ? '0123' : 'DEMO-1234ABCD',
            server_time: new Date().toISOString(), expires_at: new Date(Date.now() + 120000).toISOString(),
          }
        } else if (action) {
          identitySession = {
            is_demo: true, method: identitySession.method,
            ...(action === 'confirm' ? { status: 'verified', verified_at: new Date().toISOString() } : { status: 'failed', failure_reason: 'rejected' }),
          }
        }
        result = identitySession || signIn.persona.identity
        signIn.persona.identity = { is_demo: true, method: result.method, status: result.status, verified_at: result.verified_at }
      } else if (url.pathname === '/api/rezervacijas' && request.method === 'POST' && signIn.persona?.identity?.status === 'unverified') {
        result = { code: 'identity_required' }
        responseCode = 403
      } else if (url.pathname === '/api/profile/deletion-check') {
        deletion.checks++
        result = {
          can_delete: deletion.blockers === 0,
          blocking_reservations_count: deletion.blockers,
          confirmation_method: deletion.google ? 'google' : 'password',
          google_available: deletion.google,
          google_confirmed: deletion.confirmed,
        }
      } else if (url.pathname === '/api/profile/me') {
        if (deletion.conflict) {
          responseCode = 409
          result = { can_delete: false, blocking_reservations_count: 1, reason: 'active_or_upcoming_reservations' }
        } else {
          signIn.persona = null
          responseCode = 204
        }
      } else if (url.pathname.includes('/nodosana/foto/') || url.pathname.includes('/atdosana/foto/')) {
        responseHeaders[0].value = 'image/jpeg'
        responseBody = photoFixture
      } else if (url.pathname.includes('/nodosana')) {
        result = handoverFixture(url, request, report, reportSigning)
      } else if (url.pathname.includes('/atdosana')) {
        returnReport.before = report.inspection
        result = handoverFixture(url, request, returnReport, returnSigning)
      } else if (url.pathname.includes('/ligums/')) {
        const locale = url.pathname.split('/')[5]
        if (url.pathname.endsWith('/pdf')) {
          responseHeaders[0].value = 'application/pdf'
          responseBody = Buffer.from('%PDF-1.7').toString('base64')
        } else {
          result = agreementFixture(locale, request)
        }
      } else if (url.pathname === '/api/rezervacijas/1/invoice') {
        responseHeaders[0].value = 'text/html'
        responseBody = Buffer.from('<title>EasyRent #1</title>').toString('base64')
      } else if (/^\/api\/rezervacijas(?:\/|$)/.test(url.pathname)) {
        ;({ result, responseCode } = bookingFixture(url.pathname, request))
      } else if (url.pathname === '/api/profile/99') {
        signIn.lastProfile = JSON.parse(request.postData)
        signIn.persona = { ...signIn.persona, ...signIn.lastProfile, profile_completed: true, profile_missing_fields: [] }
        result = { persona: signIn.persona }
      } else if (url.pathname === '/api/auth/logout') {
        signIn.persona = null
        signIn.pending = null
      } else if (url.hostname === 'nominatim.openstreetmap.org') {
        result = url.searchParams.get('q') === 'Brīvības iela, 10, Rīga, LV-1010, Latvia'
          ? [{ lat: '56.9496', lon: '24.1052' }]
          : []
        responseHeaders.push({ name: 'Access-Control-Allow-Origin', value: '*' })
      } else if (url.pathname === '/sanctum/csrf-cookie') {
        responseCode = 204
      } else if (url.pathname === '/api/favorites') {
        result = url.searchParams.has('page')
          ? { data: vehicles.filter(v => savedVehicles.has(v.transportlidzeklis_id)), total: savedVehicles.size, last_page: 1 }
          : [...savedVehicles]
      } else if (url.pathname.startsWith('/api/favorites/')) {
        favoriteWrites++
        const id = Number(url.pathname.split('/').pop())
        if (rejectFavorite) responseCode = 500
        else if (request.method === 'PUT') savedVehicles.add(id)
        else savedVehicles.delete(id)
      } else if (url.pathname.includes('/blocks')) {
        calendarBlock = request.method === 'DELETE' ? null : { ...JSON.parse(request.postData), id: 33, status: 'blocked' }
        result = { id: 33 }
      } else if (url.pathname.endsWith('/availability') || url.pathname.endsWith('/calendar')) {
        result = calendarFixture(url)
      } else if (url.pathname.endsWith('/preview')) {
        const seconds = (Number(url.searchParams.get('end')) - Number(url.searchParams.get('start'))) / 1000
        result = seconds === 61 * 3600
          ? { total: '60.00', unit_price: '20.00', units: 3, unit: 'day', duration_seconds: seconds }
          : { total: '20.00', unit_price: '5.00', units: 4, unit: 'hour', duration_seconds: seconds }
        if (testDiscounts) Object.assign(result, seconds === 14400 ? discountedQuote : { ...depositQuote, rental_total: '20.00', total: '145.50' })
      } else if (url.pathname === '/api/transport/veidi') {
        result = types
      } else if (url.pathname === '/api/transport') {
        ({ responseCode, result } = catalogResponse(request.method))
        if (request.method === 'GET' && responseCode === 200) {
          if (url.searchParams.get('view') === 'map') {
            const providers = {}
            const types = {}
            const vehicles = result.map(({ sniedzejs, pickup_location, veids, ...vehicle }) => {
              providers[vehicle.sniedzejs_id] = { ...sniedzejs, pickup_location }
              types[vehicle.veids_id] = veids
              return vehicle
            })
            result = { vehicles, providers, types }
          } else if (url.searchParams.has('sniedzejs_id')) {
            result = result.filter(vehicle => String(vehicle.sniedzejs_id) === url.searchParams.get('sniedzejs_id'))
          }
        }
      } else if (url.pathname === publicPhotos) {
        photoReads.push(url.pathname)
        result = [21, 22].map(foto_id => ({ foto_id, url: `${publicPhotos}/${foto_id}` }))
      } else if (url.pathname.startsWith(`${publicPhotos}/`) || /^\/api\/transport\/1\/photos\/(21|22)$/.test(url.pathname)) {
        photoReads.push(url.pathname)
        responseHeaders[0].value = 'image/png'
        responseBody = photoFixture
      } else if (url.pathname === '/api/transport/4/public-photos/99') {
        responseCode = 404
      } else if (/^\/api\/transport\/\d+\/photos$/.test(url.pathname)) {
        result = url.pathname === '/api/transport/1/photos' ? [21, 22].map(foto_id => ({ foto_id })) : []
      } else if (url.pathname.startsWith('/api/atsauksmes')) {
        result = []
      }
      await send('Fetch.fulfillRequest', {
        requestId,
        responseCode,
        responseHeaders,
        ...(responseCode === 419 ? { responsePhrase: 'Page Expired' } : {}),
        body: responseCode === 204 ? '' : (responseBody ?? Buffer.from(JSON.stringify(result)).toString('base64')),
      })
    } catch (error) {
      // Leaving a page or changing months can cancel a read before Chromium
      // accepts its fixture response.
      if (request.method === 'GET' && /\/api\/transport(?:\?|\/\d+\/(?:availability|preview|public-photos)\b)/.test(request.url)
        && error.message.includes('Invalid InterceptionId')) return
      failures.push(String(error))
      await send('Fetch.failRequest', { requestId, errorReason: 'Failed' }).catch(() => {})
    }
  }
})
async function evaluate (expression, userGesture = false) {
  const result = await send('Runtime.evaluate', { expression, returnByValue: true, awaitPromise: true, userGesture })
  if (result.exceptionDetails) {
    throw new Error(JSON.stringify(result.exceptionDetails))
  }
  return result.result.value
}
async function waitFor (expression, label = expression) {
  for (let attempt = 0; attempt < 350; attempt++) {
    if (await evaluate(expression)) {
      return
    }
    await delay(100)
  }
  throw new Error(`Timed out: ${label} ${JSON.stringify(failures).slice(0, 900)}`)
}
async function checkFavorites () {
  const button = '.favorite-button'
  const saved = '.favorite-button[aria-pressed=true]'
  await click('.point-row__select')
  await click(button)
  await waitFor('location.pathname === "/auth"')
  assert.equal(favoriteWrites, 0)
  signIn.persona = signedInPersona('klients', true)
  await evaluate('localStorage.setItem("token", "favorites-client")')
  await send('Page.navigate', { url: base + '/map' })
  await waitFor('!!document.querySelector(".point-row__select")')
  await click('.point-row__select')
  await waitFor('!!document.querySelector(".favorite-button:enabled")')
  await evaluate('document.querySelector(".favorite-button").click(); document.querySelector(".favorite-button").click()')
  await waitFor('!!document.querySelector(".favorite-button[aria-pressed=true]")')
  await delay(350)
  assert.equal(favoriteWrites, 1)
  assert.equal(await evaluate('!!document.querySelector(".rental-dialog.v-overlay--active")'), false)
  await click('.rental-vehicle__actions .v-btn:first-child')
  await waitFor('!!document.querySelector(".rental-dialog .favorite-button[aria-pressed=true]")')
  const box = await bounds('.rental-dialog .rental-panel-card')
  assert.ok(Math.abs(box.x + box.width / 2 - 720) < 3)
  rejectFavorite = true
  await click('.rental-dialog ' + button)
  await waitFor('document.querySelectorAll(".favorite-button[aria-pressed=true]").length === 2')
  rejectFavorite = false
  await click('.rental-dialog .rental-panel-header button')
  await click('.map-view-switch [data-view="list"]')
  await waitFor('!!document.querySelector(".list-catalog .favorite-button[aria-pressed=true]")')
  assert.ok(await evaluate('document.querySelector(".list-catalog .discount-badge")?.textContent.includes("20%")'))
  const vehicle = vehicles.find(item => savedVehicles.has(item.transportlidzeklis_id))
  await send('Page.navigate', { url: base + '/company/' + vehicle.sniedzejs_id })
  await waitFor('!!document.querySelector(".vehicle-card__actions .favorite-button[aria-pressed=true]")')
  await click('.profile-menu-btn')
  await evaluate(`[...document.querySelectorAll('.v-list-item')].find(item => item.textContent.includes('Favorites')).click()`)
  await waitFor('!!document.querySelector(".favorites-grid .rental-vehicle")')
  assert.ok(await evaluate('document.querySelector(".favorites-grid .discount-badge")?.textContent.includes("20%")'))
  await click('.favorites-grid .rental-vehicle__actions .v-btn:last-child')
  await waitFor('!!document.querySelector(".rental-picker")')
  await send('Page.navigate', { url: base + '/profile?section=favorites' })
  await waitFor('!!document.querySelector(".favorites-grid .favorite-button[aria-pressed=true]")')
  await click('.profile-hero__logout')
  await waitFor('!localStorage.getItem("user")')
  assert.equal(savedVehicles.size, 1)
  signIn.persona = signedInPersona('klients', true)
  await evaluate('localStorage.setItem("token", "new-session")')
  await evaluate('localStorage.setItem("theme-mode", "dark")')
  await resize(390, 844)
  await send('Page.navigate', { url: base + '/profile?section=favorites' })
  await waitFor('!!document.querySelector(".favorites-grid .favorite-button[aria-pressed=true]")')
  assert.equal(await evaluate('document.documentElement.dataset.theme'), 'dark')
  assert.ok(await evaluate('document.documentElement.scrollWidth <= innerWidth'))
  await click('.favorites-grid .rental-vehicle__actions .v-btn:first-child')
  await waitFor('!!document.querySelector(".rental-dialog--fullscreen")')
  assert.ok(await evaluate('document.querySelector(".rental-dialog--fullscreen .discount-terms")?.textContent.includes("10%")'))
  await click('.rental-dialog ' + saved)
  await waitFor(`!!document.querySelector('.favorites a[href="/map"]')`)
  assert.equal(savedVehicles.size, 0)
  console.log('PASS favorites: guest, duplicate clicks, synchronized details, rollback, profile, mobile dark theme and removal')
}

async function click (selector) {
  assert.ok(await evaluate(`!!document.querySelector(${JSON.stringify(selector)})`), `Missing ${selector}`)
  await evaluate(`document.querySelector(${JSON.stringify(selector)}).click()`)
  await delay(350)
}
async function input (selector, value) {
  await evaluate(`(() => { const el = document.querySelector(${JSON.stringify(selector)}); el.value = ${JSON.stringify(value)}; el.dispatchEvent(new Event('input', { bubbles: true })); })()`)
  await delay(250)
}
async function checkPasswordToggles (scope) {
  const count = writes.length
  assert.ok(await evaluate(`(async () => {
    const fields = [...document.querySelector(${JSON.stringify(scope)}).querySelectorAll('input[type=password]')]
    if (!fields.length) return false
    for (const field of fields) {
      const button = field.closest('.v-field').querySelector('button[aria-pressed]')
      const original = field.value
      if (button.type !== 'button' || !button.ariaLabel) return false
      button.click()
      await Promise.resolve()
      if (field.type !== 'text' || field.value !== original || fields.some(el => el !== field && el.type !== 'password')) return false
      button.click()
      await Promise.resolve()
      if (field.type !== 'password' || field.value !== original) return false
    }
    return true
  })()`))
  assert.equal(writes.length, count)
}

async function changeLanguage (locale) {
  await changeSetting(`[lang="${locale}"]`)
  assert.equal(await evaluate('localStorage.getItem("easy-rent-locale")'), locale)
  await waitFor(`document.documentElement.lang === '${locale}'`)
}
async function changeSetting (selector) {
  await click('.app-settings')
  await click(`.preferences button${selector}`)
  assert.ok(await evaluate(`document.querySelector('.preferences button${selector}').getAttribute('aria-pressed') === 'true'`))
  await key('Escape')
  assert.ok(await evaluate('document.activeElement.matches(".app-settings")'))
}
async function key (value, extra = {}) {
  await send('Input.dispatchKeyEvent', { type: 'keyDown', key: value, code: value, ...extra })
  await send('Input.dispatchKeyEvent', { type: 'keyUp', key: value, code: value, ...extra })
  await delay(350)
}
async function screenshot (name) {
  const { data } = await send('Page.captureScreenshot', { format: 'png' })
  await writeFile(path.join(artifacts, `${name}.png`), Buffer.from(data, 'base64'))
}
async function resize (width, height) {
  const mobile = width < 768 || (width <= 959 && height <= 500)
  await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile })
  await delay(400)
}
async function bounds (selector) {
  return evaluate(`document.querySelector(${JSON.stringify(selector)}).getBoundingClientRect().toJSON()`)
}
async function setSort (value) {
  await evaluate(`(() => {
    const select = document.querySelector('.workspace-sort select')
    select.value = ${JSON.stringify(value)}
    select.dispatchEvent(new Event('change', { bubbles: true }))
  })()`)
}
async function selectFilterOption (label, option) {
  await evaluate(`[...document.querySelectorAll('.attribute-inputs .v-select')].find(el => el.textContent.includes(${JSON.stringify(label)})).querySelector('.v-field').dispatchEvent(new MouseEvent('mousedown', { bubbles: true }))`)
  const match = `[...document.querySelectorAll('.v-menu.v-overlay--active .v-list-item-title')].find(el => el.textContent === ${JSON.stringify(option)})`
  await waitFor(`!!${match}`)
  await evaluate(`${match}.closest('.v-list-item').click()`)
}
function dialogWithTitle (title) {
  return `[...document.querySelectorAll('.v-dialog.v-overlay--active')].find(dialog => dialog.querySelector('.v-card-title')?.textContent.trim() === ${JSON.stringify(title)})`
}
async function clickDialogButton (title, label) {
  const action = `[...(${dialogWithTitle(title)}?.querySelectorAll('.v-card-actions button') ?? [])].find(button => button.textContent.trim() === ${JSON.stringify(label)} && !button.disabled)`
  await waitFor(`!!${action}`, `${label} is available in ${title}`)
  await evaluate(`${action}.click()`)
}
async function swipeSheet (distance) {
  const { x, y, width, height } = await bounds('.sheet-handle')
  const point = { x: x + width / 2, y: y + height / 2 }
  await send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [point] })
  await send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ ...point, y: point.y + distance }] })
  await send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] })
}
async function panMap () {
  const rect = await evaluate('(() => { const r = document.querySelector(".map-viewport").getBoundingClientRect(); return { x: r.x, y: r.y, width: r.width, height: r.height }; })()')
  const x = rect.x + rect.width * 0.8
  const y = rect.y + rect.height / 2
  await send('Input.dispatchMouseEvent', { type: 'mousePressed', x, y, button: 'left', buttons: 1, clickCount: 1 })
  for (let step = 1; step <= 12; step++) {
    await send('Input.dispatchMouseEvent', { type: 'mouseMoved', x: x - rect.width * 0.6 * step / 12, y, button: 'left', buttons: 1 })
    await delay(20)
  }
  await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: x - rect.width * 0.6, y, button: 'left', buttons: 0, clickCount: 1 })
  await delay(600)
}
async function checkProviderColors () {
  assert.ok(await evaluate(`(() => {
    const expected = {
      '.location-summary :is(h1, h2)': '--er-text',
      '.location-address button': '--er-text-muted',
      '.location-summary p': '--er-text-muted',
      '.location-profile': '--er-secondary',
      '.location-address > .v-icon': '--er-primary-strong',
    }
    const swatch = document.body.appendChild(document.createElement('span'))
    const matches = Object.entries(expected).every(([selector, token]) => {
      swatch.style.color = 'var(' + token + ')'
      const el = document.querySelector(selector)
      return el && getComputedStyle(el).color === getComputedStyle(swatch).color
    })
    swatch.remove()
    return matches
  })()`), 'Provider content follows the current theme')
}
async function noOverflow () {
  assert.ok(await evaluate('document.documentElement.scrollWidth <= innerWidth'), 'No page horizontal overflow')
  assert.ok(await evaluate(`[...document.querySelectorAll('.rental-panel-body, .browse-controls, .results-scroll')].filter(el => el.getClientRects().length).every(el => el.scrollWidth <= el.clientWidth + 1)`), 'No panel horizontal overflow')
}

try {
  await send('Page.enable')
  await send('Runtime.enable')

  await send('Network.enable')
  await send('Page.navigate', { url: base + '/' })
  await waitFor('!!document.querySelector("#home-title")', 'version 1 loaded')
  await evaluate('navigator.serviceWorker.ready.then(() => true)')
  await send('Page.navigate', { url: base + '/?controlled=1' })
  await waitFor('document.documentElement.dataset.release === "1" && !!navigator.serviceWorker.controller')
  await evaluate(`(() => {
    const form = document.createElement('textarea')
    form.id = 'unsaved-form'
    form.value = 'unsaved work'
    document.body.append(form)
  })()`)
  release = 2
  await evaluate('navigator.serviceWorker.getRegistration().then(registration => registration.update()).then(() => true)')
  await evaluate('navigator.serviceWorker.getRegistration().then(registration => new Promise(resolve => { const timer = setInterval(() => { if (registration.waiting) { clearInterval(timer); resolve(true) } }, 100); setTimeout(() => { clearInterval(timer); resolve(false) }, 10000) }))').then(waiting => assert.equal(waiting, true))
  await waitFor('Array.from(document.querySelectorAll("[role=status]")).some(el => el.textContent.includes("jauna EasyRent versija"))')
  assert.equal(await evaluate('document.querySelector("#unsaved-form").value'), 'unsaved work')
  assert.equal(await evaluate('document.documentElement.dataset.release'), '1')
  assert.equal(await evaluate('fetch("/api/perf").then(response => response.json()).then(data => data.release)'), 2)
  const update = `[...document.querySelectorAll('button')].find(button => button.textContent.trim() === 'Atjaunināt').click()`
  await evaluate(`window.confirm = () => false; ${update}`)
  assert.equal(await evaluate('document.querySelector("#unsaved-form").value'), 'unsaved work')
  await evaluate(`window.confirm = () => true; ${update}`)
  await waitFor('document.documentElement.dataset.release === "2" && !!document.querySelector("#home-title")')
  await waitFor('navigator.serviceWorker.getRegistration().then(registration => !!navigator.serviceWorker.controller && !registration.waiting)')
  const requests = await evaluate('caches.keys().then(keys => Promise.all(keys.map(key => caches.open(key).then(cache => cache.keys())))).then(groups => groups.flat().map(request => request.url))')
  assert.ok(requests.some(url => url.includes('/offline.html')))
  assert.ok(requests.every(url => !url.includes('/api/') && !url.includes('/profile')))
  await evaluate('localStorage.setItem("easy-rent-locale", "ru"); localStorage.setItem("theme-mode", "dark")')
  offline = true
  await send('Network.emulateNetworkConditions', { offline: true, latency: 0, downloadThroughput: 0, uploadThroughput: 0 })
  await send('Page.navigate', { url: base + '/profile?offline=1' })
  await waitFor('document.querySelector("#offline-title")?.textContent === "Нет подключения к интернету"')
  assert.equal(await evaluate('document.documentElement.dataset.theme'), 'dark')
  assert.equal(await evaluate('location.pathname'), '/profile')
  assert.equal(await evaluate('fetch("/api/perf").then(() => false, () => true)'), true)
  offline = false
  await send('Network.emulateNetworkConditions', { offline: false, latency: 0, downloadThroughput: -1, uploadThroughput: -1 })
  await evaluate('document.querySelector("#offline-retry").click()')
  await waitFor('document.documentElement.dataset.release === "2" && !document.querySelector("#offline-title")')
  console.log('PASS: update prompt preserves unsaved input, manual update loads the new version, and offline navigation shows a localized retry page without cached API or profile data.')

  await send('Fetch.enable', { patterns: [{ urlPattern: `${base}/api/*` }] })
  await evaluate('localStorage.setItem("easy-rent-locale", "en")')
  const failureNotice = `[...document.querySelectorAll('[role=status]')].some(element => element.textContent.includes('Part of the app could not load'))`
  for (const [chunk, path, selector] of [
    ['map', '/', '.desktop-nav a[href="/map"]'],
    ['VehicleCalendar', '/company/1', '.calendar-link'],
    ['VehiclePhotoGallery', '/company/1', '.listing-photo'],
    ['PaymentDialog', '/company/1?payment=301', null],
  ]) {
    missingChunk = chunk
    signIn.persona = selector ? null : signedInPersona('klients', true)
    await send('Page.navigate', { url: base + path })
    if (selector) {
      await waitFor(`!!document.querySelector(${JSON.stringify(selector)})`)
      await evaluate(`document.body.dataset.documentKept = 'true'; document.querySelector(${JSON.stringify(selector)}).click()`)
    }
    await waitFor(failureNotice, `${chunk} displays a recovery notice`)
    assert.equal(await evaluate('location.pathname + location.search'), path)
    if (selector) assert.equal(await evaluate('document.body.dataset.documentKept'), 'true')
  }
  console.log('PASS: missing route, calendar, gallery and payment chunks display a recovery notice and preserve the current page.')
} finally {
  socket.close()
  await fetch(`${endpoint}/json/close/${target.id}`).catch(() => {})
  if (browser) browser.kill()
  server.closeAllConnections()
  server.close()
}

async function checkAdmin () {
  signIn.persona = signedInPersona('administrators', true)
  latestBooking = {
    rezervacija_id: 301, transportlidzeklis_id: 1, transportlidzeklis: vehicles[0],
    lifecycle: 'overdue', apmaksas_statuss: 'apmaksata', kopa_summa: '143.50',
    sakuma_laiks: '2026-11-18T16:30:00Z', beigu_laiks: '2026-11-19T16:30:00Z',
    pricing_snapshot: { ...discountedQuote, paid_until: '2026-11-19T16:30:00Z', unit: 'day', units: 1, unit_price: '20.00', deductible_cents: 5000 },
    deposit: { rezervacija_id: 301, statuss: 'paid', amount_cents: 12550, history: [], evidence: [] },
    maksajumi: [{ maksajums_id: 301, rezervacija_id: 301, summa: '143.50', is_test: true, statuss: 'apstiprinats' }],
    handover: { numurs: 'ER-301', versija: 1, statuss: 'completed', downloadable: false },
  }
  for (const [width, lang, theme] of [[1440, 'en', 'light'], [768, 'lv', 'dark'], [375, 'ru', 'light'], [320, 'ru', 'dark']]) {
    await resize(width, 900)
    await evaluate(`localStorage.setItem('token','qa');localStorage.setItem('theme-mode','${theme}');localStorage.setItem('easy-rent-locale','${lang}')`)
    await send('Page.navigate', { url: base + '/admin' })
    await waitFor('document.querySelectorAll(".chart-bar").length === 90 && !document.querySelector(".loading-screen")')
    assert.equal(await evaluate('document.documentElement.dataset.theme'), theme)
    assert.equal(await evaluate('document.documentElement.lang'), lang)
    await noOverflow()
    assert.deepEqual(await evaluate(`[...document.querySelectorAll('.metric,.dashboard-panel,.attention-item,.admin-content')].filter(el=>el.scrollWidth>el.clientWidth+1).map(el=>el.className)`), [])
    await screenshot('admin-dashboard-' + width)
    await click('.admin-content__header .v-btn-toggle button')
    await waitFor('document.querySelectorAll(".chart-bar").length === 21')
    await click('.chart-modes button:nth-child(2)')
    await waitFor('document.querySelector(".chart-modes button:nth-child(2)").ariaPressed === "true"')
    await click('.admin-content__header .v-btn-toggle button:last-child')
    await waitFor('document.querySelectorAll(".chart-bar").length === 270')
    assert.ok(await evaluate('document.querySelector(".chart-modes button:nth-child(2)").ariaPressed === "true"'))
    await noOverflow()
    await click('.attention-item[href*="lifecycle=overdue"]')
    await waitFor('!!document.querySelector(".records-table tbody button")')
    assert.equal(adminQueries.at(-1).lifecycle, 'overdue')
    await noOverflow()
    assert.ok(await evaluate('document.querySelector(".records-table").innerText.includes("18/11/26 · 18:30")'))
    await screenshot('admin-bookings-' + width)
    await click('.records-table tbody button')
    await waitFor('!!document.querySelector(".activity summary")')
    assert.equal(await evaluate('document.querySelectorAll(".activity article button").length'), 0)
    assert.ok(await evaluate('!!document.querySelector(".deposit-summary .deductible")'))
    await click('.activity summary')
    await waitFor('!!document.querySelector(".activity time")')
    await noOverflow()
    assert.ok(await evaluate('document.querySelector(".v-dialog .v-card-text").scrollWidth <= document.querySelector(".v-dialog .v-card-text").clientWidth + 1'))
    await click('.record-links a[href*="/admin/deposits"]')
    await waitFor('!!document.querySelector(".deposit-panel")')
    await noOverflow()
  }
  console.log('PASS admin charts, period, linked filters, read-only details and history at 320–1440px in three locales and both themes')
}

async function checkIdentity () {
  const account = role => {
    identitySession = null
    signIn.persona = { ...signedInPersona(role, true), identity: { status: 'unverified', is_demo: true } }
    if (role === providerRole) signIn.persona.pakalpojumu_sniedzejs.sniedzejs_id = 1
  }
  async function checkPanel () {
    await noOverflow()
    assert.ok(await evaluate(`[...document.querySelectorAll('.identity-panel,.identity-method,.identity-panel .v-btn')].every(el => el.scrollWidth <= el.clientWidth + 1)`))
    assert.ok(!await evaluate('!!document.querySelector(".identity-panel input")'))
  }
  for (const [lang, heading, width] of [['lv', 'Identitātes verifikācija', 1280], ['ru', 'Проверка личности', 320], ['en', 'Identity verification', 768]]) {
    for (const theme of ['light', 'dark']) {
      account(theme === 'light' ? 'klients' : providerRole)
      await resize(width, 800)
      await evaluate(`localStorage.setItem('token','qa');localStorage.setItem('theme-mode','${theme}');localStorage.setItem('easy-rent-locale','${lang}')`)
      await send('Page.navigate', { url: base + '/profile' })
      await waitFor('!!document.querySelector(".verification a")')
      assert.equal(await evaluate('document.documentElement.dataset.theme'), theme)
      assert.equal(await evaluate('document.querySelector(".verification h2").textContent'), heading)
      // Wait for the dashboard transition before starting another loading cycle.
      await waitFor('!document.querySelector(".loading-screen")')
      await click('.verification a')
      await waitFor('document.querySelectorAll(".identity-method").length === 2')
      await checkPanel()
      await waitFor('!document.querySelector(".loading-screen")')
      await screenshot('identity-' + lang + '-' + theme)
      await click('[data-method=smart_id]')
      await waitFor('document.querySelector(".control-code")?.textContent === "0123"')
      await checkPanel()
      assert.ok(!await evaluate('localStorage.user.includes("qa-session") || localStorage.user.includes("0123")'))
      if (lang === 'ru') {
        await screenshot('identity-pending-' + theme)
        await evaluate('window.beforeReload = true')
        await send('Page.reload')
        await waitFor('!window.beforeReload && document.querySelector(".control-code")?.textContent === "0123"')
      }
      await click('.identity-panel .actions button:nth-child(2)')
      await waitFor('!!document.querySelector(".identity-panel .v-alert")')
      await click('[data-method=eid]')
      await waitFor('document.querySelector(".identity-panel .challenge")?.textContent.includes("DEMO-1234ABCD")')
      await click('.identity-panel .actions button')
      await waitFor('!!document.querySelector(".identity-panel .mdi-account-check-outline")')
      await checkPanel()
    }
  }
  console.log('PASS identity verification in three languages and two themes, both roles and methods')
  account('klients')
  await resize(1280, 800)
  await send('Page.navigate', { url: base + '/company/1' })
  await waitFor('!!document.querySelector(".vehicle-card__actions .calendar-link")')
  await click('.calendar-link')
  await choosePeriod()
  await click('.apply')
  await waitFor('!!document.querySelector(".summary")')
  const dates = await evaluate('document.querySelector(".open-calendar").textContent')
  await clickDialogButton('Reservation', 'Reserve')
  await waitFor('!!document.querySelector(".identity-method")')
  await click('[data-method=smart_id]')
  await click('.identity-panel .actions button')
  await click('.identity-panel .challenge button')
  await waitFor('!!document.querySelector(".summary") && !document.querySelector(".identity-panel")')
  assert.equal(await evaluate('document.querySelector(".open-calendar").textContent'), dates)
  await clickDialogButton('Reservation', 'Reserve')
  await waitFor('!!document.querySelector(".checkout")')
  console.log('PASS return to booking with original dates and continue to checkout')
  account(providerRole)
  await resize(390, 844)
  await send('Page.navigate', { url: base + '/profile?section=vehicles' })
  await waitFor('!!document.querySelector(".section-header button")')
  await click('.section-header button')
  await evaluate(`document.querySelector('.provider-panel .driving-licence-select .v-field').dispatchEvent(new MouseEvent('mousedown', { bubbles: true }))`)
  await waitFor(`[...document.querySelectorAll('.v-menu.v-overlay--active .v-list-item-title')].some(el => el.textContent === 'B')`)
  await evaluate(`[...document.querySelectorAll('.v-menu.v-overlay--active .v-list-item-title')].find(el => el.textContent === 'B').closest('.v-list-item').click()`)
  await input('.provider-panel .pricing input[inputmode=decimal]', '50')
  await click('.provider-panel .deposit-fields .v-switch .v-label')
  await input('.provider-panel .deposit-fields input[inputmode=decimal]', '120,50')
  await evaluate(`(async () => {
    const dataTransfer = new DataTransfer()
    const blob = await new Promise(resolve => document.createElement('canvas').toBlob(resolve))
    dataTransfer.items.add(new File([blob], 'test.png', { type: 'image/png' }))
    document.querySelector('.photo-picker__drop').dispatchEvent(new DragEvent('drop', { bubbles: true, dataTransfer }))
  })()`)
  await waitFor('!!document.querySelector(".provider-panel button[type=submit]:enabled")')
  await click('.provider-panel button[type=submit]')
  await waitFor('!!document.querySelector(".identity-method")')
  await checkPanel()
  await click('[data-method=smart_id]')
  await click('.identity-panel .actions button')
  await click('.identity-panel .challenge button')
  assert.equal(await evaluate('document.querySelector(".provider-panel .pricing input[inputmode=decimal]").value'), '50')
  assert.equal(await evaluate('document.querySelector(".provider-panel .deposit-fields input[inputmode=decimal]").value'), '120,50')
  assert.equal(await evaluate('document.querySelector(".provider-panel .deposit-fields input[type=checkbox]").checked'), true)
  assert.ok(await evaluate('!!document.querySelector(".photo-picker__grid img")'))
  await click('.provider-panel button[type=submit]')
  await waitFor('!document.querySelector(".provider-panel")')
  assert.equal(writes.at(-1).path, '/api/transport')
  console.log('PASS return to listing with photos, deposit and pricing intact')
  signIn.persona = signedInPersona('administrators', true)
  adminUser.identity = { is_demo: true, method: 'eid', status: 'verified', verified_at: '2026-12-21T11:23:00Z' }
  await resize(1280, 800)
  await send('Page.navigate', { url: base + '/admin/users?identity=verified' })
  await waitFor('document.querySelector(".records-table tbody")?.textContent.includes("Test identity verified")')
  assert.equal(adminQueries.at(-1).identity, 'verified')
  assert.ok(await evaluate('document.querySelector(".admin-filters").textContent.includes("Test identity verified")'))
  await click('button[aria-label="View #18"]')
  await waitFor('document.querySelector(".record-fields")?.textContent.includes("eID (DEMO)")')
  assert.match(await evaluate('document.querySelector(".record-fields").textContent'), /21\/12\/26 · 13:23/)
  console.log('PASS admin verification filter, status, test method and date')
}

async function checkContracts () {
  const end = new Date(Date.now() + 172_800_000).toISOString()
  latestBooking = {
    rezervacija_id: ++bookingSequence, apmaksas_statuss: 'neapmaksata', reservation_status: 'pending_payment',
    expires_at: new Date(Date.now() + 900_000).toISOString(), transportlidzeklis: vehicles[0],
    kopa_summa: '20.00', sakuma_laiks: new Date(Date.now() + 86_400_000).toISOString(), beigu_laiks: end,
    pricing_snapshot: { total: '20.00', duration_seconds: 86_400, paid_until: end, unit: 'day', units: 1, unit_price: '20.00' },
    ligums: { numurs: 'ER-NL-00000301', datums: '01/12/26 11:15', versija: '1.0' },
  }
  for (const [role, width, theme, locale, area] of [
    ['klients', 320, 'dark', 'ru', 'checkout'],
    [providerRole, 768, 'light', 'lv', 'profile'],
    ['klients', 1280, 'dark', 'en', 'profile'],
  ]) {
    const checkout = area === 'checkout'
    if (!checkout) {
      Object.assign(latestBooking, { apmaksas_statuss: 'apmaksata', reservation_status: 'confirmed' })
    }
    signIn.persona = signedInPersona(role, true)
    if (role === providerRole) {
      signIn.persona.pakalpojumu_sniedzejs.sniedzejs_id = 1
    }
    await evaluate(`localStorage.setItem('easy-rent-locale','${locale}');localStorage.setItem('theme-mode','${theme}')`)
    await resize(width, width === 320 ? 568 : 900)
    await send('Page.navigate', { url: base + '/profile?' + (checkout ? 'payment=301' : 'section=reservations') })
    const selector = (checkout ? '.checkout' : '.reservation-card') + ' .booking-documents'
    await waitFor(`document.querySelector('${selector}')?.textContent.includes('ER-NL-00000301')`)
    await evaluate(`document.querySelector('${selector}').scrollIntoView({block:'center'})`)
    await delay(400)
    await noOverflow()
    await screenshot('documents-' + width)
    await click(selector + ' .contract-view')
    await waitFor('!!document.querySelector(".contract[lang=lv] .signature")')
    for (const [index, lang] of ['lv', 'ru', 'en'].entries()) {
      await click(`.document-tools .v-btn-toggle button:nth-child(${index + 1})`)
      await waitFor(`!!document.querySelector('.contract[lang=${lang}] .signature')`)
      assert.equal(await evaluate('!!document.querySelector(".contract img")'), false)
      assert.deepEqual(await evaluate(`[...document.querySelectorAll('.booking-documents,.document-row,.document-dialog,.document-body,.document-tools,.contract,.contract table')].filter(el=>el.scrollWidth>el.clientWidth+1).map(el=>el.className)`), [])
      if (lang === locale) {
        await screenshot('agreement-' + width)
      }
    }
    await evaluate('HTMLAnchorElement.prototype.click = function () { window.savedAgreement = this.download }')
    await click('.document-dialog .contract-pdf')
    await waitFor('window.savedAgreement === "ER-NL-00000301-en.pdf"')
    await key('Escape')
    if (checkout) {
      await waitFor('!!document.querySelector(".checkout [role=timer]")')
    }
  }
  signIn.persona = signedInPersona('administrators', true)
  await send('Page.navigate', { url: base + '/admin/bookings' })
  await waitFor('!!document.querySelector(".records-table tbody button")')
  await click('.records-table tbody button')
  await click('.booking-documents .contract-view')
  await waitFor('!!document.querySelector(".contract[lang=lv] .signature")')
  console.log('PASS client, provider and admin contract preview, translations, escaped terms, PDF download and layout at 320, 768, 1280px')
}

async function checkSigning () {
  latestBooking.ligums.signing = true
  async function visit (role, width, theme, locale) {
    signIn.persona = signedInPersona(role, true)
    if (role === providerRole) {
      signIn.persona.pakalpojumu_sniedzejs.sniedzejs_id = 1
    }
    await evaluate(`localStorage.setItem('easy-rent-locale','${locale}');localStorage.setItem('theme-mode','${theme}')`)
    await resize(width, width === 320 ? 568 : 900)
    await send('Page.navigate', { url: base + '/profile?section=reservations' })
    await waitFor('!!document.querySelector(".reservation-card .signers") && document.documentElement.lang === "' + locale + '"')
    await evaluate('document.querySelector(".signing").scrollIntoView({block:"center"})')
    await delay(350)
    await noOverflow()
  }
  async function choose (selector, translations = false) {
    await click('.review-sign')
    await waitFor('!!document.querySelector(".consent")')
    assert.ok(await evaluate('document.querySelector(".sign-document").disabled'))
    await click('.consent input')
    if (translations) {
      await click('.document-tools button:nth-child(2)')
      assert.equal(await evaluate('!!document.querySelector(".sign-document")'), false)
      await click('.translation button')
      assert.ok(await evaluate('document.querySelector(".sign-document").disabled'))
      await click('.consent input')
      await evaluate('document.querySelector(".consent").scrollIntoView({block:"end"})')
      await delay(350)
      await screenshot('consent-320')
    }
    await click('.sign-document')
    await click('.sign-dialog ' + selector)
    await waitFor('!!document.querySelector(".sign-dialog [role=timer]")')
    assert.deepEqual(await evaluate('[...document.querySelectorAll(".signing,.sign-dialog,.sign-dialog .v-card-text,.signers")].filter(el=>el.scrollWidth>el.clientWidth+1).map(el=>el.className)'), [])
  }
  await visit('klients', 320, 'dark', 'ru')
  await screenshot('sign-panel-320')
  await choose('.smart-id', true)
  assert.equal(await evaluate('document.querySelector(".challenge .digits").textContent'), '0123')
  await screenshot('sign-320')
  await click('.sign-reject')
  await waitFor('document.querySelector(".signing")?.textContent.includes("Подписание отклонено")')
  signingLifetime = 2000
  await choose('.eid')
  await waitFor('document.querySelector(".signers")?.textContent.includes("Время ожидания истекло")')
  signingLifetime = 120_000
  await choose('.smart-id')
  await click('.sign-dialog .heading button')
  await waitFor('document.querySelector(".review-sign")?.textContent.includes("Продолжить")')
  await click('.review-sign')
  assert.equal(await evaluate('document.querySelector(".challenge .digits").textContent'), '0123')
  await click('.sign-next')
  await waitFor('document.querySelector(".progress-label")?.textContent.includes("1/2")')
  await visit(providerRole, 768, 'light', 'lv')
  await choose('.eid')
  await click('.sign-next')
  await click('.sign-next')
  await waitFor('document.querySelector(".challenge")?.textContent.includes("Testa karte pārbaudīta")')
  await screenshot('sign-768')
  await click('.sign-next')
  await waitFor('document.querySelector(".progress-label")?.textContent.includes("2/2")')
  await visit('klients', 1280, 'dark', 'en')
  await click('.signing summary')
  await evaluate('document.querySelector(".signing").scrollIntoView({block:"center"})')
  await delay(400)
  await screenshot('sign-1280')
  assert.equal(await evaluate('document.querySelectorAll(".signing li").length'), 4)
  assert.equal(await evaluate('!!document.querySelector(".review-sign")'), false)
  await evaluate('HTMLAnchorElement.prototype.click = function () { window.savedAgreement = this.download }')
  await click('.final-pdf')
  await waitFor('window.savedAgreement === "ER-NL-00000301-lv-demo.pdf"')
  console.log('PASS signing consent, Smart-ID rejection and retry, eID, history and final PDF at 320, 768, 1280px')
  await checkHandover(visit)
}

async function checkHandover (visit) {
  async function open (role, width, theme, lang) {
    await visit(role, width, theme, lang)
    await waitFor('!!document.querySelector(".open-handover")')
    await click('.open-handover')
    await layout()
  }
  async function layout () {
    await noOverflow()
    assert.deepEqual(await evaluate(`[...document.querySelectorAll('.handover-dialog,.handover-body,.handover-dialog footer,.photo-preview,.photo-panel,.handover-dialog .stack')].filter(el=>el.scrollWidth>el.clientWidth+1).map(el=>el.className)`), [])
  }
  async function sign () {
    await click('.handover-dialog .review-sign')
    await layout()
    await click('.handover-dialog .consent input')
    await click('.handover-dialog .consent button')
    await click('.sign-dialog .smart-id')
    await click('.sign-next')
  }
  await open(providerRole, 320, 'dark', 'ru')
  await screenshot('handover-general')
  await input('.handover-body input', 'Brīvības 10')
  await click('.save-draft')
  await open(providerRole, 320, 'dark', 'ru')
  assert.equal(await evaluate('document.querySelector(".handover-body input").value'), 'Brīvības 10')
  await click('.next-step')
  await layout()
  await screenshot('handover-inspection')
  await evaluate(`document.querySelectorAll('.handover-body textarea:not([readonly]),.handover-body input[type=number]').forEach(el => {el.value=el.type==='number'?'0':'Labā stāvoklī';el.dispatchEvent(new Event('input',{bubbles:true}))})`)
  await click('.next-step')
  await waitFor('!!document.querySelector(".photo-panel input[capture=environment]")')
  await evaluate(`(async () => {
    const el = document.querySelector('.photo-panel input[type=file]:not([capture])')
    const canvas = document.createElement('canvas')
    canvas.width = 3000
    canvas.height = 2000
    const transfer = new DataTransfer()
    transfer.items.add(new File([await new Promise(r=>canvas.toBlob(r))], 'front.png', {type:'image/png'}))
    el.files = transfer.files
    el.dispatchEvent(new Event('change'))
  })()`)
  await waitFor('document.querySelector(".photo-preview img")?.naturalWidth === 2048')
  await layout()
  await click('.photo-preview .v-card-actions button:last-child')
  await waitFor('!!document.querySelector(".photo-panel .thumb img")')
  await screenshot('handover-photos')
  await click('.next-step')
  await input('.handover-body input[type=number]', '2')
  await evaluate('document.querySelectorAll(".equipment button:first-child").forEach(el=>el.click())')
  await layout()
  await click('.next-step')
  await click('.next-step')
  assert.ok(await evaluate('document.querySelector(".send-report").disabled'))
  await click('.handover-body input[type=checkbox]')
  await click('.send-report')
  assert.equal(report.status, 'review')
  await open('klients', 390, 'light', 'lv')
  await input('.handover-body textarea', 'Papildu bojājums')
  await click('.handover-body input[type=checkbox]')
  await click('.send-report')
  assert.equal(report.inspection.client.damage, 'Papildu bojājums')
  await layout()
  await sign()
  await open(providerRole, 768, 'light', 'en')
  await sign()
  await waitFor('document.querySelector(".handover-body")?.textContent.includes("Rental started")')
  await layout()
  await screenshot('handover-complete')
  console.log('PASS handover draft, photo resizing and upload, consent and two signatures in RU, LV, EN at 320, 390 and 768px')
  async function openReturn (role, width, theme, lang) {
    await visit(role, width, theme, lang)
    await waitFor('document.querySelectorAll(".open-handover").length === 2')
    await click('.handover-panel:last-of-type .open-handover')
    await layout()
  }
  await openReturn(providerRole, 320, 'dark', 'ru')
  await evaluate('window.confirm = () => true')
  await click('.receipt button')
  assert.ok(returnReport.actual)
  await click('.next-step')
  await layout()
  await evaluate(`document.querySelectorAll('.handover-body textarea:not([readonly]),.handover-body input[type=number]').forEach(el => {el.value=el.type==='number'?'50':'OK';el.dispatchEvent(new Event('input',{bubbles:true}))})`)
  await click('.next-step')
  await waitFor('!!document.querySelector(".photo-pair .thumb img")')
  await layout()
  await click('.next-step')
  await input('.handover-body input[type=number]', '1')
  await evaluate('document.querySelectorAll(".equipment button:first-child").forEach(el=>el.click())')
  await click('.next-step')
  await layout()
  await click('.next-step')
  await waitFor('document.querySelector(".comparison")?.textContent.includes("50 km")')
  await layout()
  await evaluate('document.querySelector(".comparison").scrollIntoView()')
  await screenshot('return-320')
  await click('.send-report')
  assert.equal(returnReport.status, 'review')
  await openReturn('klients', 1280, 'light', 'lv')
  await evaluate('document.querySelector(".comparison").scrollIntoView()')
  await screenshot('return-1280')
  await click('.handover-body input[type=checkbox]')
  await input('.handover-body textarea', 'Iebildumi')
  await click('.send-report')
  assert.equal(returnReport.inspection.client.objection, true)
  await sign()
  await openReturn(providerRole, 390, 'dark', 'en')
  await sign()
  await waitFor('document.querySelector(".handover-dialog h2")?.textContent.includes("Return report signed")')
  await layout()
  console.log('PASS physical receipt, inspection, comparison, objections and bilateral return signing')
}

async function checkInbox () {
  signIn.persona = signedInPersona('klients', true)
  latestBooking = {
    rezervacija_id: 301, apmaksas_statuss: 'apmaksata', reservation_status: 'confirmed', return_required: true,
    kopa_summa: '143.50', sakuma_laiks: '2025-11-02T10:00:00Z', beigu_laiks: '2025-11-04T10:00:00Z',
    transportlidzeklis: vehicles[0],
    claim: { rezervacija_id: 301, revision: 1, kind: 'cancellation', statuss: 'waiting', amount_cents: 14350, history: [] },
  }
  for (const [width, height, theme, locale] of [[320, 568, 'dark', 'ru'], [390, 844, 'light', 'lv'], [1280, 800, 'light', 'en']]) {
    inbox = ['claim', 'booking'].map((target, id) => ({
      id: id + 1, booking: 301, target, read: false, created_at: '2026-12-01T22:15:00Z',
      message: id ? 'Booking confirmed. Payment received.' : 'Urgent cancellation request referred to an administrator. Handover is paused.',
    }))
    await resize(width, height)
    await evaluate(`localStorage.setItem("easy-rent-locale","${locale}");localStorage.setItem("theme-mode","${theme}")`)
    await send('Page.navigate', { url: base + '/profile?section=notifications' })
    await waitFor('document.querySelector(".notice-bell .v-badge__badge")?.textContent === "2" && !!document.querySelector(".v-switch input")')
    await noOverflow()
    assert.ok((await bounds('.notice-bell')).right <= width)
    if (width === 320) {
      await click('.v-switch input')
      await click('.account-panel button[type=submit]')
      assert.deepEqual(preferences, { email_reminders: false, email_updates: true })
    }
    await click('.notice-bell')
    await waitFor('document.querySelectorAll(".inbox .unread").length === 2')
    assert.match(await evaluate('document.querySelector(".inbox small").innerText'), /\d\d\/\d\d\/\d\d · \d\d:\d\d/)
    assert.ok(await evaluate('[...document.querySelectorAll(".inbox,.inbox article,.inbox button")].every(el=>el.scrollWidth <= el.clientWidth + 1)'))
    await delay(350)
    await screenshot('notifications-' + width)
    await click('.inbox article .v-btn')
    assert.equal(await evaluate('document.querySelectorAll(".inbox .unread").length'), 1)
    await click('.inbox .summary button')
    assert.equal(await evaluate('document.querySelectorAll(".inbox .unread").length'), 0)
    await click('.inbox .item')
    await waitFor('!!document.querySelector("#reservation-301 [data-claim-action=withdraw_cancel]")')
    assert.ok(await evaluate('document.querySelector("[data-tab=history]").hasAttribute("aria-current")'))
  }
  await click('[data-claim-action=withdraw_cancel]')
  await click('.claim-form button[type=submit]')
  assert.ok(latestBooking.claim.withdrawn_at)
  assert.ok(latestBooking.can_cancel_paid)
  signIn.persona = signedInPersona('administrators', true)
  latestBooking.claim.statuss = 'waiting'
  latestBooking.claim.withdrawn_at = null
  latestBooking.claim.priority_at = new Date().toISOString()
  await send('Page.navigate', { url: base + '/admin/claims' })
  await waitFor('!!document.querySelector(".records-table .v-chip")')
  await click('.admin-bar .notice-bell')
  await click('.inbox .item')
  await waitFor('!!document.querySelector("[data-claim-action=review]")')
  assert.ok(await evaluate('location.search.includes("claim=301")'))
  console.log('PASS inbox, preferences, private claim link and withdrawal at 320, 390 and 1280px')
}

function applyClaimAction (action) {
  const statuss = { request_cancel: 'waiting', withdraw_cancel: 'completed', approve_cancel: 'completed', no_show: 'waiting', partial: 'partial', review: 'review', resolve: 'completed' }[action]
  assert.ok(statuss)
  if (action === 'withdraw_cancel') {
    latestBooking.can_cancel_paid = true
    latestBooking.claim.withdrawn_at = new Date().toISOString()
  }
  if (action === 'request_cancel') {
    latestBooking.can_cancel_paid = false
    latestBooking.claim = { rezervacija_id: 301, kind: 'cancellation', revision: 0, amount_cents: 14_350, history: [] }
  }
  if (action === 'approve_cancel') {
    latestBooking.reservation_status = 'cancelled'
    latestBooking.cancelled_at = new Date().toISOString()
    latestBooking.claim.stripe_refund_id = 're_301'
    latestBooking.maksajumi[0].refund_status = 'succeeded'
    latestBooking.deposit.statuss = 'refunded'
  }
  if (action === 'no_show') {
    latestBooking.no_show_reported_at = new Date().toISOString()
    latestBooking.claim = { rezervacija_id: 301, kind: 'no_show', revision: 0, amount_cents: 900, history: [] }
  }
  const claim = latestBooking.claim
  claim.statuss = statuss
  if (action === 'partial') {
    claim.proposed_cents = 500
  }
  if (action === 'resolve') {
    Object.assign(claim, { awarded_cents: 500, refund_cents: 13_850 })
  }
  const event = { request_cancel: 'cancel_requested', approve_cancel: 'booking_cancelled' }[action] || action
  claim.history.push({ id: ++claim.revision, role: signIn.persona.loma, event, details: { reason: 'QA evidence' }, evidence: [], created_at: new Date().toISOString() })
}

async function checkClaims () {
  const end = new Date(Date.now() + 86_400_000).toISOString()
  latestBooking = {
    rezervacija_id: ++bookingSequence, apmaksas_statuss: 'apmaksata', reservation_status: 'confirmed', return_required: true,
    kopa_summa: '143.50', sakuma_laiks: new Date(Date.now() - 3_600_000).toISOString(), beigu_laiks: end,
    transportlidzeklis: vehicles[0],
    pricing_snapshot: { ...discountedQuote, paid_until: end, unit: 'day', units: 1, unit_price: '20.00',
      no_show: { minutes: 30, deadline: new Date(Date.now() - 1_800_000).toISOString(), percent: 50, fee_cents: 900 } },
    deposit: { rezervacija_id: 301, statuss: 'paid', amount_cents: 12550, history: [], evidence: [] },
    maksajumi: [{ maksajums_id: 301, rezervacija_id: 301, summa: '143.50', is_test: true, statuss: 'apstiprinats', payment_method: 'card', created_at: new Date().toISOString() }],
  }
  const submit = '.claim-form button[type=submit]'
  const field = '.claim-form input[inputmode=decimal]'
  async function checkForm (name) {
    await waitFor('!!document.querySelector(".claim-form")')
    for (const [width, height] of [[320, 568], [768, 1024], [1280, 800]]) {
      await resize(width, height)
      await evaluate('document.querySelector(".claim-form").scrollIntoView({block:"center"})')
      await delay(350)
      await noOverflow()
      assert.deepEqual(await evaluate('[...document.querySelectorAll(".case,.claim-form,.case .buttons")].filter(el=>el.scrollWidth>el.clientWidth+1).map(el=>el.className)'), [])
      await screenshot('claim-' + name + '-' + width)
    }
  }
  const original = structuredClone(latestBooking)
  latestBooking.can_cancel_paid = true
  const reservations = base + '/profile?section=reservations'
  signIn.persona = signedInPersona(providerRole, true)
  signIn.persona.pakalpojumu_sniedzejs.sniedzejs_id = 1
  await evaluate('localStorage.setItem("easy-rent-locale","ru");localStorage.setItem("theme-mode","dark")')
  await send('Page.navigate', { url: reservations })
  await waitFor('document.querySelectorAll(".case header button").length === 2')
  await click('.case header button')
  await checkForm('provider-cancel')
  assert.ok(await evaluate('document.querySelector(".claim-form button[type=submit]").disabled'))
  await input('.claim-form textarea', 'Maintenance')
  assert.ok(!await evaluate('document.querySelector(".claim-form button[type=submit]").disabled'))
  signIn.persona = signedInPersona('klients', true)
  await evaluate('localStorage.setItem("easy-rent-locale","lv");localStorage.setItem("theme-mode","light")')
  await send('Page.navigate', { url: reservations })
  await waitFor('document.documentElement.lang === "lv" && !!document.querySelector(".case header button")')
  await click('.case header button')
  await checkForm('client-cancel')
  assert.match(await evaluate('document.querySelector(".estimate").innerText'), /143[.,]50/)
  await click(submit)
  await waitFor('!!document.querySelector(".statement")')
  assert.equal(latestBooking.claim.statuss, 'waiting')
  signIn.persona = signedInPersona(providerRole, true)
  signIn.persona.pakalpojumu_sniedzejs.sniedzejs_id = 1
  await evaluate('localStorage.setItem("easy-rent-locale","en")')
  await send('Page.navigate', { url: reservations })
  await waitFor('document.documentElement.lang === "en" && !!document.querySelector(".case header button")')
  await click('.case header button')
  await waitFor('!!document.querySelector("[data-claim-action=approve_cancel]")')
  await click('[data-claim-action=approve_cancel]')
  await click(submit)
  await waitFor('!document.querySelector(".reservation-card")')
  await click('[data-tab=history]')
  await waitFor('document.querySelector(".case [role=status]")?.textContent.includes("Completed")')
  console.log('PASS cancellation reason, preview, approval and refund in history')
  latestBooking = original
  signIn.persona = signedInPersona(providerRole, true)
  signIn.persona.pakalpojumu_sniedzejs.sniedzejs_id = 1
  await evaluate("localStorage.setItem('easy-rent-locale','ru');localStorage.setItem('theme-mode','dark')")
  await send('Page.navigate', { url: base + '/profile?section=reservations' })
  await waitFor('document.documentElement.lang === "ru" && !!document.querySelector(".case header button")')
  await click('.case header button')
  await checkForm('provider')
  await input('.claim-form textarea', 'Missed pickup')
  await click(submit)
  await waitFor('!!document.querySelector(".statement")')
  assert.equal(latestBooking.claim.statuss, 'waiting')
  signIn.persona = signedInPersona('klients', true)
  await evaluate("localStorage.setItem('easy-rent-locale','lv');localStorage.setItem('theme-mode','light')")
  await send('Page.navigate', { url: base + '/profile?section=reservations' })
  await waitFor('!!document.querySelector(".case header button")')
  await click('.case header button')
  await waitFor('!!document.querySelector("[data-claim-action=partial]")')
  await click('[data-claim-action=partial]')
  await input(field, '10')
  await input('.claim-form textarea', 'Public transport delay')
  assert.ok(await evaluate('document.querySelector(".claim-form button[type=submit]").disabled'))
  await input(field, '5,00')
  await checkForm('client')
  await click(submit)
  await waitFor('!document.querySelector(".claim-form")')
  assert.equal(latestBooking.claim.statuss, 'partial')
  signIn.persona = signedInPersona('administrators', true)
  await evaluate("localStorage.setItem('easy-rent-locale','en')")
  await send('Page.navigate', { url: base + '/admin/claims' })
  await waitFor('!!document.querySelector(".records-table tbody button")')
  await click('.records-table tbody button')
  await waitFor('!!document.querySelector("[data-claim-action=review]")')
  await click('[data-claim-action=review]')
  await click(submit)
  await waitFor('!!document.querySelector("[data-claim-action=resolve]")')
  await click('[data-claim-action=resolve]')
  await input(field, '5')
  await input('.claim-form textarea', 'Agreed reduction')
  await checkForm('admin')
  await click(submit)
  await waitFor('!document.querySelector(".claim-form")')
  assert.equal(latestBooking.claim.statuss, 'completed')
  signIn.persona = signedInPersona(providerRole, true)
  signIn.persona.pakalpojumu_sniedzejs.sniedzejs_id = 1
  const now = new Date().toISOString()
  Object.assign(latestBooking, {
    no_show_reported_at: null, claim: null, faktiskais_sakums: latestBooking.sakuma_laiks,
    returned_at: now, return_signed_at: now,
    comparison: {
      contract: 'ER-NL-301', handover: 'ER-NA-301', number: 'ER-AA-301',
      clauses: { 10: { en: '10. Fuel and charge' } },
      schema: { readings: ['fuel'], equipment: ['keys'], conditions: ['damage'], categories: ['damage'] },
      before: { owner: { fuel: 80, keys: 2, damage: 'Scratch' }, photos: [] },
      inspection: { owner: { fuel: 20, keys: 1, damage: 'Scratch', claimAmount: '45.00', claimReason: 'Fuel', clause: 10 }, client: { objection: true }, photos: [] },
    },
  })
  latestBooking.deposit.statuss = 'awaiting_return'
  await send('Page.navigate', { url: base + '/profile?section=reservations&tab=history' })
  await waitFor('!!document.querySelector(".case header button")')
  await click('.case header button')
  await waitFor('!!document.querySelector(".claim-form")')
  assert.equal(await evaluate('document.querySelector(".claim-form input[inputmode=decimal]").value'), '45.00')
  assert.equal(await evaluate('document.querySelector(".claim-form textarea").value'), 'Fuel')
  assert.match(await evaluate('document.querySelector(".comparison").innerText'), /-60/)
  await input(field, '48')
  assert.equal(await evaluate('document.querySelectorAll(".claim-form .v-textarea").length'), 2)
  await checkForm('return')
  console.log('PASS missed pickup, counteroffer and admin resolution at 320–1280px')
}

async function checkDeposits () {
  const end = new Date(Date.now() + 172_800_000).toISOString()
  latestBooking = {
    rezervacija_id: ++bookingSequence, apmaksas_statuss: 'apmaksata', reservation_status: 'confirmed',
    kopa_summa: '143.50', sakuma_laiks: new Date(Date.now() + 86_400_000).toISOString(), beigu_laiks: end,
    transportlidzeklis: vehicles[0],
    pricing_snapshot: { ...discountedQuote, paid_until: end, unit: 'day', units: 1, unit_price: '20.00' },
    deposit: { rezervacija_id: 301, statuss: 'paid', amount_cents: 12550, requested_cents: 0, retained_cents: 0, refunded_cents: 0, history: [], evidence: [] },
    maksajumi: [{ maksajums_id: 301, rezervacija_id: 301, summa: '143.50', is_test: true, statuss: 'apstiprinats', payment_method: 'google_pay', created_at: new Date().toISOString() }],
  }
  async function checkPanel (name) {
    await evaluate('document.querySelector(".deposit-panel").scrollIntoView({block:"start"})')
    await delay(400)
    await noOverflow()
    assert.deepEqual(await evaluate(`[...document.querySelectorAll('.deposit-panel,.deposit-panel form,.deposit-panel .claim,.deposit-panel .actions')].filter(el=>el.scrollWidth>el.clientWidth+1).map(el=>el.className)`), [], name)
    await screenshot('deposit-' + name)
  }
  const submit = '.deposit-panel button[type=submit]'
  const field = '.deposit-panel input[inputmode=decimal]'
  signIn.persona = signedInPersona(providerRole, true)
  signIn.persona.pakalpojumu_sniedzejs.sniedzejs_id = 1
  await evaluate("localStorage.setItem('easy-rent-locale','ru');localStorage.setItem('theme-mode','dark')")
  await resize(390, 844)
  await send('Page.navigate', { url: base + '/profile?section=reservations' })
  await waitFor('!!document.querySelector("[data-action=complete]")')
  await click('[data-action=complete]')
  await click(submit)
  await waitFor('!!document.querySelector("[data-action=request]")')
  await click('[data-action=request]')
  await input(field, '200')
  await input('.deposit-panel textarea', 'QA evidence')
  await evaluate(`(() => {
    const dt = new DataTransfer()
    dt.items.add(new File(['fixture'], 'proof.png', { type: 'image/png' }))
    const el = document.querySelector('.deposit-panel input[type=file]')
    el.files = dt.files
    el.dispatchEvent(new Event('change', { bubbles: true }))
  })()`)
  assert.ok(await evaluate('document.querySelector(".deposit-panel button[type=submit]").disabled'))
  await input(field, '50,00')
  for (const [w, h] of [[320, 568], [390, 844], [768, 1024], [1280, 800]]) {
    await resize(w, h)
    await checkPanel('request-' + w)
  }
  await click(submit)
  await waitFor('!!document.querySelector(".deposit-panel .claim")')
  signIn.persona = signedInPersona('klients', true)
  await evaluate("localStorage.setItem('easy-rent-locale','lv');localStorage.setItem('theme-mode','light')")
  await resize(390, 844)
  await send('Page.navigate', { url: base + '/profile?section=payments' })
  await waitFor('!!document.querySelector(".history .deposit-summary")')
  await noOverflow()
  await click('.v-alert a[href*="booking=301"]')
  await waitFor('!!document.querySelector("[data-action=dispute]")')
  await click('.deposit-panel summary')
  await checkPanel('client')
  await click('[data-action=dispute]')
  await input('.deposit-panel textarea', 'Disputed')
  await click(submit)
  await waitFor('!document.querySelector(".deposit-panel form")')
  assert.equal(latestBooking.deposit.statuss, 'disputed')
  signIn.persona = signedInPersona('administrators', true)
  await evaluate("localStorage.setItem('easy-rent-locale','en')")
  await send('Page.navigate', { url: base + '/admin/deposits' })
  await waitFor('!!document.querySelector(".records-table tbody button")')
  await click('.records-table tbody button')
  await click('[data-action=resolve]')
  await input(field, '25')
  await input('.deposit-panel textarea', 'Approved 25')
  await checkPanel('admin')
  await click(submit)
  await waitFor('!document.querySelector(".deposit-panel form")')
  assert.equal(latestBooking.deposit.statuss, 'refunding')
  console.log('PASS deposit request, evidence, client dispute, payment history and admin resolution at 320–1280px')
}

async function checkDashboard () {
  const screens = [[320, 568], [360, 800], [390, 844], [412, 915], [430, 932], [768, 1024], [1024, 768], [1280, 720], [1920, 1080], [2560, 1440]]
  savedVehicles.add(1)
  showPickupReservations = true
  for (const role of ['klients', providerRole]) {
    const provider = role === providerRole
    signIn.persona = signedInPersona(role, true)
    if (provider) signIn.persona.pakalpojumu_sniedzejs.sniedzejs_id = 1
    else signIn.persona.klients.lietotajvards = 'Anna'
    await evaluate("localStorage.setItem('easy-rent-locale', 'ru')")
    await send('Page.navigate', { url: base + '/profile?qa=' + role })
    await waitFor('!!document.querySelector(".metrics")')
    assert.equal(await evaluate('document.querySelectorAll(".metrics a").length'), provider ? 4 : 3)
    assert.ok(!await evaluate('document.querySelector("[data-section=' + (provider ? 'favorites' : 'vehicles') + ']") !== null'))
    const reads = bookingLists
    await click('[data-section=personal]')
    await click('[data-section=overview]')
    await waitFor('!!document.querySelector(".metrics")')
    assert.equal(bookingLists, reads)
    if (!provider) {
      assert.equal(await evaluate('document.querySelectorAll("[role=timer]").length'), 1)
      const before = await evaluate('document.querySelector("[role=timer]").textContent')
      await click('[data-section=favorites]')
      await delay(1100)
      await click('[data-section=overview]')
      const after = await evaluate('document.querySelector("[role=timer]").textContent')
      assert.ok(after < before)
    }
    await click('[data-section=reservations]')
    await click('[data-tab=history]')
    const downloadPath = path.join(artifacts, 'invoice-' + Date.now())
    await mkdir(downloadPath, { recursive: true })
    await send('Page.setDownloadBehavior', { behavior: 'allow', downloadPath })
    await click('.reservation-card-history button:has(.mdi-download-outline)')
    assert.match(await readFile(path.join(downloadPath, 'EasyRent-1.html'), 'utf8'), /EasyRent #1/)
    await click('[data-tab=active]')
    await click('[data-tab=pending]')
    await waitFor('!!document.querySelector(".reservation-card-unpaid [role=timer]")')
    await evaluate('history.back()')
    await waitFor('document.querySelector("[data-tab=active]")?.ariaCurrent === "page"')
    await evaluate('history.forward()')
    await waitFor('!!document.querySelector(".reservation-card-unpaid [role=timer]")')
    await evaluate('window.beforeReload = true')
    await send('Page.reload')
    await waitFor('!window.beforeReload && !!document.querySelector(".reservation-card-unpaid [role=timer]")')
    assert.ok(await evaluate("location.search.includes('qa=')"))
    const sections = provider
      ? ['overview', 'vehicles', 'calendar', 'statistics', 'reservations', 'personal', 'security']
      : ['overview', 'favorites', 'payments', 'reservations', 'personal', 'security']
    for (const section of sections) {
      await click('[data-section=' + section + ']')
      await waitFor('!!document.querySelector("#account-title") && !document.querySelector(".account-main .v-skeleton-loader")')
      if (section === 'vehicles') {
        assert.equal(await evaluate('document.querySelectorAll(".fleet-grid article").length'), 6)
        for (const [width, height] of [[1280, 720], [320, 568]]) {
          await resize(width, height)
          await click('.section-header button')
          await waitFor('!!document.querySelector(".provider-panel")')
          await noOverflow()
          await screenshot('dashboard-add-' + width)
          await key('Escape')
          await click('.fleet-grid .rental-vehicle__actions button:last-child')
          await waitFor('!!document.querySelector(".v-overlay--active .rental-dialog__card")')
          const box = await bounds('.v-overlay--active .rental-dialog__card')
          assert.ok(Math.abs(box.x + box.width / 2 - width / 2) < 10)
          assert.ok(await evaluate('document.querySelector(".v-overlay--active .rental-dialog__card").scrollWidth <= innerWidth'))
          await screenshot('dashboard-edit-' + width)
          await key('Escape')
        }
      }
      if (section === 'statistics') assert.match(await evaluate('document.querySelector(".account-panel").innerText'), /99[.,]98/)
      if (section === 'payments') assert.match(await evaluate('document.querySelector(".history").innerText'), /Google Pay[\s\S]*5[.,]00/)
      if (section === 'calendar') {
        await click('.calendar-choice')
        await waitFor('!!document.querySelector(".vehicle-calendar .tools")')
        await key('Escape')
      }
      if (section === 'personal' && !provider) {
        await input('.profile-details input', 'Anna Maria')
        await evaluate("window.confirm = () => false")
        await click('[data-section=overview]')
        assert.equal(await evaluate('document.querySelector(".profile-details input").value'), 'Anna Maria')
        await click('.profile-details button[type=submit]')
        await waitFor('document.querySelector(".profile-name").textContent.includes("Anna Maria")')
        assert.equal(signIn.lastProfile.vards, 'Anna Maria')
      }
      if (section === 'security') {
        await input('.account-main input[autocomplete=new-password]', 'NewTest123!')
        await click('.account-main button[type=submit]')
        assert.deepEqual(signIn.lastProfile, { password: 'NewTest123!' })
        assert.ok(await evaluate('!document.querySelector(".account-main .v-input--error")'))
      }
      await evaluate("window.scrollTo({top:0, behavior:'instant'})")
      for (const [width, height] of screens) {
        await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 768 })
        await delay(110)
        const theme = width < 768 ? 'dark' : 'light'
        if (await evaluate('document.documentElement.dataset.theme') !== theme) {
          await changeSetting('[data-mode="' + theme + '"]')
        }
        await noOverflow()
        if (width < 768 && section === 'overview') {
          assert.ok(await evaluate('document.querySelector(".account-side nav").getBoundingClientRect().top >= document.querySelector(".account-main").getBoundingClientRect().bottom'))
        }
        if (width === 390 || width === 1280) await screenshot('dashboard-' + role + '-' + section + '-' + width)
      }
      console.log('PASS', role, section, '10 screen sizes')
    }
    if (provider) {
      transportFixture = 'error'
      await send('Page.navigate', { url: base + '/profile?section=favorites' })
      await waitFor('!!document.querySelector(".account-main .v-alert")')
      assert.ok(await evaluate('!document.querySelector(".favorites, .metrics")'))
      transportFixture = null
      await click('.account-main .v-alert button')
      await waitFor('!!document.querySelector(".metrics")')
    } else {
      failBookings = true
      await send('Page.navigate', { url: base + '/profile?section=statistics' })
      await waitFor('!!document.querySelector(".account-main .v-alert")')
      assert.ok(await evaluate('!document.querySelector(".metrics, .fleet-grid")'))
      failBookings = false
      await click('.account-main .v-alert button')
      await waitFor('!!document.querySelector(".metrics")')
    }
  }
}

function calendarFixture (url) {
  const days = {}
  const events = []
  const today = localFields(calendarNow ?? Date.now()).date
  for (let date = url.searchParams.get('from'); date < url.searchParams.get('until'); date = shift(date, 1)) {
    const start = midnight(date)
    const end = midnight(shift(date, 1))
    const status = date === takenDay ? 'busy' : date < today ? 'past' : date === today || date.endsWith('8') ? 'partial' : date.endsWith('5') ? 'busy' : 'free'
    const free = status === 'partial' ? [[start, start + 10 * hour], [start + 13 * hour, start + 17 * hour], [start + 20 * hour, end]] : status === 'free' ? [[start, end]] : []
    days[date] = { start, end, status, free, temporary: status === 'partial' ? [[start + 17 * hour, start + 20 * hour]] : [] }
    if (date === today || date.endsWith('8')) {
      events.push({ id: 8, start: start + 10 * hour, end: start + 13 * hour, status: 'confirmed', client: 'Anna Ozola', total: '45.00', test: true },
        { id: 9, start: start + 17 * hour, end: start + 20 * hour, status: 'blocked', reason: 'Remonts' })
    }
  }
  if (calendarBlock) events.push(calendarBlock)
  return url.pathname.endsWith('/availability') ? { days, lead_minutes: 15, server_time: calendarNow ?? Date.now() } : { events }
}

async function choosePeriod () {
  await waitFor('!!document.querySelector(".rental-picker .confirm-pickup:disabled")')
  assert.equal(await evaluate('document.querySelectorAll(".rental-picker input[type=date],.rental-picker input[type=time]").length'), 0)
  await click('.schedule nav button:nth-of-type(2)')
  await waitFor('!!document.querySelector(".month-grid .partial:enabled")')
  assert.ok(await evaluate('!!document.querySelector(".month-grid .busy:disabled")'))
  await click('.month-grid .partial')
  assert.ok(await evaluate(`document.querySelector('[data-hour="10"]').disabled`))
  await click('.selection .slot:nth-of-type(2)')
  await input('.manual-time input', '1307')
  assert.equal(await evaluate('document.querySelector(".manual-time input").value'), '13:07')
  await click('[data-minute="00"]')
  await click('.confirm-pickup')
  await click('.month-grid .pickup')
  await click('[data-hour="17"]')
  assert.ok(await evaluate('document.querySelector(".minutes button:nth-of-type(2)").disabled'))
  await waitFor('!!document.querySelector(".apply:enabled")')
  const day = await evaluate('document.querySelector(".month-grid .pickup.dropoff").dataset.date')
  assert.ok(await evaluate('document.querySelector(".endpoints").textContent.includes(' + JSON.stringify(formatDate(day) + ' · 13:00') + ')'))
  assert.doesNotMatch(await evaluate('document.querySelector(".rental-picker").textContent'), /\b(AM|PM)\b/i)
  return day
}

async function checkDiscounts () {
  await click('.point-row__select')
  await waitFor('document.querySelector(".rental-vehicle .discount-badge")?.textContent.includes("20%")')
  assert.match(await evaluate('document.querySelector(".rental-vehicle .deposit-summary").innerText'), /125\.50/)
  signIn.persona = signedInPersona(providerRole, true)
  signIn.persona.pakalpojumu_sniedzejs.sniedzejs_id = 1
  for (const [locale, title] of [['lv', 'Atlaides par nomas ilgumu'], ['ru', 'Скидки за длительность аренды'], ['en', 'Rental duration discounts']]) {
    for (const theme of ['light', 'dark']) {
      await evaluate(`localStorage.setItem('token','qa');localStorage.setItem('theme-mode','${theme}');localStorage.setItem('easy-rent-locale','${locale}')`)
      await send('Page.navigate', { url: base + '/company/1' })
      await waitFor('!!document.querySelector(".vehicle-card__price .discount-terms")')
      assert.equal(await evaluate('document.documentElement.dataset.theme'), theme)
      await click('.discount-terms summary')
      assert.ok(await evaluate(`document.querySelector('.discount-terms').textContent.includes('${title}')`))
      await click('.deposit-summary summary')
      assert.match(await evaluate('document.querySelector(".deposit-summary").innerText'), /Return clean/)
      await click('.vehicle-card__actions button:last-child')
      await waitFor('document.querySelectorAll(".discount-rule").length === 2')
      await input('.contract-rates input', '8,50')
      await input('.deposit-fields input[inputmode=decimal]', '225,50')
      assert.equal(await evaluate('document.querySelector(".deposit-fields input[type=checkbox]").checked'), true)
      for (const [width, height] of [[320, 568], [390, 844], [768, 1024], [1280, 800]]) {
        await resize(width, height)
        await evaluate('document.querySelector(".deposit-fields").scrollIntoView({block:"start"})')
        await delay(150)
        assert.deepEqual(await evaluate(`[...document.querySelectorAll('.contract-rates,.deposit-summary,.deposit-fields,.deposit-fields .pair,.deposit-fields .fields,.v-dialog .v-card-text')].filter(el=>el.scrollWidth>el.clientWidth+1).map(el=>el.className)`), [], locale + theme + width)
        if (width === 390 || width === 768) await screenshot(`deposit-${locale}-${theme}-${width}`)
      }
      await input('.discount-rule .minimum input', '168')
      await waitFor('!!document.querySelector(".discount-rule .rule-error")')
      await input('.discount-rule .minimum input', '4')
      await input('.discount-rule input[inputmode=numeric]:not(.minimum input)', '25')
      await waitFor('!!document.querySelector(".discount-fields .v-alert p")')
      for (const [width, height] of [[320, 568], [390, 844], [1280, 800]]) {
        await resize(width, height)
        await evaluate('document.querySelector(".discount-fields").scrollIntoView({block:"start"})')
        await delay(150)
        assert.deepEqual(await evaluate(`[...document.querySelectorAll('.discount-fields,.discount-rule,.pricing,.v-dialog .v-card-text')].filter(el=>el.scrollWidth>el.clientWidth+1).map(el=>el.className)`), [], locale + theme + width)
        if (width !== 320) await screenshot(`discounts-${locale}-${theme}-${width}`)
      }
      await click('.discount-fields .v-switch .v-label')
      assert.equal(await evaluate('document.querySelectorAll(".discount-rule").length'), 0)
      await click('.discount-fields .v-switch .v-label')
      await click('.discount-fields > button')
      assert.equal(await evaluate('document.querySelectorAll(".discount-rule").length'), 3)
      await click('.discount-rule:has(+ button) button')
      assert.equal(await evaluate('document.querySelectorAll(".discount-rule").length'), 2)
      if (locale === 'en' && theme === 'dark') {
        await input('.deposit-fields input[inputmode=decimal]', '225,55')
        await click('.v-dialog .v-card-actions button:last-child')
        await waitFor('!document.querySelector(".deposit-fields")')
        const saved = JSON.parse(writes.at(-1).body).deposit
        assert.equal(JSON.parse(writes.at(-1).body).papildu_tarifi.late, '8.50')
        assert.equal(saved.amount, '225.55')
        assert.equal(saved.terms, 'Return clean')
        assert.equal(saved.enabled, 1)
      }
    }
  }
  signIn.persona = signedInPersona('klients', true)
  await evaluate("localStorage.setItem('theme-mode','light')")
  await send('Page.navigate', { url: base + '/company/1' })
  await waitFor('!!document.querySelector(".vehicle-card__actions .calendar-link")')
  await click('.calendar-link')
  await choosePeriod()
  await waitFor('document.querySelector(".period-footer .discount-breakdown")?.textContent.includes("10%")')
  await input('.manual-time input', '1659')
  await waitFor('document.querySelector(".price")?.textContent.includes("145.50") && !document.querySelector(".discount-breakdown")')
  await input('.manual-time input', '1700')
  await waitFor('document.querySelector(".price")?.textContent.includes("143.50")')
  for (const [width, height] of [[320, 568], [1280, 800]]) {
    await resize(width, height)
    await noOverflow()
    await screenshot('discount-calendar-' + width)
  }
  await click('.apply')
  await waitFor('document.querySelector(".summary .discount-breakdown")?.textContent.includes("10%")')
  assert.match(await evaluate('document.querySelector(".v-dialog .deposit-summary").innerText'), /125\.50/)
  assert.match(await evaluate('document.querySelector(".v-dialog .deposit-summary").innerText'), /18\.00/)
  await clickDialogButton('Reservation', 'Reserve')
  await waitFor('document.querySelector(".checkout .discount-breakdown")?.textContent.includes("10%")')
  await click('.checkout .deposit-summary summary')
  assert.match(await evaluate('document.querySelector(".checkout .deposit-summary").innerText'), /125\.50/)
  assert.match(await evaluate('document.querySelector(".checkout .deposit-summary").innerText'), /Return clean/)
  await resize(390, 844)
  await noOverflow()
  await screenshot('deposit-checkout')
  assert.match(await evaluate('document.querySelector(".checkout .amount").textContent'), /143\.50/)
  console.log('PASS deposit and discounts, three languages, both themes, mobile, tablet, desktop, calendar and checkout')
}

async function checkCalendar () {
  await send('Emulation.setLocaleOverride', { locale: 'en-US' })
  await send('Emulation.setTimezoneOverride', { timezoneId: 'America/New_York' })
  await click('.point-row__select')
  await click('.rental-vehicle__actions .v-btn:first-child')
  await click('.rental-dialog .calendar-link')
  await waitFor('!!document.querySelector(".schedule .month-grid")')
  await waitFor('!!document.querySelector(".confirm-pickup:disabled")')
  for (const date of ['2026-12-30', '2026-12-31', '2027-01-01']) {
    calendarNow = midnight(date) + 1000
    await evaluate("window.dispatchEvent(new Event('focus'))")
    await waitFor(`document.querySelector('.month-grid [aria-current=date]')?.dataset.date === '${date}'`)
  }
  calendarNow = midnight('2026-12-30') + hour
  await evaluate("window.dispatchEvent(new Event('focus'))")
  await waitFor(`!!document.querySelector('[data-date="2026-12-30"]:enabled')`)
  await click('[data-date="2026-12-30"]')
  await click('.selection .track button:last-child')
  assert.equal(await evaluate('document.querySelector(".manual-time input").value'), '20:00')
  await click('.confirm-pickup')
  await click('.schedule nav button:nth-of-type(2)')
  await waitFor(`!!document.querySelector('[data-date="2027-01-02"]:enabled')`)
  await click('[data-date="2027-01-02"]')
  await click('[data-hour="09"]')
  await waitFor('!!document.querySelector(".preview")')
  assert.match(await evaluate('document.querySelector(".period-footer").textContent'), /61 h.*3 ×.*60\.00/)
  assert.ok(await evaluate(`!!document.querySelector('[data-date="2027-01-01"].range')`))
  await evaluate("window.realNow=Date.now;Date.now=()=>Date.UTC(2035,5,12);window.dispatchEvent(new Event('focus'))")
  await delay(500)
  assert.ok(await evaluate('!!document.querySelector(".apply:enabled")'))
  await evaluate('Date.now=window.realNow')
  await click('.schedule nav button:first-of-type')
  assert.ok(await evaluate(`!!document.querySelector('[data-date="2026-12-31"].range')`))
  await click('.schedule nav button:nth-of-type(2)')
  await waitFor('!!document.querySelector(".preview")')
  assert.equal(await evaluate('document.querySelector(".manual-time input").value'), '09:00')
  await screenshot('calendar-cross-year')
  calendarNow = undefined
  await key('Escape')
  assert.ok(await evaluate('!!document.querySelector(".rental-dialog .calendar-link")'))
  assert.ok(!writes.some(w => w.path.startsWith('/api/rezervacijas')))
  await click('.rental-dialog .calendar-link')
  await choosePeriod()
  await click('.apply')
  await waitFor('!!document.querySelector(".auth-form-card input[autocomplete=username]")')
  verification.active = true
  await input('.auth-form-card input[autocomplete=username]', 'calendar@example.test')
  await input('.auth-form-card input[autocomplete=current-password]', 'SampleClient42!')
  await click('.auth-form-card button[type=submit]')
  await waitFor('location.pathname.startsWith("/company/") && !!document.querySelector(".summary")')
  assert.ok(!writes.some(w => w.path === '/api/rezervacijas'))
  const sizes = [[320,568],[360,800],[390,844],[412,915],[430,932],[768,1024],[1024,768],[1280,720],[1920,1080],[2560,1440]]
  await send('Emulation.setTimezoneOverride', { timezoneId: 'America/New_York' })
  for (const role of ['klients', providerRole]) {
    signIn.persona = signedInPersona(role, true)
    const provider = role === providerRole
    if (provider) signIn.persona.pakalpojumu_sniedzejs.sniedzejs_id = 1
    for (const theme of ['light', 'dark']) {
      await evaluate(`localStorage.setItem('token','qa');localStorage.setItem('theme-mode','${theme}'); localStorage.setItem('easy-rent-locale','${theme === 'dark' ? 'ru' : 'lv'}')`)
      await send('Page.navigate', { url: base + '/company/1' })
      await waitFor('!!document.querySelector(".vehicle-card__actions .calendar-link")')
      await click('.calendar-link')
      await waitFor('!!document.querySelector(".schedule [data-date]:enabled")')
      assert.equal(await evaluate('document.documentElement.dataset.theme'), theme)
      const selectedDay = !provider && await choosePeriod()
      for (const [width, height] of sizes) {
        await resize(width, height)
        const overflow = await evaluate(`[...document.querySelectorAll('.vehicle-calendar .rental-panel-body,.vehicle-calendar .rental-panel-footer,.schedule,.month-grid,.selection,.agenda')].filter(el=>el.scrollWidth>el.clientWidth+1).map(el=>el.className)`)
        if ([320,390,768,1280].includes(width)) await screenshot('calendar-' + role + '-' + theme + '-' + width)
        assert.deepEqual(overflow, [], role + ' ' + theme + ' ' + width)
        const box = await bounds('.vehicle-calendar .rental-panel-card')
        const viewport = await evaluate('document.documentElement.clientWidth')
        assert.ok(Math.abs(box.x + box.width / 2 - viewport / 2) <= 3 && box.height <= height + 1, JSON.stringify({ box, viewport, height }))
        if (width === 390 && !provider) {
          await evaluate("document.querySelector('.manual-time input').focus();Object.defineProperty(visualViewport,'height',{value:435,configurable:true});visualViewport.dispatchEvent(new Event('resize'))")
          await delay(200)
          const footer = await bounds('.vehicle-calendar .rental-panel-footer')
          assert.ok(Math.abs(footer.bottom - 435) < 2, JSON.stringify(footer))
          const manual = await bounds('.manual-time input')
          assert.ok(manual.bottom <= footer.top && manual.top > 50, JSON.stringify(manual))
          await evaluate("document.activeElement.blur();delete visualViewport.height;visualViewport.dispatchEvent(new Event('resize'))")
        }
        if (width === 320) {
          await evaluate('document.querySelector(".vehicle-calendar .rental-panel-body").scrollTop = 5000')
          await delay(150)
          await screenshot('calendar-' + role + '-' + theme + '-bottom')
          await evaluate('document.querySelector(".vehicle-calendar .rental-panel-body").scrollTop = 0')
        }
      }
      if (!provider) {
        await click('.apply')
        await waitFor('!!document.querySelector(".summary")')
        assert.ok(await evaluate('document.querySelector(".open-calendar").textContent.includes("17:00")'))
        const payload = JSON.parse(writes.filter(w => w.path === '/api/rezervacijas/quote').at(-1).body)
        assert.equal(Date.parse(payload.sakuma_laiks), midnight(selectedDay) + 13 * hour)
        assert.equal(Date.parse(payload.beigu_laiks), midnight(selectedDay) + 17 * hour)
        await click('.open-calendar')
        await waitFor('!!document.querySelector(".vehicle-calendar .preview")')
        assert.equal(await evaluate('document.querySelector(".manual-time input").value'), '17:00')
        await input('.manual-time input', '1701')
        assert.ok(await evaluate('document.querySelector(".apply").disabled'))
        await click('.reset')
        assert.ok(await evaluate('!!document.querySelector(".confirm-pickup:disabled")'))
        assert.ok(!writes.some(w => w.path === '/api/rezervacijas'))
      } else {
        await click('.agenda .entry')
        await waitFor('document.querySelector(".calendar-event")?.textContent.includes("Anna Ozola")')
        await key('Escape')
        await click('.tools .modes button:nth-child(2)')
        await waitFor('document.querySelectorAll(".week > div").length === 7')
        await click('.tools .modes button:nth-child(3)')
        await waitFor('!!document.querySelector(".day-axis .confirmed")')
        await click('.tools .modes button:nth-child(4)')
        await waitFor('!!document.querySelector(".agenda .entry.blocked")')
        await click('.agenda .entry.blocked')
        await waitFor('document.querySelector(".calendar-event textarea")?.value === "Remonts"')
        await key('Escape')
        await resize(320, 568)
        await click('.vehicle-calendar .rental-panel-footer button')
        await input('.calendar-event textarea', 'Test block')
        await click('.calendar-event .v-card-actions button:last-child')
        await waitFor('document.querySelector(".agenda")?.textContent.includes("Test block")')
        assert.equal(writes.at(-1).method, 'POST')
        await click('.agenda button:last-child')
        await input('.calendar-event textarea', 'Changed')
        await click('.calendar-event .v-card-actions button:last-child')
        await waitFor('document.querySelector(".agenda")?.textContent.includes("Changed")')
        assert.equal(writes.at(-1).method, 'PUT')
        await click('.agenda button:last-child')
        await click('.calendar-event .v-card-actions button:first-child')
        await click('.calendar-event .v-card-actions button:last-child')
        await waitFor('!document.querySelector(".agenda")?.textContent.includes("Changed")')
        assert.equal(writes.at(-1).method, 'DELETE')
      }
    }
  }
  await resize(1280, 720)
  signIn.persona = signedInPersona('klients', true)
  await evaluate("localStorage.setItem('theme-mode','light');localStorage.setItem('easy-rent-locale','en')")
  await send('Page.navigate', { url: base + '/company/1' })
  await waitFor('!!document.querySelector(".vehicle-card__actions .calendar-link")')
  await click('.calendar-link')
  takenDay = await choosePeriod()
  await click('.apply')
  await waitFor('!!document.querySelector(".summary")')
  await clickDialogButton('Reservation', 'Reserve')
  await waitFor('!!document.querySelector(".month-grid .pickup.busy:disabled")')
  assert.ok(await evaluate('document.querySelector(".feedback").textContent.includes("no longer available")'))
  assert.ok(await evaluate('document.querySelector(".apply").disabled'))
  takenDay = undefined
  await evaluate("window.dispatchEvent(new Event('focus'))")
  await waitFor('!!document.querySelector(".apply:enabled")')
  await click('.apply')
  await waitFor('!!document.querySelector(".summary")')
  await checkPayment()
  console.log('PASS calendar: public and provider, both themes, ten sizes, keyboard, Riga midnight, conflict, BookingFlow and simulated checkout')
}

async function checkPayment () {
  await clickDialogButton('Reservation', 'Reserve')
  await waitFor('!!document.querySelector(".checkout [role=timer]")')
  assert.match(await evaluate('document.querySelector(".checkout [role=timer]").textContent'), /^1[45]:\d\d$/)
  await delay(350)
  await screenshot('payment-desktop')
  await waitFor('document.querySelector(".checkout .pay")?.disabled === false')
  assert.equal(await evaluate('paymentQA.methods.expressCheckout.paymentMethods.googlePay'), 'auto')
  assert.equal(await evaluate('paymentQA.methods.payment.wallets.googlePay'), 'never')
  assert.equal(await evaluate('paymentQA.options.appearance.theme'), 'stripe')
  await click('.checkout .pay')
  assert.ok(await evaluate('document.querySelector(".checkout").textContent.includes("Test decline")'))
  await click('.checkout .pay')
  await waitFor('!!document.querySelector(".checkout .processing")')
  assert.ok(await evaluate('!!document.querySelector(".checkout [role=timer]")'), 'Frontend result cannot confirm a booking')
  latestBooking = { ...latestBooking, apmaksas_statuss: 'apmaksata', reservation_status: 'confirmed' }
  await evaluate("window.dispatchEvent(new Event('online'))")
  await waitFor('document.querySelector(".checkout")?.textContent.includes("Payment successful")')
  await clickDialogButton('Reservation payment', 'Close')
}

async function checkCatalog () {
  const search = '.browse-search input'
  assert.ok(await evaluate('!document.querySelector(".utility-bar")'))
  const switchToMap = '.map-view-switch [data-view="map"]'
  const switchToList = '.map-view-switch [data-view="list"]'
  const searchResults = '.results-heading p'
  const applyFilters = '.rental-panel-footer button[type=submit]'
  const draftReset = '.rental-panel-footer .v-btn:first-child'
  const mapWidth = (await bounds('.map-canvas')).width
  assert.equal((await bounds('.map-workspace')).width, 420)
  assert.ok(await evaluate('!document.querySelector(".rental-filters")'), 'Detailed filters stay out of the results')
  assert.equal(await evaluate(`document.querySelector('${searchResults}').textContent`), '12 vehicles found')
  await waitFor('!document.querySelector(".loading-screen")')
  await screenshot('desktop-map')
  const navigationTrigger = '.address-navigation__trigger'
  const navigationMenu = '.v-overlay--active .address-navigation__list'
  const googleDirections = 'https://www.google.com/maps/dir/?api=1&destination=56.95%2C24.1'
  await click(`.point-row ${navigationTrigger}`)
  assert.ok(await evaluate(`!!document.querySelector('.v-menu${navigationMenu}')`))
  assert.ok(await evaluate('!document.querySelector(".marker-point.is-selected")'), 'Opening directions leaves the selection alone')
  assert.deepEqual(await evaluate(`[...document.querySelectorAll('${navigationMenu} a')].map(link => link.href)`), [
    googleDirections,
    'https://waze.com/ul?ll=56.95%2C24.1&navigate=yes',
    'https://maps.apple.com/?daddr=56.95%2C24.1&dirflg=d',
  ])
  assert.equal(await evaluate(`new Set([...document.querySelectorAll('${navigationMenu} a .v-icon')].map(icon => icon.className)).size`), 3)
  const lightMenuBackground = await evaluate(`getComputedStyle(document.querySelector('${navigationMenu}')).backgroundColor`)
  await send('Page.bringToFront')
  await send('Browser.grantPermissions', { origin: base, permissions: ['clipboardReadWrite', 'clipboardSanitizedWrite'] })
  await evaluate(`document.querySelector('${navigationMenu} button').click()`, true)
  await waitFor('document.querySelector(".app-notification__text")?.textContent === "Address copied"')
  assert.equal(await evaluate('navigator.clipboard.readText()', true), fullPickupAddress)
  await waitFor(`!document.querySelector('${navigationMenu}')`, 'Copy closes the navigation menu')
  await click(`.point-row ${navigationTrigger}`)
  await waitFor(`!!document.querySelector('${navigationMenu} button')`, 'Navigation menu opens again after copying')
  await evaluate(`(() => {
    Object.defineProperty(navigator.clipboard, 'writeText', { configurable: true, value: () => Promise.reject(new Error('Clipboard unavailable')) })
    document.querySelector('${navigationMenu} button').click()
    delete navigator.clipboard.writeText
  })()`)
  await waitFor('document.querySelector(".app-notification__text")?.textContent === "Could not copy the address."')
  await click('.sidebar-toggle')
  assert.equal((await bounds('.map-workspace')).width, 0)
  assert.equal((await bounds('.map-canvas')).width, mapWidth + 420, 'Map fills the space released by the sidebar')
  await click('.sidebar-toggle')
  assert.equal((await bounds('.map-canvas')).width, mapWidth)

  await click('.toolbar-filter')
  const minPrice = '.price-inputs .v-input:first-child input'
  const maxPrice = '.price-inputs .v-input:last-child input'
  await input(minPrice, '55')
  await input(maxPrice, '50')
  assert.ok(await evaluate(`document.querySelector('${applyFilters}').disabled && !!document.querySelector('.price-error[role=alert]')`))
  await input(minPrice, '')
  await click('.availability-switch input')
  assert.equal(await evaluate(`document.querySelector('${searchResults}').textContent`), '12 vehicles found', 'Map filters stay in the draft')
  assert.match(await evaluate(`document.querySelector('${applyFilters}').textContent`), /Show results \(7\)/)
  await click(applyFilters)
  assert.equal(await evaluate(`document.querySelector('${searchResults}').textContent`), '7 vehicles found')
  assert.equal(await evaluate('document.querySelector(".toolbar-count").textContent'), '2')
  await click('.filter-chip[aria-label*="Price to"]')
  assert.equal(await evaluate(`document.querySelector('${searchResults}').textContent`), '10 vehicles found')
  await click('.filter-chip[aria-label*="Available only"]')
  assert.equal(await evaluate(`document.querySelector('${searchResults}').textContent`), '12 vehicles found')

  await click('.rental-points > .v-btn')
  assert.equal(await evaluate('document.querySelectorAll(".point-row").length'), 7)
  await click('.point-row__select')
  await waitFor('!!document.querySelector(".marker-point.is-selected") && document.querySelectorAll(".map-workspace .rental-vehicle").length === 6')
  assert.equal(await evaluate('document.querySelectorAll(".point-row").length'), 0, 'The selected location replaces the location results')
  assert.ok(await evaluate('document.activeElement.matches(".location-summary h2")'), 'Selection moves keyboard focus to the location')
  await click(`.map-popup-content ${navigationTrigger} .mdi-navigation-outline`)
  await waitFor(`!!document.querySelector('${navigationMenu} a')`, 'Marker popup opens the navigation menu')
  await key('Escape')
  await click(`.location-summary ${navigationTrigger}`)
  await waitFor(`!!document.querySelector('${navigationMenu} a')`, 'Selected supplier card opens the navigation menu')
  await key('Escape')
  await checkProviderColors()
  assert.ok(await evaluate('!document.querySelector(".vehicle-pagination")'), 'Exactly six listings need no navigation')
  await screenshot('desktop-selected-location')
  await click('.location-back')
  await waitFor('document.querySelector(".point-count")?.textContent === "(3)"', 'Back shows the rental points in the current area')
  assert.ok(await evaluate('document.activeElement.matches(".results-heading h2")'))
  assert.equal(await evaluate('document.querySelectorAll(".marker-point").length'), 7, 'Other markers remain available when panning')
  await click('.point-row__select')
  await panMap()
  await panMap()
  await waitFor('document.querySelector(".point-count")?.textContent === "(0)"', 'Panning to an empty area clears the sidebar')
  assert.ok(await evaluate('document.querySelector(".dialog-state").textContent.includes("No vehicles in this area")'))
  assert.ok(await evaluate('!document.querySelector(".selected-location")'), 'Selected location outside the area leaves the sidebar')
  await screenshot('empty-map-area')
  await click('.toolbar-filter')
  assert.match(await evaluate(`document.querySelector('${applyFilters}').textContent`), /Show results \(0\)/, 'Map drafts count vehicles in the current area')
  await key('Escape')
  await click('.dialog-state .v-btn')
  await waitFor('!!document.querySelector(".selected-location")', 'Show all brings the selected provider back into view')
  await click('.location-back')
  assert.equal(await evaluate('document.querySelector(".point-count").textContent'), '(7)')
  await send('Browser.grantPermissions', { origin: base, permissions: ['geolocation'] })
  await send('Emulation.setGeolocationOverride', { latitude: 56.95, longitude: 24.1, accuracy: 10 })
  await click('.map-actions button:first-child')
  await waitFor('document.querySelector(".point-count")?.textContent === "(3)"', 'Geolocation moves the map to the supplied location')
  await click('.map-actions button:last-child')
  await click('.point-row__select')
  await click(switchToList)
  assert.equal(await evaluate('document.querySelectorAll(".list-catalog .rental-vehicle").length'), 6)
  await click('.location-back')
  assert.equal(await evaluate('document.querySelectorAll(".list-catalog .rental-vehicle").length'), 12)
  const listingCards = '.list-catalog .rental-vehicle'
  await waitFor(`document.querySelector('${listingCards} img')?.naturalWidth === 2`, 'The supplier cover image loads')
  assert.ok(await evaluate(`document.querySelectorAll('${listingCards}')[2].textContent.includes('No photo') && document.querySelectorAll('${listingCards}')[2].textContent.includes('Not specified')`))
  await waitFor(`document.querySelectorAll('${listingCards}')[3]?.textContent.includes('No photo')`, 'A failed photo fetch displays the placeholder')
  assert.ok(await evaluate(`[...document.querySelectorAll('${listingCards} img')].every(img => img.loading === 'lazy' && !img.src.includes('cat-'))`))
  assert.ok(!photoReads.includes(publicPhotos) && !photoReads.includes(`${publicPhotos}/22`), 'A catalog page loads just the cover')
  await click(`${listingCards} .listing-photo`)
  await waitFor('document.querySelector(".gallery-actions")?.textContent.includes("1 of 2")')
  assert.ok(photoReads.includes(publicPhotos))
  await click('.gallery-actions button[aria-label="Next photo"]')
  await waitFor(`document.querySelector('.gallery-viewport img')?.getAttribute('src') === '${publicPhotos}/22'`)
  await click('.gallery-actions button[aria-label="Zoom in"]')
  assert.ok(await evaluate('!!document.querySelector(".gallery-viewport.is-zoomed")'))
  await key('Escape')
  await click('.toolbar-filter')
  await click('.rental-dialog .licence-options button:nth-child(3)')
  await click('.rental-dialog .licence-options button:nth-child(6)')
  assert.match(await evaluate(`document.querySelector('${applyFilters}').textContent`), /Show results \(3\)/)
  assert.equal(await evaluate(`document.querySelectorAll('${listingCards}').length`), 12, 'Licence choices stay in the draft')
  await click(applyFilters)
  assert.deepEqual(await evaluate(`[...document.querySelectorAll('${listingCards} h3')].map(el => el.textContent)`), ['Toyota Corolla', 'Honda CB500', 'Brand 7 Touring'])
  assert.equal(await evaluate('document.querySelector(".toolbar-filter .toolbar-count").textContent'), '2')
  await click(switchToMap)
  assert.equal(await evaluate(`document.querySelector('${searchResults}').textContent`), '3 vehicles found', 'Map and list show the same three results')
  await click('.filter-chip[aria-label$="A2"]')
  assert.equal(await evaluate(`document.querySelector('${searchResults}').textContent`), '2 vehicles found', 'Each licence has its own removal chip')
  await click(switchToList)
  await click('.toolbar-filter')
  await click(draftReset)
  await click('.type-grid button:first-child')
  await selectFilterOption('Gearbox', 'Automatic')
  await selectFilterOption('Fuel type', 'Electric')
  await input(minPrice, '20')
  await input(maxPrice, '20')
  assert.match(await evaluate(`document.querySelector('${applyFilters}').textContent`), /Show results \(1\)/)
  await click(applyFilters)
  assert.deepEqual(await evaluate(`[...document.querySelectorAll('${listingCards} h3')].map(el => el.textContent)`), ['Toyota Corolla'])
  await click('.toolbar-filter')
  await click(draftReset)
  await selectFilterOption('Provider', 'Rental 2')
  await click(applyFilters)
  assert.equal(await evaluate('document.querySelector(".location-summary h1").textContent'), 'Rental 2')
  assert.equal(await evaluate(`document.querySelector('${listingCards} h3').textContent`), 'Brand 7 Touring')
  await click('.location-back')
  assert.equal(await evaluate(`document.querySelectorAll('${listingCards}').length`), 12)
  await setSort('price_desc')
  assert.equal(await evaluate(`document.querySelector('${listingCards} h3').textContent`), 'Brand 12 Touring')
  await click(switchToMap)
  await click('.map-actions button:last-child')
  assert.equal(await evaluate('document.querySelector(".workspace-sort select").value'), 'price_desc')
  assert.equal(await evaluate('document.querySelector(".point-row__select").textContent'), 'Rental 7', 'Location results follow the selected vehicle order')
  await click(switchToList)
  assert.equal(await evaluate(`document.querySelector('${listingCards} h3').textContent`), 'Brand 12 Touring')
  await setSort('brand_asc')
  assert.equal(await evaluate(`document.querySelector('${listingCards} h3').textContent`), 'Brand 10 Touring')
  await setSort('price_asc')
  assert.equal(await evaluate(`document.querySelector('${listingCards} h3').textContent`), 'Toyota Corolla')
  await setSort('default')
  const columns = await evaluate('getComputedStyle(document.querySelector(".list-catalog .vehicle-grid")).gridTemplateColumns.split(" ").length')
  assert.equal(columns, 4)
  await screenshot('desktop-list')
  await click('.toolbar-filter')
  await waitFor('!!document.querySelector(".rental-dialog.v-overlay--active")')
  const modal = await bounds('.rental-dialog .v-overlay__content')
  assert.ok(Math.abs(modal.x + modal.width / 2 - 720) < 2 && Math.abs(modal.y + modal.height / 2 - 500) < 2, 'Filters are centered')
  await input('.rental-dialog input', 'Honda')
  assert.equal(await evaluate('document.querySelectorAll(".list-catalog .rental-vehicle").length'), 12, 'Draft is not applied')
  assert.match(await evaluate(`document.querySelector('${applyFilters}').textContent`), /Show results \(1\)/)
  await screenshot('desktop-filters')
  await key('Escape')
  assert.equal(await evaluate('document.querySelectorAll(".list-catalog .rental-vehicle").length'), 12)
  assert.ok(await evaluate('document.activeElement.closest(".toolbar-filter") !== null'), 'Focus returns to filter trigger')
  await click('.toolbar-filter')
  assert.equal(await evaluate('document.querySelector(".rental-dialog input").value'), 'Honda', 'Dismissal preserves the unapplied draft')
  await input('.rental-dialog input', 'Honda')
  await send('Input.dispatchMouseEvent', { type: 'mousePressed', x: 20, y: 300, button: 'left', clickCount: 1 })
  await send('Input.dispatchMouseEvent', { type: 'mouseReleased', x: 20, y: 300, button: 'left', clickCount: 1 })
  await waitFor('!document.querySelector(".rental-dialog.v-overlay--active")', 'Outside click cancels')
  await click('.toolbar-filter')
  await input('.rental-dialog input', 'Honda')
  await click(applyFilters)
  assert.equal(await evaluate('document.querySelectorAll(".list-catalog .rental-vehicle").length'), 1)
  await click(switchToMap)
  assert.equal(await evaluate(`document.querySelector('${search}').value`), 'Honda')
  await input(search, 'Toyota')
  assert.equal(await evaluate(`document.querySelector('${searchResults}').textContent`), '1 vehicle found', 'Map search applies immediately')
  await click(switchToList)
  assert.equal(await evaluate(`document.querySelector('${listingCards} h3').textContent`), 'Toyota Corolla')
  await click('.toolbar-filter')
  await click(draftReset)
  assert.equal(await evaluate('document.querySelectorAll(".list-catalog .rental-vehicle").length'), 1, 'Draft reset stays local')
  await click(applyFilters)
  await click('.toolbar-filter')
  await input('.rental-dialog input', 'No matching vehicle')
  await click(applyFilters)
  assert.ok(await evaluate('document.querySelector(".list-catalog .dialog-state").textContent.includes("No results")'))
  await click('.list-catalog .dialog-state .v-btn')
  await click('.list-catalog .rental-vehicle .rental-vehicle__actions .v-btn:first-child')
  assert.ok(await evaluate('!!document.querySelector(".v-dialog.v-overlay--active .rental-vehicle")'), 'Details open')
  await key('Escape')
  await noOverflow()
  for (const width of [1024, 768, 390, 320]) {
    await resize(width, 844)
    await noOverflow()
    const count = await evaluate('getComputedStyle(document.querySelector(".list-catalog .vehicle-grid")).gridTemplateColumns.split(" ").length')
    assert.equal(count, width >= 768 ? (width === 1024 ? 3 : 2) : 1)
  }
  await resize(390, 844)
  await click(`${listingCards} .listing-photo`)
  await waitFor('document.querySelector(".gallery-actions")?.textContent.includes("1 of 2")')
  const galleryTouch = await evaluate('(() => { const r = document.querySelector(".gallery-viewport").getBoundingClientRect(); return {x:r.x+r.width/2,y:r.y+r.height/2} })()')
  await send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 1 })
  await send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [galleryTouch] })
  await send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ ...galleryTouch, x: galleryTouch.x - 100 }] })
  await send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] })
  await waitFor('document.querySelector(".gallery-actions")?.textContent.includes("2 of 2")', 'The mobile swipe advances the gallery')
  await key('Escape')
  await send('Emulation.setTouchEmulationEnabled', { enabled: false })
  await screenshot('mobile-list')
  await click('.toolbar-filter')
  assert.equal(await evaluate('Math.round(document.querySelector(".rental-dialog .v-overlay__content").getBoundingClientRect().width)'), 390)
  await noOverflow()
  await screenshot('mobile-filters')
  await input('.rental-dialog input', 'Toyota')
  await resize(390, 500)
  assert.ok(await evaluate('document.querySelector(".rental-panel-footer").getBoundingClientRect().bottom <= innerHeight + 1'), 'Footer stays visible with reduced viewport height')
  await noOverflow()
  await resize(390, 844)
  await evaluate(`(() => {
    Object.defineProperties(visualViewport, {
      height: { configurable: true, value: 390 },
      offsetTop: { configurable: true, value: 32 },
    })
    visualViewport.dispatchEvent(new Event('resize'))
  })()`)
  await waitFor('document.querySelector(".rental-panel-footer").getBoundingClientRect().bottom <= 423', 'Filter actions clear an overlaid keyboard')
  await evaluate(`(() => {
    delete visualViewport.height
    delete visualViewport.offsetTop
    visualViewport.dispatchEvent(new Event('resize'))
  })()`)
  await evaluate('document.querySelector(".rental-panel-header .v-btn").focus()')
  await key('Tab', { modifiers: 8 })
  assert.ok(await evaluate('!!document.activeElement.closest(".rental-panel-card")'), 'Focus stays in modal')
  await key('Escape')
  await click(switchToMap)
  const sheet = state => `document.querySelector('.browse-layout').dataset.sheet === '${state}'`
  assert.ok(await evaluate(sheet('collapsed')))
  await click('.sheet-step:last-child')
  assert.ok(await evaluate(sheet('half')))
  await click('.mobile-menu-toggle')
  await waitFor('!!document.querySelector(".drawer.v-navigation-drawer--active .drawer-links")', 'Mobile navigation opens')
  await key('Escape')
  assert.ok(await evaluate('document.activeElement.matches(".mobile-menu-toggle") && !document.querySelector(".drawer.v-navigation-drawer--active")'))
  await click('.map-actions button:last-child')
  await noOverflow()
  await screenshot('mobile-map-sheet')
  await click(`.point-row ${navigationTrigger}`)
  assert.ok(await evaluate(`!!document.querySelector('.v-bottom-sheet.v-overlay--active .address-navigation__list')`))
  assert.equal(await evaluate(`document.querySelector('${navigationMenu} a').target`), '', 'Mobile links use the current browsing context')
  await key('Escape')
  assert.ok(await evaluate(sheet('half')), 'Dismissing navigation leaves the results open')
  const halfMapHeight = (await bounds('.map-canvas')).height
  await click('.sheet-step:first-child')
  assert.ok(await evaluate(sheet('collapsed')))
  assert.ok((await bounds('.map-canvas')).height > halfMapHeight, 'Collapsing the sheet expands the interactive map')
  assert.ok(await evaluate('!document.querySelector(".map-viewport").inert'))
  for (const selector of ['.map-actions button:first-child', '.map-actions button:last-child', '.leaflet-control-zoom-in', '.leaflet-control-zoom-out']) {
    const { x, y, width, height } = await bounds(selector)
    assert.ok(width >= 44 && height >= 44, `${selector} is touch-sized`)
    assert.ok(await evaluate(`document.querySelector('${selector}').contains(document.elementFromPoint(${x + width / 2}, ${y + height / 2}))`), `${selector} is reachable`)
  }
  const tileZoom = `document.querySelector('.leaflet-tile-container[style*="z-index: 19"] .leaflet-tile')?.src.split('/').at(-3)`
  const zoomBefore = Number(await evaluate(tileZoom))
  await click('.leaflet-control-zoom-in')
  await waitFor(`Number(${tileZoom}) === ${zoomBefore + 1}`, 'Mobile zoom in updates the tile level')
  await click('.leaflet-control-zoom-out')
  await waitFor(`Number(${tileZoom}) === ${zoomBefore}`, 'Mobile zoom out restores the tile level')
  await screenshot('mobile-map-collapsed')
  const markerPosition = await evaluate(`(() => {
    for (const marker of document.querySelectorAll('.marker-point')) {
      const rect = marker.getBoundingClientRect()
      const x = rect.left + rect.width / 2
      const y = rect.top + rect.height / 2
      if (marker.contains(document.elementFromPoint(x, y))) return { x, y }
    }
    return null
  })()`)
  assert.ok(markerPosition, 'A mobile marker can be tapped after closing the sidebar')
  await send('Emulation.setTouchEmulationEnabled', { enabled: true, maxTouchPoints: 1 })
  await send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [markerPosition] })
  await send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] })
  await waitFor(`!!document.querySelector('.location-summary ${navigationTrigger}') && !!document.querySelector('.marker-point.is-selected') && (${sheet('half')})`, 'Tapping a mobile marker shows the provider and vehicles in the sheet')
  assert.ok(await evaluate('!document.querySelector(".map-viewport").inert'), 'The map remains available in the half state')
  await click(`.location-summary ${navigationTrigger}`)
  assert.ok(await evaluate('!!document.querySelector(".v-bottom-sheet.v-overlay--active .address-navigation__list")'))
  await key('Escape')
  const selectedMarkerVisible = `(() => {
    const marker = document.querySelector('.marker-point.is-selected')
    const r = marker.getBoundingClientRect()
    return marker.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2))
  })()`
  assert.ok(await evaluate(selectedMarkerVisible))
  await click('.marker-point[title="Rental 1"]')
  await waitFor('document.querySelectorAll(".map-workspace .rental-vehicle").length === 6')
  const halfResults = (await bounds('.results-scroll')).height
  await swipeSheet(-80)
  await waitFor(sheet('expanded'), 'Swipe up expands the results')
  assert.ok((await bounds('.results-scroll')).height > halfResults)
  await delay(350)
  assert.ok(await evaluate('document.querySelector(".map-viewport").inert && document.querySelector(".map-workspace").offsetHeight > innerHeight * 0.8'), 'Full results own the viewport below navigation')
  await screenshot('mobile-map-expanded')
  const scroll = await bounds('.results-scroll')
  const start = { x: 120, y: scroll.y + scroll.height - 70 }
  await send('Input.dispatchTouchEvent', { type: 'touchStart', touchPoints: [start] })
  for (const distance of [30, 60, 100, 150]) {
    await send('Input.dispatchTouchEvent', { type: 'touchMove', touchPoints: [{ x: start.x, y: start.y - distance }] })
    await delay(50)
  }
  await send('Input.dispatchTouchEvent', { type: 'touchEnd', touchPoints: [] })
  await waitFor('document.querySelector(".results-scroll").scrollTop > 0', 'The list scrolls separately from the map')
  assert.ok(await evaluate(sheet('expanded')))
  await swipeSheet(80)
  await waitFor(sheet('half'), 'Swipe down restores the half state')
  assert.ok(await evaluate(selectedMarkerVisible))
  await swipeSheet(80)
  await waitFor(sheet('collapsed'), 'Swipe down makes the map fully interactive')
  await click('.sheet-step:last-child')
  await waitFor(sheet('half'), 'The expand button opens results')
  await evaluate('document.querySelector(".sheet-handle").focus()')
  await key('ArrowUp')
  await waitFor(sheet('expanded'), 'The sheet supports keyboard resizing')
  await send('Emulation.setTouchEmulationEnabled', { enabled: false })

  const dimensions = [[320, 568], [360, 800], [390, 844], [412, 915], [430, 932], [768, 1024], [1024, 768], [1280, 720], [1440, 1000], [1920, 1080], [2560, 1440], [844, 390]]
  for (const theme of ['light', 'dark']) {
    if (await evaluate('document.documentElement.dataset.theme') !== theme) {
      await changeSetting(`[data-mode="${theme}"]`)
      assert.equal(await evaluate('localStorage.getItem("theme-mode")'), theme)
    }
    for (const locale of ['lv', 'ru', 'en']) {
      await changeLanguage(locale)
      for (const [width, height] of dimensions) {
        await resize(width, height)
        const mobile = width < 768 || width === 844
        const context = `${width}×${height}, ${theme}, ${locale}`
        for (const mode of ['map', 'list']) {
          await evaluate(`document.querySelector('${mode === 'map' ? switchToMap : switchToList}')?.click()`)
          await waitFor(`document.querySelector('.browse-layout').classList.contains('is-list') === ${mode === 'list'}`)
          await noOverflow()
          await checkProviderColors()
          if (locale === 'lv' && theme === 'light') {
            await screenshot(`${mode}-${width}x${height}`)
          }
          assert.ok((await bounds('.toolbar-filter')).height >= 44, `Filter trigger size at ${context}`)
          assert.ok((await bounds('.results-scroll')).height > 0, `Results have room to scroll at ${context}`)
          if (mode === 'map') {
            const sidebarWidth = (await bounds('.map-workspace')).width
            assert.ok(mobile ? Math.abs(sidebarWidth - width) <= 1 : sidebarWidth >= 340 && sidebarWidth <= 420, `Results width at ${context}`)
          }
        }
      }
    }
  }
  await changeSetting('[data-mode="light"]')

  transportFixture = 'pagination'
  await resize(1440, 1000)
  await send('Page.navigate', { url: `${base}/map?catalog=pagination` })
  await waitFor('document.querySelector(".results-heading p")?.textContent === "19 vehicles found"')
  await click('.point-row__select')
  assert.equal(await evaluate('document.querySelectorAll(".map-workspace .rental-vehicle").length'), 6)
  assert.equal(await evaluate('document.querySelector(".vehicle-range").textContent'), '1–6 of 13 vehicles')
  await click('.vehicle-pagination button:last-child')
  assert.equal(await evaluate('document.querySelector(".vehicle-grid h3").textContent'), 'Honda Extra 1')
  assert.ok(await evaluate('document.activeElement.matches(".vehicle-grid")'))
  await click('.vehicle-pagination button:last-child')
  assert.equal(await evaluate('document.querySelector(".vehicle-grid h3").textContent'), 'Honda Extra 7')
  await click(switchToList)
  assert.equal(await evaluate('document.querySelector(".vehicle-pagination__info").textContent'), '3 / 3')
  await click('.vehicle-pagination button:first-of-type')
  assert.equal(await evaluate('document.querySelector(".vehicle-pagination__info").textContent'), '2 / 3')
  await input(search, 'Toyota')
  assert.ok(await evaluate('!document.querySelector(".vehicle-pagination")'))
  await input(search, '')
  assert.equal(await evaluate('document.querySelector(".vehicle-pagination__info").textContent'), '1 / 3')
  await resize(360, 800)
  await click(switchToMap)
  await click('.vehicle-pagination button:last-child')
  assert.equal(await evaluate('document.querySelector(".vehicle-range").textContent'), '7–12 of 13 vehicles')
  await click('.marker-point[title="Rental 2"]')
  await waitFor('document.querySelector(".location-summary h2")?.textContent === "Rental 2"')
  assert.ok(await evaluate('!document.querySelector(".vehicle-pagination")'))
  await click('.marker-point[title="Rental 1"]')
  await waitFor('document.querySelector(".vehicle-range")?.textContent === "1–6 of 13 vehicles"')
  await resize(1440, 1000)
  await click('.location-profile')
  await waitFor('location.pathname === "/company/1"', 'Selected location opens its provider profile')

  transportFixture = 'error'
  await send('Page.navigate', { url: `${base}/map?catalog=retry` })
  await waitFor('document.querySelector(".map-workspace .dialog-state[role=alert]")?.textContent.includes("Failed to load vehicles")')
  transportFixture = 'default'
  await click('.map-workspace .dialog-state button')
  await waitFor('document.querySelector(".results-heading p")?.textContent === "12 vehicles found"', 'Retry reloads the catalog')
  await click(switchToList)
  await evaluate('window.dispatchEvent(new CustomEvent(\'user-updated\', { detail: { persona_id: 1, loma: \'pakalpojumu_sniedzejs\', pakalpojumu_sniedzejs: { sniedzejs_id: 1 }, sniedzejs: { sniedzejs_id: 1 } } }))')
  await waitFor('!!document.querySelector(".toolbar-add")')
  await click('.toolbar-add')
  const providerModal = await bounds('.rental-dialog .v-overlay__content')
  assert.ok(Math.abs(providerModal.x + providerModal.width / 2 - 720) < 2)
  assert.equal(await evaluate('document.querySelectorAll(".provider-panel form").length'), 1, 'Providers only see the vehicle form')
  assert.equal(await evaluate('document.querySelectorAll(".provider-panel .v-select").length'), 5, 'Includes licence selector')
  assert.ok(await evaluate('document.querySelector(".provider-panel button[type=submit]").disabled'))
  await evaluate(`document.querySelector('.provider-panel .driving-licence-select .v-field').dispatchEvent(new MouseEvent('mousedown', { bubbles: true }))`)
  await waitFor(`[...document.querySelectorAll('.v-menu.v-overlay--active .v-list-item-title')].some(el => el.textContent === 'B')`)
  await evaluate(`[...document.querySelectorAll('.v-menu.v-overlay--active .v-list-item-title')].find(el => el.textContent === 'B').closest('.v-list-item').click()`)
  assert.ok(await evaluate('document.querySelector(".provider-panel button[type=submit]").disabled'), 'A category alone is insufficient')
  await evaluate(`(async () => {
    const transfer = new DataTransfer()
    for (const [width, height] of [[2400, 1200], [20, 10]]) {
      const canvas = document.createElement('canvas')
      canvas.width = width
      canvas.height = height
      canvas.getContext('2d').fillRect(0, 0, width, height)
      const blob = await new Promise(resolve => canvas.toBlob(resolve))
      transfer.items.add(new File([blob], width + '.png', { type: 'image/png' }))
    }
    document.querySelector('.photo-picker__drop').dispatchEvent(new DragEvent('drop', { bubbles: true, dataTransfer: transfer }))
  })()`)
  await waitFor('document.querySelectorAll(".photo-picker__grid img")[1]?.naturalWidth === 20')
  assert.deepEqual(await evaluate('[...document.querySelectorAll(".photo-picker__grid img")].map(el => [el.naturalWidth, el.naturalHeight])'), [[1600, 800], [20, 10]])
  await click('.photo-picker__grid figure:nth-child(2) button[aria-label="Set as main photo"]')
  await click('.photo-picker__grid figure:first-child button[aria-label="Delete photo"]')
  assert.ok(await evaluate('document.querySelector(".photo-picker__grid button[aria-pressed=true]")'))
  assert.ok((await bounds('.provider-panel .v-text-field:last-of-type .v-field')).height < 64, 'The photo section leaves registration input at its normal height')
  await screenshot('provider-panel')
  await key('Escape')
  await clickDialogButton('Discard unsaved changes?', 'Cancel')
  await waitFor('!!document.querySelector(".photo-picker__grid img")')
  await evaluate(`(() => {
    const fetch = window.fetch
    window.fetch = (path, options) => {
      if (path === '/api/transport' && options?.method === 'POST') {
        const file = options.body.get('photos[]')
        window.discountForm = [...options.body.entries()].filter(([name]) => name.startsWith('discount'))
        window.listingForm = { category: options.body.get('vaditaja_apliecibas_kategorija'), main: options.body.get('primary_photo_index'), type: file.type, bytes: file.size }
      }
      return fetch(path, options)
    }
  })()`)
  await input('.provider-panel .pricing input[inputmode=decimal]', '50')
  await click('.provider-panel .pricing .v-switch .v-label')
  await input('.provider-panel .pricing .v-text-field:nth-child(3) input', '15')
  await input('.provider-panel .pricing input[inputmode=numeric]', '4')
  assert.ok(await evaluate('document.querySelector(".provider-panel button[type=submit]").disabled'))
  await input('.provider-panel .pricing input[inputmode=numeric]', '3')
  await waitFor('document.querySelector(".provider-panel .examples")?.textContent.includes("45")')
  await click('.provider-panel .discount-fields .v-switch .v-label')
  await click('.provider-panel .discount-fields > button')
  assert.ok(await evaluate('document.querySelector(".provider-panel button[type=submit]").disabled'))
  await input('.provider-panel .discount-rule .minimum input', '3')
  await input('.provider-panel .discount-rule input[inputmode=numeric]:not(.minimum input)', '5')
  await click('.provider-panel button[type=submit]')
  await waitFor('window.listingForm && !document.querySelector(".photo-picker__grid")')
  const listingForm = await evaluate('window.listingForm')
  assert.deepEqual(await evaluate('window.discountForm'), [
    ['discounts_enabled', '1'], ['discounts[0][minimum]', '3'], ['discounts[0][unit]', 'day'], ['discounts[0][percent]', '5'],
  ])
  assert.deepEqual({ ...listingForm, bytes: undefined }, { category: 'B', main: '0', type: 'image/jpeg', bytes: undefined })
  assert.ok(listingForm.bytes > 0 && listingForm.bytes < 1536 * 1024)
  assert.match(writes.at(-1).contentType, /^multipart\/form-data; boundary=/)
  await waitFor('!document.querySelector(".provider-panel")')
  await click('.list-catalog .rental-vehicle:first-child .rental-vehicle__actions .v-btn:last-child')
  assert.ok(await evaluate('document.querySelector(".v-dialog.v-overlay--active").textContent.includes("Edit vehicle")'), 'Owner edit action')
  assert.equal(await evaluate('document.querySelectorAll(".v-dialog.v-overlay--active .v-select").length'), 5)
  await waitFor('document.querySelectorAll(".vehicle-photos .photo-preview").length === 2 && document.querySelector(".main-photo")?.textContent.includes("Main photo")')
  await clickDialogButton('Edit vehicle', 'Delete')
  await waitFor(`!!${dialogWithTitle('Delete vehicle')}`, 'Delete confirmation remains available')
  await clickDialogButton('Delete vehicle', 'Cancel')
  await clickDialogButton('Edit vehicle', 'Save')
  await waitFor(`!(${dialogWithTitle('Edit vehicle')})`)
  assert.equal(JSON.parse(writes.at(-1).body).vaditaja_apliecibas_kategorija, 'B')
  assert.ok(await evaluate(`![...document.querySelectorAll('${listingCards}:nth-child(7) .rental-vehicle__actions button')].some(button => button.textContent === 'Edit')`), 'Only owners can edit a listing')
  await evaluate('window.dispatchEvent(new CustomEvent(\'user-updated\', { detail: { persona_id: 2, loma: \'klients\', klients: { klients_id: 2 } } }))')
  signIn.persona = signedInPersona('klients', true)
  await click(switchToMap)
  await click('.point-row__select')
  await click('.vehicle-grid .rental-vehicle:first-child .rental-vehicle__actions .v-btn:last-child')
  await choosePeriod()
  await click('.apply')
  await waitFor('!!document.querySelector(".open-calendar") && !!document.querySelector(".summary")')
  await checkPayment()
  await click(switchToList)
  await click('.location-back')
  await click(`${listingCards}:nth-child(2) .rental-vehicle__actions .v-btn:last-child`)
  await choosePeriod()
  await click('.apply')
  await waitFor('!!document.querySelector(".open-calendar") && !!document.querySelector(".summary")')
  await clickDialogButton('Reservation', 'Reserve')
  await clickDialogButton('Reservation payment', 'Pay later')
  await waitFor(`!(${dialogWithTitle('Reservation payment')})`)
  await click(`${listingCards}:nth-child(3) .rental-vehicle__actions .v-btn:last-child`)
  await choosePeriod()
  await click('.apply')
  await waitFor('!!document.querySelector(".open-calendar") && !!document.querySelector(".summary")')
  await clickDialogButton('Reservation', 'Reserve')
  await clickDialogButton('Reservation', 'Continue payment')
  await clickDialogButton('Reservation payment', 'Cancel reservation')
  await clickDialogButton('Confirmation', 'Yes, cancel')
  await waitFor(`!(${dialogWithTitle('Reservation payment')})`, 'Cancel closes the unpaid reservation')
  signIn.persona = null
  await click('.list-catalog .rental-vehicle:first-child .rental-vehicle__rating')
  await waitFor('!!document.querySelector(".v-dialog.v-overlay--active .v-rating")', 'Reviews open')
  await key('Escape')
  await evaluate('window.dispatchEvent(new CustomEvent(\'user-updated\', { detail: null }))')
  assert.ok(await evaluate('!document.querySelector(".toolbar-add")'), 'Provider action hidden from guest')
  await changeSetting('[data-mode="dark"]')
  assert.equal(await evaluate('document.documentElement.dataset.theme'), 'dark')
  await screenshot('desktop-dark')
  for (const [locale, type, zoomLabel, directions, opening, copying] of [
    ['ru', 'Легковой автомобиль', 'Приблизить', 'Построить маршрут', 'Открыть в навигаторе', 'Скопировать адрес'],
    ['lv', 'Automašīna', 'Tuvināt', 'Saņemt norādes', 'Atvērt navigācijā', 'Kopēt adresi'],
    ['en', 'Passenger car', 'Zoom in', 'Get directions', 'Open in navigation app', 'Copy address'],
  ]) {
    await changeLanguage(locale)
    const vehicleNavigation = `.list-catalog .rental-vehicle ${navigationTrigger}`
    assert.equal(await evaluate(`document.querySelector('${vehicleNavigation}').title`), directions)
    await click(vehicleNavigation)
    assert.equal(await evaluate(`document.querySelector('${navigationMenu}').getAttribute('aria-label')`), opening)
    assert.equal(await evaluate(`document.querySelector('${navigationMenu} button').textContent.trim()`), copying)
    assert.notEqual(await evaluate(`getComputedStyle(document.querySelector('${navigationMenu}')).backgroundColor`), lightMenuBackground)
    await key('Escape')
    await click('.toolbar-filter')
    assert.ok(await evaluate(`document.querySelector('.rental-panel-card').textContent.includes(${JSON.stringify(type)})`))
    assert.equal(await evaluate('document.querySelector(".leaflet-control-zoom-in").getAttribute("aria-label")'), zoomLabel)
    await noOverflow()
    await screenshot(`filters-${locale}-dark`)
    await key('Escape')
  }
  await send('Emulation.setEmulatedMedia', { features: [{ name: 'prefers-reduced-motion', value: 'reduce' }] })
  await click('.toolbar-filter')
  assert.ok(await evaluate('matchMedia("(prefers-reduced-motion: reduce)").matches'))
  await key('Escape')
  assert.equal(failures.length, 0, JSON.stringify(failures))
  assert.ok(intentRequests >= 3)
  assert.deepEqual(writes.filter(write => !write.path.endsWith('/payment-intent')).map(write => [write.method, write.path]), [
    ['POST', '/api/transport'],
    ['PUT', '/api/transport/1'],
    ['POST', '/api/rezervacijas/quote'],
    ['POST', '/api/rezervacijas'],
    ['POST', '/api/rezervacijas/quote'],
    ['POST', '/api/rezervacijas'],
    ['POST', '/api/rezervacijas/quote'],
    ['POST', '/api/rezervacijas'],
    ['DELETE', '/api/rezervacijas/302'],
  ])
  console.log('PASS: map and list at 11 widths plus phone landscape in LV/RU/EN and both themes, all filter groups, gestures, keyboard and focus, geolocation, pagination, provider tools, and reservation payment choices.')

  signIn.persona = signedInPersona('klients', true)
  latestBooking = {
    rezervacija_id: bookingSequence, transportlidzeklis: vehicles[0],
    kopa_summa: '20.00', apmaksas_statuss: 'neapmaksata',
    reservation_status: 'pending_payment', expires_at: new Date(Date.now() + 235_000).toISOString(),
    sakuma_laiks: '2027-01-03T08:00:00Z', beigu_laiks: '2027-01-04T07:00:00Z',
    pricing_snapshot: { unit: 'day', duration_seconds: 82_800, units: 1, unit_price: '20.00', settings: { daily_pricing_type: 'fixed', daily_return_time: '09:00' } },
  }
  for (const [locale, width] of [['ru', 320], ['lv', 390], ['en', 412]]) {
    await resize(width, 720)
    await evaluate(`localStorage.setItem('easy-rent-locale', '${locale}')`)
    await send('Page.navigate', { url: `${base}/company/1?payment=${bookingSequence}` })
    await waitFor(`document.documentElement.lang === '${locale}' && !!document.querySelector('.checkout .text-warning[role=timer]')`)
    await delay(350)
    await waitFor('document.querySelector(".checkout .pay")?.disabled === false')
    assert.equal(await evaluate('paymentQA.options.appearance.theme'), 'night')
    assert.equal(await evaluate('paymentQA.options.locale'), locale)
    assert.ok(await evaluate(`[...document.querySelectorAll('.checkout-card, .checkout-body, .checkout-actions')].every(el => el.scrollWidth <= el.clientWidth + 1)`))
    assert.match(await evaluate(`document.querySelector('.checkout .amount').textContent`), /20[.,]00/)
    await screenshot('payment-mobile-' + locale)
  }
  await send('Page.navigate', { url: `${base}/profile?payment=${bookingSequence}` })
  await waitFor(`location.pathname === '/profile' && !!document.querySelector('.checkout [role=timer]')`)
  await clickDialogButton('Reservation payment', 'Pay later')
  await waitFor('!!document.querySelector(".reservation-card-unpaid [role=timer]")')
  await click('.reservation-card-unpaid .reservation-card-actions button')
  await waitFor(`location.search.includes('payment=${bookingSequence}') && !!document.querySelector('.checkout .stripe-form')`)
  assert.match(await evaluate('document.querySelector(".checkout [role=timer]").textContent'), /^03:/)
  latestBooking.expires_at = new Date(Date.now() + 1800).toISOString()
  await evaluate("window.dispatchEvent(new Event('online'))")
  await waitFor('!!document.querySelector(".checkout .text-error[role=timer]")')
  assert.ok(await evaluate('!document.querySelector(".checkout .pay").disabled'))
  latestBooking.reservation_status = 'expired'
  await waitFor(`document.querySelector(".checkout")?.textContent.includes('The payment window has closed')`)
  assert.ok(await evaluate('!document.querySelector(".checkout-actions")'))
  latestBooking.reservation_status = 'pending_payment'
  latestBooking.expires_at = new Date(Date.now() + 2000).toISOString()
  await send('Page.reload')
  await waitFor('!!document.querySelector(".checkout .text-error[role=timer]")')
  latestBooking.reservation_status = 'confirmed'
  await waitFor(`document.querySelector(".checkout")?.textContent.includes('Payment successful')`)
  signIn.persona = null
  latestBooking = null
  console.log('PASS: checkout in three languages, test mode, decline and server confirmation, resume in profile, expiry, refresh and payment in another tab.')
  await resize(390, 844)
  await send('Page.navigate', { url: `${base}/company/1` })
  await waitFor(`!!document.querySelector('.company-hero ${navigationTrigger}')`)
  await click('.company-page .licence-options button:nth-child(12)')
  assert.equal(await evaluate('document.querySelectorAll(".company-results .vehicle-card").length'), 1)
  assert.ok(await evaluate('document.querySelector(".company-results .vehicle-card").textContent.includes("No licence required")'))
  await click('.company-controls .toolbar-secondary-btn')
  assert.equal(await evaluate('document.querySelectorAll(".company-results .vehicle-card").length'), 6)
  if (process.env.CATALOG_VERIFY_PWA === '1') await waitFor('!!navigator.serviceWorker.controller', 'Production service worker controls the company page')
  await click(`.company-hero ${navigationTrigger}`)
  await screenshot('navigation-mobile-dark')
  await click(`${navigationMenu} a`)
  await waitFor('document.title === "External navigation destination"', 'The external HTTPS link leaves EasyRent')
  assert.equal(await evaluate('location.href'), googleDirections)
  if (process.env.CATALOG_VERIFY_PWA === '1') assert.equal(documentsFromServiceWorker.get(googleDirections), false)

  const checksBeforeRegistration = deletion.checks
  await send('Page.navigate', { url: `${base}/auth` })
  await waitFor('!!document.querySelector(".google-sign-in")')
  assert.match(await evaluate('document.querySelector(".google-sign-in").textContent'), /Continue with Google/)
  await changeLanguage('ru')
  assert.match(await evaluate('document.querySelector(".google-sign-in").textContent'), /Продолжить с Google/)
  await changeLanguage('lv')
  assert.match(await evaluate('document.querySelector(".google-sign-in").textContent'), /Turpināt ar Google/)
  await noOverflow()
  await click('.auth-tabs [role=tab]:nth-child(2)')
  await click('.auth-role-options button:nth-child(2)')
  await click('.google-sign-in')
  if (captchaEnabled) {
    await waitFor('location.pathname === "/profile" && window.turnstileQA?.options("register") && !!document.querySelector(".profile-details input[type=radio]:checked")')
    assert.equal(await evaluate('document.querySelector(".profile-details input[type=radio]:checked").value'), providerRole)
    assert.equal(signIn.persona, null)
    await waitFor('!document.querySelector(".profile-details button[type=submit]").disabled')
    await click('.profile-details button[type=submit]')
    assert.match(JSON.parse(writes.findLast(write => write.path === '/oauth/google/role').body).turnstile_token, /^register:/)
  }
  await waitFor('location.pathname === "/profile" && !location.search && !!document.querySelector(".profile-details input")', 'Provider lands in profile')
  assert.equal(signIn.selectedRole, providerRole)
  assert.equal(signIn.language, 'lv')
  assert.match(await evaluate('document.querySelector(".profile-name").textContent'), /Anna Ozola/)
  assert.match(await evaluate('document.querySelector(".profile-email").textContent'), /anna@example.com/)
  assert.match(await evaluate('document.querySelector(".profile-content .v-alert").textContent'), /Pabeidziet sava profila izveidi/)
  assert.ok(await evaluate(`!document.querySelector('.nav-link[href="/map"]') && !document.querySelector('.profile-reservations')`))
  assert.ok(await evaluate('!document.querySelector("#profile-deletion-title")'))
  assert.equal(deletion.checks, checksBeforeRegistration, 'Registration does not check eligibility for account deletion')
  await changeLanguage('ru')
  assert.match(await evaluate('document.querySelector(".profile-setup-notice").textContent'), /Завершите настройку профиля/)
  await changeLanguage('en')
  assert.match(await evaluate('document.querySelector(".profile-setup-notice").textContent'), /Finish setting up your profile/)
  await changeLanguage('lv')
  assert.ok(await evaluate(`!document.querySelector('.profile-details input[placeholder="56.9496"], .profile-details input[placeholder="24.1052"]')`), 'Google onboarding hides manual coordinates')
  await noOverflow()
  await screenshot('google-provider-profile-mobile')
  await send('Page.navigate', { url: `${base}/map` })
  await waitFor('location.pathname === "/profile" && !!document.querySelector(".profile-details input")', 'Direct map URL returns to profile')
  await click('button[type=submit]')
  await waitFor('document.querySelector(".profile-details").textContent.includes("Šis lauks ir obligāts.")', 'Field validation is visible')
  assert.equal(signIn.lastProfile, null)

  for (const [label, value] of [
    ['Kontakttālrunis *', '+371 20000000'],
    ['Reģistrācijas numurs *', 'REG-99'],
    ['Iela *', 'Brīvības iela'],
    ['Mājas numurs *', '10'],
    ['Pilsēta *', 'Rīga'],
    ['Pasta indekss *', 'LV-1010'],
  ]) {
    const fieldId = await evaluate(`(() => {
      const fields = [...document.querySelectorAll('.profile-details .v-input')];
      const field = fields.find(item => item.querySelector('label')?.textContent.trim() === ${JSON.stringify(label)});
      return field?.querySelector('input')?.id;
    })()`)
    assert.ok(fieldId, `Missing profile field ${label}`)
    await input(`input[id="${fieldId}"]`, value)
  }
  await click('button[type=submit]')
  await waitFor('location.pathname === "/map" && !!document.querySelector(".map-workspace")', 'Provider can open map after completion')
  assert.ok(!Object.hasOwn(signIn.lastProfile, 'bankas_konts'))
  assert.equal(signIn.lastProfile.iela, 'Brīvības iela')
  assert.equal(signIn.lastProfile.latitude, 56.9496, 'Latitude was geocoded from the saved address')
  assert.equal(signIn.lastProfile.longitude, 24.1052, 'Longitude was geocoded from the saved address')
  await waitFor('document.body.innerText.includes("Profils veiksmīgi aizpildīts!")', 'Completion notification is visible')

  signIn.persona = null
  await send('Page.navigate', { url: `${base}/auth` })
  await waitFor('!!document.querySelector(".google-sign-in")')
  await click('.google-sign-in')
  await waitFor('location.pathname === "/profile" && !!document.querySelector(".profile-details input[type=radio]")', 'Unknown role is chosen inside the profile')
  assert.equal(signIn.selectedRole, null)
  await click('.profile-details input[value="klients"]')
  await waitFor('!document.querySelector(".profile-details button[type=submit]").disabled')
  await click('.profile-details button[type=submit]')
  await waitFor('location.pathname === "/profile" && !!document.querySelector(".profile-details input:not([type=radio])") && !document.querySelector(".profile-details input[type=radio]")', 'Client profile loads after selection')
  assert.match(await evaluate('document.querySelector(".profile-role").textContent'), /Klients/)
  assert.ok(await evaluate('!document.querySelector("#profile-deletion-title")'))
  for (const [width, height] of [[360, 800], [768, 1024], [1440, 1000]]) {
    await resize(width, height)
    await noOverflow()
  }
  await click('.profile-hero__logout')
  await waitFor('location.pathname === "/" && !localStorage.getItem("user")', 'Logout works before completion')

  await send('Page.navigate', { url: `${base}/auth` })
  await waitFor('!!document.querySelector(".google-sign-in")')
  signIn.scenario = 'returning'
  await click('.google-sign-in')
  await waitFor('location.pathname === "/map" && !!document.querySelector(".map-workspace")', 'Completed provider goes straight to the map')
  assert.ok(await evaluate('!document.querySelector(".profile-content")'))

  signIn.persona = null
  signIn.pending = { ...googleIdentity, purpose: 'link' }
  await send('Page.navigate', { url: `${base}/auth?google=link` })
  await waitFor('!!document.querySelector(".auth-form-card input[readonly][type=email]")')
  await input('.auth-form-card input[autocomplete=current-password]', 'LinkTest123!')
  await checkPasswordToggles('.auth-form-card')
  signIn.pending = null
  signIn.scenario = 'cancelled'
  await send('Page.navigate', { url: `${base}/auth` })
  await waitFor('!!document.querySelector(".google-sign-in")')
  await click('.google-sign-in')
  await waitFor('document.querySelector(".auth-feedback")?.textContent.includes("Google autorizācija tika atcelta")')
  assert.equal(failures.length, 0, JSON.stringify(failures))
  console.log('PASS: Google entry, role selection, profile guard, required-field feedback, provider completion, logout, returning account, cancellation and responsive profile.')

  const deletionSection = 'section[aria-labelledby="profile-deletion-title"]'
  const deletionDialog = '.v-overlay--active .profile-confirmation'
  const deleteSubmit = `${deletionDialog} button[type="submit"]`
  await resize(360, 800)
  signIn.persona = signedInPersona(providerRole, true)
  deletion.blockers = 2
  await send('Page.navigate', { url: `${base}/profile?section=security` })
  await waitFor(`document.querySelector('${deletionSection}')?.textContent.includes('rezervāciju skaits: 2')`)
  assert.ok(await evaluate(`document.querySelector('${deletionSection} button').disabled`))
  assert.ok(await evaluate(`document.querySelector('${deletionSection} a').hash === '#profile-reservations'`))
  await click(`${deletionSection} a`)
  await click('[data-tab=history]')
  await waitFor('document.querySelector(".reservation-card-history")?.textContent.includes("Dzēsts lietotājs")')

  signIn.persona = signedInPersona('klients', true)
  deletion.blockers = 0
  showPickupReservations = true
  await send('Page.navigate', { url: `${base}/profile?qa=client&section=reservations` })
  await waitFor('!!document.querySelector("#profile-reservations .reservation-card")')
  assert.equal(await evaluate(`document.querySelectorAll('#profile-reservations ${navigationTrigger}').length`), 1)
  await click(`#profile-reservations ${navigationTrigger}`)
  assert.equal(await evaluate(`new URL(document.querySelector('${navigationMenu} a[href*="waze.com"]').href).searchParams.get('q')`), fullPickupAddress)
  await key('Escape')
  await click('[data-tab=pending]')
  assert.ok(await evaluate(`!!document.querySelector('.reservation-card-unpaid') && !document.querySelector('.reservation-card-unpaid ${navigationTrigger}')`))
  await click('[data-tab=history]')
  await waitFor('document.querySelector(".reservation-card-history")?.textContent.includes("Dzēsts pakalpojumu sniedzējs")')
  showPickupReservations = false
  console.log('PASS: pickup navigation in the map sidebar, selected supplier, marker popup, vehicle catalog, company and paid reservations. Verified clipboard, external navigation, LV/RU/EN, light/dark and the mobile bottom sheet.')
  const history = await evaluate('document.querySelector(".reservation-card-history").textContent')
  assert.match(history, /Volkswagen Golf/)
  await changeLanguage('en')
  assert.match(await evaluate('document.querySelector(".reservation-card-history").textContent'), /Deleted provider/)
  await changeLanguage('lv')
  await click('.back')
  await click('[data-section=payments]')
  assert.match(await evaluate('document.querySelector(".history").innerText'), /Agrāks maksājums/)
  await click('.back')
  await click('[data-section=security]')
  await input('.profile-content input[autocomplete=new-password]', 'NewTest123!')
  await checkPasswordToggles('.profile-content')
  await input('.profile-content input[autocomplete=new-password]', '')
  assert.match(history, /Lejupielādēt rēķinu/)
  await click(`${deletionSection} button`)
  await waitFor(`!!document.querySelector('${deleteSubmit}')`)
  assert.ok(await evaluate(`document.querySelector('${deleteSubmit}').disabled`))
  await changeLanguage('en')
  assert.match(await evaluate(`document.querySelector('${deletionDialog}').textContent`), /Enter DELETE/)
  await changeLanguage('lv')
  await input(`${deletionDialog} input:not([type=password])`, 'DZĒST')
  await input(`${deletionDialog} input[type=password]`, 'Current123!')
  await checkPasswordToggles(deletionDialog)
  await noOverflow()
  deletion.conflict = true
  await click(deleteSubmit)
  await waitFor(`document.querySelector('${deletionSection}')?.textContent.includes('rezervāciju skaits: 1') && !document.querySelector('${deleteSubmit}')`)
  assert.deepEqual(JSON.parse(writes.findLast(write => write.path === '/api/profile/me').body), {
    confirmation: 'DZĒST', password: 'Current123!',
  })
  deletion.conflict = false
  await click(`${deletionSection} button:last-of-type`)
  await click(`${deletionSection} button`)
  await input(`${deletionDialog} input:not([type=password])`, 'DZĒST')
  await input(`${deletionDialog} input[type=password]`, 'Current123!')
  await click(deleteSubmit)
  await waitFor('location.pathname === "/" && localStorage.length === 0 && document.body.innerText.includes("Jūsu konts ir veiksmīgi dzēsts.")')

  deletion.google = true
  signIn.persona = signedInPersona('klients', true)
  await changeLanguage('ru')
  await send('Page.navigate', { url: `${base}/profile?qa=google-deletion&section=security` })
  await waitFor(`!!document.querySelector('${deletionSection} button')`)
  assert.match(await evaluate(`document.querySelector('${deletionSection}').textContent`), /Удаление аккаунта/)
  await click(`${deletionSection} button`)
  await waitFor(`!!document.querySelector('${deleteSubmit}')`)
  assert.ok(await evaluate(`!document.querySelector('${deletionDialog} input[type=password]')`))
  await click(`${deletionDialog} .v-card-text button`)
  await waitFor(`location.search === '?section=security' && document.querySelector('${deletionDialog}')?.textContent.includes('Личность подтверждена через Google')`)
  await input(`${deletionDialog} input`, 'УДАЛИТЬ')
  await click(deleteSubmit)
  await waitFor('location.pathname === "/" && localStorage.length === 0 && document.body.innerText.includes("Ваш аккаунт успешно удалён.")')
  const googleDeletion = writes.findLast(write => write.path === '/api/profile/me')
  assert.deepEqual(JSON.parse(googleDeletion.body), { confirmation: 'DZĒST' })
  assert.equal(googleDeletion.language, 'ru')
  assert.equal(failures.length, 0, JSON.stringify(failures))
  console.log('PASS: account deletion blockers, late conflict, archived booking display, password and Google deletion after profile completion.')

  await resize(1440, 1000)
  await send('Page.navigate', { url: `${base}/auth` })
  await waitFor('!!document.querySelector(".auth-recovery-link")')
  for (const [locale, label] of [['lv', 'Aizmirsāt paroli?'], ['ru', 'Забыли пароль?'], ['en', 'Forgot password?']]) {
    await changeLanguage(locale)
    assert.equal((await evaluate('document.querySelector(".auth-recovery-link").textContent')).trim(), label)
  }
  await click('.auth-recovery-link')
  await waitFor('location.pathname === "/forgot-password" && document.querySelector("#recovery-title")?.textContent === "Forgot password?"')
  await changeLanguage('ru')
  await waitFor('document.querySelector("#recovery-title")?.textContent === "Забыли пароль?"')
  await resize(360, 800)
  await noOverflow()
  const recoveryEmail = '.recovery-card input[type=email]'
  const recoverySubmit = '.recovery-card button[type=submit]'
  await input(recoveryEmail, 'invalid')
  await click(recoverySubmit)
  assert.match(await evaluate('document.querySelector(".recovery-card .v-messages").textContent'), /почт/i)
  assert.ok(!writes.some(write => write.path === '/api/auth/forgot-password'))

  const email = 'renter+test@example.com'
  recovery.requestLimit = true
  await evaluate('localStorage.setItem("token", "stale-token")')
  await input(recoveryEmail, email)
  await click(recoverySubmit)
  await waitFor('document.querySelector(".recovery-card button[type=submit]")?.classList.contains("v-btn--loading")')
  await waitFor('document.querySelector(".recovery-card .v-alert")?.textContent.includes("Слишком много")')
  recovery.requestLimit = false
  await click(recoverySubmit)
  await waitFor('document.querySelector(".recovery-card [role=status]")?.textContent.includes("отправим инструкцию")')
  const requestLink = writes.findLast(write => write.path === '/api/auth/forgot-password')
  const { turnstile_token: recoveryCaptcha, ...recoveryBody } = JSON.parse(requestLink.body)
  assert.deepEqual(recoveryBody, { email, locale: 'ru' })
  if (captchaEnabled) {
    assert.match(recoveryCaptcha, /^forgot_password:/)
  }
  assert.equal(requestLink.language, 'ru')
  assert.equal(requestLink.authorization, null)
  await screenshot('forgot-password-mobile')

  const token = 'a'.repeat(64)
  const resetUrl = `${base}/reset-password#${new URLSearchParams({ token, email, lang: 'lv' })}`
  const password = 'Replacement123!'
  const newPassword = '.recovery-card input[type=password]:nth-of-type(1)'
  const fillPasswords = () => evaluate(`(() => {
    const fields = [...document.querySelectorAll(".recovery-card input[type=password]")];
    fields.forEach(el => {
      el.value = ${JSON.stringify(password)};
      el.dispatchEvent(new Event("input", { bubbles: true }));
    });
  })()`)
  await send('Page.navigate', { url: resetUrl })
  await waitFor('!location.hash && document.querySelector("#recovery-title")?.textContent === "Paroles atjaunošana"')
  assert.equal(await evaluate(`document.querySelector('${recoveryEmail}').value`), email)
  await resize(320, 700)
  await noOverflow()
  await resize(1440, 1000)
  await changeLanguage('en')
  await waitFor('document.querySelector("#recovery-title")?.textContent === "Reset your password"')
  await resize(360, 800)
  await input(newPassword, 'LOWERLESS!')
  await click(recoverySubmit)
  assert.match(await evaluate('document.querySelector(".recovery-card").innerText'), /one uppercase and one lowercase/)
  await input(newPassword, password)
  await click(recoverySubmit)
  assert.match(await evaluate('document.querySelector(".recovery-card").innerText'), /Passwords do not match/)
  const resetFields = '.recovery-card input[autocomplete=new-password]'
  const passwordTypes = () => evaluate(`Array.from(document.querySelectorAll('${resetFields}'), field => field.type)`)
  assert.deepEqual(await passwordTypes(), ['password', 'password'])
  await click('.recovery-card button[aria-label="Show password"]')
  assert.deepEqual(await passwordTypes(), ['text', 'password'])
  await evaluate('document.querySelector(\'.recovery-card button[aria-label="Hide password"]\').focus()')
  await key(' ', { code: 'Space', windowsVirtualKeyCode: 32 })
  assert.deepEqual(await passwordTypes(), ['password', 'password'])
  assert.equal(await evaluate(`document.querySelector('${resetFields}').value`), password)
  assert.match(await evaluate('document.querySelector(".recovery-card").innerText'), /Passwords do not match/)
  assert.ok(!writes.some(write => write.path === '/api/auth/reset-password'))
  await screenshot('reset-password-mobile')

  recovery.invalidLink = true
  await fillPasswords()
  await click(recoverySubmit)
  await waitFor('document.querySelector(".recovery-card .v-alert")?.textContent.includes("invalid or has expired")')
  await click('.recovery-card a[href="/forgot-password"]')
  await waitFor('location.pathname === "/forgot-password"')
  recovery.invalidLink = false
  await send('Page.navigate', { url: resetUrl })
  await waitFor('!location.hash && !!document.querySelector(".recovery-card input[type=password]")')
  await fillPasswords()
  await click(recoverySubmit)
  await waitFor('document.querySelector(".recovery-card [role=status]")?.textContent.includes("Parole ir nomainīta") && !localStorage.getItem("token")')
  const reset = writes.findLast(write => write.path === '/api/auth/reset-password')
  assert.deepEqual(JSON.parse(reset.body), { token, email, password, password_confirmation: password })
  assert.equal(reset.authorization, null)
  await click('.recovery-card a[href="/auth"]')
  await waitFor('location.pathname === "/auth" && !!document.querySelector(".auth-recovery-link")')
  assert.equal(failures.length, 0, JSON.stringify(failures))
  console.log('PASS: password recovery in LV/RU/EN, mobile forms, validation, loading, rate limit, expired link and sign-in navigation.')

  const activationEmail = 'activate+qa@example.com'
  const activationPassword = 'Activation123!'
  const verificationText = phrase => `document.querySelector(".verification-card")?.innerText.includes(${JSON.stringify(phrase)})`
  const verificationLink = locale => `${base}/verify-email#${new URLSearchParams({ id: '42', token, lang: locale })}`
  const followVerificationLink = locale => evaluate(`location.hash = ${JSON.stringify(new URL(verificationLink(locale)).hash)}`)
  const confirmationWrites = () => writes.filter(write => write.path === '/api/auth/verification/confirm')
  await changeLanguage('ru')
  await click('.auth-tabs [role=tab]:nth-child(2)')
  await waitFor('document.querySelectorAll(".register-grid input").length === 6')
  const registrationValues = ['Activation QA', activationEmail, '+37120000000', 'activateqa', activationPassword, activationPassword]
  await evaluate(`[...document.querySelectorAll(".register-grid input")].forEach((el, i) => {
    el.value = ${JSON.stringify(registrationValues)}[i];
    el.dispatchEvent(new Event("input", { bubbles: true }));
  })`)
  await checkPasswordToggles('.register-grid')
  await click('.register-grid button[type=submit]')
  await waitFor(`location.pathname === "/verify-email" && ${verificationText('Почтовый сервис принял письмо подтверждения')}`)
  assert.equal(await evaluate('document.querySelector(".verification-card input").value'), activationEmail)
  assert.ok(await evaluate('document.querySelector(".verification-card button[type=submit]").disabled'))
  assert.equal(await evaluate('location.search'), '')
  assert.ok(await evaluate('!localStorage.getItem("token") && !localStorage.getItem("user")'))
  assert.ok(!Object.hasOwn(JSON.parse(writes.findLast(write => write.path === '/api/auth/register').body), 'bankas_konts'))
  assert.equal(writes.findLast(write => write.path === '/api/auth/register').language, 'ru')
  for (const width of [320, 768, 1440]) {
    await resize(width, 800)
    await noOverflow()
  }
  await resize(360, 800)
  await screenshot('email-verification-mobile')

  await click('.verification-card a[href="/auth"]')
  await waitFor('location.pathname === "/auth" && !!document.querySelector(".auth-recovery-link")')
  await input('.auth-form-card input[autocomplete=username]', activationEmail)
  await input('.auth-form-card input[autocomplete=current-password]', activationPassword)
  await checkPasswordToggles('.auth-form-card')
  await click('.auth-form-card button[type=submit]')
  await waitFor(`location.pathname === "/verify-email" && ${verificationText('Для входа откройте ссылку')}`)
  await changeLanguage('en')
  await waitFor(verificationText('To sign in, open the verification link'))
  const resendButton = '.verification-card button[type=submit]'
  verification.resendStatus = 503
  await click(resendButton)
  await waitFor(verificationText('The mail service couldn’t send a new verification email'))
  await waitFor('!document.querySelector(".verification-card button[type=submit]").disabled')
  verification.resendStatus = 200
  await click(resendButton)
  await waitFor(verificationText('The mail service accepted the new verification email'))
  const verificationResend = writes.findLast(write => write.path === '/api/auth/verification/resend')
  const { turnstile_token: resendCaptcha, ...resendBody } = JSON.parse(verificationResend.body)
  assert.deepEqual(resendBody, { email: activationEmail, locale: 'en' })
  if (captchaEnabled) {
    assert.match(resendCaptcha, /^verification_resend:/)
  }
  assert.equal(verificationResend.authorization, null)
  assert.ok(await evaluate('document.querySelector(".verification-card button[type=submit]").disabled'))

  verification.confirmCode = 'verification_link_expired'
  await followVerificationLink('lv')
  await waitFor(`!location.hash && ${verificationText('Saites derīguma termiņš ir beidzies')}`)
  assert.ok(await evaluate('!!document.querySelector(".verification-card button[type=submit]")'))

  verification.confirmCode = 'invalid_verification_link'
  await followVerificationLink('ru')
  await waitFor(verificationText('Ссылка недействительна или уже использована'))

  verification.confirmCode = 'verification_unavailable'
  await send('Page.navigate', { url: `${base}/auth?verificationqa=mail` })
  await waitFor('location.pathname === "/auth" && !!document.querySelector(".auth-recovery-link")')
  await send('Page.navigate', { url: verificationLink('en') })
  await waitFor(verificationText('We couldn’t verify the link'))
  verification.confirmCode = 'email_verified'
  await click('.verification-card button[type=button]')
  await waitFor(`!location.hash && ${verificationText('Your email address is verified')}`)
  const verificationConfirm = confirmationWrites().at(-1)
  assert.deepEqual(JSON.parse(verificationConfirm.body), { id: '42', token, interactive: false, auto_login: true })
  assert.equal(verificationConfirm.authorization, null)
  assert.ok(await evaluate('!localStorage.getItem("token") && !document.querySelector(".verification-card form")'))
  await click('.verification-card a[href="/auth"]')
  await waitFor('location.pathname === "/auth" && !!document.querySelector(".auth-recovery-link")')
  await input('.auth-form-card input[autocomplete=username]', activationEmail)
  await input('.auth-form-card input[autocomplete=current-password]', activationPassword)
  await click('.auth-form-card button[type=submit]')
  await waitFor('location.pathname === "/" && localStorage.getItem("token") === "verified-token"')

  verification.confirmCode = 'verification_interaction_required'
  let confirmationCount = confirmationWrites().length
  await send('Page.navigate', { url: verificationLink('ru') })
  await waitFor(`!location.hash && ${verificationText('Если вы запросили эту ссылку')}`)
  assert.equal(confirmationWrites().length, confirmationCount + 1)
  const activeConfirmation = confirmationWrites().at(-1)
  assert.equal(activeConfirmation.authorization, 'Bearer verified-token')
  assert.equal(JSON.parse(activeConfirmation.body).auto_login, false)
  await click('.verification-card button[type=button]')
  await waitFor(verificationText('Вы всё ещё в текущем аккаунте'))
  assert.equal(await evaluate('localStorage.getItem("token")'), 'verified-token')
  assert.equal(confirmationWrites().length, confirmationCount + 2)

  signIn.persona = null
  await evaluate('localStorage.removeItem("user"); localStorage.removeItem("token")')
  verification.resetRequired = true
  await followVerificationLink('lv')
  await waitFor(verificationText('Ja pieprasījāt šo saiti'))
  await click('.verification-card button[type=button]')
  await waitFor(verificationText('Lai pierakstītos šajā ierīcē, iestatiet jaunu paroli'))
  assert.ok(await evaluate('!!document.querySelector(".verification-card a[href=\'/forgot-password\']")'))
  assert.equal(await evaluate('localStorage.getItem("token")'), null)

  verification.confirmCode = 'email_verified'
  verification.autoPersona = signedInPersona(providerRole, true)
  confirmationCount = confirmationWrites().length
  await evaluate('Object.defineProperty(document, "visibilityState", { configurable: true, value: "hidden" })')
  await followVerificationLink('en')
  await waitFor(`!location.hash && ${verificationText('Checking your verification link')}`)
  assert.equal(confirmationWrites().length, confirmationCount)
  await evaluate('delete document.visibilityState; document.dispatchEvent(new Event("visibilitychange"))')
  await waitFor(`!location.hash && ${verificationText('Your email address is verified')}`)
  assert.ok(await evaluate('!document.querySelector(".verification-card a[href=\'/auth\']")'))
  await waitFor('location.pathname === "/map" && localStorage.getItem("token") === "activation-auto-token"')
  assert.equal(await evaluate('JSON.parse(localStorage.getItem("user")).loma'), providerRole)
  assert.equal(confirmationWrites().length, confirmationCount + 1)
  // The guard relies on the server identity even when local storage contains an obsolete admin.
  signIn.persona = null
  await evaluate('localStorage.setItem("user", JSON.stringify({loma:"administrators"}))')
  await send('Page.navigate', { url: `${base}/admin/users` })
  await waitFor('location.pathname === "/auth" && !!document.querySelector(".auth-form-card")')
  signIn.persona = signedInPersona('klients', true)
  await send('Page.navigate', { url: `${base}/admin/payments` })
  await waitFor('location.pathname === "/" && !document.querySelector(".admin-layout")')
  signIn.persona = signedInPersona(providerRole, true)
  await send('Page.navigate', { url: `${base}/admin/categories` })
  await waitFor('location.pathname === "/map" && !document.querySelector(".admin-layout")')

  signIn.persona = null
  signIn.scenario = 'admin-login'
  await resize(1440, 960)
  await send('Page.navigate', { url: `${base}/auth` })
  await waitFor('location.pathname === "/auth" && !!document.querySelector(".auth-form-card input[autocomplete=username]")')
  await changeLanguage('en')
  await input('.auth-form-card input[autocomplete=username]', 'admin@example.test')
  await input('.auth-form-card input[autocomplete=current-password]', 'SampleAdmin42!')
  await click('.auth-form-card button[type=submit]')
  if (captchaEnabled) {
    await waitFor('window.turnstileQA?.options("login") && !document.querySelector(".auth-form-card button[type=submit]").disabled')
    assert.equal(await evaluate('location.pathname'), '/auth')
    assert.ok(await evaluate('document.querySelector(".auth-form-card").innerText.includes("Security check complete.")'))
    assert.equal(await evaluate('document.querySelector(".auth-form-card input[autocomplete=current-password]").value'), 'SampleAdmin42!')
    await click('.auth-form-card button[type=submit]')
  }
  await waitFor('location.pathname === "/admin" && document.querySelectorAll(".metric").length === 4', 'Admin login opens real dashboard UI')
  assert.ok(await evaluate('document.body.innerText.includes("Legacy payments") && document.body.innerText.includes("Test payments")'))
  await waitFor('document.querySelector(".admin-sidebar").getBoundingClientRect().left >= 0 && document.querySelector(".admin-content").getBoundingClientRect().left >= 252', 'The desktop sidebar remains open')
  assert.equal(await evaluate('getComputedStyle(document.querySelector(".admin-navigation")).backgroundColor'), 'rgba(0, 0, 0, 0)')
  assert.equal(await evaluate('document.querySelector(".chart-value").getBoundingClientRect().width'), 1)
  await screenshot('admin-desktop')
  await click('.admin-content__header .v-btn-toggle button')
  await waitFor('document.querySelectorAll(".chart-bar").length === 21', 'Seven-day charts rerender')

  await click('.admin-navigation a[href="/admin/users"]')
  await waitFor('document.querySelector(".records-table tbody").innerText.includes("QA User")')
  await input('.admin-filters input', 'qa')
  await click('.records-table th:nth-child(2) button')
  assert.equal(adminQueries.at(-1).q, 'qa')
  assert.equal(adminQueries.at(-1).sort, 'vards')
  assert.equal(adminQueries.at(-1).direction, 'asc')
  await click('button[aria-label="View #18"]')
  await waitFor('document.body.innerText.includes("Restriction history")')
  await evaluate('[...document.querySelectorAll(".v-dialog button")].find(button => button.textContent.trim() === "Apply restriction").click()')
  await waitFor('!!document.querySelector(".v-dialog textarea")')
  assert.ok(await evaluate('document.querySelector(".v-dialog button[type=submit]").disabled'))
  await input('.v-dialog textarea', 'QA moderation reason')
  await click('.v-dialog button[type=submit]')
  await waitFor('document.body.innerText.includes("Changes saved.")')
  const restrictionWrite = writes.findLast(write => write.path === '/api/admin/users/18/restrictions')
  assert.equal(restrictionWrite.authorization, 'Bearer admin-token')
  assert.equal(JSON.parse(restrictionWrite.body).iemesls, 'QA moderation reason')
  await key('Escape')
  await send('Page.navigate', { url: `${base}/admin/vehicles` })
  await waitFor('document.querySelector(".records-table tbody")?.textContent.includes("Not specified")', 'The admin vehicle list displays legacy categories')
  assert.ok(await evaluate('document.querySelector(".records-table thead").textContent.includes("Driving licence category")'))
  await click('button[aria-label="View #1"]')
  await waitFor('document.querySelector(".vehicle-photos .main-photo")?.textContent.includes("Main photo")')
  assert.equal(await evaluate('document.querySelectorAll(".vehicle-photos .photo-preview").length'), 2)
  assert.ok(await evaluate('!document.querySelector(".vehicle-photos .photo-form")'))
  await key('Escape')
  await send('Page.navigate', { url: `${base}/admin/vehicles?missing_photos=1&missing_licence=1` })
  await waitFor('!!document.querySelector("button[aria-label=\'View #3\']") && !document.querySelector("button[aria-label=\'View #1\']")')
  assert.ok(await evaluate('document.querySelector(".admin-filters").textContent.includes("Missing photos") && document.querySelector(".admin-filters").textContent.includes("Missing driving licence category")'))

  await resize(390, 844)
  await noOverflow()
  await click('.admin-bar button[aria-label="Administration navigation"]')
  await waitFor('document.querySelector(".admin-sidebar").classList.contains("v-navigation-drawer--active")')
  await click('.admin-navigation a[href="/admin/reports"]')
  await waitFor('location.pathname === "/admin/reports" && document.querySelector(".table-empty")?.textContent.includes("No records")')
  await changeLanguage('ru')
  await waitFor('document.documentElement.lang === "ru" && document.querySelector(".admin-content h1")?.textContent === "Жалобы"')
  await noOverflow()
  const themeBefore = await evaluate('document.documentElement.dataset.theme')
  await changeSetting(themeBefore === 'dark' ? '[data-mode="light"]' : '[data-mode="dark"]')
  await waitFor(`document.documentElement.dataset.theme !== ${JSON.stringify(themeBefore)}`)
  await screenshot('admin-mobile-ru')
  await click('.admin-bar button:last-child')
  await waitFor('location.pathname === "/auth" && !document.querySelector(".admin-layout")')
  signIn.scenario = 'blocked-login'
  await input('.auth-form-card input[autocomplete=username]', 'blocked@example.test')
  await input('.auth-form-card input[autocomplete=current-password]', 'SampleAdmin42!')
  await click('.auth-form-card button[type=submit]')
  await waitFor('document.body.innerText.includes("QA account hold") && !!document.querySelector(".auth-form-card a[href=\'/support\']")')
  await click('.auth-form-card a[href="/support"]')
  await waitFor('location.pathname === "/support" && !!document.querySelector(".support-page")')
  console.log('PASS: administrator login and route guards, dashboard range, server search and sorting, restriction confirmation, mobile drawer, localization, theme, and block support.')

  if (captchaEnabled) {
    await resize(320, 760)
    const contactSubmit = '.support-page .v-card:first-child button[type=submit]'
    const invoiceSubmit = '.support-page .v-card:nth-child(2) button[type=submit]'
    await waitFor('window.turnstileQA?.widgetCount() === 2')
    await noOverflow()
    const widgetInfo = await evaluate(`({
      scripts: [...document.scripts].filter(script => script.src === ${JSON.stringify(captchaScript)}).length,
      size: turnstileQA.options('contact').size,
      language: turnstileQA.options('contact').language,
      theme: turnstileQA.options('contact').theme,
      appearance: turnstileQA.options('invoice_recovery').appearance,
    })`)
    assert.deepEqual(widgetInfo, { scripts: 1, size: 'compact', language: 'ru', theme: await evaluate('document.documentElement.dataset.theme'), appearance: 'interaction-only' })
    await input('.support-page .v-card:first-child input[autocomplete=name]', 'QA Contact')
    await input('.support-page .v-card:first-child input[type=email]', 'support@example.test')
    await input('.support-page textarea', 'Please help with the reservation.')
    await input('.support-page input[type=number]', '42')
    await input('.support-page .v-card:nth-child(2) input[type=email]', 'invoice@example.test')

    await evaluate('turnstileQA.pause = true; turnstileQA.expire("contact"); turnstileQA.timeout("invoice_recovery")')
    await waitFor(`document.querySelector(${JSON.stringify(contactSubmit)}).disabled && document.querySelector(${JSON.stringify(invoiceSubmit)}).disabled`)
    await screenshot('turnstile-support-mobile')
    await evaluate('turnstileQA.solve("contact")')
    await waitFor(`!document.querySelector(${JSON.stringify(contactSubmit)}).disabled`)
    assert.ok(await evaluate(`document.querySelector(${JSON.stringify(invoiceSubmit)}).disabled`))
    const contactCount = () => writes.filter(write => write.path === '/api/contact').length
    const initialContacts = contactCount()
    rejectContactOnce = true
    await click(contactSubmit)
    assert.equal(contactCount(), initialContacts + 1, '419 must not resend the token')
    assert.deepEqual(failures, [])
    await waitFor('document.querySelector(".support-page").innerText.includes("Session expired")')
    assert.equal(await evaluate('document.querySelector(".support-page textarea").value'), 'Please help with the reservation.')
    await evaluate('turnstileQA.solve("contact")')
    await click(contactSubmit)
    await waitFor('document.querySelector(".support-page textarea").value === ""')
    assert.equal(contactCount(), initialContacts + 2)
    await evaluate('turnstileQA.solve("invoice_recovery")')
    await click(invoiceSubmit)
    assert.match(JSON.parse(writes.findLast(write => write.path === '/api/support/invoice').body).turnstile_token, /^invoice_recovery:/)
    await evaluate('Object.defineProperty(navigator, "onLine", { configurable: true, value: false }); window.dispatchEvent(new Event("offline"))')
    await waitFor('turnstileQA.widgetCount() === 0 && document.querySelector(".support-page").innerText.includes("Подключитесь к интернету")')
    await click(contactSubmit)
    assert.equal(contactCount(), initialContacts + 2)
    await evaluate('delete navigator.onLine; window.dispatchEvent(new Event("online"))')

    signIn.persona = signedInPersona('klients', true)
    await evaluate('localStorage.setItem("token", "reporter-token")')
    await send('Page.navigate', { url: `${base}/company/1` })
    await waitFor('!!document.querySelector(".vehicle-card__actions button .mdi-flag-outline")')
    await evaluate('document.querySelector(".vehicle-card__actions button .mdi-flag-outline").closest("button").click()')
    await waitFor('window.turnstileQA?.options("report") && !!document.querySelector(".v-dialog textarea")')
    await input('.v-dialog textarea', 'Please review this vehicle listing.')
    await click('.v-dialog button[type=submit]')
    await waitFor('document.body.innerText.includes("Жалоба отправлена.")')
    const report = writes.findLast(write => write.path === '/api/reports')
    assert.match(JSON.parse(report.body).turnstile_token, /^report:/)
    assert.equal(report.authorization, 'Bearer reporter-token')
    console.log('PASS: Turnstile mobile layout, independent support widgets, timeout, expiry, offline mode, single-use 419 handling, and authenticated reporting.')
  }

  if (process.env.CATALOG_VERIFY_PWA === '1') {
    await waitFor('!!navigator.serviceWorker.controller', 'Production service worker controls the application')
    for (const path of ['/auth', '/verify-email', '/forgot-password', '/reset-password']) {
      const url = `${base}${path}?pwa-check=1`
      await send('Page.navigate', { url })
      await waitFor(`location.href === ${JSON.stringify(url)} && document.readyState === "complete"`)
      assert.equal(documentsFromServiceWorker.get(url), false, `${path} loads its document from the network`)
    }
  }
  assert.equal(failures.length, 0, JSON.stringify(failures))
  console.log('PASS: email registration, automatic sign-in, cross-browser recovery, active-session protection, resend, LV/RU/EN and responsive layout.')
  console.log(`Screenshots: ${artifacts}`)
}
