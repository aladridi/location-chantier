import axios from 'axios'

const endpoint = import.meta.env?.VITE_CATALOG_GEOCODER_URL || 'https://photon.komoot.io/api/'
const reverseEndpoint = import.meta.env?.VITE_PICKUP_REVERSE_GEOCODER_URL
    || endpoint.replace(/\/api\/?(?=\?|$)/, '/reverse')

export async function findPlaces(query, signal) {
    const params = new URLSearchParams([
        ['q', query], ['lang', 'fr'], ['limit', '6'],
        ['layer', 'city'], ['layer', 'district'], ['layer', 'locality']
    ])
    const { data } = await axios.get(endpoint, { params, signal, timeout: 5000 })

    return (data.features ?? []).flatMap(feature => {
        const { name, city, state, country, osm_type, osm_id } = feature.properties ?? {}
        const [longitude, latitude] = feature.geometry?.coordinates ?? []
        if (typeof name !== 'string' || name.trim() === '' || name.length > 160
            || !Number.isFinite(latitude) || Math.abs(latitude) > 90
            || !Number.isFinite(longitude) || Math.abs(longitude) > 180) return []

        const context = [...new Set([city, state, country].filter(value => value && value !== name))].join(', ')
        return [{ id: `${osm_type}-${osm_id}-${longitude}-${latitude}`, name, context, latitude, longitude }]
    })
}

export async function findAddresses(query, signal) {
    const params = new URLSearchParams([['q', query], ['lang', 'fr'], ['limit', '6']])
    return getAddresses(endpoint, params, signal)
}

export async function findAddressAt({ latitude, longitude }, signal) {
    const params = new URLSearchParams([
        ['lat', latitude], ['lon', longitude], ['lang', 'fr'], ['limit', '1'], ['radius', '0.25']
    ])
    const [result] = await getAddresses(reverseEndpoint, params, signal)
    return result?.address ?? ''
}

async function getAddresses(url, params, signal) {
    const { data } = await axios.get(url, { params, signal, timeout: 5000 })
    return (data.features ?? []).flatMap(feature => {
        const { name, street, housenumber, postcode, city, locality, country } = feature.properties ?? {}
        const [longitude, latitude] = feature.geometry?.coordinates ?? []
        if (!Number.isFinite(latitude) || Math.abs(latitude) > 90
            || !Number.isFinite(longitude) || Math.abs(longitude) > 180) return []

        const road = [housenumber, street].filter(Boolean).join(' ')
        const town = [postcode, city || locality].filter(Boolean).join(' ')
        const address = [...new Set([road || name, town, country].filter(Boolean))].join(', ')
        return address && address.length <= 255 ? [{ address, latitude, longitude }] : []
    })
}
