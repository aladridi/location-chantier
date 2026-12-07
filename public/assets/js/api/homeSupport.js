import axios from 'axios'

export const homeSupportApi = {
  async loadPublic() {
    return (await axios.get('/api/home-support')).data.data
  },
  async loadSettings() {
    return (await axios.get('/api/admin/home-support')).data.data
  },
  async saveSettings(settings) {
    return (await axios.put('/api/admin/home-support', settings)).data.data
  }
}
