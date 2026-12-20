export function passwordError (value) {
  if (!value) {
    return 'auth.messages.passwordRequired'
  }
  if ([...value].length < 8) {
    return 'auth.messages.passwordMin'
  }
  if (!/(\p{Ll}+.*\p{Lu})|(\p{Lu}+.*\p{Ll})/u.test(value)) {
    return 'passwordRecovery.mixed'
  }
  if (!/[\p{Z}\p{S}\p{P}]/u.test(value)) {
    return 'auth.messages.passwordSpecial'
  }
  if (new TextEncoder().encode(value).length > 72 || value.includes('\0')) {
    return 'passwordRecovery.passwordLength'
  }
  return ''
}
