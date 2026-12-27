import { formatDateTime, zone } from './calendar.js'

export function reservationEvent (data, url, t) {
  const { id, start, end } = data
  const location = data.pickup_address
  return {
    title: 'EasyRent · ' + (data.vehicle || t('vehicle.name')),
    start,
    end,
    location,
    url: url.href,
    uid: 'reservation-' + id + '@' + url.hostname,
    description: [
      t('reservationExport.number', { id }),
      t('payment.pickup') + ' · ' + formatDateTime(start) + ' (' + zone + ')',
      t('payment.return') + ' · ' + formatDateTime(end) + ' (' + zone + ')',
      t('reservationExport.location') + ' · ' + (location || t('reservationExport.missingLocation')),
      t('profile.roles.provider') + ' · ' + (data.provider || t('reservationExport.missingProvider')),
      url.href,
    ].join('\n'),
  }
}

function utcStamp (value) {
  return new Date(value).toISOString().slice(0, 19).replaceAll(/[-:]/g, '') + 'Z'
}

export function googleCalendarUrl (event) {
  const url = new URL('https://calendar.google.com/calendar/render')
  url.search = new URLSearchParams({
    action: 'TEMPLATE',
    text: event.title,
    dates: utcStamp(event.start) + '/' + utcStamp(event.end),
    ctz: zone,
    location: event.location,
    details: event.description,
  })
  return url.href
}

function calendarText (value) {
  return value.replaceAll('\\', '\\\\').replaceAll(/[;,]/g, String.raw`\$&`).replaceAll(/\r\n|\r|\n/g, String.raw`\n`)
}

const utf8 = new TextEncoder()

// iCalendar folds at 75 octets, including the space on continuation lines.
function foldLine (line) {
  let folded = ''
  let length = 0
  for (const character of line) {
    const bytes = utf8.encode(character).length
    if (length + bytes > 75) {
      folded += '\r\n '
      length = 1
    }
    folded += character
    length += bytes
  }
  return folded
}

export function calendarFile (event, now = Date.now()) {
  return [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//EasyRent//Reservations//EN',
    'BEGIN:VEVENT',
    'UID:' + event.uid,
    'DTSTAMP:' + utcStamp(now),
    'DTSTART:' + utcStamp(event.start),
    'DTEND:' + utcStamp(event.end),
    'SUMMARY:' + calendarText(event.title),
    'LOCATION:' + calendarText(event.location),
    'DESCRIPTION:' + calendarText(event.description),
    'URL:' + event.url,
    'END:VEVENT',
    'END:VCALENDAR',
    '',
  ].map(line => foldLine(line)).join('\r\n')
}
