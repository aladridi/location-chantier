import axios from 'axios'

export const catalogApi = {
    async list(params) {
        return (await axios.get('/api/catalog', { params })).data.data
    },
    async show(id) {
        return (await axios.get(`/api/catalog/${id}`)).data.data
    },
    async quote(id, dates) {
        return (await axios.post(`/api/catalog/${id}/quote`, dates)).data.data
    },
    async reserve(id, data) {
        return (await axios.post(`/api/catalog/${id}/reservations`, data)).data.data
    },
    async ownerListing(id) {
        return (await axios.get(`/api/equipment/${id}/listing`)).data.data
    },
    async saveListing(id, data) {
        return (await axios.put(`/api/equipment/${id}/listing`, data)).data.data
    }
}
