export const zone = 'Europe/Riga'
export const hour = 3_600_000
const wall = new Intl.DateTimeFormat('sv-SE', {
  timeZone: zone, hourCycle: 'h23', numberingSystem: 'latn', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit',
})

function wallTime (ms) {
  const parts = Object.fromEntries(wall.formatToParts(ms).map(part => [part.type, part.value]))
  return parts.year + '-' + parts.month + '-' + parts.day + 'T' + parts.hour + ':' + parts.minute
}

// Try the UTC offsets on both sides of a Riga clock change. A missing
// local minute has no matches, and a repeated minute has two in UTC order.
function matches ({ date, time }) {
  if (!/^\d{4}-\d\d-\d\d$/.test(date) || !validTime(time)) {
    return []
  }
  const local = date + 'T' + time
  const ms = Date.parse(local + 'Z')
  if (!Number.isFinite(ms)) {
    return []
  }
  const offsets = [ms - 12 * hour, ms + 12 * hour].map(sample => sample - Date.parse(wallTime(sample) + 'Z'))
  // eslint-disable-next-line unicorn/no-array-sort -- support older mobile browsers
  return [...new Set(offsets)].map(offset => ms + offset).filter(value => wallTime(value) === local).sort((a, b) => a - b)
}

export function localFields (ms) {
  const [date, time] = wallTime(ms).split('T')
  const candidates = matches({ date, time })
  return { date, time, late: candidates.length > 1 && ms >= candidates[1] }
}

export function repeated (field) {
  return matches(field).length > 1
}

export function instant (field) {
  const times = matches(field)
  return times.length > 0 ? new Date(field.late ? times.at(-1) : times[0]) : null
}

export function clock (ms) {
  const field = localFields(ms)
  if (!repeated(field)) {
    return field.time
  }
  const offset = new Intl.DateTimeFormat('en', { timeZone: zone, timeZoneName: 'shortOffset' })
  return field.time + ' ' + offset.formatToParts(ms).find(p => p.type === 'timeZoneName').value
}

export function midnight (date) {
  return +instant({ date, time: '00:00' })
}

// Calendar arithmetic uses date labels, never elapsed 24-hour increments in Riga.
export function shift (date, days = 0, months = 0) {
  const value = new Date(date + 'T00:00Z')
  value.setUTCMonth(value.getUTCMonth() + months, value.getUTCDate() + days)
  return value.toISOString().slice(0, 10)
}

export function mondayIndex (date) {
  return (new Date(date + 'T00:00Z').getUTCDay() + 6) % 7
}

export function dateRange (date, mode) {
  const month = mode === 'month' || mode === 'list'
  const from = month ? date.slice(0, 7) + '-01' : (mode === 'week' ? shift(date, -mondayIndex(date)) : date)
  const until = month ? shift(from, 0, 1) : shift(from, mode === 'week' ? 7 : 1)
  const days = []
  for (let day = from; day < until; day = shift(day, 1)) {
    days.push(day)
  }
  return { from, until, days }
}

export const minute = 60_000
export const two = n => String(n).padStart(2, '0')
export const validTime = value => /^([01]\d|2[0-3]):[0-5]\d$/.test(value)

// Unzoned SQL timestamps from Laravel are UTC, even on a device outside Latvia.
function timestamp (value) {
  return +new Date(/^\d{4}-\d\d-\d\d[ T]\d\d:\d\d:\d\d(?:\.\d+)?$/.test(value) ? value.replace(' ', 'T') + 'Z' : value)
}

export function formatDate (value) {
  if (value == null || value === '') {
    return '—'
  }
  const ms = timestamp(value)
  if (!Number.isFinite(ms)) {
    return '—'
  }
  const date = /^\d{4}-\d\d-\d\d$/.test(value) ? value : wallTime(ms).slice(0, 10)
  return [date.slice(8), date.slice(5, 7), date.slice(2, 4)].join('/')
}

export function formatDateTime (value) {
  const date = formatDate(value)
  if (date === '—' || /^\d{4}-\d\d-\d\d$/.test(value)) {
    return date
  }
  return date + ' · ' + clock(timestamp(value))
}

// Date entry outside the rental flow. Keep the four-digit year in all models.
export function parseDate (text, reference = localFields(Date.now()).date) {
  const parts = /^(\d\d)\/(\d\d)\/(\d\d)$/.exec(text)
  if (!parts) {
    return ''
  }
  const year = Number(reference.slice(0, 4))
  const fullYear = Math.round((year - Number(parts[3])) / 100) * 100 + Number(parts[3])
  const date = [fullYear, parts[2], parts[1]].join('-')
  return formatDate(date) === text && new Date(date).toISOString().startsWith(date) ? date : ''
}

export function durationLabel (seconds, t) {
  const minutes = Math.ceil(seconds / 60)
  return [minutes >= 60 && Math.floor(minutes / 60) + ' ' + t('rental.h'), minutes % 60 && minutes % 60 + ' ' + t('rental.min')].filter(Boolean).join(' ')
}

// Inclusive range of selectable minute instants. The last pickup must leave
// a minute of rental, whereas a return may land exactly at the next booking.
export function pickupWindows (day, earliest) {
  return day.free.map(([a, b]) => [Math.ceil(Math.max(a, earliest) / minute) * minute, Math.floor(b / minute) * minute - minute])
    .filter(([a, b]) => b >= a)
}

export function returnWindows (days, pickup, carry = false) {
  const windows = {}
  if (!pickup || days.length === 0) {
    return windows
  }
  let cursor = pickup
  if (pickup < days[0].start) {
    if (!carry) {
      return windows
    }
    cursor = days[0].start
  }
  for (const day of days) {
    if (day.end <= cursor) {
      continue
    }
    const slot = day.free.find(([a, b]) => a <= cursor && cursor < b)
    const from = Math.max(day.start, pickup + minute)
    const until = Math.min(day.end - minute, Math.floor((slot?.[1] ?? cursor) / minute) * minute)
    if (from <= until) {
      windows[day.start] = [[from, until]]
    }
    if (!slot || slot[1] < day.end) {
      break
    }
    cursor = day.end
  }
  return windows
}

export function hourChoices (date, windows) {
  const choices = []
  for (let h = 0; h < 24; h++) {
    const time = two(h) + ':00'
    const starts = matches({ date, time })
    for (const [index, start] of (starts.length > 0 ? starts : [null]).entries()) {
      const ranges = start == null
        ? []
        : windows.map(([a, b]) =>
            [Math.max(0, Math.ceil((a - start) / minute)), Math.min(59, Math.floor((b - start) / minute))])
            .filter(([a, b]) => a <= b)
      choices.push({ number: two(h), late: index === 1, repeated: starts.length > 1, ranges })
    }
  }
  return choices
}
