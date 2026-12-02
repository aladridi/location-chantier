const formats = {
    EUR: new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }),
    TND: new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'TND' })
}

export function formatMoney(amount, currency = 'EUR') {
    return formats[currency].format(amount ?? 0)
}

export function minorPerUnit(currency) {
    return currency === 'TND' ? 1000 : 100
}
