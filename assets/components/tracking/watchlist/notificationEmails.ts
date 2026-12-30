export const emailSeparators = [',', '，', ';', '；']

export function notificationEmails(value?: string | string[] | null) {
    const addresses = Array.isArray(value) ? value.join(',') : value ?? ''
    const seen = new Set<string>()
    return addresses.split(new RegExp('[' + emailSeparators.join('') + ']')).map(email => email.trim()).filter(email => {
        const key = email.toLowerCase()
        if (!key || seen.has(key)) return false
        seen.add(key)
        return true
    })
}
