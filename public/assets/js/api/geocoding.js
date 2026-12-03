import axios from 'axios'

const endpoint = import.meta.env?.VITE_CATALOG_GEOCODER_URL || 'https://photon.komoot.io/api/'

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
