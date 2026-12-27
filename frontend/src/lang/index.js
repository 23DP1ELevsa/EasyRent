import admin from '@/lang/admin'
import availability from '@/lang/availability'
import calendar from '@/lang/calendar'
import chat from '@/lang/chat'
import claims from '@/lang/claims'
import content from '@/lang/content'
import dashboard from '@/lang/dashboard'
import deposit from '@/lang/deposit'
import documents from '@/lang/documents'
import en from '@/lang/en'
import faq from '@/lang/faq'
import identity from '@/lang/identity'
import listing from '@/lang/listing'
import lv from '@/lang/lv'
import notices from '@/lang/notices'
import payment from '@/lang/payment'
import pwa from '@/lang/pwa'
import rental from '@/lang/rental'
import rentalAssistant from '@/lang/rentalAssistant'
import reservationExtras from '@/lang/reservationExtras'

import ru from '@/lang/ru'
import signing from '@/lang/signing'
import trust from '@/lang/trust'
import turnstile from '@/lang/turnstile'
import ux from '@/lang/ux'
import vehicleListing from '@/lang/vehicleListing'
import selection from '@/lang/vehicleSelection'

export const messages = {
  lv: { ...lv, content: content.lv, faq: faq.lv, chat: chat.lv, trust: trust.lv, ux: ux.lv, listing: listing.lv, availability: availability.lv, notices: notices.lv, claims: claims.lv, documents: documents.lv, signing: signing.lv, deposit: deposit.lv, identity: identity.lv, dashboard: dashboard.lv, calendar: calendar.lv, rental: rental.lv, rentalAssistant: rentalAssistant.lv, payment: payment.lv, ...vehicleListing.lv, admin: admin.lv, turnstile: turnstile.lv, pwa: pwa.lv, selection: selection.lv, ...reservationExtras.lv },
  ru: { ...ru, content: content.ru, faq: faq.ru, chat: chat.ru, trust: trust.ru, ux: ux.ru, listing: listing.ru, availability: availability.ru, notices: notices.ru, claims: claims.ru, documents: documents.ru, signing: signing.ru, deposit: deposit.ru, identity: identity.ru, dashboard: dashboard.ru, calendar: calendar.ru, rental: rental.ru, rentalAssistant: rentalAssistant.ru, payment: payment.ru, ...vehicleListing.ru, admin: admin.ru, turnstile: turnstile.ru, pwa: pwa.ru, selection: selection.ru, ...reservationExtras.ru },
  en: { ...en, content: content.en, faq: faq.en, chat: chat.en, trust: trust.en, ux: ux.en, listing: listing.en, availability: availability.en, notices: notices.en, claims: claims.en, documents: documents.en, signing: signing.en, deposit: deposit.en, identity: identity.en, dashboard: dashboard.en, calendar: calendar.en, rental: rental.en, rentalAssistant: rentalAssistant.en, payment: payment.en, ...vehicleListing.en, admin: admin.en, turnstile: turnstile.en, pwa: pwa.en, selection: selection.en, ...reservationExtras.en },
}
