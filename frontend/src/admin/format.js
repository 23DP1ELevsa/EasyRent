import { actTime } from '@/components/handover/return'
import { useLocale } from '@/stores/locale'
import { formatDate, formatDateTime } from '@/utils/calendar'
import { useVehicleLabels } from '@/utils/vehicleLabels'
import { personName, vehicleName } from './sections'

export function useAdminFormat () {
  const { t, getIntlLocale, formatPrice } = useLocale()
  const { licenceLabel } = useVehicleLabels()
  const label = (key, params) => {
    if (key === 'claims') {
      return t('claims.title')
    }
    if (key.startsWith('claims.')) {
      return t(key, params)
    }
    if (key === 'deposits') {
      return t('deposit.plural')
    }
    return t(/^(vehicleLicence|vehiclePhotos|rental|payment|identity|deposit)\./.test(key) ? key : `admin.${key}`, params)
  }
  const status = value => label(/^(identity|deposit|claims)\./.test(value) ? value : `values.${value}`)
  const number = value => new Intl.NumberFormat(getIntlLocale()).format(value ?? 0)
  const date = (value, time = true) => time ? formatDateTime(value) : formatDate(value)

  function format (value, formatType = 'text') {
    if (formatType === 'licence') {
      return licenceLabel(value)
    }
    if (value === null || value === undefined || value === '') {
      return '—'
    }
    switch (formatType) {
      case 'claim': { return t('claims.' + value)
      }
      case 'localTime': { return actTime(value)
      }
      case 'deposit': {
        return t('deposit.' + value)
      }
      case 'identity': {
        return t('identity.' + value)
      }
      case 'method': {
        return value === 'unknown' ? '—' : t('payment.' + value)
      }
      case 'mode': {
        return t(value ? 'payment.testMode' : 'payment.legacy')
      }
      case 'refund': {
        return t('payment.' + ({ pending: 'pendingRefund', requires_action: 'pendingRefund', failed: 'refundFailed' }[value] || value))
      }
      case 'state': {
        return status(value)
      }
      case 'date': {
        return date(value)
      }
      case 'number': {
        return number(value)
      }
      case 'id': {
        return `#${value}`
      }
      case 'rates': {
        return [
          formatPrice(value.dienas_nomas_cena) + '/' + t('map.perDay'),
          value.hourly_rental_enabled && formatPrice(value.hourly_price) + '/' + t('rental.perHour'),
        ].filter(Boolean).join(' · ')
      }
      case 'tariff': {
        return t('rental.' + value.unit) + ' · ' + value.units + ' × ' + formatPrice(value.unit_price)
      }
      case 'money': {
        return formatPrice(value)
      }
      case 'person': {
        return personName(value) || (value.persona_id ? `#${value.persona_id}` : '—')
      }
      case 'vehicle': {
        return vehicleName(value) || '—'
      }
      case 'rating': {
        return `${value}/5`
      }
      case 'target': {
        return `${status(value.objekta_veids)} #${value.objekta_id}`
      }
      default: {
        return value
      }
    }
  }

  return { label, status, format, date, number, formatPrice }
}

export function stateColor (value) {
  if (['active', 'yes', 'pieejams', 'visible', 'apmaksata', 'apstiprinats', 'atrisinats'].includes(value)) {
    return 'success'
  }
  if (['hidden', 'blocked', 'atteikts', 'noraidits'].includes(value)) {
    return 'error'
  }
  if (['gaida', 'aiznemts', 'neapmaksata', 'jauns', 'izskatisana'].includes(value)) {
    return 'warning'
  }
  return undefined
}
